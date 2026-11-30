<?php
namespace App\Http\Controllers\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Onboarding\ProfileRequest;
use Illuminate\Support\Facades\Hash;

class ProfileController extends Controller
{
public function show() {
    $user = auth()->user();

    return view('onboarding.profile', compact('user'));
}

    public function save(ProfileRequest $request) {
        $user = auth()->user();

        $data = $request->validated();

        // Сначала заливаем остальные поля...
        $user->fill(collect($data)->except(['password','password_confirmation'])->toArray());

        // ...а пароль пишем хэшем
        $user->password = Hash::make($data['password']);

        if (!$user->locale) {
            $user->locale = app()->getLocale();
        }
        // Часовой пояс выбран в анкете — всплывающее окно «у вас другой
        // пояс?» (partials/timezone-prompt) этому ученику уже не нужно.
        if ($request->filled('timezone')) {
            $user->timezone = $request->input('timezone');
            $user->timezone_confirmed_at = now();
        }

        // Гейт EnsureProfileCompleted пускает дальше по этому полю — именно
        // здесь ученик впервые задаёт свой пароль, ключевой момент "теперь
        // это настоящий аккаунт, а не приглашение".
        if (!$user->profile_completed_at) {
            $user->profile_completed_at = now();
        }

        $user->save();

        return redirect()->route('student.dashboard')->with('success', 'Профиль сохранён!');
    }
}
