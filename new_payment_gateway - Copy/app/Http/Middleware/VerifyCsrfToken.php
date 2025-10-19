<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Hrr;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// class VerifyCsrfToken 
// {
//     /**
//      * Handle an incoming request.
//      *
//      * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
//      */

//     protected $except = [
//         '/midtrans/callback',
//         'api/midtrans/callback',
//     ];

//     public function handle(Request $request, Closure $next): Response
//     {
//         return $next($request);
//     }
// }

use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken as Middleware;

class VerifyCsrfToken extends Middleware
{
    /**
     * Daftar URI yang harus dikecualikan dari verifikasi CSRF.
     *
     * @var array<int, string>
     */
    protected $except = [
        '/midtrans/callback',
        'api/midtrans/callback',
    ];
}

