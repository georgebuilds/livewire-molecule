<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Molecule qualification</title>
    <link rel="stylesheet" href="/qualification.css">
    @livewireStyles
    @if(($vendor ?? null) === 'bundled')
        <script src="/qualification-3dmol.js" nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"></script>
    @endif
</head>
<body>
    <nav>
        <a href="/qualification" wire:navigate>Viewers</a>
        <a href="/qualification?scenario=empty" wire:navigate>Empty page</a>
        <a href="/qualification?scenario=reference" wire:navigate>Private viewer</a>
    </nav>
    <livewire:qualification-parent :scenario="$scenario" :count="$count" />
    @if(request()->query('canary'))
        <script>window.untrustedInlineRan = true</script>
        <script nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}">
            try { eval('window.canaryEvalRan = true') } catch (error) { window.canaryEvalBlocked = error instanceof EvalError }
        </script>
    @endif
    @livewireScripts
</body>
</html>
