<?php

namespace App\Http\Controllers\Admin\ChatClip;

use App\Http\Controllers\Controller;
use App\Jobs\LiveChat\CompressClip;
use App\Models\ChatClip;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Загрузка ролика. Файл приходит кусками по ~900 КБ: исходники больше, чем PHP и nginx
 * разрешают принять за раз. После последнего куска — сжатие в очереди. */
class UploadController extends Controller
{
    private const MAX_CHUNKS = 400; // × ~900 КБ ≈ 350 МБ

    public function __invoke(Request $request)
    {
        $d = $request->validate([
            'upload' => ['required', 'regex:/^[a-z0-9]{16,40}$/'],
            'index' => ['required', 'integer', 'min:0', 'max:'.(self::MAX_CHUNKS - 1)],
            'total' => ['required', 'integer', 'min:1', 'max:'.self::MAX_CHUNKS],
            'name' => ['required', 'string', 'max:255'],
            'category' => ['required', 'string', 'max:32'],
            'chunk' => ['required', 'file', 'max:1024'],
        ]);
        $disk = Storage::disk('local');
        $disk->makeDirectory('clip-uploads');
        $path = 'clip-uploads/'.$d['upload'].'.part';
        if ((int) $d['index'] === 0) {
            $this->dropStale();
            $disk->delete($path);
        } elseif (! $disk->exists($path)) {
            abort(422, 'Загрузка прервалась — начните заново');
        }
        file_put_contents($disk->path($path), file_get_contents($request->file('chunk')->getRealPath()), FILE_APPEND | LOCK_EX);

        if ((int) $d['index'] < (int) $d['total'] - 1) {
            return response()->json(['ok' => true]);
        }

        $clip = ChatClip::create([
            'title' => Str::limit(trim(pathinfo($d['name'], PATHINFO_FILENAME)) ?: 'Ролик', 60, '…'),
            'category' => trim($d['category']),
            'status' => ChatClip::PROCESSING, 'source_path' => $path,
        ]);
        CompressClip::dispatch($clip->id);

        return response()->json(['ok' => true, 'id' => $clip->id]);
    }

    /** Брошенные на полпути загрузки старше суток (исходники роликов не трогаем). */
    private function dropStale(): void
    {
        $disk = Storage::disk('local');
        $used = ChatClip::whereNotNull('source_path')->pluck('source_path')->all();
        foreach (array_diff($disk->files('clip-uploads'), $used) as $f) {
            if ($disk->lastModified($f) < now()->subDay()->timestamp) {
                $disk->delete($f);
            }
        }
    }
}
