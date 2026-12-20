<?php

namespace App\Http\Controllers\Admin\ChatClip;

use App\Http\Controllers\Controller;
use App\Models\ChatClip;
use App\Models\ChatClipRound;
use App\Service\LiveChat\Clips\ClipCompressor;

/** Библиотека роликов «Тикток» для чата трансляций. */
class IndexController extends Controller
{
    public function __invoke()
    {
        return view('admin.chat-clips.index', [
            'clips' => $clips = ChatClip::withCount(['rounds', 'rounds as shown_count' => fn ($q) => $q->where('status', ChatClipRound::SHOWN)])
                ->orderByDesc('id')->get(),
            'categories' => $clips->whereNotNull('category')->groupBy('category')->sortKeys()
                ->map(fn ($list) => $list->where('status', ChatClip::READY)->where('is_active', true)->count()),
            'ffmpeg' => ClipCompressor::ffmpeg() !== null,
        ]);
    }
}
