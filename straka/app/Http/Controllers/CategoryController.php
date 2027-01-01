<?php

namespace App\Http\Controllers;

use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CategoryController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        // hlavni kategorie i s podkategoriemi
        $categories = Auth::user()->categories()->whereNull('parent_id')->with('children')->get();

        return view('categories.index', compact('categories'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $categories = Auth::user()->categories()->whereNull('parent_id')->get();

        return view('categories.create', compact('categories'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $request->validate([
            // stejny nazev nejde mit dvakrat na stejnem miste
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('categories')->where('user_id', Auth::id())->where('parent_id', $request->parent_id),
            ],
            // podkategorie muze byt jen pod hlavni kategorii (jedna uroven)
            'parent_id' => [
                'nullable',
                'integer',
                Rule::exists('categories', 'id')->where('user_id', Auth::id())->whereNull('parent_id'),
            ],
        ], [], [
            'name' => 'název',
            'parent_id' => 'hlavní kategorie',
        ]);

        Auth::user()->categories()->create([
            'name' => $request->name,
            'parent_id' => $request->parent_id,
        ]);

        return redirect()->route('categories.index')->with('success', 'Kategorie byla přidána.');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Category $category)
    {
        if ($category->user_id != Auth::id()) {
            abort(403);
        }

        return view('categories.edit', compact('category'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Category $category)
    {
        if ($category->user_id != Auth::id()) {
            abort(403);
        }

        $request->validate([
            'name' => [
                'required',
                'string',
                'max:50',
                Rule::unique('categories')->where('user_id', Auth::id())->where('parent_id', $category->parent_id)->ignore($category->id),
            ],
        ], [], [
            'name' => 'název',
        ]);

        $category->update(['name' => $request->name]);

        return redirect()->route('categories.index')->with('success', 'Kategorie byla upravena.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Category $category)
    {
        if ($category->user_id != Auth::id()) {
            abort(403);
        }

        // kategorii s vydaji nejde smazat, vydaj musi mit kategorii
        if ($category->expenses()->exists()) {
            return back()->with('error', 'Kategorii nejde smazat, protože v ní jsou výdaje.');
        }

        // podkategorie se smazou s ni (cascade v migraci),
        // u smazane podkategorie zustanou vydaje v hlavni kategorii
        $category->delete();

        return redirect()->route('categories.index')->with('success', 'Kategorie byla smazána.');
    }
}
