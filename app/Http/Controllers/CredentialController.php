<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\User;
use App\Models\Company;
use App\Models\Address;
use App\Models\Godown;
use App\Models\Group;
use App\Models\Unit;
use App\Support\Access;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Session;

class CredentialController extends Controller
{
    public function register(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'mobile_no' => 'required|string|max:20',
            'email' => 'required|email|string|max:255|unique:users,email',
            'department' => 'required|string|max:20',
            'role' => 'required|string|max:255',
            'company_name' => 'required|string|max:255',
            'password' => 'required|min:8|confirmed',
        ]);

        $user = new User();

        $user->name = $request->name;
        $user->mobile = $request->mobile_no;
        $user->email = $request->email;
        $user->department = $request->department;
        $user->role = $request->role;
        $user->company_name = $request->company_name;
        $user->password = Hash::make($request->password);

        $user->save();

        $this->startSession($request, $user);

        return redirect()->route('company');
    }
    public function registerCompany(Request $request)
    {
        // A company always belongs to a logged-in user
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        // GST No., PAN and MSME No. in capitals; no numbers kept when not GST / MSME registered
        Company::tidyForm($request);

        // Same rules as editing a company (Company::formRules)
        $request->validate(Company::formRules(), Company::FORM_MESSAGES);

        // Company save
        $company = new Company(Company::formValues($request));
        $company->user_id = session('user_id');

        $company->save();

        // The maker is the company's owner (User Master: everything, and the only one who can change the company)
        $company->users()->attach(session('user_id'), ['role' => 'owner']);

        // Give this new company its default set of groups (Tally's standard chart of groups)
        Group::seedDefaults($company->id);

        // ...and its default units (Nos, Kg, ...) and the "Main Location" godown
        Unit::seedDefaults($company->id);
        Godown::seedDefaults($company->id);


        // Address save
        $address = new Address();

        $address->company_id = $company->id;
        $address->company_name = $company->company_name;
        $address->address = $request->address;
        $address->city = $request->city;
        $address->state = $request->state;
        $address->district = $request->district;
        $address->pin_code = $request->pin_code;
        $address->type = 'Billing address';
        $address->status = true;

        $address->save();
        // dd($address->toArray());



        // Count how many companies this user has now
        $totalCompanies = User::find(session('user_id'))->companies()->count();

        if ($totalCompanies == 1) {
            // This is the user's first company, go straight into it
            session(['company_id' => $company->id]);

            return redirect()->route('dashboardUser');
        }

        // Not the first company, let the user choose which company to stay with
        return redirect()->route('select-company')->with('success', 'Company added. Stay with your current company or switch.');
    }
    public function login(Request $request)
    {
        $user = User::where('email', $request->email)->first();

        if ($user && Hash::check($request->password, $user->password)) {

            // A fresh session for this user (see startSession)
            $this->startSession($request, $user);

            // The companies they made and the ones User Master added them to
            $companies = $user->companies()->get();

            if ($companies->count() == 0) {
                return redirect()->route('company');
            }

            if ($companies->count() == 1) {
                session(['company_id' => $companies->first()->id]);

                // The dashboard, or a user without it: their first module
                return redirect(Access::homeUrl());
            }

            return redirect()->route('select-company');
        }

        return back()->with('error', 'Email or Password is incorrect.');
    }

public function company()
{
    $user = User::find(session('user_id'));

    if (!$user) {
        return redirect()->route('login');
    }

    return view('credential.company-register', compact('user'));
}

/**
 * Log this user in with a fresh session. The session id is changed (so an id
 * known before login is useless), and the company / financial year of whoever
 * used this browser before is dropped, so this user can never open their company.
 */
private function startSession(Request $request, User $user)
{
    $request->session()->regenerate();
    $request->session()->forget(['company_id', 'financial_year']);
    $request->session()->put('user_id', $user->id);
}

public function logout(Request $request)
{
    // Remove the user and the selected company from the session
$request->session()->invalidate();
$request->session()->regenerateToken();

    return redirect()->route('login');
}


}
