<?php

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;
use Laravel\Sanctum\PersonalAccessToken;

class VerifyCsrfToken extends Middleware
{
    /**
     * The URIs that should be excluded from CSRF verification.
     *
     * @var array<int, string>
     */
    protected $except = [
        'api/mcp/auth/start',
        'api/mcp/auth/poll',
    ];

    protected function inExceptArray($request)
    {
        if (parent::inExceptArray($request)) {
            return true;
        }

        if ($request->is('api/*') && ($token = $request->bearerToken())) {
            return PersonalAccessToken::findToken($token) !== null;
        }

        return false;
    }
}
