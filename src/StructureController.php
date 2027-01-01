<?php

namespace GeorgeBuilds\Molecule;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

final class StructureController
{
    public function __invoke(Request $request, string $ticket): Response
    {
        $headers = [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
            'Cross-Origin-Resource-Policy' => 'same-origin',
            'Referrer-Policy' => 'no-referrer',
        ];

        if ($request->isMethod('HEAD')) {
            return response('', 405, $headers + ['Allow' => 'GET']);
        }

        $origin = $request->headers->get('Origin');
        if (($origin !== null && $origin !== $request->getSchemeAndHttpHost())
            || in_array($request->headers->get('Sec-Fetch-Site'), ['cross-origin', 'cross-site', 'same-site'], true)) {
            return response('', 404, $headers);
        }

        try {
            $tickets = app(StructureTickets::class);
            $context = app(ResolutionContext::class);
            $tickets->limit($request, $context);
            $grant = $tickets->read($request, $context, $ticket);
            $resolver = app(MoleculeResolver::class);
            $result = $resolver->resolve($grant->source, $context);

            if (strlen($result->text) > MoleculeResolver::MAX_STRUCTURE_BYTES) {
                throw new MoleculeException('oversize');
            }

            if ($grant->source->kind === 'reference') {
                $resolver->authorize($grant->source, $context);
            }
            $tickets->read($request, $context, $ticket);

            return response($result->text, 200, $headers + ['X-Molecule-Format' => $result->format->value]);
        } catch (MoleculeException $exception) {
            $status = match ($exception->reason) {
                'inaccessible', 'reload', 'invalid-source' => 404,
                'oversize' => 413,
                'over-budget' => 429,
                'store-unavailable' => 503,
                'upstream-timeout' => 504,
                default => 502,
            };
            $headers['X-Molecule-Error'] = $status === 404 ? 'inaccessible' : $exception->reason;
            if ($status === 429) {
                $headers['Retry-After'] = '60';
            }

            return response('', $status, $headers);
        } catch (\Throwable) {
            Log::warning('Molecule delivery failed.');

            return response('', 502, $headers + ['X-Molecule-Error' => 'upstream']);
        }
    }
}
