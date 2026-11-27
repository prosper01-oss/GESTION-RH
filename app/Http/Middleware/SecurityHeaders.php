<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité de toutes les réponses : pas d'affichage dans un cadre tiers, pas de détection
 * de type MIME, référent limité, HTTPS imposé (HSTS) et, pour la page de l'application, une politique
 * CSP qui n'autorise que les scripts et styles servis par l'application elle-même.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        // Le nonce est généré avant le rendu de la vue : @vite et le script du thème le reprennent.
        Vite::useCspNonce();

        $response = $next($request);

        $response->headers->set('X-Frame-Options', 'DENY');
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // Pas de CSP en développement (le serveur Vite sert les scripts depuis un autre port) ni sur les PDF et exports.
        if (! app()->environment('local') && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $nonce = Vite::cspNonce();

            $response->headers->set('Content-Security-Policy', implode('; ', [
                "default-src 'self'",
                "script-src 'self' 'nonce-{$nonce}'",
                "style-src 'self' 'unsafe-inline'",
                "img-src 'self' data: blob:",
                "font-src 'self' data:",
                "connect-src 'self'",
                "object-src 'none'",
                "base-uri 'self'",
                "form-action 'self'",
                "frame-ancestors 'none'",
            ]));
        }

        return $response;
    }
}
