@use(GeorgeBuilds\Molecule\ViewerAssets)
@use(Illuminate\Support\Facades\Vite)

<span hidden data-molecule-state="{{ json_encode($viewerState, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) }}"></span>
<div data-molecule-canvas wire:ignore></div>
<div data-molecule-status wire:ignore role="status" aria-live="polite">
    <p data-molecule-message>Loading molecule…</p>
    <button type="button" data-molecule-retry hidden>Retry</button>
</div>

@assets
    <link rel="stylesheet" href="{{ ViewerAssets::url('molecule-viewer.css') }}" data-molecule-styles data-navigate-track @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif>
    <script src="{{ ViewerAssets::url('molecule-viewer.js') }}"
        data-navigate-track
        data-molecule-runtime="{{ ViewerAssets::version() }}"
        data-molecule-script="{{ config('livewire-molecule.script_url', ViewerAssets::DEFAULT_SCRIPT) }}"
        data-molecule-integrity="{{ ViewerAssets::integrity() }}"
        @if(Vite::cspNonce()) nonce="{{ Vite::cspNonce() }}" @endif></script>
@endassets
