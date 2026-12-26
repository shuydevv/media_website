<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Service\Payments\PayLink;

/** «Новая ссылка» на оплату: прежняя перестаёт работать (отправили не тому). */
class PayLinkController extends Controller
{
    public function store(User $user)
    {
        abort_unless($user->isStudent(), 422);
        PayLink::renew($user);

        return back()->with('success', 'Новая ссылка на оплату готова, старая больше не работает.');
    }
}
