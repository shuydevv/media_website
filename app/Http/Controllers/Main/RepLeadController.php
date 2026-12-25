<?php

namespace App\Http\Controllers\Main;

use App\Http\Controllers\Controller;
use App\Jobs\Telegram\SendInboundLead;
use App\Models\InboundLead;
use Illuminate\Http\Request;

/**
 * Заявки с /rep: класс, мессенджер, контакт → inbound_leads (site = rep) →
 * тема «🌐 Заявки — p-ege.ru/rep» в админ-группе бота (SendInboundLead).
 */
class RepLeadController extends Controller
{
    public function __invoke(Request $request)
    {
        // Ловушка для ботов: делаем вид, что всё прошло.
        if (filled($request->input('website'))) {
            return redirect()->route('rep.thanks');
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'], // форма кладёт сюда класс
            'contact_method' => ['nullable', 'string', 'max:50'],
            'contact' => ['required', 'string', 'max:100'],
            'source' => ['nullable', 'string', 'max:100'],
        ], [
            'name.required' => 'Заявка не отправлена: выберите класс',
            'contact.required' => 'Заявка не отправлена: укажите телефон или Telegram',
        ]);

        $lead = InboundLead::create([
            'site' => 'rep',
            'form' => $data['source'] ?? null,
            'name' => $data['name'],
            'method' => $data['contact_method'] ?? null,
            'contact' => $data['contact'],
        ]);

        SendInboundLead::dispatch($lead->id)->onQueue(config('telegram_funnel.queue'));

        return redirect()->route('rep.thanks');
    }
}
