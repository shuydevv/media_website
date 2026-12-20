<?php

namespace App\Http\Controllers\Admin\ChatClip;

use App\Http\Controllers\Controller;
use App\Models\ChatClip;
use Illuminate\Http\Request;

/** Название, категория, вкл/выкл. */
class UpdateController extends Controller
{
    public function __invoke(Request $request, ChatClip $clip)
    {
        $clip->update($request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:64'],
            'category' => ['sometimes', 'required', 'string', 'max:32'],
            'is_active' => ['sometimes', 'boolean'],
        ]));

        return response()->json(['ok' => true]);
    }
}
