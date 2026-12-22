<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Книга библиотеки — тема с главами из карточек. Содержание — из docs/library (library:import). */
class LibraryBook extends Model
{
    public const DRAFT = 'draft';

    public const PUBLISHED = 'published';

    protected $fillable = ['subject', 'key', 'title', 'subtitle', 'emoji', 'section', 'position', 'content', 'status'];

    protected $attributes = ['status' => self::DRAFT];

    protected $casts = ['content' => 'array'];

    public function isPublished(): bool
    {
        return $this->status === self::PUBLISHED;
    }

    /** @return array<int, array> */
    public function chapters(): array
    {
        return $this->content['chapters'] ?? [];
    }

    public function chapter(string $key): ?array
    {
        foreach ($this->chapters() as $chapter) {
            if ($chapter['key'] === $key) {
                return $chapter;
            }
        }

        return null;
    }

    /** Шаг любой главы по ключу (карточка или вопрос). */
    public function step(string $key): ?array
    {
        foreach ($this->chapters() as $chapter) {
            foreach ($chapter['steps'] as $step) {
                if ($step['key'] === $key) {
                    return $step;
                }
            }
        }

        return null;
    }
}
