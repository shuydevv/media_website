<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Service\FishFoodService;
use Illuminate\Http\Request;

class FishController extends Controller
{
    public function feed(Request $request, FishFoodService $fish)
    {
        $user = $request->user();
        $result = $fish->feed($user);
        if ($result['fed'] > 0) {
            // Рыба сегодня сыта — реплики «покорми меня» до завтра не будет.
            app(\App\Service\Trainers\FishSpeech::class)->markFed($user);
        }

        $fishLevel = $fish->levelFor((int) $user->fish_total_fed);
        $fishProgress = $fish->progressFor((int) $user->fish_total_fed);
        $fishBalance = (int) $user->fish_corm_balance;
        $fishName = $user->fish_name ?: $fish->levelName($fishLevel, $user->fish_career);

        $html = view('student.partials.fish-card', compact('fishLevel', 'fishProgress', 'fishBalance', 'fishName'))->render()
            // Значки сытости на квадрате с рыбой — вне #fish-card, приходят
            // OOB-свапом в том же ответе.
            .view('student.partials.fish-hud', ['hudOob' => true])->render();

        if ($this->isHtmx($request)) {
            $response = response($html);

            // Не общий 'toast' (он всплывает по центру экрана) — левел-ап
            // должен привлекать внимание к самому маскоту, не отвлекать в
            // сторону. Отдельное событие ловит выделенный обработчик в
            // dashboard.blade.php, который рисует ВАУ-анимацию и баннер прямо
            // в рамке маскота.
            //
            // Картинки нового уровня передаются в детали события, а не через
            // отдельный OOB-свап #fish-mascot-img: OOB подменяет DOM-узел
            // мгновенно и никак не согласован по времени с запуском JS-
            // обработчика триггера — картинка успевала смениться раньше, чем
            // начиналась анимация, поэтому появление выглядело мгновенным.
            // Теперь один и тот же узел живёт всё время, а src меняет сам
            // GSAP-таймлайн ровно в момент, когда картинка уже скрыта
            // (scale:0) — подмена невидима, дальше её проявляет анимация.
            if ($result['leveled_up']) {
                $response->headers->set('HX-Trigger', json_encode([
                    'fish-level-up' => [
                        // Номер — для значка уровня на углу маскота (он вне
                        // #fish-card и htmx-свапом не обновляется).
                        'level' => $fishLevel,
                        'defaultSrc' => $fish->restingImageUrl($user, $fishLevel),
                        'eatingSrc' => $fish->mascotImageUrl($fishLevel, 'eating', $user->fish_career),
                        // Стал выпускником — после анимации откроется окно
                        // выбора профессии (student/partials/fish-career-modal).
                        'chooseCareer' => $fish->needsCareerChoice($user),
                    ],
                ]));
            }

            return $response;
        }

        return redirect()->route('student.dashboard');
    }

    /**
     * Выбор профессии акулы (окно на дашборде) и смена (профиль). Цена и
     * проверки — в FishFoodService::chooseCareer(): первый выбор бесплатный,
     * смена за корм. Обычная форма, не htmx: после выбора страница
     * перерисовывается целиком — новая акула везде (маскот, карточка, шкала).
     */
    public function chooseCareer(Request $request, FishFoodService $fish)
    {
        $data = $request->validate([
            'career' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys($fish->careers()))],
        ]);

        $label = $fish->careers()[$data['career']]['label'];

        return match ($fish->chooseCareer($request->user(), $data['career'])) {
            'chosen', 'changed' => back()
                ->with('success', 'Профессия выбрана: '.$label.'.')
                // Дашборд по этому флагу показывает баннер в рамке маскота.
                ->with('fish_career_chosen', $label),
            'same' => back()->with('success', 'Эта профессия уже выбрана.'),
            'insufficient' => back()->withErrors(['career' => 'Не хватает корма: смена профессии стоит '.config('fish.career_change_price').'.']),
            default => back()->withErrors(['career' => 'Профессию можно выбрать, когда акула станет выпускником.']),
        };
    }

    private function isHtmx(Request $request): bool
    {
        return $request->header('HX-Request') === 'true';
    }
}
