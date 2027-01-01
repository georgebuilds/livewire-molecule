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
                $active = $cache->get($key);

                if ($expected === 0 ? $active !== null : (! $active instanceof StructureRevision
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

                    if (! $cache->put('molecule:v4:ticket:'.$grant->ticket, $grant, self::LIFETIME)) {
                        throw new MoleculeException('store-unavailable');
                    }
                }

                $revision = new StructureRevision($expected + 1, $owner, $context->fingerprint(), $grant?->ticket);
                if (! $cache->put($key, $revision, max(self::LIFETIME + 60, config()->integer('session.lifetime', 120) * 60))) {
                    throw new MoleculeException('store-unavailable');
                }

                // Old pointers expire on their own. Readers compare the active revision even when an old pointer survives.
                return $grant;
            });

            return $rotated;
        });
    }

    public function read(Request $request, ResolutionContext $context, string $ticket): StructureGrant
    {
        return $this->withStore(function (Repository $cache) use ($request, $context, $ticket): StructureGrant {
            $grant = $cache->get('molecule:v4:ticket:'.$ticket);
            if (! $grant instanceof StructureGrant || $grant->expires <= time()) {
                throw new MoleculeException('inaccessible');
            }

            $active = $cache->get('molecule:v4:instance:'.$grant->instance);
            if (! $active instanceof StructureRevision || $active->generation !== $grant->generation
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
            $cache = Cache::store(config()->string('livewire-molecule.tickets.store', '') ?: null);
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
