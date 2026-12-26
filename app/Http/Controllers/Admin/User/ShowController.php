<?php

namespace App\Http\Controllers\Admin\User;

use App\Http\Controllers\Controller;
use App\Models\CourseUser;
use App\Models\OnlinePayment;
use App\Models\StudentTariff;
use App\Models\User;
use App\Service\Payments\PayLink;
use App\Service\Payments\StudentPricing;
use App\Service\StudentReport;

class ShowController extends Controller
{
    /**
     * Страница ученика — отчёт о прогрессе для преподавателя (см.
     * StudentReport). Оплаты и доступ здесь больше не редактируются: это
     * делается в /admin/crm (Admin\Crm\AccessController), блок "Оплата
     * курсов" дублировал его вторым, расходящимся способом записать платёж.
     * Здесь — только цена ученика для онлайн-оплаты (тариф) и ссылка для
     * родителя (блок «Родителям и оплата»).
     */
    public function __invoke(User $user, StudentReport $report, StudentPricing $pricing)
    {
        $billing = null;
        if ($user->isStudent()) {
            $enrollments = CourseUser::where('user_id', $user->id)
                ->whereIn('status', ['active', 'suspended'])
                ->with('course:id,title,price_cents')
                ->get()
                ->filter(fn ($p) => $p->course)
                ->values();

            $billing = [
                'payUrl' => PayLink::url($user),
                'enrollments' => $enrollments,
                'tariffs' => StudentTariff::where('user_id', $user->id)->with('enrollments.course:id,title')->get()
                    ->filter(fn ($t) => $t->enrollments->isNotEmpty())->values(),
                'ownUnpriced' => $pricing->unpriced($user),
                'wrongPeriod' => $pricing->wrongPeriod(),
                'othersUnpriced' => $pricing->unpriced()->reject(fn ($r) => $r['user']->is($user)),
                'onlinePayments' => OnlinePayment::where('user_id', $user->id)->latest('id')->limit(5)->get(),
            ];
        }

        return view('admin.users.show', [
            'user' => $user,
            'report' => $report->build($user),
            'billing' => $billing,
        ]);
    }
}
