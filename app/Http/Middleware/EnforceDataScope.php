<?php

namespace App\Http\Middleware;

use App\Support\DataScope;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Admin panel: a record in the URL (merchant, payment account, payment,
 * payout, SMS phone / message) must be one this staff member may see. Staff
 * without "data.all" only reach their own data (see App\Support\DataScope);
 * anything else answers "not found", as if it did not exist.
 */
class EnforceDataScope
{
    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $scope = DataScope::for($request->user());

        if ($route && ! $scope->all()) {
            foreach ($route->parameters() as $value) {
                if ($value instanceof Model && ! $scope->sees($value)) {
                    abort(404);
                }
            }
        }

        return $next($request);
    }
}
