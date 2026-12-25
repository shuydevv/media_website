<?php

namespace App\Console\Commands;

use App\Models\Course;
use App\Models\CourseUser;
use App\Models\User;
use App\Service\EnrollmentService;
use App\Service\Payments\Tariffs;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Тестовый профиль для проверяющих ЮKassa. Это демо-ученик (не виден в CRM,
 * не пишет в чаты, не получает уведомлений), которому страница /student/pay
 * открыта и до включения оплаты (OnlinePayments::enabledFor()). Курсы — «не
 * оплачены»: видна цена и кнопка, а уроки (там записи с учениками) закрыты.
 * Повторный запуск возвращает профиль в это состояние.
 */
class CreateYooKassaReviewer extends Command
{
    protected $signature = 'yookassa:reviewer
        {--course=* : Номер курса, один или два: --course=3 --course=5 (цены — config/legal.php)}
        {--password= : Пароль; не указан при создании — придумаем и покажем}
        {--delete : Удалить профиль после проверки}';

    protected $description = 'Тестовый профиль для проверки сайта ЮKassa: курсы с ценами на странице оплаты';

    public function handle(EnrollmentService $enroll, Tariffs $tariffs): int
    {
        $login = (string) config('yookassa.reviewer_login');
        $user = User::where('email', $login)->first();

        if ($user && ! $user->is_demo) {
            $this->error("{$login} — настоящий аккаунт, тестовый профиль из него не делаю.");

            return self::FAILURE;
        }

        if ($this->option('delete')) {
            $user?->delete();
            $this->info($user ? "Удалён: {$login}." : 'Профиля и не было.');

            return self::SUCCESS;
        }

        $ids = array_values(array_unique($this->option('course')));
        $price = config('legal.prices')[count($ids)] ?? null;
        if ($price === null || Course::whereIn('id', $ids)->count() !== count($ids)) {
            $this->error('Укажите один или два курса по номеру: --course=3 --course=5');
            $this->table(['id', 'Курс'], Course::orderBy('id')->get(['id', 'title'])->toArray());

            return self::FAILURE;
        }

        $password = (string) $this->option('password');
        if (! $user && $password === '') {
            $password = Str::random(12);
        }

        $user ??= new User();
        $user->forceFill([
            'name' => 'Тестовый ученик',
            'email' => $login,
            'role' => User::ROLE_READER,
            'is_demo' => true,
            'profile_completed_at' => $user->profile_completed_at ?? now(),
        ]);
        if ($password !== '') {
            $user->password = Hash::make($password);
        }
        $user->save();

        CourseUser::where('user_id', $user->id)->whereNotIn('course_id', $ids)->delete();
        foreach ($ids as $courseId) {
            $enroll->enrollUser($user, Course::findOrFail($courseId), ['source' => 'manual']);
            CourseUser::where('user_id', $user->id)->where('course_id', $courseId)->firstOrFail()->forceFill([
                'billing_interval_days' => 30,
                'next_payment_due_at' => now()->subDay(),
                'promised_payment_used_at' => null,
                'promised_payment_expires_at' => null,
            ])->save();
        }
        // Два курса — один тариф-пакет: одна кнопка на общую сумму.
        $tariffs->save($user, $ids, $price * 100);

        $this->info('Готово. Данные для ЮKassa:');
        $this->line('Вход: '.route('login'));
        $this->line("Логин: {$login}");
        $this->line('Пароль: '.($password !== '' ? $password : '(прежний)'));
        $this->line('Страница оплаты: '.route('student.pay.show'));

        return self::SUCCESS;
    }
}
