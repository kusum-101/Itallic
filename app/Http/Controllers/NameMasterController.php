<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Department;
use App\Models\Position;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Department and Position masters of User Master (departments.index, positions.create, ...).
 * Both are just a list of names of the current company, so one controller serves both:
 * the route's "type" (routes/web.php) says which. The Add / Edit User form picks from them.
 */
class NameMasterController extends Controller
{
    public const TYPES = [
        'departments' => ['model' => Department::class, 'label' => 'Department', 'plural' => 'Departments', 'icon' => 'users-round', 'example' => 'e.g. Purchase'],
        'positions'   => ['model' => Position::class,   'label' => 'Position',   'plural' => 'Positions',   'icon' => 'user',        'example' => 'e.g. Vendor Executive'],
    ];

    // List page: the names, with how many users of this company have each one
    public function index(Request $request)
    {
        // departments / positions: set by the route (routes/web.php)
        $type = $request->route('type');

        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $config = $this->config($type);
        $model = $config['model'];

        $rows = $model::where('company_id', session('company_id'))
            ->when($request->search, fn ($query, $search) => $query->where('name', 'like', "%{$search}%"))
            ->orderBy('name')
            ->get();

        $userCounts = $this->companyUsers()
            ->select($model::USER_COLUMN . ' as name', DB::raw('count(*) as total'))
            ->groupBy($model::USER_COLUMN)
            ->pluck('total', 'name');

        return view('name-master.list', compact('user', 'type', 'config', 'rows', 'userCounts'));
    }

    public function create(Request $request)
    {
        // departments / positions: set by the route (routes/web.php)
        $type = $request->route('type');

        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $config = $this->config($type);
        $row = null;

        return view('name-master.form', compact('user', 'type', 'config', 'row'));
    }

    public function store(Request $request)
    {
        // departments / positions: set by the route (routes/web.php)
        $type = $request->route('type');

        $config = $this->config($type);
        $model = $config['model'];

        $model::create([
            'company_id' => session('company_id'),
            'name'       => $this->validName($request, $type),
        ]);

        return redirect()->route("$type.index")->with('success', $config['label'] . ' added successfully.');
    }

    public function edit(Request $request, $id)
    {
        // departments / positions: set by the route (routes/web.php)
        $type = $request->route('type');

        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $config = $this->config($type);
        $row = $this->find($type, $id);

        return view('name-master.form', compact('user', 'type', 'config', 'row'));
    }

    // Rename: this company's users with the old name get the new one
    public function update(Request $request, $id)
    {
        // departments / positions: set by the route (routes/web.php)
        $type = $request->route('type');

        $config = $this->config($type);
        $row = $this->find($type, $id);
        $name = $this->validName($request, $type, $row);
        $column = $config['model']::USER_COLUMN;

        DB::transaction(function () use ($row, $name, $column) {
            $this->companyUsers()->where($column, $row->name)->update([$column => $name]);
            $row->update(['name' => $name]);
        });

        return redirect()->route("$type.index")->with('success', $config['label'] . ' updated successfully.');
    }

    // Delete, unless a user of this company still has it
    public function destroy(Request $request, $id)
    {
        // departments / positions: set by the route (routes/web.php)
        $type = $request->route('type');

        $config = $this->config($type);
        $row = $this->find($type, $id);

        if ($this->companyUsers()->where($config['model']::USER_COLUMN, $row->name)->exists()) {
            return redirect()->route("$type.index")
                ->with('error', '"' . $row->name . '" is given to users. Change their ' . strtolower($config['label']) . ' first.');
        }

        $row->delete();

        return redirect()->route("$type.index")->with('success', $config['label'] . ' deleted successfully.');
    }

    // The names of the current company, for the Add / Edit User dropdowns
    public static function names($type)
    {
        return self::TYPES[$type]['model']::where('company_id', session('company_id'))->orderBy('name')->pluck('name');
    }

    private function config($type)
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return self::TYPES[$type];
    }

    private function find($type, $id)
    {
        return $this->config($type)['model']::where('company_id', session('company_id'))->findOrFail($id);
    }

    // The users of the current company (a query on users)
    private function companyUsers()
    {
        return User::whereIn('id', DB::table('company_user')->where('company_id', session('company_id'))->select('user_id'));
    }

    private function validName(Request $request, $type, $row = null)
    {
        $request->merge(['name' => trim((string) $request->name)]);

        $request->validate([
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique($type, 'name')->where('company_id', session('company_id'))->ignore($row?->id),
            ],
        ], ['name.unique' => 'This ' . strtolower($this->config($type)['label']) . ' already exists.']);

        return $request->name;
    }
}
