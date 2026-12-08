<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\User;
use App\Support\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * User Master (users.index, users.create, ...): the users of the CURRENT company (session company_id).
 * A user added here can log in, sees only this company, and only the modules ticked for them
 * (role "user"); an "admin" sees every module. Only the owner and admins open these pages
 * (config/permissions.php admin_routes); an admin can manage users, the owner admins too.
 */
class UserController extends Controller
{
    // List Users page: everyone in this company, with a search
    public function index(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $company = $this->company();

        $members = $company->users()
            ->when($request->search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('mobile', 'like', "%{$search}%");
                });
            })
            // Owner first, then admins, then users
            ->orderByRaw("FIELD(company_user.role, 'owner', 'admin', 'user')")
            ->orderBy('name')
            ->get();

        $moduleLabels = collect(Access::modules())->map(fn ($module) => $module['label']);

        // Change Password is the owner's alone, and only for someone whose login belongs to this
        // company (one who also works elsewhere keeps their own password)
        $passwordChangeable = Access::isOwner()
            ? $members->filter(fn ($member) => $member->pivot->role !== 'owner'
                && $member->id != session('user_id')
                && !$this->inOtherCompanies($member))->pluck('id')->all()
            : [];

        return view('user.list-user', compact('user', 'company', 'members', 'moduleLabels', 'passwordChangeable'));
    }

    // Add User page
    public function create()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $member = null;
        $sharedElsewhere = false;

        return $this->form($user, $member, $sharedElsewhere);
    }

    // Save the new user, in this company
    public function store(Request $request)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $company = $this->company();

        $request->validate($this->personalRules(null) + $this->accessRules() + [
            'email'    => 'required|email|max:255|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ], $this->messages());

        DB::transaction(function () use ($request, $company) {
            $member = User::create($this->personalValues($request) + [
                'company_name' => $company->company_name,
                'password'     => Hash::make($request->password),
            ]);

            $company->users()->attach($member->id, $this->accessValues($request));
        });

        return redirect()->route('users.index')->with('success', 'User added to ' . $company->company_name . '.');
    }

    // Edit User page
    public function edit($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $member = $this->findManageable($id);
        $sharedElsewhere = $this->inOtherCompanies($member);

        return $this->form($user, $member, $sharedElsewhere);
    }

    // Save changes: role and modules, and (for a user only in this company) name, email, password...
    public function update(Request $request, $id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $company = $this->company();
        $member = $this->findManageable($id);

        // Someone who also works in another company (or made their own) keeps their own
        // login details: this company only changes what they may do here
        $sharedElsewhere = $this->inOtherCompanies($member);

        $rules = $this->accessRules();

        if (!$sharedElsewhere) {
            $rules += $this->personalRules($member) + [
                'email'    => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($member->id)],
            ];

            // Only the owner sets another user's password
            if (Access::isOwner()) {
                $rules['password'] = 'nullable|string|min:8|confirmed';
            }
        }

        $request->validate($rules, $this->messages());

        DB::transaction(function () use ($request, $company, $member, $sharedElsewhere) {
            if (!$sharedElsewhere) {
                $member->fill($this->personalValues($request));

                // Blank password: the old one stays
                if (Access::isOwner() && $request->filled('password')) {
                    $member->password = Hash::make($request->password);
                }

                $member->save();
            }

            $company->users()->updateExistingPivot($member->id, $this->accessValues($request));
        });

        return redirect()->route('users.index')->with('success', $member->name . ' updated successfully.');
    }

    // Change Password (owner only): a new password for a user whose login belongs to this company
    public function password(Request $request, $id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        abort_unless(Access::isOwner(), 403, 'Only the owner can change passwords.');

        $member = $this->findManageable($id);

        abort_if($this->inOtherCompanies($member), 403, 'This user also works in another company, so only they can change their password.');

        $request->validateWithBag('password', [
            'password' => 'required|string|min:8|confirmed',
        ]);

        $member->password = Hash::make($request->password);
        $member->save();

        return redirect()->route('users.index')->with('success', 'Password of ' . $member->name . ' changed.');
    }

    // Remove a user from this company. Someone in no other company (and with no company of their
    // own) has nothing left to log in to, so their login goes too and the email is free again.
    public function destroy($id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $company = $this->company();
        $member = $this->findManageable($id);

        DB::transaction(function () use ($company, $member) {
            $company->users()->detach($member->id);

            if (!$member->companies()->exists() && !Company::where('user_id', $member->id)->exists()) {
                $member->delete();
            }
        });

        return redirect()->route('users.index')->with('success', $member->name . ' removed from ' . $company->company_name . '.');
    }

    // The Add / Edit User page, with the Department and Position lists
    private function form(User $user, ?User $member, $sharedElsewhere)
    {
        $roles = $this->rolesICanGive();
        $departments = $this->choices('departments', $member?->department);
        $positions = $this->choices('positions', $member?->role);

        return view('user.user', compact('user', 'member', 'roles', 'sharedElsewhere', 'departments', 'positions'));
    }

    /**
     * The names of a master (departments / positions) of this company, plus the one the user already
     * has when it isn't in the master (typed at sign-up, or before the master existed), so editing
     * them doesn't force a change.
     */
    private function choices($type, $current = null)
    {
        $names = NameMasterController::names($type);

        if ($current !== null && $current !== '' && !$names->contains($current)) {
            $names->prepend($current);
        }

        return $names->values();
    }

    private function company()
    {
        return Company::findOrFail(session('company_id'));
    }

    /**
     * A user of this company the logged-in one may change (404 otherwise): never the owner,
     * never themselves (their own role would lock them out), and for an admin only "user"s.
     */
    private function findManageable($id)
    {
        $member = $this->company()->users()->findOrFail($id);

        $allowed = $member->pivot->role !== 'owner'
            && $member->id != session('user_id')
            && array_key_exists($member->pivot->role, $this->rolesICanGive());

        abort_unless($allowed, 403, 'You cannot change this user.');

        return $member;
    }

    // The owner can make admins and users, an admin only users
    private function rolesICanGive()
    {
        return Access::isOwner() ? Access::ROLES : ['user' => Access::ROLES['user']];
    }

    private function inOtherCompanies(User $member)
    {
        return $member->companies()->where('companies.id', '!=', session('company_id'))->exists()
            || Company::where('user_id', $member->id)->exists();
    }

    // Department and Position come from their masters (an old name the user already has stays allowed)
    private function personalRules(?User $member)
    {
        return [
            'name'        => 'required|string|max:255',
            'mobile'      => 'required|string|max:20',
            'department'  => ['required', Rule::in($this->choices('departments', $member?->department))],
            'designation' => ['required', Rule::in($this->choices('positions', $member?->role))],
        ];
    }

    private function accessRules()
    {
        return [
            'access_role'   => ['required', Rule::in(array_keys($this->rolesICanGive()))],
            // permissions[ledgers][] = view / add / edit / delete. A "user" must be given at least one,
            // or there is nothing they can open
            'permissions'   => ['array', 'required_if:access_role,user', function ($attribute, $value, $fail) {
                if (request('access_role') === 'user' && !$this->cleanGrants($value)) {
                    $fail('Tick at least one module this user may open.');
                }
            }],
        ];
    }

    /**
     * The ticked boxes, kept only where the module and the action exist:
     * ['ledgers' => ['view', 'add']]. A module ticked for Add / Edit / Delete only is kept as it is
     * (e.g. a vendor executive who only adds vendors and never sees the list).
     */
    private function cleanGrants($ticked)
    {
        $modules = Access::modules();
        $grants = [];

        foreach ((array) $ticked as $key => $actions) {
            if (!isset($modules[$key]) || !is_array($actions)) {
                continue;
            }

            $actions = array_values(array_intersect(array_keys($modules[$key]['actions']), $actions));

            if ($actions) {
                $grants[$key] = $actions;
            }
        }

        return $grants;
    }

    private function messages()
    {
        return [
            'permissions.required_if' => 'Tick at least one module this user may open.',
            'email.unique'            => 'This email already has a login.',
        ];
    }

    private function personalValues(Request $request)
    {
        return [
            'name'       => trim($request->name),
            'mobile'     => trim($request->mobile),
            'email'      => strtolower(trim($request->email)),
            'department' => trim($request->department),
            // The users table's "role" column is the job title (shown under the name in the sidebar)
            'role'       => trim($request->designation),
        ];
    }

    // Role and modules in company_user (an admin opens everything, so no modules are kept)
    private function accessValues(Request $request)
    {
        $isUser = $request->access_role === 'user';

        return [
            'role'        => $request->access_role,
            'permissions' => $isUser ? json_encode($this->cleanGrants($request->permissions ?? [])) : null,
        ];
    }
}
