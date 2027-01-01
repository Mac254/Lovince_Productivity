<?php

namespace App\Shared\Http\Middleware;

use App\Shared\Support\SecurityHeaderPolicy;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if ($response instanceof JsonResponse) {
            $response->setEncodingOptions($response->getEncodingOptions() | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
            if ($request->is('api/*')) {
                $response->headers->set('Cache-Control', 'no-store, private');
            }
        }

        $response->headers->remove('X-Powered-By');
        $response->headers->remove('Server');
        if (! headers_sent()) {
            header_remove('X-Powered-By');
        }

        $response->headers->add(SecurityHeaderPolicy::fixed());

        if (app()->isProduction()) {
            $response->headers->set('Content-Security-Policy', SecurityHeaderPolicy::contentSecurityPolicy($this->socketOrigin()));
        }

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', SecurityHeaderPolicy::hsts());
        }

        return $response;
    }

    private function socketOrigin(): string
    {
        if (config('broadcasting.default') !== 'reverb') {
            return '';
        }

        $options = config('broadcasting.connections.reverb.options');
        $scheme = ($options['scheme'] ?? 'http') === 'https' ? 'wss' : 'ws';

        return " {$scheme}://{$options['host']}:{$options['port']}";
    }
}
