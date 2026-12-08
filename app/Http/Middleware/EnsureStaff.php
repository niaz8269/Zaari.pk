<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

class EnsureStaff
{
    /** Usage: staff or staff:orders (permission key from config/zaari.php roles). */
    public function handle(Request $request, Closure $next, ?string $permission = null)
    {
        $user = $request->user();
        abort_unless($user && $user->isStaff(), 403, 'Administrator access required.');
        if ($permission) {
            abort_unless($user->allows($permission), 403, 'You do not have permission for this area.');
        }

        return $next($request);
    }
}
