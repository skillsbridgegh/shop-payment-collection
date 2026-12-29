<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $password = (string) config('hubtel.admin_password');

        // Storing a hash of the password means changing it signs everyone out.
        if ($password === '' || ! hash_equals(hash('sha256', $password), (string) $request->session()->get('admin'))) {
            return redirect()->route('admin.login');
        }

        return $next($request);
    }
}
