<?php

namespace App\Http\Middleware;

use App\Support\Access;
use Closure;
use Illuminate\Http\Request;

/**
 * Every web request: a user may only open the modules User Master gave them in the
 * current company (see config/permissions.php and App\Support\Access). Hiding a link in
 * the sidebar is not enough, a typed URL is stopped here.
 */
class CheckModuleAccess
{
    public function handle(Request $request, Closure $next)
    {
        // Not logged in or no company picked yet: the controllers send them to login / select company
        if (!session('user_id') || !session('company_id')) {
            return $next($request);
        }

        // Removed from this company (or never in it): pick a company again
        if (Access::role() === null) {
            if (!$request->routeIs('select-company', 'choose-company', 'logout', 'company', 'company.register', 'add-company')) {
                $request->session()->forget(['company_id', 'financial_year']);

                return redirect()->route('select-company');
            }

            return $next($request);
        }

        if (Access::allowsRoute($request->route()?->getName())) {
            return $next($request);
        }

        if ($request->expectsJson() || !$request->isMethod('GET')) {
            abort(403, 'You do not have access to this module.');
        }

        // No dashboard for this user: their first module instead, without an error
        if ($request->routeIs('dashboardUser')) {
            return redirect(Access::homeUrl());
        }

        // Saved, then sent to a list this user may not view (they have Add only): keep the "saved"
        // message for the page they land on, without an error
        if (session('success')) {
            return redirect(Access::homeUrl())->with('access_success', session('success'));
        }

        return redirect(Access::homeUrl())->with('access_error', 'You do not have access to that page.');
    }
}
