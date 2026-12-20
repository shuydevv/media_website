<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/** Ролик «Тикток» для чата трансляции (App\Service\LiveChat\Clips). */
class ChatClip extends Model
{
    public const PROCESSING = 'processing';

    public const READY = 'ready';

    public const FAILED = 'failed';

    protected $fillable = ['title', 'category', 'status', 'error', 'source_path', 'file_path', 'poster_path', 'bytes', 'duration', 'ratio', 'is_active'];

    protected $casts = ['is_active' => 'boolean', 'duration' => 'float', 'ratio' => 'float', 'bytes' => 'integer'];

    public function rounds()
    {
        return $this->hasMany(ChatClipRound::class, 'clip_id');
    }

    /** Может выпасть ученикам: сжат, включён и лежит в категории. */
    public function scopeAvailable($q)
    {
        return $q->where('status', self::READY)->where('is_active', true)->whereNotNull('category');
    }

    public function src(): ?string
    {
        return $this->file_path ? Storage::disk('public')->url($this->file_path) : null;
    }

    public function poster(): ?string
    {
        return $this->poster_path ? Storage::disk('public')->url($this->poster_path) : null;
    }

    /** То, что видит браузер. Название ролика — только для админки. */
    public function toClient(): array
    {
        return ['id' => $this->id, 'r' => $this->ratio ?: 0.5625, 'src' => $this->src(), 'poster' => $this->poster()];
    }
}
