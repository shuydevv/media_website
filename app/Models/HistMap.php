<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Карта тренажёра карт (заливка — MapImporter, руками не правится). */
class HistMap extends Model
{
    protected $guarded = [];

    protected $casts = ['data' => 'array', 'is_active' => 'boolean'];

    public function scopeActive(Builder $q): Builder
    {
        return $q->where('is_active', true);
    }

    public function imageUrl(): ?string
    {
        return $this->image_path ? Storage::disk('public')->url($this->image_path) : null;
    }

    public static function fileUrl(?string $path): ?string
    {
        return $path ? Storage::disk('public')->url($path) : null;
    }

    /** Подписи с точками на карте. */
    public function points(): array
    {
        return array_values(array_filter($this->data['points'] ?? [], fn ($p) => !empty($p['spots'])));
    }
}
