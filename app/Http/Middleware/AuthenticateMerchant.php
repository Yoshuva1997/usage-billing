<?php

namespace App\Http\Middleware;

use App\Models\Merchant;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMerchant
{
    public function handle(Request $request, Closure $next): Response
    {
        $key = $request->bearerToken();
        $merchant = $key ? Merchant::firstWhere('api_key_hash', Merchant::hashKey($key)) : null;

        abort_unless($merchant !== null, 401, 'Invalid API key.');

        $request->attributes->set('merchant', $merchant);

        return $next($request);
    }
}
