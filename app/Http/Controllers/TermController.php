<?php

namespace App\Http\Controllers;

use App\Models\Term;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Terms & Conditions master (terms.index, terms.create, ...): the terms a quotation can carry.
 * The Quotation form's Terms & Condition box lists them.
 */
class TermController extends Controller
{
    // List Terms page: all terms of the current company, with a search
    public function index(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $terms = $this->filteredTerms($request)->get();

        return view('term.list-term', compact('user', 'terms'));
    }

    // Export to Excel: the terms the list shows (same search), as a CSV file Excel opens
    public function export(Request $request)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $terms = $this->filteredTerms($request)->get();

        return response()->streamDownload(function () use ($terms) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['S.No.', 'Title', 'Term', 'Created Date']);

            foreach ($terms as $index => $term) {
                fputcsv($handle, [
                    $index + 1,
                    $term->title,
                    $term->description,
                    $term->created_at->format('d-m-Y h:i A'),
                ]);
            }

            fclose($handle);
        }, 'terms.csv', ['Content-Type' => 'text/csv']);
    }

    // The Terms & Condition list of the Quotation / Sales Order form, fetched again when the form's tab
    // gets focus, so a term added in another tab shows there without a reload
    public function options()
    {
        if (!User::find(session('user_id'))) {
            return response()->json([], 401);
        }

        return response()->json(Term::options(session('company_id')));
    }

    // The current company's terms, with the list's search (title or description)
    private function filteredTerms(Request $request)
    {
        return Term::where('company_id', session('company_id'))
            ->when($request->search, function ($query, $search) {
                $query->where(function ($query) use ($search) {
                    $query->where('title', 'like', "%{$search}%")->orWhere('description', 'like', "%{$search}%");
                });
            })
            ->orderBy('title');
    }

    // Add Term page
    public function create()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $term = null;

        return view('term.term', compact('user', 'term'));
    }

    // Save the new term
    public function store(Request $request)
    {
        $companyId = session('company_id');

        Term::create(['company_id' => $companyId] + $this->termData($request, $companyId));

        return redirect()->route('terms.index')->with('success', 'Term added successfully.');
    }

    // Edit Term page
    public function edit($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $term = Term::where('company_id', session('company_id'))->findOrFail($id);

        return view('term.term', compact('user', 'term'));
    }

    // Save changes to a term
    public function update(Request $request, $id)
    {
        $companyId = session('company_id');

        $term = Term::where('company_id', $companyId)->findOrFail($id);

        $term->update($this->termData($request, $companyId, $term));

        return redirect()->route('terms.index')->with('success', 'Term updated successfully.');
    }

    // Delete a term (quotations aren't saved yet, so nothing uses it)
    public function destroy($id)
    {
        Term::where('company_id', session('company_id'))->findOrFail($id)->delete();

        return redirect()->route('terms.index')->with('success', 'Term deleted successfully.');
    }

    // Check the form (used by both store and update)
    private function termData(Request $request, $companyId, ?Term $term = null)
    {
        $request->validate([
            'title'       => 'required|string|max:100',
            'description' => 'required|string|max:1000',
        ]);

        $title = trim($request->title);
        $description = trim($request->description);

        // The same title can be used again (e.g. many "Payment Terms"), but not with the same description
        $exists = Term::where('company_id', $companyId)
            ->where('title', $title)
            ->where('description', $description)
            ->when($term, fn ($query) => $query->where('id', '!=', $term->id))
            ->exists();

        if ($exists) {
            throw ValidationException::withMessages(['description' => 'This term already exists.']);
        }

        return [
            'title'       => $title,
            'description' => $description,
        ];
    }
}
