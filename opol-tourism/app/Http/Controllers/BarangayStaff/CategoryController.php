<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function store(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:product,service',
        ]);

        $name = trim($data['name']);

        // One lookup-or-create instead of a SELECT followed by an INSERT
        // (also safe if two staff add the same category at the same moment).
        $category = Category::firstOrCreate(
            ['name' => $name, 'type' => $data['type']],
            ['is_active' => true]
        );

        return response()->json([
            'success'  => true,
            'category' => $category,
            'message'  => $category->wasRecentlyCreated ? 'Category added.' : 'Category already exists.',
        ]);
    }
}