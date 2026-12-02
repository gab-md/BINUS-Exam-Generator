<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class QuestionImageController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'image' => ['required', 'file', 'mimes:jpg,jpeg,png,gif,webp', 'max:2048'],
        ]);

        $path = $request->file('image')->store('question-images', 'public');

        return response()->json(['url' => '/storage/' . $path]);
    }

    public function show(string $filename)
    {
        $diskPath = 'question-images/' . basename($filename);
        abort_unless(Storage::disk('public')->exists($diskPath), 404);

        return response()->file(Storage::disk('public')->path($diskPath));
    }
}