<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Webhook бота воронки (App\Http\Controllers\Telegram\WebhookController) —
// здесь, а не в web.php: в web-группе каждый апдейт заводил бы строку в
// таблице sessions (SESSION_DRIVER=database). Подлинность — секрет в
// заголовке, не CSRF. Общий лимит api (60/мин с IP) снят: все апдейты идут
// с нескольких IP самого Telegram, и на всплеске трафика из рекламы он
// начал бы отвечать боту 429. {bot} — ключ TelegramBots; без него — бот
// воронки (его webhook зарегистрирован на адрес без ключа).
Route::post('/telegram/webhook/{bot?}', \App\Http\Controllers\Telegram\WebhookController::class)
    ->where('bot', '[a-z]+')
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->name('telegram.webhook');

// Webhook мессенджера Авито (App\Http\Controllers\Avito\WebhookController) →
// тема «🛒 Авито». Подписи у Авито нет — секрет в адресе; подписка —
// `php artisan avito:webhook`. Общий лимит api снят, как у Telegram.
Route::post('/avito/webhook/{secret}', \App\Http\Controllers\Avito\WebhookController::class)
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->name('avito.webhook');

// Чат трансляций (App\Http\Controllers\LiveChat\FeedController): опрос раз в
// 2 секунды с каждой открытой страницы урока — здесь, без сессии (иначе строка
// sessions на каждый опрос); кто спрашивает — по подписанному ключу ?k=.
// Общий лимит api (60/мин с IP) снят: ученики из одной сети делят IP.
Route::prefix('live-chat/{lesson}')->whereNumber('lesson')
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->controller(\App\Http\Controllers\LiveChat\FeedController::class)
    ->name('live-chat.')
    ->group(function () {
        Route::get('/feed', 'feed')->name('feed');
        Route::get('/older', 'older')->name('older');
        Route::get('/thread', 'thread')->name('thread');
        Route::get('/reactors', 'reactors')->name('reactors');
        Route::get('/stats', 'stats')->name('stats');
        Route::get('/replay', 'replay')->name('replay');
    });

// Уведомления Kinescope об эфире → чат трансляции открывается/закрывается сам.
Route::post('/kinescope/webhook/{secret}', \App\Http\Controllers\LiveChat\KinescopeWebhookController::class)
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->name('kinescope.webhook');

// Заявки с других моих сайтов (App\Http\Controllers\InboundLeadController):
// шлют из браузера с чужого домена — поэтому здесь, без CSRF; CORS для api/*
// открыт в config/cors.php. Сайт узнаётся по ключу из config/inbound_leads.php.
Route::post('/inbound-lead', [\App\Http\Controllers\InboundLeadController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('inbound-lead.store');

// HTTP-уведомления ЮKassa (App\Http\Controllers\Payments\YooKassaWebhookController):
// подписи нет — проверка IP + статус всегда перезапрашивается в API.
Route::post('/yookassa/webhook', \App\Http\Controllers\Payments\YooKassaWebhookController::class)
    ->middleware('feature:payments')
    ->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class.':api')
    ->name('yookassa.webhook');
