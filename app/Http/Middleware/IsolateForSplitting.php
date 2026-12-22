<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

/**
 * The Tracks page runs the splitter for Admins. Cross-origin isolation lets the browser give the model
 * several processor cores, so the page is served isolated for people who can split (and only them).
 */
class IsolateForSplitting
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (Gate::allows('split-songs')) {
            $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
            $response->headers->set('Cross-Origin-Embedder-Policy', 'credentialless');
        }

        return $response;
    }
}
