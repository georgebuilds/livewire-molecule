<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Installed molecule viewer</title>
    @livewireStyles
</head>
<body data-store="{{ config('cache.default') }}"
      data-serializable-classes="{{ json_encode(config('cache.serializable_classes')) }}"
      data-config-cached="{{ app()->configurationIsCached() ? 'yes' : 'no' }}"
      data-routes-cached="{{ app()->routesAreCached() ? 'yes' : 'no' }}">
    <livewire:installed-viewer :lazy-viewer="$lazy" :private-viewer="$private" />
    @livewireScripts
</body>
</html>
