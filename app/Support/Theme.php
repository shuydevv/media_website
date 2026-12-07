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
            'admins' => $user->isAdmin(),
            default => false,
        };
    }

    public static function for(?User $user): string
    {
        if (!self::available($user)) {
            return 'light';
        }

        return in_array($user->theme, ['light', 'dark'], true) ? $user->theme : 'auto';
    }
}
