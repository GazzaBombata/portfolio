<?php

namespace App\Http\Middleware;

use App\Models\ContentProfile;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The MCP server opens one person's content: the token is theirs, made from
 * their content profile, and logs the request in as them. Everything the tools
 * read then goes through BelongsToUser like the panel does.
 *
 * A plain bearer token and not Sanctum: one token per person, made and revoked
 * from one page, does not need a package and a table of its own.
 */
class AuthenticateMcpToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = (string) $request->bearerToken();

        $profile = $token === '' ? null : ContentProfile::acrossAllUsers()
            ->where('mcp_token_hash', ContentProfile::hashMcpToken($token))
            ->first();

        if ($profile?->user === null) {
            return response()->json(['message' => 'Token mancante o non valido.'], 401);
        }

        Auth::setUser($profile->user);

        return $next($request);
    }
}
