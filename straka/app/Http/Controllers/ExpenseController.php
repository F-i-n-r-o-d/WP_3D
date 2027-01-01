<?php

namespace App\Http\Controllers;

use App\Models\Expense;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ExpenseController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // jen vydaje prihlaseneho uzivatele, nejnovejsi nahore
        $expenses = Auth::user()->expenses()
            ->with('category', 'subcategory')
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return view('expenses.index', compact('expenses'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Auth::user()->categories()->whereNull('parent_id')->get();
        $subcategories = Auth::user()->categories()->whereNotNull('parent_id')->get(['id', 'name', 'parent_id']);

        return view('expenses.create', compact('categories', 'subcategories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $data = $this->validateExpense($request);
        $data['user_id'] = Auth::id();

        Expense::create($data);

        return redirect()->route('expenses.index')->with('success', 'Výdaj byl přidán.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Expense $expense)
    {
        // cizi vydaj upravit nejde
        if ($expense->user_id != Auth::id()) {
            abort(403);
        }

        $categories = Auth::user()->categories()->whereNull('parent_id')->get();
        $subcategories = Auth::user()->categories()->whereNotNull('parent_id')->get(['id', 'name', 'parent_id']);

        return view('expenses.edit', compact('expense', 'categories', 'subcategories'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Expense $expense)
    {
        if ($expense->user_id != Auth::id()) {
            abort(403);
        }

        $data = $this->validateExpense($request);

        $expense->update($data);

        return redirect()->route('expenses.index')->with('success', 'Výdaj byl upraven.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Expense $expense)
    {
        if ($expense->user_id != Auth::id()) {
            abort(403);
        }

        $expense->delete();

        return redirect()->route('expenses.index')->with('success', 'Výdaj byl smazán.');
    }

    // stejna kontrola pro pridani i upravu
    private function validateExpense(Request $request)
    {
        return $request->validate([
            'amount' => 'required|numeric|gt:0|max:1000000',
            'date' => 'required|date',
            // kategorie musi patrit prihlasenemu uzivateli
            'category_id' => [
                'required',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', Auth::id())->whereNull('parent_id'),
            ],
            // podkategorie musi patrit do vybrane kategorie
            'subcategory_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', Auth::id())->where('parent_id', $request->category_id),
            ],
            'note' => 'nullable|string|max:255',
        ]);
    }
}
