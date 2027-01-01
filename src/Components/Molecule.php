<?php

namespace GeorgeBuilds\Molecule\Components;

use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;
use UnexpectedValueException;

class Molecule extends Component
{
    // Input format - one of these is required
    #[Reactive]
    public ?string $smiles = null;

    #[Reactive]
    public ?string $inchi = null;

    #[Reactive]
    public ?string $pdb = null;

    #[Reactive]
    public ?string $sdf = null;

    #[Reactive]
    public ?string $pubchemCid = null;

    // Display options
    #[Reactive]
    public ?string $mode = 'interactive';

    #[Reactive]
    public ?string $style = 'stick';

    public ?string $backgroundColor = null;

    #[Reactive]
    public ?string $width = '100%';

    #[Reactive]
    public ?string $height = '400px';

    /**
     * @var array<string, mixed> Viewer options forwarded to 3Dmol.js.
     */
    public array $viewerOptions = [];

    /**
     * @var array<string, mixed> Model options forwarded to 3Dmol.js.
     */
    public array $modelOptions = [];

    /**
     * @var array<string, mixed> Style overrides forwarded to 3Dmol.js.
     */
    public array $styleOptions = [];

    // Resolved molecule data
    public ?string $moleculeData = null;

    public string $moleculeFormat = 'sdf';

    public ?string $error = null;

    #[Locked]
    public ?string $resolvedSource = null;

    private const int MAX_STRUCTURE_BYTES = 16 * 1024 * 1024;

    private bool $resolvingTrustedSource = false;

    private bool $resolvedDuringRequest = false;

    public function mount(): void
    {
        $this->applyDefaultOptions();
        $this->resolveTrustedSource($this->getSourceFingerprint());
    }

    public function hydrateResolvedSource(): void
    {
        // Livewire has hydrated parent-supplied props, and has yet to apply browser updates.
        $source = $this->getSourceFingerprint();

        if ($source !== $this->resolvedSource) {
            $this->resolveTrustedSource($source);
        }
    }

    public function dehydrateSdf(): void
    {
        // Keep invalid bytes out of the JSON snapshot after Livewire checks reactive props.
        if ($this->sdf !== null && ! mb_check_encoding($this->sdf, 'UTF-8')) {
            $this->sdf = "\0";
            $this->resolvedSource = $this->getSourceFingerprint();
        }
    }

    private function resolveTrustedSource(string $source): void
    {
        $this->resolvedSource = $source;
        $this->resolvingTrustedSource = true;

        try {
            $this->resolveMoleculeData();
        } finally {
            $this->resolvingTrustedSource = false;
        }
    }

    public function resolveMoleculeData(): void
    {
        try {
            if (! $this->resolvingTrustedSource
                && ($this->getSourceFingerprint() !== $this->resolvedSource || ! $this->allowRefresh())) {
                return;
            }

            $this->resolvedDuringRequest = true;
            $this->error = null;
            $this->moleculeData = null;

            if ($this->sdf !== null && $this->sdf !== '') {
                if (! $this->isText($this->sdf)) {
                    $this->error = 'The supplied SDF must be valid UTF-8 text.';

                    return;
                }

                $this->moleculeData = $this->sdf;
                $this->moleculeFormat = 'sdf';
            } elseif ($this->pdb !== null && $this->pdb !== '') {
                $pdb = $this->pdb;
                $this->moleculeData = $this->getCachedOrFetch('pdb', $pdb, fn () => $this->fetchFromPdb($pdb));
                $this->moleculeFormat = 'pdb';
            } elseif ($this->pubchemCid !== null && $this->pubchemCid !== '') {
                $cid = $this->pubchemCid;
                $this->moleculeData = $this->getCachedOrFetch('pubchem', $cid, fn () => $this->fetchFromPubChem($cid));
                $this->moleculeFormat = 'sdf';
            } elseif ($this->smiles !== null && $this->smiles !== '') {
                $smiles = $this->smiles;
                $this->moleculeData = $this->getCachedOrFetch('smiles', $smiles, fn () => $this->convertSmilesToSdf($smiles));
                $this->moleculeFormat = 'sdf';
            } elseif ($this->inchi !== null && $this->inchi !== '') {
                $inchi = $this->inchi;
                $this->moleculeData = $this->getCachedOrFetch('inchi', $inchi, fn () => $this->convertInchiToSdf($inchi));
                $this->moleculeFormat = 'sdf';
            } else {
                $this->error = 'No molecule identifier provided. Use smiles, inchi, pdb, sdf, or pubchem-cid.';

                return;
            }
        } catch (\Exception $e) {
            report($e);
            $this->moleculeData = null;
        }

        if ($this->moleculeData === null) {
            $this->error = 'Unable to load the molecule structure.';
        }
    }

    protected function fetchFromPdb(string $pdbId): string
    {
        $encoded = rawurlencode($pdbId);

        return $this->structureBody($this->http()->get("https://files.rcsb.org/download/{$encoded}.pdb"));
    }

    protected function fetchFromPubChem(string $cid): string
    {
        $encoded = rawurlencode($cid);
        $url = "https://pubchem.ncbi.nlm.nih.gov/rest/pug/compound/cid/{$encoded}/SDF";
        $response = $this->http()->get($url, ['record_type' => '3d']);

        if ($response->status() === 404) {
            $response = $this->http()->get($url);
        }

        return $this->structureBody($response);
    }

    protected function convertSmilesToSdf(string $smiles): string
    {
        $encoded = $this->encodeCactusIdentifier($smiles);

        return $this->structureBody($this->http()->get("https://cactus.nci.nih.gov/chemical/structure/{$encoded}/sdf"));
    }

    protected function convertInchiToSdf(string $inchi): string
    {
        $encoded = $this->encodeCactusIdentifier($inchi);

        return $this->structureBody($this->http()->get("https://cactus.nci.nih.gov/chemical/structure/{$encoded}/sdf"));
    }

    private function http(): PendingRequest
    {
        $timeout = $this->getTimeout();

        return Http::timeout($timeout)->connectTimeout($timeout > 0 ? min(3, $timeout) : 3);
    }

    private function structureBody(Response $response): string
    {
        $response->throw();

        if (! $response->successful()) {
            throw new UnexpectedValueException('Unexpected molecule lookup response status '.$response->status().'.');
        }

        return $response->body();
    }

    private function encodeCactusIdentifier(string $identifier): string
    {
        // CACTUS requires literal slashes in chemical notation. Keep other URI delimiters encoded.
        if (preg_match('~(?:^|/)\.{0,2}(?:/|$)~', $identifier) === 1) {
            throw new \InvalidArgumentException('Invalid path segment in the CACTUS identifier.');
        }

        return str_replace('%2F', '/', rawurlencode($identifier));
    }

    public function refresh(): void
    {
        if ($this->getSourceFingerprint() === $this->resolvedSource) {
            $this->resolveMoleculeData();
        }
    }

    private function allowRefresh(): bool
    {
        /** @var string $prefix */
        $prefix = config('livewire-molecule.cache.prefix', 'molecule_');
        /** @var string $componentId */
        $componentId = $this->getId();

        return ! $this->resolvedDuringRequest && Cache::add($prefix.'refresh:'.$componentId, true, 2);
    }

    /**
     * Get the configured timeout value for HTTP requests.
     */
    private function getTimeout(): int
    {
        /** @var int $timeout */
        $timeout = config('livewire-molecule.timeout', 10);

        return $timeout;
    }

    private function applyDefaultOptions(): void
    {
        /** @var string $defaultBg */
        $defaultBg = config('livewire-molecule.default_background', '#ffffff');
        $this->backgroundColor ??= $defaultBg;
        $this->viewerOptions = $this->mergeDefaultOptions('viewer_options', $this->viewerOptions);
        $this->modelOptions = $this->mergeDefaultOptions('model_options', $this->modelOptions);
        $this->styleOptions = $this->mergeDefaultOptions('style_options', $this->styleOptions);
    }

    private function getSourceFingerprint(): string
    {
        $sources = [$this->sdf, $this->pdb, $this->pubchemCid, $this->smiles, $this->inchi];
        $json = json_encode($sources);

        return sha1($json === false ? serialize($sources) : $json);
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function mergeDefaultOptions(string $configKey, array $overrides): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config("livewire-molecule.{$configKey}", []);

        /** @var array<string, mixed> $merged */
        $merged = array_replace($defaults, $overrides);

        return $merged;
    }

    /**
     * @param  Closure(): string  $fetcher
     */
    private function getCachedOrFetch(string $type, string $value, Closure $fetcher): ?string
    {
        $cacheKey = $this->isCacheEnabled() ? $this->getCacheKey($type, $value) : null;

        if ($cacheKey !== null) {
            $cached = Cache::get($cacheKey);

            if (is_string($cached) && $this->isStructure($cached, $type)) {
                return $cached;
            }

            if (Cache::has($cacheKey.':failure')) {
                return null;
            }
        }

        try {
            $fresh = $fetcher();

            if (! $this->isStructure($fresh, $type)) {
                throw new UnexpectedValueException("The {$type} lookup did not return a valid structure.");
            }
        } catch (ConnectionException|RequestException|UnexpectedValueException $e) {
            report($e);

            if ($cacheKey !== null && $this->shouldCacheFailure($e)) {
                Cache::put($cacheKey.':failure', true, 30);
            }

            return null;
        }

        if ($cacheKey !== null) {
            Cache::put($cacheKey, $fresh, $this->getCacheTtl());
        }

        return $fresh;
    }

    private function shouldCacheFailure(ConnectionException|RequestException|UnexpectedValueException $exception): bool
    {
        if (! $exception instanceof RequestException) {
            return true;
        }

        return $exception->response->serverError()
            || in_array($exception->response->status(), [400, 404, 408, 422, 429], true);
    }

    private function isText(string $data): bool
    {
        return mb_check_encoding($data, 'UTF-8') && ! str_contains($data, "\0");
    }

    private function isStructure(string $data, string $type): bool
    {
        if (strlen($data) > self::MAX_STRUCTURE_BYTES || ! $this->isText($data)) {
            return false;
        }

        if ($type === 'pdb') {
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

    private function isCacheEnabled(): bool
    {
        /** @var bool $enabled */
        $enabled = config('livewire-molecule.cache.enabled', true);

        return $enabled;
    }

    private function getCacheTtl(): int
    {
        /** @var int $ttl */
        $ttl = config('livewire-molecule.cache.ttl', 60 * 60 * 24);

        return $ttl;
    }

    private function getCacheKey(string $type, string $value): string
    {
        /** @var string $prefix */
        $prefix = config('livewire-molecule.cache.prefix', 'molecule_');

        return $prefix.$type.':'.sha1($value);
    }

    public function render(): View
    {
        /** @var view-string $viewName */
        $viewName = 'livewire-molecule::components.molecule';

        return view($viewName);
    }
}
