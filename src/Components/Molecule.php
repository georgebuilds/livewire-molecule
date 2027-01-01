<?php

namespace GeorgeBuilds\Molecule\Components;

use GeorgeBuilds\Molecule\MoleculeException;
use GeorgeBuilds\Molecule\MoleculeResolver;
use GeorgeBuilds\Molecule\MoleculeSource;
use GeorgeBuilds\Molecule\ResolutionContext;
use GeorgeBuilds\Molecule\StructureTickets;
use GeorgeBuilds\Molecule\ViewerAssets;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Reactive;
use Livewire\Component;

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

    #[Reactive]
    public ?string $structureRef = null;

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

    /** @var array{generation: int, mode: string, url?: string, expires?: int, error?: string} */
    #[Locked]
    public array $descriptor = ['generation' => 0, 'mode' => 'empty'];

    #[Locked]
    public string $acceptedSource = '';

    #[Locked]
    public bool $tracksRevision = true;

    private bool $rotatedDuringRequest = false;

    private ?string $retryHint = null;

    public function mount(): void
    {
        $this->backgroundColor ??= config()->string('livewire-molecule.default_background', '#ffffff');
        $this->viewerOptions = $this->mergeDefaultOptions('viewer_options', $this->viewerOptions);
        $this->modelOptions = $this->mergeDefaultOptions('model_options', $this->modelOptions);
        $this->styleOptions = $this->mergeDefaultOptions('style_options', $this->styleOptions);
        $this->acceptSource(app(ResolutionContext::class));
    }

    public function hydrateDescriptor(): void
    {
        // Reactive parent props have been applied, while browser updates and actions have yet to run.
        $context = app(ResolutionContext::class);

        if ($this->fingerprint($context) !== $this->acceptedSource) {
            $this->acceptSource($context);
        }
    }

    public function dehydrateSdf(): void
    {
        // Livewire's reactive guard has already checked the prop before JSON serialization.
        if ($this->sdf !== null && ! mb_check_encoding($this->sdf, 'UTF-8')) {
            $this->sdf = "\0";
            $this->acceptedSource = $this->fingerprint(app(ResolutionContext::class));
        }
    }

    public function refresh(): void
    {
        $context = app(ResolutionContext::class);

        if (! $this->rotatedDuringRequest && $this->fingerprint($context) === $this->acceptedSource) {
            $this->acceptSource($context, refresh: true);
        }
    }

    private function acceptSource(ResolutionContext $context, bool $refresh = false): void
    {
        $this->rotatedDuringRequest = true;
        $this->acceptedSource = $this->fingerprint($context);
        $generation = $this->descriptor['generation'];
        $source = null;
        $delivery = ['generation' => $generation + 1, 'mode' => 'empty'];

        try {
            $source = $this->source();
            if ($source !== null) {
                app(MoleculeResolver::class)->validateSource($source);
                $delivery['mode'] = $source->kind === 'sdf' ? 'raw' : 'ticket';
            }
        } catch (MoleculeException $exception) {
            $delivery = ['generation' => $generation + 1, 'mode' => 'error', 'error' => $exception->reason];
        }

        try {
            if ($this->tracksRevision) {
                /** @var string $instance */
                $instance = $this->getId();
                $grant = app(StructureTickets::class)->rotate(
                    app(Request::class), $context, $instance, $generation,
                    $delivery['mode'] === 'ticket' ? $source : null, $refresh,
                );

                if ($grant !== null) {
                    $delivery['url'] = route('molecule.structure', ['ticket' => $grant->ticket], false);
                    $delivery['expires'] = $grant->expires;
                }
            } elseif ($delivery['mode'] === 'ticket') {
                throw new MoleculeException('reload');
            }
        } catch (MoleculeException $exception) {
            if ($exception->reason === 'refresh-throttled') {
                $this->retryHint = $exception->reason;

                return;
            }

            if ($generation === 0 && $exception->reason === 'store-unavailable' && $delivery['mode'] !== 'ticket') {
                // Local inputs can still render in applications without a persistent ticket store.
                $this->tracksRevision = false;
            } else {
                $delivery = ['generation' => $generation, 'mode' => 'error', 'error' => $exception->reason];
            }
        }

        $this->descriptor = $delivery;
    }

    private function legacySource(): ?MoleculeSource
    {
        return match (true) {
            $this->sdf !== null && $this->sdf !== '' => MoleculeSource::sdf($this->sdf),
            $this->pdb !== null && $this->pdb !== '' => MoleculeSource::pdb($this->pdb),
            $this->pubchemCid !== null && $this->pubchemCid !== '' => MoleculeSource::pubchemCid($this->pubchemCid),
            $this->smiles !== null && $this->smiles !== '' => MoleculeSource::smiles($this->smiles),
            $this->inchi !== null && $this->inchi !== '' => MoleculeSource::inchi($this->inchi),
            default => null,
        };
    }

    private function source(): ?MoleculeSource
    {
        $legacy = $this->legacySource();

        if ($this->structureRef === null || $this->structureRef === '') {
            return $legacy;
        }

        if ($legacy !== null) {
            throw new MoleculeException('source-conflict');
        }

        return MoleculeSource::reference($this->structureRef);
    }

    private function fingerprint(ResolutionContext $context): string
    {
        try {
            $source = $this->source();
            $key = [$source?->kind, $source?->value];
        } catch (MoleculeException $exception) {
            $key = [$exception->reason];
        }

        return hash('sha256', serialize([$key, $context->fingerprint()]));
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function mergeDefaultOptions(string $configKey, array $overrides): array
    {
        /** @var array<string, mixed> $defaults */
        $defaults = config()->array("livewire-molecule.{$configKey}", []);

        return array_replace($defaults, $overrides);
    }

    public function render(): View
    {
        /** @var view-string $viewName */
        $viewName = 'livewire-molecule::components.molecule';

        return view($viewName, ['viewerState' => [
            'protocol' => ViewerAssets::PROTOCOL,
            'asset' => ViewerAssets::version(),
            'descriptor' => $this->descriptor,
            'hint' => $this->retryHint,
            'display' => [
                'mode' => $this->mode ?? 'interactive',
                'style' => $this->style ?? 'stick',
                'width' => $this->width ?? '100%',
                'height' => $this->height ?? '400px',
                'backgroundColor' => $this->backgroundColor,
                'viewerOptions' => $this->viewerOptions,
                'modelOptions' => $this->modelOptions,
                'styleOptions' => $this->styleOptions,
            ],
        ]]);
    }
}
