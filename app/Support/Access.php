<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

/**
 * What the logged-in user may do in the current company (session user_id + company_id).
 * Read from company_user once per request, so a role / module changed in User Master
 * counts on the user's next click, without logging in again.
 *
 *   Access::role()                      'owner', 'admin', 'user' or null (not in this company)
 *   Access::allows('ledgers', 'add')    may add ledgers? (action: view, add, edit, delete)
 *   Access::allowsRoute('sales.edit')   may open this route?
 *   Access::allowsUrl($url)             may open this URL? (the sidebar)
 *
 * company_user.permissions of a "user": {"ledgers": ["view", "add"], "sales": ["view"]}
 * (an older plain list ["ledgers"] means every action of those modules).
 */
class Access
{
    // company_user row of this request: [company_id, user_id, role, grants]
    private static $cached = null;

    // config/permissions.php modules, worked out once: key => [label, section, actions => [action => route names]]
    private static $modules = null;

    public const ROLES = ['admin' => 'Admin', 'user' => 'User'];

    public static function role()
    {
        return self::membership()['role'];
    }

    public static function isOwner()
    {
        return self::role() === 'owner';
    }

    // Owner or admin: everything except (for an admin) Company Setting
    public static function isAdmin()
    {
        return in_array(self::role(), ['owner', 'admin'], true);
    }

    public static function allows($module, $action = 'view')
    {
        return self::isAdmin() || in_array($action, self::membership()['grants'][$module] ?? [], true);
    }

    public static function allowsRoute($name)
    {
        if (!$name) {
            return true;
        }

        if (Str::is(config('permissions.owner_routes'), $name)) {
            return self::isOwner();
        }

        if (Str::is(config('permissions.admin_routes'), $name)) {
            return self::isAdmin();
        }

        if (self::isAdmin()) {
            return true;
        }

        // A route can be in more than one action (Material Inward's PO list: add and edit)
        $covered = false;

        foreach (self::modules() as $key => $module) {
            foreach ($module['actions'] as $action => $routes) {
                if (Str::is($routes, $name)) {
                    if (self::allows($key, $action)) {
                        return true;
                    }
                    $covered = true;
                }
            }
        }

        // In no module: open to everyone logged in
        return !$covered;
    }

    public static function allowsUrl($url, $method = 'GET')
    {
        try {
            $route = Route::getRoutes()->match(Request::create($url, $method));
        } catch (\Throwable $e) {
            return true;
        }

        return self::allowsRoute($route->getName());
    }

    /**
     * Every module, key => ['label', 'section', 'actions' => ['view' => [route names], ...]].
     * Only the actions the module has routes for (a report has View only).
     */
    public static function modules()
    {
        if (self::$modules !== null) {
            return self::$modules;
        }

        $modules = [];

        foreach (config('permissions.modules') as $section => $sectionModules) {
            foreach ($sectionModules as $key => $module) {
                $actions = [];

                if (isset($module['resource'])) {
                    $name = $module['resource'];
                    $actions = [
                        'view'   => ["$name.index", "$name.show", "$name.export"],
                        'add'    => ["$name.create", "$name.store"],
                        'edit'   => ["$name.edit", "$name.update"],
                        'delete' => ["$name.destroy"],
                    ];
                }

                if (isset($module['voucher'])) {
                    $type = $module['voucher'];
                    $actions = [
                        'view'   => ["$type-register", "$type-register.export", "$type.show"],
                        'add'    => [$type, "$type.store"],
                        'edit'   => ["$type.edit", "$type.update", "$type.verify"],
                        'delete' => ["$type.destroy"],
                    ];
                }

                foreach ($module['routes'] ?? [] as $action => $routes) {
                    $actions[$action] = array_merge($actions[$action] ?? [], $routes);
                }

                // Keep only routes that exist, in the order of config('permissions.actions')
                $kept = [];
                foreach (array_keys(config('permissions.actions')) as $action) {
                    $routes = array_values(array_filter($actions[$action] ?? [], fn ($route) => Route::has($route)));
                    if ($routes) {
                        $kept[$action] = $routes;
                    }
                }

                $modules[$key] = ['label' => $module['label'], 'section' => $section, 'actions' => $kept];
            }
        }

        return self::$modules = $modules;
    }

    // Where to send the user after login / switching company: the dashboard, or else the first page they may open
    public static function homeUrl()
    {
        if (self::allows('dashboard')) {
            return route('dashboardUser');
        }

        foreach (self::modules() as $module) {
            foreach ($module['actions'] as $routes) {
                foreach ($routes as $name) {
                    if (self::isPage($name) && self::allowsRoute($name)) {
                        return route($name);
                    }
                }
            }
        }

        return route('profile');
    }

    /**
     * The links and buttons a "user" may not use, for the layout's script that hides them on any page
     * (a list's Add button, a row's Edit / Delete): [['GET', '^/items/[^/]+/edit$'], ['DELETE', ...]].
     * Empty for an owner / admin.
     */
    public static function deniedUrlPatterns()
    {
        if (!self::role() || self::isAdmin()) {
            return [];
        }

        $patterns = [];

        foreach (self::modules() as $module) {
            foreach ($module['actions'] as $routes) {
                foreach ($routes as $name) {
                    if (self::allowsRoute($name)) {
                        continue;
                    }

                    $route = Route::getRoutes()->getByName($name);

                    foreach (array_intersect($route->methods(), ['GET', 'DELETE']) as $method) {
                        $regex = preg_replace('/\\\\\{[^}]+\\\\\}/', '[^/]+', preg_quote(trim($route->uri(), '/'), '#'));
                        $patterns[] = [$method, '^/' . $regex . '/?$'];
                    }
                }
            }
        }

        return array_values(array_unique($patterns, SORT_REGULAR));
    }

    // Forget the cached row (after switching company in the same request)
    public static function refresh()
    {
        self::$cached = null;
    }

    private static function isPage($name)
    {
        $route = Route::getRoutes()->getByName($name);

        return $route && in_array('GET', $route->methods(), true) && !str_contains($route->uri(), '{');
    }

    // permissions JSON -> ['ledgers' => ['view', 'add'], ...]
    private static function grants($json)
    {
        $saved = json_decode($json ?? '', true);

        if (!is_array($saved)) {
            return [];
        }

        // Older plain list ["ledgers", "sales"]: every action of those modules
        if (array_is_list($saved)) {
            $modules = self::modules();

            return collect($saved)
                ->filter(fn ($key) => isset($modules[$key]))
                ->mapWithKeys(fn ($key) => [$key => array_keys($modules[$key]['actions'])])
                ->all();
        }

        return array_map(fn ($actions) => array_values((array) $actions), $saved);
    }

    private static function membership()
    {
        $companyId = session('company_id');
        $userId = session('user_id');

        if (self::$cached && self::$cached['company_id'] == $companyId && self::$cached['user_id'] == $userId) {
            return self::$cached;
        }

        $row = ($companyId && $userId)
            ? DB::table('company_user')->where('company_id', $companyId)->where('user_id', $userId)->first()
            : null;

        return self::$cached = [
            'company_id' => $companyId,
            'user_id'    => $userId,
            'role'       => $row->role ?? null,
            'grants'     => $row ? self::grants($row->permissions) : [],
        ];
    }

    // A user's saved permissions, for the Edit User form and the users list
    public static function grantsOf($json)
    {
        return self::grants($json);
    }
}
