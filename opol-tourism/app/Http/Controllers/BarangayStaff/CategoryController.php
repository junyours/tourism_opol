<?php

namespace App\Http\Controllers\BarangayStaff;

use App\Http\Controllers\Controller;
use App\Models\Category;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'type' => 'required|in:product,service',
        ]);

        $existing = Category::where('name', $request->name)
            ->where('type', $request->type)
            ->first();

        if ($existing) {
            return response()->json([
                'success'  => true,
                'category' => $existing,
                'message'  => 'Category already exists.',
            ]);
        }

        $category = Category::create([
            'name'      => $request->name,
            'type'      => $request->type,
            'is_active' => true,
        ]);

        return response()->json([
            'success'  => true,
            'category' => $category,
        ]);
    }
}