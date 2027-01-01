<?php

namespace GeorgeBuilds\Molecule\Tests\Support;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

final class BrowserPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();
        $response = $next($request);

        if ($request->is('qualification*') && config('livewire.csp_safe')) {
            $styles = $request->query('styles') === 'strict' ? '' : "; style-src-attr 'unsafe-inline'";
            $response->headers->set('Content-Security-Policy', "default-src 'self'; script-src 'nonce-{$nonce}' 'strict-dynamic'; connect-src 'self'; style-src 'self' 'nonce-{$nonce}'{$styles}");
        }

        return $response;
    }
}
