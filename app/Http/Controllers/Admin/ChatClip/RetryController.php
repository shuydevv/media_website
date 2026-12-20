<?php

namespace App\Http\Controllers\Admin\ChatClip;

use App\Http\Controllers\Controller;
use App\Jobs\LiveChat\CompressClip;
use App\Models\ChatClip;

/** Сжать ещё раз после сбоя. */
class RetryController extends Controller
{
    public function __invoke(ChatClip $clip)
    {
        abort_unless($clip->status === ChatClip::FAILED && $clip->source_path, 404);
        $clip->update(['status' => ChatClip::PROCESSING, 'error' => null]);
        CompressClip::dispatch($clip->id);

        return back()->with('success', 'Сжимаем ещё раз');
    }
}
