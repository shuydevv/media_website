<?php

namespace App\Http\Controllers\Admin\ChatClip;

use App\Http\Controllers\Controller;
use App\Models\ChatClip;
use Illuminate\Support\Facades\Storage;

/** Удалить можно только ролик, который ни разу не предлагали: показанный нужен записи урока. */
class DestroyController extends Controller
{
    public function __invoke(ChatClip $clip)
    {
        if ($clip->rounds()->exists()) {
            return back()->with('error', 'Ролик уже был на уроке и нужен его записи — выключите его, а не удаляйте');
        }
        Storage::disk('public')->delete(array_filter([$clip->file_path, $clip->poster_path]));
        if ($clip->source_path) {
            Storage::disk('local')->delete($clip->source_path);
        }
        $clip->delete();

        return back()->with('success', 'Ролик удалён');
    }
}
