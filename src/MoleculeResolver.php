<?php

namespace GeorgeBuilds\Molecule;

use Closure;
use GuzzleHttp\Psr7\FnStream;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use UnexpectedValueException;

class MoleculeResolver
{
    public const int MAX_STRUCTURE_BYTES = 8 * 1024 * 1024;

    final public function authorize(MoleculeSource $source, ResolutionContext $context): void
    {
        $this->validateSource($source);

        if ($source->kind !== 'reference') {
            return;
        }

        try {
            $allowed = $this->canAccessReference($source->value, $context);
        } catch (\Exception) {
            $allowed = false;
        }

        if (! $allowed) {
            throw new MoleculeException('inaccessible');
        }
    }

    final public function validateSource(MoleculeSource $source): void
    {
        if ($source->kind === 'sdf') {
            $this->validateResult(new ResolvedMolecule($source->value, MoleculeFormat::Sdf));

            return;
        }

        $value = $source->value;

        if ($value === '' || strlen($value) > ($source->kind === 'reference' ? 256 : 4096) || ! $this->isText($value)
            || preg_match('/[\x00-\x1f\x7f]/', $value) === 1
            || (in_array($source->kind, ['smiles', 'inchi'], true) && preg_match('~(?:^|/)\.{0,2}(?:/|$)~', $value) === 1)) {
            throw new MoleculeException('invalid-source');
        }
    }

    final public function resolve(MoleculeSource $source, ResolutionContext $context): ResolvedMolecule
    {
        $this->authorize($source, $context);

        if ($source->kind === 'sdf') {
            return new ResolvedMolecule($source->value, MoleculeFormat::Sdf);
        }

        if ($source->kind === 'reference') {
            try {
                $molecule = $this->loadReference($source->value, $context);
            } catch (MoleculeException $exception) {
                throw $exception;
            } catch (\Exception) {
                Log::warning('Unable to load an authorized molecule reference.');

                throw new MoleculeException('upstream');
            }
            $this->validateResult($molecule);

            return $molecule;
        }

        $cache = Cache::store();
        $store = $cache->getStore();
        $format = $source->kind === 'pdb' ? MoleculeFormat::Pdb : MoleculeFormat::Sdf;
        $scope = $this->publicCacheScope($source, $context);
        $key = config()->string('livewire-molecule.cache.prefix', 'molecule_').'v4:'.hash('sha256', serialize([
            static::class, $source->kind, $source->value, $scope ?? $context->fingerprint(),
        ]));
        $reuse = $scope !== null && config()->boolean('livewire-molecule.cache.enabled', true);

        $read = function () use ($cache, $format, $key, $reuse): ?ResolvedMolecule {
            if (! $reuse) {
                return null;
            }

            $cached = $cache->get($key);
            if (is_string($cached)) {
                $molecule = new ResolvedMolecule($cached, $format);
                try {
                    $this->validateResult($molecule);

                    return $molecule;
                } catch (MoleculeException) {
                    $cache->forget($key);
                }
            }

            $failure = $cache->get($key.':failure');
            if (is_string($failure)) {
                throw new MoleculeException($failure);
            }

            return null;
        };

        $cached = $read();
        if ($cached !== null) {
            return $cached;
        }

        $fetch = function () use ($source, $cache, $format, $key, $reuse, $read): ResolvedMolecule {
            $cached = $read();
            if ($cached !== null) {
                return $cached;
            }

            try {
                $text = match ($source->kind) {
                    'pdb' => $this->fetchFromPdb($source->value),
                    'pubchem' => $this->fetchFromPubChem($source->value),
                    'smiles' => $this->convertSmilesToSdf($source->value),
                    'inchi' => $this->convertInchiToSdf($source->value),
                    default => throw new MoleculeException('invalid-source'),
                };
                $molecule = new ResolvedMolecule($text, $format);
                $this->validateResult($molecule);
            } catch (RequestException|ConnectionException|UnexpectedValueException|MoleculeException $exception) {
                $reason = match (true) {
                    $exception instanceof ConnectionException => 'upstream-timeout',
                    $exception instanceof MoleculeException => $exception->reason,
                    default => 'upstream',
                };

                Log::warning('Molecule lookup failed.', ['source' => $source->kind, 'reason' => $reason]);
                if ($reuse && (! $exception instanceof RequestException || $exception->response->serverError()
                    || in_array($exception->response->status(), [400, 404, 408, 422, 429], true))) {
                    $this->writeCache(fn () => $cache->put($key.':failure', $reason, 30));
                }

                throw new MoleculeException($reason);
            }

            if ($reuse) {
                $this->writeCache(fn () => $cache->put($key, $molecule->text, config()->integer('livewire-molecule.cache.ttl', 86400)));
            }

            return $molecule;
        };

        if (! $store instanceof LockProvider) {
            throw new MoleculeException('store-unavailable');
        }

        // Also bound misses when result reuse is disabled. A PubChem fallback can use two requests.
        try {
            /** @var ResolvedMolecule $result */
            $result = $store->lock($key.':fetch', $this->timeout() * 2 + 5)->block(2, $fetch);

            return $result;
        } catch (LockTimeoutException) {
            throw new MoleculeException('over-budget');
        }
    }

    protected function canAccessReference(string $reference, ResolutionContext $context): bool
    {
        return false;
    }

    protected function publicCacheScope(MoleculeSource $source, ResolutionContext $context): ?string
    {
        return static::class === self::class ? 'public' : null;
    }

    protected function loadReference(string $reference, ResolutionContext $context): ResolvedMolecule
    {
        throw new MoleculeException('inaccessible');
    }

    protected function fetchFromPdb(string $pdbId): string
    {
        return $this->download('https://files.rcsb.org/download/'.rawurlencode($pdbId).'.pdb');
    }

    protected function fetchFromPubChem(string $cid): string
    {
        $url = 'https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/'.rawurlencode($cid).'/SDF';

        try {
            return $this->download($url, ['record_type' => '3d']);
        } catch (RequestException $exception) {
            if ($exception->response->status() !== 404) {
                throw $exception;
            }
        }

        return $this->download($url);
    }

    protected function convertSmilesToSdf(string $smiles): string
    {
        return $this->download($this->cactusUrl($smiles));
    }

    protected function convertInchiToSdf(string $inchi): string
    {
        return $this->download($this->cactusUrl($inchi));
    }

    private function cactusUrl(string $identifier): string
    {
        $path = str_replace('%2F', '/', rawurlencode($identifier));

        return "https://cactus.nci.nih.gov/chemical/structure/{$path}/sdf";
    }

    /**
     * @param  array<string, string>  $query
     */
    private function download(string $url, array $query = []): string
    {
        $timeout = $this->timeout();
        $stream = Utils::streamFor();
        $bytes = 0;
        $oversize = false;
        // The HTTP handler writes decoded content into this sink. Stop it before spilling an unbounded response.
        $sink = FnStream::decorate($stream, [
            'write' => static function (string $chunk) use ($stream, &$bytes, &$oversize): int {
                $bytes += strlen($chunk);
                if ($bytes > self::MAX_STRUCTURE_BYTES) {
                    $oversize = true;

                    throw new MoleculeException('oversize');
                }

                return $stream->write($chunk);
            },
        ]);

        try {
            try {
                $response = Http::timeout($timeout)->connectTimeout(min(3, $timeout))->withOptions([
                    'sink' => $sink,
                    'decode_content' => true,
                    'allow_redirects' => false,
                ])->get($url, $query);
            } catch (\Exception $exception) {
                throw $oversize ? new MoleculeException('oversize') : $exception;
            }

            $response->throw();

            if (! $response->successful()) {
                throw new UnexpectedValueException('Unexpected lookup response status.');
            }

            return $response->body();
        } finally {
            $stream->close();
        }
    }

    private function timeout(): int
    {
        return max(1, config()->integer('livewire-molecule.timeout', 10));
    }

    /**
     * @param  Closure(): bool  $write
     */
    private function writeCache(Closure $write): void
    {
        try {
            if ($write()) {
                return;
            }
        } catch (\Exception) {
            // Cache driver exceptions may include the failed value.
        }

        Log::warning('Unable to write a molecule lookup result to cache.');
    }

    private function isText(string $data): bool
    {
        return mb_check_encoding($data, 'UTF-8') && ! str_contains($data, "\0");
    }

    private function validateResult(ResolvedMolecule $molecule): void
    {
        if (strlen($molecule->text) > self::MAX_STRUCTURE_BYTES) {
            throw new MoleculeException('oversize');
        }

        if (! $this->isText($molecule->text)
            || preg_match('/^(?:\xEF\xBB\xBF)?\s*<(?:!doctype\s+html|html\b|head\b|body\b)/i', $molecule->text) === 1
            || ! $this->hasStructure($molecule->text, $molecule->format)) {
            throw new MoleculeException('invalid-format');
        }
    }

    private function hasStructure(string $data, MoleculeFormat $format): bool
    {
        if ($format === MoleculeFormat::Pdb) {
            return preg_match('/^(?:ATOM  |HETATM).{24}(?: *-?\d{1,4}\.\d{3}){3}/m', $data) === 1;
        }

        $lines = explode("\n", $data, 6);
        $counts = rtrim($lines[3] ?? '', " \t\r");

        if (preg_match('/^M  END[ \t]*\r?$/m', $data) !== 1) {
            return false;
        }

        if (str_ends_with($counts, 'V3000')) {
            return preg_match('/^M  V30 COUNTS +[1-9]\d* /m', $data) === 1
                && preg_match('/^M  V30 BEGIN ATOM[ \t]*\r?\nM  V30 +\d+ +\S+ +/m', $data) === 1
                && preg_match('/^M  V30 END CTAB[ \t]*\r?$/m', $data) === 1;
        }

        $atom = $lines[4] ?? '';

        return str_ends_with($counts, 'V2000')
            && preg_match('/^ *[1-9]\d*$/D', substr($counts, 0, 3)) === 1
            && is_numeric(trim(substr($atom, 0, 10)))
            && is_numeric(trim(substr($atom, 10, 10)))
            && is_numeric(trim(substr($atom, 20, 10)))
            && preg_match('/^[A-Za-z*]/', trim(substr($atom, 30, 4))) === 1;
    }
}
