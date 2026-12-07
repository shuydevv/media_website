<?php

namespace App\Support;

use App\Models\User;

/**
 * Тема оформления пользователя: 'auto' | 'light' | 'dark'.
 * Сама смена темы — в браузере (partials/theme-head, класс theme-dark на
 * <html> до отрисовки); сервер только сообщает выбор и часы «Авто».
 */
class Theme
{
    public const CHOICES = ['auto', 'light', 'dark'];

    public static function available(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return match (config('theme.rollout')) {
            'all' => true,
            // Админ, вошедший под учеником, — тоже админ: кабинет ученика
            // смотрят именно так (вход под учеником в админке).
            'admins' => $user->isAdmin() || self::impersonating(),
            default => false,
        };
    }

    public static function for(?User $user): string
    {
        if (!self::available($user)) {
            return 'light';
        }

        // Под учеником выбор админа живёт в его сессии, настройку ученика
        // не трогаем (см. ThemeController).
        $choice = self::impersonating() ? (session('theme_preview') ?? $user->theme) : $user->theme;

        return in_array($choice, ['light', 'dark'], true) ? $choice : 'auto';
    }

    public static function impersonating(): bool
    {
        return app()->bound('session') && session()->has('impersonator_id');
    }
}
