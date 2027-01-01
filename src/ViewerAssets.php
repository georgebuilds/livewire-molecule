<?php

namespace GeorgeBuilds\Molecule;

use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ViewerAssets
{
    public const int PROTOCOL = 1;

    public const string DEFAULT_SCRIPT = 'https://cdn.jsdelivr.net/npm/3dmol@3.0.0/build/3Dmol-min.js';

    public const string DEFAULT_INTEGRITY = 'sha384-im1q6KeE/I9CzisqKyDaaKEOraUbZkj2RCRtmq8lpMuZJTjPhLB1xXd8ZzMhxX3R';

    /** @return array<string, string> */
    private static function manifest(): array
    {
        /** @var array<string, string> $manifest */
        $manifest = require __DIR__.'/../resources/assets/manifest.php';

        return $manifest;
    }

    public static function version(): string
    {
        return hash('sha256', implode(':', self::manifest()));
    }

    public static function url(string $file): string
    {
        $digest = self::manifest()[$file];
        $published = config()->string('livewire-molecule.assets_path', '');

        if ($published !== '') {
            return asset(trim($published, '/').'/'.self::publishedName($file, $digest));
        }

        return route('molecule.asset', ['file' => $file, 'v' => $digest], false);
    }

    public static function integrity(): ?string
    {
        $integrity = config('livewire-molecule.script_integrity');
        if (is_string($integrity) && $integrity !== '') {
            return $integrity;
        }

        return config()->boolean('livewire-molecule.pinned_script_integrity', false)
            && config('livewire-molecule.script_url', self::DEFAULT_SCRIPT) === self::DEFAULT_SCRIPT
            ? self::DEFAULT_INTEGRITY : null;
    }

    /** @return array<string, string> */
    public static function publishPaths(): array
    {
        $published = config()->string('livewire-molecule.assets_path', '') ?: 'vendor/livewire-molecule';
        $paths = [];

        foreach (self::manifest() as $file => $digest) {
            $paths[__DIR__.'/../resources/assets/'.$file] = public_path(trim($published, '/').'/'.self::publishedName($file, $digest));
        }

        return $paths;
    }

    public function __invoke(Request $request, string $file): Response
    {
        $digest = self::manifest()[$file] ?? null;
        abort_if($digest === null || $request->query('v') !== $digest, 404);
        $body = file_get_contents(__DIR__.'/../resources/assets/'.$file);
        abort_if($body === false, 404);

        return response($body, 200, [
            'Content-Type' => $file === 'molecule-viewer.js' ? 'application/javascript; charset=UTF-8' : 'text/css; charset=UTF-8',
            'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private static function publishedName(string $file, string $digest): string
    {
        return 'molecule-viewer.'.$digest.'.'.pathinfo($file, PATHINFO_EXTENSION);
    }
}
