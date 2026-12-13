<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Экспонат тренажёра культуры: памятник, картина, книга, открытие…
 * Наполняется только импортом docs/culture/culture_base.json
 * (App\Service\Culture\CultureImporter) — руками в базе не правится.
 */
class CultureItem extends Model
{
    public const LEVELS = [
        1 => 'База — нужно знать всем',
        2 => 'Средний уровень',
        3 => 'Продвинутый — на высокий балл',
    ];

    /** Вид => [подпись, значок для таблички без картинки]. */
    public const KINDS = [
        'architecture' => ['Архитектура', '🏛️'],
        'painting' => ['Живопись', '🖼️'],
        'sculpture' => ['Скульптура', '🗿'],
        'literature' => ['Литература', '📜'],
        'science' => ['Наука', '🔭'],
        'music' => ['Музыка', '🎼'],
        'film' => ['Кино', '🎬'],
        'theatre' => ['Театр', '🎭'],
        'other' => ['Культурная жизнь', '📌'],
    ];

    /**
     * Уменьшенные копии (делает culture:import): папка => сторона в px.
     * frames — квадрат для рамок «Моего музея» и плиток вариантов.
     */
    public const SIZES = ['frames' => 320];

    protected $fillable = [
        'slug', 'hall', 'kind', 'title', 'author', 'date_label', 'when_label', 'when_q', 'ruler', 'ruler_q', 'year', 'year_from', 'year_to', 'city',
        'style', 'style_group', 'genre', 'fact', 'level', 'bank_hits', 'sort_order', 'image_path', 'audio', 'video', 'details', 'illustration', 'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'bank_hits' => 'integer',
        'when_q' => 'array',
        'ruler_q' => 'array',
        'audio' => 'array',
        'video' => 'array',
        'illustration' => 'array',
        'details' => 'array',
    ];

    /**
     * Значок частоты в ЕГЭ по bank_hits: [число делений из 3, подпись].
     * Пороги — как в частотном разборе: 3+ заданий — часто, 1–2 — бывает.
     */
    public function egeBadge(): array
    {
        $hits = (int) $this->bank_hits;

        return match (true) {
            $hits >= 3 => [3, 'Часто в ЕГЭ'],
            $hits >= 1 => [2, 'Бывает в ЕГЭ'],
            default => [1, 'Редко в ЕГЭ'],
        };
    }

    /**
     * «Когда» для ученика: часть века / десятилетие, без точных годов (решение
     * автора 09.12.2026); где подписи нет («1735, 1802») — дата как есть.
     */
    public function whenText(): string
    {
        return $this->when_label ? Str::ucfirst($this->when_label) : $this->date_label;
    }

    /** Автор для подписей в заданиях — только если его спрашивают в ЕГЭ. */
    public function askedAuthor(): ?string
    {
        return $this->authorAsked() ? $this->author : null;
    }

    /** Спрашивается ли автор в заданиях (config culture.unasked_authors). */
    public function authorAsked(): bool
    {
        return $this->author !== null && !in_array($this->author, config('culture.unasked_authors', []), true);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function kindLabel(): string
    {
        return self::KINDS[$this->kind][0] ?? '';
    }

    public function kindIcon(): string
    {
        return self::KINDS[$this->kind][1] ?? '📌';
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    /**
     * Форма картинки для вёрстки карточки на компьютере: 'wide' — заметно
     * шире, чем выше (картинка поверх текста), 'tall' — узкая или квадратная
     * (картинка слева), null — картинки нет. Размер читается из файла один
     * раз и кешируется по пути (новый файл при импорте — новый ключ не нужен:
     * путь тот же, но форма у той же картины не меняется).
     */
    public function imageShape(): ?string
    {
        if (! $this->image_path) {
            return null;
        }

        return Cache::rememberForever('culture:shape:'.$this->image_path, function () {
            $size = @getimagesize(Storage::disk('public')->path($this->image_path));
            if (! $size || ! $size[1]) {
                return 'tall';
            }

            return $size[0] / $size[1] >= 1.25 ? 'wide' : 'tall';
        });
    }

    /** Отрывки для мини-плеера: [{url, label, credit, cover, cover_credit}]. */
    public function audioTracks(): array
    {
        $disk = Storage::disk('public');

        return array_map(fn (array $t) => [
            'url' => $disk->url($t['file']),
            'label' => $t['label'] ?? '',
            'credit' => $t['credit'] ?? '',
            'cover' => !empty($t['cover']) ? $disk->url($t['cover']) : null,
            'cover_credit' => $t['cover_credit'] ?? '',
        ], $this->audio ?? []);
    }

    /** Отрывки фильма (свои файлы на сайте): [{url, label, credit, poster}]. */
    public function videoTracks(): array
    {
        $disk = Storage::disk('public');

        return array_map(fn (array $t) => [
            'url' => $disk->url($t['file']),
            'label' => $t['label'] ?? '',
            'credit' => $t['credit'] ?? '',
            'poster' => !empty($t['poster']) ? $disk->url($t['poster']) : null,
        ], $this->video ?? []);
    }

    public static function thumbPathFor(string $imagePath, string $kind = 'frames'): string
    {
        return dirname($imagePath).'/'.$kind.'/'.basename($imagePath);
    }

    /** Иллюстрация экспоната без своей картинки (портрет автора, обложка, прибор) — только карточка и музей. */
    public function illustrationUrl(): ?string
    {
        $path = $this->illustration['path'] ?? null;

        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** Подпись под иллюстрацией: «Автор — …» у портрета, иначе пусто. */
    public function illustrationCaption(): string
    {
        $ill = $this->illustration ?? [];

        return ($ill['role'] ?? null) === 'author' && !empty($ill['person']) ? 'Автор — '.$ill['person'] : '';
    }

    /** Картинка для рамки в музее и плиток: своя, иллюстрация, обложка отрывка или постер фильма. */
    public function wallUrl(): ?string
    {
        $media = array_filter([$this->audio[0]['cover'] ?? null, $this->video[0]['poster'] ?? null]);

        return $this->frameUrl() ?? $this->illustrationUrl()
            ?? ($media ? Storage::disk('public')->url(reset($media)) : null);
    }

    /** Квадратная копия для рамок; если её нет — полная картинка. */
    public function frameUrl(): ?string
    {
        if (!$this->image_path) {
            return null;
        }
        $path = self::thumbPathFor($this->image_path);

        return Storage::disk('public')->exists($path) ? Storage::disk('public')->url($path) : $this->imageUrl();
    }
}
