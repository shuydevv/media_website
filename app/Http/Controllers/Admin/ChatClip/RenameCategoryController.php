<?php

namespace App\Http\Controllers\Admin\ChatClip;

use App\Http\Controllers\Controller;
use App\Models\ChatClip;
use Illuminate\Http\Request;

/** Переименовать категорию у всех её роликов; имя другой категории — объединить с ней. */
class RenameCategoryController extends Controller
{
    public function __invoke(Request $request)
    {
        $d = $request->validate([
            'from' => ['required', 'string', 'max:32'],
            'to' => ['required', 'string', 'max:32'],
        ]);
        ChatClip::where('category', $d['from'])->update(['category' => $d['to']]);

        return back()->with('success', 'Категория теперь называется «'.$d['to'].'»');
    }
}
