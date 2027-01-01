<?php

namespace GeorgeBuilds\Molecule;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

final class StructureTickets
{
    private const int LIFETIME = 600;

    /** @param array<string, string|null> $props */
    public function stageDeferred(Request $request, string $instance, array $props, bool $initial): void
    {
        $this->withStore(function (Repository $cache, LockProvider $locks) use ($request, $instance, $props, $initial): void {
            $owner = $this->session($request);
            $key = 'molecule:v4:instance:'.$instance;
            $pendingKey = $key.':pending';

            if (! $initial && ! $cache->has($pendingKey)) {
                return;
            }

            $locks->lock($key.':lock', 10)->block(2, function () use ($cache, $owner, $pendingKey, $props, $initial): void {
                if (! $initial && DeferredViewerProps::fromCache($cache->get($pendingKey), $owner) === null) {
                    return;
                }

                $pending = new DeferredViewerProps($owner, $props);
                if (! $cache->put($pendingKey, $pending->toCache(), $this->revisionLifetime())) {
                    throw new MoleculeException('store-unavailable');
                }
            });
        });
    }

    public function deferred(Request $request, string $instance): ?DeferredViewerProps
    {
        return $this->withStore(function (Repository $cache) use ($request, $instance): ?DeferredViewerProps {
            $pending = $cache->get('molecule:v4:instance:'.$instance.':pending');

            return DeferredViewerProps::fromCache($pending, $this->session($request));
        });
    }

    public function rotate(
        Request $request,
        ResolutionContext $context,
        string $instance,
        int $expected,
        ?MoleculeSource $source,
        bool $refresh,
    ): ?StructureGrant {
        return $this->withStore(function (Repository $cache, LockProvider $locks) use ($request, $context, $instance, $expected, $source, $refresh): ?StructureGrant {
            $owner = $this->session($request);
            $key = 'molecule:v4:instance:'.$instance;

            /** @var StructureGrant|null $rotated */
            $rotated = $locks->lock($key.':lock', 10)->block(2, function () use ($cache, $locks, $owner, $key, $context, $instance, $expected, $source, $refresh): ?StructureGrant {
                $record = $cache->get($key);
                $active = StructureRevision::fromCache($record);

                if ($expected === 0 ? $record !== null : ($active === null
                    || $active->generation !== $expected || $active->session !== $owner)) {
                    throw new MoleculeException('reload');
                }

                if ($refresh && (! $cache->add($key.':refresh', true, 2)
                    || $this->limitCount($cache, $locks, 'molecule:v4:refresh:'.$owner) > 60)) {
                    throw new MoleculeException('refresh-throttled');
                }

                $grant = null;
                if ($source !== null) {
                    $grant = new StructureGrant(
                        bin2hex(random_bytes(32)), $instance, $expected + 1, time() + self::LIFETIME, $source,
                    );

                    if (! $cache->put('molecule:v4:ticket:'.$grant->ticket, $grant->toCache(), self::LIFETIME)) {
                        throw new MoleculeException('store-unavailable');
                    }
                }

                $revision = new StructureRevision($expected + 1, $owner, $context->fingerprint(), $grant?->ticket);
                if (! $cache->put($key, $revision->toCache(), $this->revisionLifetime())) {
                    throw new MoleculeException('store-unavailable');
                }

                if ($expected === 0) {
                    try {
                        $cache->forget($key.':pending');
                    } catch (\Exception) {
                        Log::warning('Unable to clear deferred molecule props from ticket storage.');
                    }
                }

                // Old pointers expire on their own. Readers compare the active revision even when an old pointer survives.
                return $grant;
            });

            return $rotated;
        });
    }

    private function revisionLifetime(): int
    {
        return max(self::LIFETIME + 60, config()->integer('session.lifetime', 120) * 60);
    }

    public function read(Request $request, ResolutionContext $context, string $ticket): StructureGrant
    {
        return $this->withStore(function (Repository $cache) use ($request, $context, $ticket): StructureGrant {
            $grant = StructureGrant::fromCache($cache->get('molecule:v4:ticket:'.$ticket), $ticket);
            if ($grant === null) {
                throw new MoleculeException('inaccessible');
            }

            $active = StructureRevision::fromCache($cache->get('molecule:v4:instance:'.$grant->instance));
            if ($active === null || $active->generation !== $grant->generation
                || $active->ticket !== $ticket || $active->session !== $this->session($request)
                || $active->context !== $context->fingerprint()) {
                throw new MoleculeException('inaccessible');
            }

            return $grant;
        });
    }

    public function limit(Request $request, ResolutionContext $context): void
    {
        $this->withStore(function (Repository $cache, LockProvider $locks) use ($request, $context): void {
            $keys = [
                'ip:'.hash('sha256', $request->ip() ?? '') => 240,
                'session:'.$this->session($request) => 120,
            ];
            if ($context->actor !== null) {
                $keys['account:'.$context->fingerprint()] = 240;
            }

            foreach ($keys as $key => $limit) {
                if ($this->limitCount($cache, $locks, 'molecule:v4:load:'.$key) > $limit) {
                    throw new MoleculeException('over-budget');
                }
            }
        });
    }

    private function limitCount(Repository $cache, LockProvider $locks, string $key): int
    {
        // The file store increments using a read and write. Keep its counter atomic too.
        $limiter = new RateLimiter($cache);

        if ($cache->getStore() instanceof FileStore) {
            /** @var int $count */
            $count = $locks->lock($key.':lock', 5)->block(2, fn () => $limiter->increment($key, 60));

            return $count;
        }

        return $limiter->increment($key, 60);
    }

    private function session(Request $request): string
    {
        if (! $request->hasSession() || ! $request->session()->isStarted()) {
            throw new MoleculeException('store-unavailable');
        }

        return hash('sha256', $request->session()->getId());
    }

    /**
     * @template T
     *
     * @param  callable(Repository, LockProvider): T  $callback
     * @return T
     */
    private function withStore(callable $callback): mixed
    {
        try {
            $name = config('livewire-molecule.tickets.store');
            $cache = Cache::store(is_string($name) && $name !== '' ? $name : null);
            $store = $cache->getStore();

            if (! $cache instanceof Repository || ! $store instanceof LockProvider || $store instanceof ArrayStore || $store instanceof NullStore) {
                throw new MoleculeException('store-unavailable');
            }

            return $callback($cache, $store);
        } catch (MoleculeException $exception) {
            throw $exception;
        } catch (LockTimeoutException) {
            throw new MoleculeException('over-budget');
        } catch (\Exception) {
            Log::warning('Molecule ticket storage is unavailable.');

            throw new MoleculeException('store-unavailable');
        }
    }
}
