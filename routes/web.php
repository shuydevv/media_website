<?php

use App\Http\Controllers\Admin\Course\IndexController;
use App\Http\Controllers\Admin\Course\ShowController;
use App\Http\Controllers\Admin\Lesson\LessonByCourseController;
use App\Http\Controllers\Admin\Promo\PromoCodeController;
use App\Http\Controllers\Checkout\CourseCheckoutController;
use App\Http\Controllers\Mentor\ReviewAiController;
use App\Http\Controllers\Mentor\SubmissionController as MentorSubmissionController;
use App\Http\Controllers\Promo\RedeemController;
use App\Http\Controllers\Student\DashboardController;
use App\Http\Controllers\Student\LessonController as StudentLessonController;
use App\Http\Controllers\Student\SubmissionController;
use App\Http\Controllers\Student\SubmissionController as StudentSubmissionController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

// --- Mentor/Admin: проверка письменной части ---
// use App\Http\Controllers\Mentor\SubmissionReviewController;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "web" middleware group. Make something great!
|
*/

// Health-check для deploy.sh (Laravel 10 не даёт /up из коробки, в отличие от 11+)
Route::get('/up', fn () => response('OK', 200));

Route::group(['namespace' => 'App\Http\Controllers\Main'], function () {
    Route::get('/', 'IndexController')->name('index');
    Route::get('/rep', 'RepController')->name('main.rep');
    // Старый адрес: ссылки в рекламе и поиске; метки (utm) сохраняем.
    Route::get('/repetitor', fn () => redirect()->route('main.rep', request()->query(), 301));
    // Документы для ЮKassa и форм заявок; реквизиты — config/legal.php.
    Route::view('/rep/offer', 'legal.offer')->name('rep.offer');
    Route::view('/rep/privacy', 'legal.privacy')->name('rep.privacy');
    Route::view('/rep/consent', 'legal.consent')->name('rep.consent');
    Route::view('/rep/ads', 'legal.ads')->name('rep.ads');
    Route::view('/rep/thanks', 'main.rep-thanks')->name('rep.thanks');
    Route::post('/rep/lead', 'RepLeadController')->middleware('throttle:10,1')->name('rep.lead');
    Route::get('/author', 'AuthorController')->name('main.author');
    // Route::get('/shpargalki', 'ShpargalkiController')->name('main.shpargalki');

    // Пробные уроки — публичные, без входа (список — в самом контроллере).
    Route::get('/trial/{slug}', 'TrialLessonController')->name('main.trial');
});

// Персональная ссылка на урок из бота воронки (App\Service\Telegram\FunnelBot):
// засчитывает открытие и редиректит. Webhook самого бота — в routes/api.php.
Route::get('/go/{token}/{lesson}', \App\Http\Controllers\Telegram\LessonLinkController::class)
    ->where(['token' => '[A-Za-z0-9]+', 'lesson' => '[a-z]+'])
    ->name('telegram.lesson-link');
// Оценка под видео и отметки плеера на странице пробного урока — только
// для пришедших из бота (cookie персональной ссылки).
Route::post('/trial/{slug}/rate', [\App\Http\Controllers\Telegram\TrialFeedbackController::class, 'rate'])
    ->middleware('throttle:30,1')
    ->name('telegram.trial.rate');
Route::post('/trial/{slug}/progress', [\App\Http\Controllers\Telegram\TrialFeedbackController::class, 'progress'])
    ->middleware('throttle:20,1')
    ->name('telegram.trial.progress');

// Диагностика по обществознанию — Mini App бота diag (ТЗ — docs/diagnostic/).
// Без входа: кто проходит — по подписи Telegram или cookie персональной
// ссылки (Diagnostic\DiagnosticController).
Route::group(['prefix' => 'diag'], function () {
    $c = \App\Http\Controllers\Diagnostic\DiagnosticController::class;
    Route::get('/', [$c, 'page'])->name('diag.page');
    Route::get('/go/{token}', [$c, 'link'])->where('token', '[A-Za-z0-9]+')->name('diag.link');
    Route::group(['prefix' => 'api', 'middleware' => 'throttle:120,1'], function () use ($c) {
        Route::post('/session', [$c, 'session'])->name('diag.session');
        Route::post('/profile', [$c, 'profile'])->name('diag.profile');
        Route::post('/level', [$c, 'level'])->name('diag.level');
        Route::post('/answer', [$c, 'answer'])->name('diag.answer');
        Route::post('/target', [$c, 'target'])->name('diag.target');
        Route::post('/improve', [$c, 'improve'])->name('diag.improve');
        Route::post('/restart', [$c, 'restart'])->name('diag.restart');
    });
    Route::post('/api/log', [$c, 'clientError'])->middleware('throttle:20,1')->name('diag.log');
});
Route::group(['namespace' => 'App\Http\Controllers\Post', 'prefix' => 'posts'], function () {
    Route::get('/', 'IndexController')->name('post.index');
    Route::get('/{post:path}', 'ShowController')->name('post.show');
});

// Планы ЕГЭ по обществознанию — посты с тегом «Планы» (Post::PLAN_TAG).
Route::group(['namespace' => 'App\Http\Controllers\Plan', 'prefix' => 'plans'], function () {
    Route::get('/', 'IndexController')->name('plan.index');
    Route::get('/{post:path}', 'ShowController')->name('plan.show');
});

Route::group(['namespace' => 'App\Http\Controllers\Exercise', 'prefix' => 'exercises'], function () {
    Route::get('/', 'IndexController')->name('exercise.index');
    Route::get('/{exercise}', 'ShowController')->name('exercise.show');
});

// Route::group(['namespace' => 'App\Http\Controllers\Course', 'prefix' => 'courses'], function() {
//     Route::get('/', 'IndexController')->name('post.index');
//     Route::get('/{post:path}', 'ShowController')->name('post.show');
// });

Route::group(['namespace' => 'App\Http\Controllers\Shpargalka', 'prefix' => 'materials'], function () {
    Route::get('/', 'IndexController')->name('shpargalka.index');
    Route::get('/{shpargalka}', 'ShowController')->name('shpargalka.show');
});
Route::group(['namespace' => 'App\Http\Controllers\Admin', 'prefix' => 'admin',
    'middleware' => ['auth', 'admin', 'verified']], function () {
        Route::group(['namespace' => 'Main'], function () {
            Route::get('/', 'IndexController')->name('main.index');
        });

        Route::group(['namespace' => 'Course', 'prefix' => 'courses'], function () {
            Route::get('/', 'IndexController')->name('admin.courses.index');
            Route::get('/create', 'CreateController')->name('admin.courses.create');
            Route::post('/store', 'StoreController')->name('admin.courses.store');
            Route::get('/{course}', 'ShowController')->name('admin.courses.show');
            Route::get('/{course}/edit', 'EditController')->name('admin.courses.edit');
            Route::patch('/{course}', 'UpdateController')->name('admin.courses.update');
            Route::delete('/{course}', 'DestroyController')->name('admin.courses.destroy');

        });

        Route::group(['namespace' => 'Session', 'prefix' => 'sessions'], function () {
            Route::get('/', 'IndexController')->name('admin.sessions.index');
            Route::get('/create', 'CreateController')->name('admin.sessions.create');
            Route::post('/store', 'StoreController')->name('admin.sessions.store');
            Route::get('{session}/edit', 'EditController')->name('admin.sessions.edit');
            Route::put('{session}', 'UpdateController')->name('admin.sessions.update');
            Route::delete('{session}', 'DestroyController')->name('admin.sessions.destroy');
        });

        // Реакции чата трансляций: стандартные (Noto) и свои. Не удаляются —
        // выключаются, иначе пропали бы с уже отреагированных сообщений.
        Route::group(['namespace' => 'ChatReaction', 'prefix' => 'chat-reactions'], function () {
            Route::get('/', 'IndexController')->name('admin.chat-reactions.index');
            Route::post('/', 'StoreController')->name('admin.chat-reactions.store');
            Route::post('/sort', 'SortController')->name('admin.chat-reactions.sort');
            Route::patch('/{reaction}', 'UpdateController')->name('admin.chat-reactions.update');
        });

        // Ролики «Тикток» для чата трансляций: файл приходит кусками (upload).
        Route::group(['namespace' => 'ChatClip', 'prefix' => 'chat-clips'], function () {
            Route::get('/', 'IndexController')->name('admin.chat-clips.index');
            Route::post('/upload', 'UploadController')->name('admin.chat-clips.upload');
            Route::patch('/category', 'RenameCategoryController')->name('admin.chat-clips.category'); // раньше /{clip}
            Route::patch('/{clip}', 'UpdateController')->name('admin.chat-clips.update');
            Route::post('/{clip}/retry', 'RetryController')->name('admin.chat-clips.retry');
            Route::delete('/{clip}', 'DestroyController')->name('admin.chat-clips.destroy');
        });

        Route::group(['namespace' => 'Lesson', 'prefix' => 'lessons'], function () {
            Route::get('/', 'IndexController')->name('admin.lessons.index');
            Route::get('/create', 'CreateController')->name('admin.lessons.create');
            Route::post('/', 'StoreController')->name('admin.lessons.store');
            Route::get('/{lesson}/edit', 'EditController')->name('admin.lessons.edit');
            Route::post('/{lesson}/guest-link', 'GuestLinkController')->name('admin.lessons.guest-link');
            Route::put('/{lesson}', 'UpdateController')->name('admin.lessons.update');
            Route::delete('/{lesson}', 'DestroyController')->name('admin.lessons.destroy');
        });
        // });

        Route::group(['namespace' => 'Homework', 'prefix' => 'homeworks'], function () {
            Route::get('/', 'IndexController')->name('admin.homeworks.index');
            Route::get('create', 'CreateController')->name('admin.homeworks.create');
            // Массовая загрузка через JSON-файл — до /{homework}, тот же повод,
            // что и у create выше.
            Route::get('import', 'ImportController@create')->name('admin.homeworks.import');
            Route::post('import', 'ImportController@store')->name('admin.homeworks.import.store');
            Route::get('import/example', 'ImportController@example')->name('admin.homeworks.import.example');
            Route::get('{homework}/edit', 'EditController')->name('admin.homeworks.edit');
            Route::get('/{homework}', 'ShowController')->name('admin.homeworks.show');
            Route::post('/', 'StoreController')->name('admin.homeworks.store');
            Route::put('/{homework}', 'UpdateController')->name('admin.homeworks.update');
            Route::delete('/{homework}', 'DestroyController')->name('admin.homeworks.destroy');
            Route::post('/{homework}/duplicate', 'DuplicateController')->name('admin.homeworks.duplicate');

            // Точечное открытие домашки ученику, который записался на курс
            // позже, чем прошёл её урок (см. Homework::isLessonBeforeEnrollment()).
            Route::post('/{homework}/unlocks', 'Unlock\StoreController')->name('admin.homeworks.unlocks.store');
            Route::delete('/{homework}/unlocks/{user}', 'Unlock\DestroyController')->name('admin.homeworks.unlocks.destroy');

            // Обнулить попытки конкретного ученика по этой домашке (удаляет
            // его Submission, включая незавершённую, если есть).
            Route::delete('/{homework}/students/{user}/attempts', 'Attempts\DestroyController')->name('admin.homeworks.attempts.reset');
        });

        Route::group(['namespace' => 'Announcement', 'prefix' => 'announcements'], function () {
            Route::get('/', 'IndexController')->name('admin.announcements.index');
            Route::get('/create', 'CreateController')->name('admin.announcements.create');
            Route::post('/store', 'StoreController')->name('admin.announcements.store');
            Route::patch('/{announcement}/deactivate', 'DeactivateController')->name('admin.announcements.deactivate');
            Route::delete('/{announcement}', 'DestroyController')->name('admin.announcements.destroy');
        });

        Route::get('/api/courses/{course}/sessions', [\App\Http\Controllers\Admin\Session\ApiController::class, 'sessionsByCourse']);

        Route::group(['namespace' => 'Category', 'prefix' => 'categories'], function () {
            Route::get('/', 'IndexController')->name('admin.category.index');
            Route::get('/create', 'CreateController')->name('admin.category.create');
            Route::post('/store', 'StoreController')->name('admin.category.store');
            Route::get('/{category}', 'ShowController')->name('admin.category.show');
            Route::get('/{category}/edit', 'EditController')->name('admin.category.edit');
            Route::patch('/{category}', 'UpdateController')->name('admin.category.update');
            Route::delete('/{category}', 'DeleteController')->name('admin.category.delete');
            // Route::get('/store', 'IndexController')->name('category.index');
        });

        Route::group(['namespace' => 'Section', 'prefix' => 'sections'], function () {
            Route::get('/', 'IndexController')->name('admin.section.index');
            Route::get('/create', 'CreateController')->name('admin.section.create');
            Route::post('/store', 'StoreController')->name('admin.section.store');
            Route::get('/{section}', 'ShowController')->name('admin.section.show');
            Route::get('/{section}/edit', 'EditController')->name('admin.section.edit');
            Route::patch('/{section}', 'UpdateController')->name('admin.section.update');
            Route::delete('/{section}', 'DeleteController')->name('admin.section.delete');
            // Route::get('/store', 'IndexController')->name('category.index');
        });

        Route::group(['namespace' => 'Topic', 'prefix' => 'topics'], function () {
            Route::get('/', 'IndexController')->name('admin.topic.index');
            Route::get('/create', 'CreateController')->name('admin.topic.create');
            Route::post('/store', 'StoreController')->name('admin.topic.store');
            Route::get('/{topic}', 'ShowController')->name('admin.topic.show');
            Route::get('/{topic}/edit', 'EditController')->name('admin.topic.edit');
            Route::patch('/{topic}', 'UpdateController')->name('admin.topic.update');
            Route::delete('/{topic}', 'DeleteController')->name('admin.topic.delete');
            // Route::get('/store', 'IndexController')->name('category.index');
        });
        Route::group(['namespace' => 'Shpargalka', 'prefix' => 'shpargalki'], function () {
            Route::get('/', 'IndexController')->name('admin.shpargalka.index');
            Route::get('/create', 'CreateController')->name('admin.shpargalka.create');
            Route::post('/store', 'StoreController')->name('admin.shpargalka.store');
            Route::get('/{shpargalka}', 'ShowController')->name('admin.shpargalka.show');
            Route::get('/{shpargalka}/edit', 'EditController')->name('admin.shpargalka.edit');
            Route::patch('/{shpargalka}', 'UpdateController')->name('admin.shpargalka.update');
            Route::delete('/{shpargalka}', 'DeleteController')->name('admin.shpargalka.delete');

        });

        Route::group(['namespace' => 'Tag', 'prefix' => 'tags'], function () {
            Route::get('/', 'IndexController')->name('admin.tag.index');
            Route::get('/create', 'CreateController')->name('admin.tag.create');
            Route::post('/store', 'StoreController')->name('admin.tag.store');
            Route::get('/{tag}', 'ShowController')->name('admin.tag.show');
            Route::get('/{tag}/edit', 'EditController')->name('admin.tag.edit');
            Route::patch('/{tag}', 'UpdateController')->name('admin.tag.update');
            Route::delete('/{tag}', 'DeleteController')->name('admin.tag.delete');
        });

        Route::group(['namespace' => 'Post', 'prefix' => 'posts'], function () {
            Route::get('/', 'IndexController')->name('admin.post.index');
            Route::get('/create', 'CreateController')->name('admin.post.create');
            Route::post('/store', 'StoreController')->name('admin.post.store');
            Route::get('/{post}', 'ShowController')->name('admin.post.show');
            Route::get('/{post}/edit', 'EditController')->name('admin.post.edit');
            Route::patch('/{post}', 'UpdateController')->name('admin.post.update');
            Route::delete('/{post}', 'DeleteController')->name('admin.post.delete');
        });

        Route::group(['namespace' => 'Exercise', 'prefix' => 'exercises'], function () {
            Route::get('/', 'IndexController')->name('admin.exercise.index');
            Route::get('/create', 'CreateController')->name('admin.exercise.create');
            Route::post('/store', 'StoreController')->name('admin.exercise.store');
            Route::get('/{exercise}', 'ShowController')->name('admin.exercise.show');
            Route::get('/{exercise}/edit', 'EditController')->name('admin.exercise.edit');
            Route::patch('/{exercise}', 'UpdateController')->name('admin.exercise.update');
            Route::delete('/{exercise}', 'DeleteController')->name('admin.exercise.delete');
        });

        Route::group(['namespace' => 'User', 'prefix' => 'users'], function () {
            Route::get('/', 'IndexController')->name('admin.user.index');
            Route::get('/create', 'CreateController')->name('admin.user.create');
            Route::post('/store', 'StoreController')->name('admin.user.store');
            // До '/{user}' — иначе роутер примет 'bots' за значение параметра.
            Route::get('/bots/preview', 'BotsPreviewController')->name('admin.user.bots.preview');
            Route::delete('/bots', 'BotsDestroyController')->name('admin.user.bots.destroy');
            Route::get('/{user}', 'ShowController')->name('admin.user.show');
            Route::get('/{user}/edit', 'EditController')->name('admin.user.edit');
            Route::patch('/{user}', 'UpdateController')->name('admin.user.update');
            Route::delete('/{user}', 'DeleteController')->name('admin.user.delete');
            Route::post('/{user}/invite', 'InviteController')->name('admin.user.invite');
            Route::post('/{user}/impersonate', 'ImpersonateController')->name('admin.user.impersonate');

            // Отчёт по ученику (см. ShowController/StudentReport): цель по
            // курсу и журнал обратной связи.
            Route::patch('/{user}/courses/{course}/goal', 'GoalController')->name('admin.user.goal.update');
            Route::post('/{user}/feedback', 'Feedback\StoreController')->name('admin.user.feedback.store');
            Route::delete('/{user}/feedback/{feedback}', 'Feedback\DestroyController')->name('admin.user.feedback.destroy');

            // Ссылка для родителя; пока раздел выключен (config/features.php) — 404.
            Route::post('/{user}/parent-link', 'ParentLinkController@store')->middleware('feature:parent_page')->name('admin.user.parent-link.store');
            Route::delete('/{user}/parent-link', 'ParentLinkController@destroy')->middleware('feature:parent_page')->name('admin.user.parent-link.destroy');
            Route::post('/{user}/pay-link', 'PayLinkController@store')->middleware('feature:payments')->name('admin.user.pay-link.store');
            // Цены админ заводит и до включения онлайн-оплаты.
            Route::post('/prices', 'TariffController@storeMany')->name('admin.user.prices.store');
            Route::post('/{user}/tariffs', 'TariffController@store')->name('admin.user.tariffs.store');
            Route::patch('/{user}/tariffs/{tariff}', 'TariffController@update')->name('admin.user.tariffs.update');
            Route::delete('/{user}/tariffs/{tariff}', 'TariffController@destroy')->name('admin.user.tariffs.destroy');
        });

        // Без 'namespace' => 'User' — контроллер лежит в Admin\Billing, передан полным классом
        Route::post('/users/{user}/courses/{course}/payments', \App\Http\Controllers\Admin\Billing\RecordPaymentController::class)
            ->name('admin.billing.payments.store');

        Route::post('/users/{user}/courses/{course}/promo', [\App\Http\Controllers\Admin\Billing\PromoAttachmentController::class, 'store'])
            ->name('admin.billing.promo.store');
        Route::delete('/users/{user}/courses/{course}/promo', [\App\Http\Controllers\Admin\Billing\PromoAttachmentController::class, 'destroy'])
            ->name('admin.billing.promo.destroy');

        Route::put('/users/{user}/courses/{course}/autopay', [\App\Http\Controllers\Admin\Billing\AutopayController::class, 'update'])
            ->name('admin.billing.autopay.update');

        // Онлайн-оплаты ЮKassa: список и отметка «чек выбит» (самозанятый — «Мой налог» вручную).
        Route::get('/payments/online', [\App\Http\Controllers\Admin\Payments\OnlinePaymentsController::class, 'index'])
            ->middleware('feature:payments')->name('admin.payments.online');
        Route::post('/payments/online/{payment}/receipt', [\App\Http\Controllers\Admin\Payments\OnlinePaymentsController::class, 'receipt'])
            ->middleware('feature:payments')->name('admin.payments.online.receipt');
        Route::post('/payments/online/{payment}/check', [\App\Http\Controllers\Admin\Payments\OnlinePaymentsController::class, 'check'])
            ->middleware('feature:payments')->name('admin.payments.online.check');

        // Тренажёр терминов: фото к терминам (см. App\Service\Terms\TermPhotoStore).
        Route::group(['namespace' => 'Terms', 'prefix' => 'terms'], function () {
            Route::get('/photos', 'Photos\IndexController')->name('admin.terms.photos.index');
            Route::post('/photos', 'Photos\StoreController')->name('admin.terms.photos.store');

            Route::get('/access', 'AccessController@index')->name('admin.terms.access.index');
            Route::post('/access/courses', 'AccessController@storeCourse')->name('admin.terms.access.courses.store');
            Route::delete('/access/courses/{course}', 'AccessController@destroyCourse')->name('admin.terms.access.courses.destroy');
            Route::post('/access/users', 'AccessController@storeUser')->name('admin.terms.access.users.store');
            Route::delete('/access/users/{user}', 'AccessController@destroyUser')->name('admin.terms.access.users.destroy');

            Route::get('/reports', 'ReportController@index')->name('admin.terms.reports.index');
            Route::patch('/reports/{termReport}', 'ReportController@update')->name('admin.terms.reports.update');
        });

        Route::group(['namespace' => 'Telegram', 'prefix' => 'telegram'], function () {
            Route::get('/', 'IndexController')->name('admin.telegram.index');
            Route::get('/diagnostic', 'DiagnosticStatsController')->name('admin.telegram.diagnostic');
            Route::get('/avito', 'Avito\IndexController')->name('admin.telegram.avito.index');
            Route::post('/avito', 'Avito\StoreController')->name('admin.telegram.avito.store');
            Route::put('/avito/{account}', 'Avito\UpdateController')->name('admin.telegram.avito.update');
            Route::post('/avito/{account}/connect', 'Avito\ConnectController')->name('admin.telegram.avito.connect');
            Route::delete('/avito/{account}', 'Avito\DestroyController')->name('admin.telegram.avito.destroy');
            Route::get('/texts', 'Texts\EditController')->name('admin.telegram.texts.edit');
            Route::put('/texts', 'Texts\UpdateController')->name('admin.telegram.texts.update');
            Route::get('/contacts', 'Contacts\IndexController')->name('admin.telegram.contacts.index');
            Route::get('/contacts/{contact}', 'Contacts\ShowController')->name('admin.telegram.contacts.show');
            Route::post('/contacts/{contact}/dialog', 'Contacts\StartDialogController')->name('admin.telegram.contacts.dialog');
            Route::post('/contacts/{contact}/broadcast-opt-out', 'Contacts\BroadcastOptOutController')->name('admin.telegram.contacts.broadcast-opt-out');
            Route::get('/broadcasts', 'Broadcasts\IndexController')->name('admin.telegram.broadcasts.index');
            Route::get('/broadcasts/{broadcast}', 'Broadcasts\ShowController')->name('admin.telegram.broadcasts.show');
            Route::post('/broadcasts/{broadcast}/people', 'Broadcasts\PeopleController')->name('admin.telegram.broadcasts.people');
            Route::post('/broadcasts/{broadcast}/latecomers', 'Broadcasts\LatecomersController')->name('admin.telegram.broadcasts.latecomers');
        });

        Route::group(['namespace' => 'Crm', 'prefix' => 'crm'], function () {
            Route::get('/', 'IndexController')->name('admin.crm.index');
            Route::get('/archive', 'ArchiveController')->name('admin.crm.archive');
            Route::patch('/users/{user}/checklist', 'ChecklistController')->name('admin.crm.checklist.update');
            Route::patch('/users/{user}/note', 'NoteController')->name('admin.crm.note.update');
            Route::patch('/users/{user}/excluded', 'ExcludedController')->name('admin.crm.excluded.update');
            Route::get('/excluded', 'ExcludedListController')->name('admin.crm.excluded');
            Route::patch('/users/{user}/courses/{course}/access', 'AccessController')->name('admin.crm.access.update');
            Route::patch('/users/{user}/courses/{course}/reminded', 'RemindedController')->name('admin.crm.reminded.update');
            Route::patch('/users/{user}/courses/{course}/remove', 'RemoveCourseController')->name('admin.crm.course.remove');
            Route::post('/users/{user}/courses/{course}/payments', 'Payment\StoreController')->name('admin.crm.payments.store');
            Route::delete('/payments/{payment}', 'Payment\DestroyController')->name('admin.crm.payments.destroy');
            Route::post('/users/{user}/reminders', 'Reminder\StoreController')->name('admin.crm.reminders.store');
            Route::patch('/reminders/{reminder}', 'Reminder\UpdateController')->name('admin.crm.reminders.update');
            Route::delete('/reminders/{reminder}', 'Reminder\DestroyController')->name('admin.crm.reminders.destroy');
        });
    });
Route::group(['namespace' => 'App\Http\Controllers\Controller'], function () {
    Route::get('/1', 'ComponentController');
});

// Route::get('/', function () {
//     return view('welcome');
// });

// Оба — ajax-хелперы для admin-форм (create/import домашки, create урока,
// список сессий): раньше были объявлены без middleware вовсе, а второй ещё
// и задваивал URI `/admin/api/courses/{course}/sessions` из защищённой
// группы выше — RouteCollection индексирует маршруты по method+URI, так что
// этот, зарегистрированный позже, тихо подменял собой защищённую версию и
// открывал эндпоинт анонимусам. Явный middleware здесь не даёт повторить
// ошибку, даже если кто-то уберёт защищённый дубль выше.
Route::get('/lessons', LessonByCourseController::class)
    ->middleware(['auth', 'admin', 'verified'])
    ->name('lessons.by-course');

Route::middleware(['auth'])->group(function () {
    Route::get('/promo/redeem', [RedeemController::class, 'form'])->name('promo.redeem.form');
    // throttle: без лимита залогиненный пользователь мог перебирать коды
    // без ограничения по частоте попыток.
    Route::post('/promo/redeem', [RedeemController::class, 'redeem'])
        ->middleware('throttle:10,1')
        ->name('promo.redeem');
});

// Route::match(['get', 'post'], '/promo/redeem', RedeemController::class)
//     ->middleware('auth')
//     ->name('promo.redeem');

Route::middleware(['auth', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::view('/design-system', 'admin.design-system')->name('design-system');

    Route::get('/promos', [PromoCodeController::class, 'index'])->name('promos.index');
    Route::get('/promos/create', [PromoCodeController::class, 'create'])->name('promos.create');
    Route::post('/promos', [PromoCodeController::class, 'store'])->name('promos.store');

    // ✨ редактирование
    Route::get('/promos/{promo}/edit', [PromoCodeController::class, 'edit'])->name('promos.edit');
    Route::put('/promos/{promo}', [PromoCodeController::class, 'update'])->name('promos.update');

    // вкл/выкл
    Route::post('/promos/{promo}/toggle', [PromoCodeController::class, 'toggle'])->name('promos.toggle');

    // (опционально) удаление
    // Route::delete('/promos/{promo}', [PromoCodeController::class, 'destroy'])->name('promos.destroy');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/checkout/course/{course}', [CourseCheckoutController::class, 'show'])
        ->name('checkout.course.show');
    Route::post('/checkout/course/{course}', [CourseCheckoutController::class, 'apply'])
        ->middleware('throttle:10,1')
        ->name('checkout.course.apply');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/student/dashboard', DashboardController::class)->name('student.dashboard');
});

// Без middleware 'admin' — в момент вызова текущий пользователь это ученик,
// под которым вошёл админ (см. Admin\User\ImpersonateController).
Route::middleware(['auth'])->group(function () {
    Route::post('/impersonate/leave', \App\Http\Controllers\ImpersonationLeaveController::class)
        ->name('impersonate.leave');
});

// Выбор темы оформления — общий для ученика, куратора и админа (config/theme.php).
Route::middleware(['auth'])->group(function () {
    Route::post('/theme', \App\Http\Controllers\Theme\ThemeController::class)
        ->middleware('throttle:30,1')
        ->name('theme.update');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/student/homeworks', [\App\Http\Controllers\Student\HomeworkController::class, 'index'])
        ->name('student.homeworks.index');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/student/mocks', [\App\Http\Controllers\Student\MockController::class, 'index'])
        ->name('student.mocks.index');
});

// Уведомления — намеренно без billing.current: ученик с приостановленным
// доступом должен по-прежнему видеть и открыть уведомление о просрочке.
Route::middleware(['auth'])->prefix('student')->name('student.')->group(function () {
    Route::get('/notifications', [\App\Http\Controllers\Student\NotificationController::class, 'index'])
        ->name('notifications.index');
    Route::post('/notifications/{notification}/read', [\App\Http\Controllers\Student\NotificationController::class, 'markRead'])
        ->name('notifications.markRead');
    Route::post('/notifications/read-all', [\App\Http\Controllers\Student\NotificationController::class, 'markAllRead'])
        ->name('notifications.markAllRead');
    Route::delete('/notifications/{notification}', [\App\Http\Controllers\Student\NotificationController::class, 'destroy'])
        ->name('notifications.destroy');

    // Профиль — тоже без billing.current, доступен независимо от статуса оплаты.
    Route::get('/profile', [\App\Http\Controllers\Student\ProfileController::class, 'show'])
        ->name('profile.show');
    Route::post('/profile', [\App\Http\Controllers\Student\ProfileController::class, 'update'])
        ->name('profile.update');
    // Ответ на всплывающее окно «у вас другой часовой пояс?» (partials/timezone-prompt)
    Route::post('/profile/timezone', [\App\Http\Controllers\Student\ProfileController::class, 'confirmTimezone'])
        ->name('profile.timezone.confirm');
    Route::post('/profile/notifications', [\App\Http\Controllers\Student\ProfileController::class, 'updateNotifications'])
        ->name('profile.notifications.update');
    Route::post('/profile/character', [\App\Http\Controllers\Student\ProfileController::class, 'updateCharacter'])
        ->name('profile.character.update');
    Route::post('/profile/background/select', [\App\Http\Controllers\Student\ProfileController::class, 'selectBackground'])
        ->name('profile.background.select');
    Route::post('/profile/background/purchase', [\App\Http\Controllers\Student\ProfileController::class, 'purchaseBackground'])
        ->name('profile.background.purchase');
    Route::post('/profile/accessory/select', [\App\Http\Controllers\Student\ProfileController::class, 'selectAccessory'])
        ->name('profile.accessory.select');
    Route::post('/profile/accessory/purchase', [\App\Http\Controllers\Student\ProfileController::class, 'purchaseAccessory'])
        ->name('profile.accessory.purchase');
    Route::post('/profile/food/select', [\App\Http\Controllers\Student\ProfileController::class, 'selectFood'])
        ->name('profile.food.select');
    Route::post('/profile/food/purchase', [\App\Http\Controllers\Student\ProfileController::class, 'purchaseFood'])
        ->name('profile.food.purchase');
    Route::post('/profile/avatar', [\App\Http\Controllers\Student\ProfileController::class, 'updateAvatar'])
        ->name('profile.avatar.update');
    Route::delete('/profile/avatar', [\App\Http\Controllers\Student\ProfileController::class, 'removeAvatar'])
        ->name('profile.avatar.remove');
    // GET сюда приходит, когда после неудачной загрузки (ошибка/таймаут на
    // мобильном интернете) адресом страницы остаётся /profile/avatar и браузер
    // её перезагружает или восстанавливает вкладку (iOS Safari) — был 405.
    Route::get('/profile/avatar', fn () => redirect()->route('student.profile.show'));
    Route::post('/profile/login-link', [\App\Http\Controllers\Student\ProfileController::class, 'issueLoginLink'])
        ->name('profile.login-link.issue');
    Route::delete('/profile/login-link', [\App\Http\Controllers\Student\ProfileController::class, 'revokeLoginLink'])
        ->name('profile.login-link.revoke');

    // Кормление рыбы — чисто косметическое, без billing.current: доступ к
    // маскоту не должен зависеть от статуса оплаты.
    Route::post('/fish/feed', [\App\Http\Controllers\Student\FishController::class, 'feed'])
        ->name('fish.feed');
    Route::post('/fish/career', [\App\Http\Controllers\Student\FishController::class, 'chooseCareer'])
        ->name('fish.career');

    // Оповещения админа (баннер в шапке) — тоже без billing.current, чтобы
    // сообщение о переносе занятия видел и ученик с приостановленным доступом.
    Route::post('/announcements/{announcement}/dismiss', [\App\Http\Controllers\Student\AnnouncementController::class, 'dismiss'])
        ->name('announcements.dismiss');
});

Route::middleware(['auth'])->group(function () {
    Route::get('/session/heartbeat', fn () => response()->json(['ok' => true]))->name('session.heartbeat');
    // Отметка «ученик за экраном» (partials/activity-ping) — считает её TrackStudentActivity.
    Route::get('/session/active', fn () => response()->noContent())->name('session.active');
});

// Экран просрочки оплаты — вне billing.current, иначе будет петля редиректов
Route::middleware(['auth'])->group(function () {
    Route::get('/billing/overdue/{course}', [\App\Http\Controllers\Billing\OverdueController::class, 'show'])
        ->name('billing.overdue');
    Route::post('/billing/overdue/{course}/promise', [\App\Http\Controllers\Billing\OverdueController::class, 'promise'])
        ->name('billing.promise');

    // Онлайн-оплата (ЮKassa) из кабинета — тоже вне billing.current.
    Route::get('/student/pay', [\App\Http\Controllers\Payments\PayController::class, 'show'])
        ->middleware('feature:payments')
        ->name('student.pay.show');
    Route::post('/student/pay/{offer}', [\App\Http\Controllers\Payments\PayController::class, 'start'])
        ->where('offer', '[tc][0-9]+')
        ->middleware(['feature:payments', 'throttle:10,1'])
        ->name('student.pay.start');

    Route::get('/student/billing', [\App\Http\Controllers\Student\BillingSettingsController::class, 'show'])
        ->name('student.billing.show');
    Route::post('/student/billing/{course}/promo', [\App\Http\Controllers\Student\BillingSettingsController::class, 'applyPromo'])
        ->middleware('throttle:10,1')
        ->name('student.billing.promo.apply');
});

Route::middleware(['auth', 'billing.current'])
    ->prefix('student')
    ->name('student.')
    ->group(function () {
        Route::get('/courses/{course}', [\App\Http\Controllers\Student\CourseController::class, 'show'])
            ->name('courses.show');

        // Страница урока для студента
        Route::get('/lessons/{lesson}', [StudentLessonController::class, 'show'])
            ->name('lessons.show');

        // Учёт просмотра урока для отчёта по ученику — отметки от плеера
        // и переход к конспекту (см. Student\LessonWatchController).
        Route::post('/lessons/{lesson}/watch', [\App\Http\Controllers\Student\LessonWatchController::class, 'watch'])
            ->middleware('throttle:60,1')
            ->name('lessons.watch');
        Route::post('/lessons/{lesson}/untracked', [\App\Http\Controllers\Student\LessonWatchController::class, 'untracked'])
            ->middleware('throttle:60,1')
            ->name('lessons.untracked');
        Route::get('/lessons/{lesson}/notes', [\App\Http\Controllers\Student\LessonWatchController::class, 'notes'])
            ->name('lessons.notes');
    });

// Чат трансляции (App\Http\Controllers\LiveChat). Лента — в routes/api.php
// (опрос раз в 2 с без сессии), здесь — действия и пульт для OBS.
// Пульт и подпись — до /{lesson}/…, чтобы «console» не принять за урок.
Route::middleware(['auth'])->prefix('live-chat')->name('live-chat.')->group(function () {
    Route::get('/console', [\App\Http\Controllers\LiveChat\ConsoleController::class, 'current'])->name('console');
    Route::get('/sandbox', \App\Http\Controllers\LiveChat\SandboxController::class)->name('sandbox');
    Route::post('/signature', [\App\Http\Controllers\LiveChat\ConsoleController::class, 'signature'])->name('signature');
    Route::get('/{lesson}/console', [\App\Http\Controllers\LiveChat\ConsoleController::class, 'show'])
        ->whereNumber('lesson')->name('console.lesson');
});

Route::middleware(['auth', 'billing.current', 'throttle:120,1'])
    ->prefix('live-chat/{lesson}')
    ->whereNumber('lesson')
    ->name('live-chat.')
    ->controller(\App\Http\Controllers\LiveChat\ChatController::class)
    ->group(function () {
        Route::post('/messages', 'send')->name('send');
        Route::post('/name', 'rename')->name('name');
        Route::delete('/pin', 'unpin')->name('unpin');
        Route::post('/messages/{message}/reactions', 'react')->name('react');
        Route::post('/messages/{message}/answer', 'answer')->name('answer');
        Route::delete('/messages/{message}', 'destroy')->name('delete');
        Route::patch('/messages/{message}', 'edit')->name('edit');
        Route::post('/messages/{message}/pin', 'pin')->name('pin');
        Route::post('/mutes/{user}', 'mute')->whereNumber('user')->name('mute');
        Route::delete('/mutes/{user}', 'unmute')->whereNumber('user')->name('unmute');
    });

// Пульт эфира и то, что над лентой: эмоции, «Пон / Не пон», перерыв, тишина.
Route::middleware(['auth', 'billing.current', 'throttle:120,1'])
    ->prefix('live-chat/{lesson}')
    ->whereNumber('lesson')
    ->name('live-chat.')
    ->controller(\App\Http\Controllers\LiveChat\RoomController::class)
    ->group(function () {
        Route::post('/emotions', 'emotion')->name('emotion');
        Route::post('/emotions/{emotion}/support', 'support')->name('support');
        Route::delete('/emotions/{emotion}/support', 'unsupport')->name('unsupport');
        Route::delete('/emotions/{emotion}', 'withdraw')->name('withdraw');
        Route::post('/poll/vote', 'vote')->name('vote');
        Route::post('/messages/{message}/reward', 'reward')->name('reward');
        Route::delete('/messages/{message}/reward', 'unreward')->name('unreward');
        Route::get('/summary', 'summary')->name('summary');
        Route::post('/statuses/{user}', 'setStatus')->whereNumber('user')->name('status');
        Route::delete('/statuses/{user}', 'removeStatus')->whereNumber('user')->name('status.remove');
        Route::post('/summary', 'sendSummary')->name('summary.send');
        Route::post('/poll', 'startPoll')->name('poll.start');
        Route::delete('/poll', 'closePoll')->name('poll.close');
        Route::post('/break', 'setBreak')->name('break');
        Route::post('/quiet', 'setQuiet')->name('quiet');
        Route::post('/close', 'endLesson')->name('close');
        Route::post('/bots', 'bots')->name('bots');
        Route::get('/bots/learned', 'botsLearned')->name('bots.learned');
    });

// «Тикток»: ученики скидываются кормом на ролик, у админа — управление показом.
Route::middleware(['auth', 'billing.current', 'throttle:120,1'])
    ->prefix('live-chat/{lesson}/clips')
    ->whereNumber('lesson')
    ->name('live-chat.clips')
    ->controller(\App\Http\Controllers\LiveChat\ClipController::class)
    ->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store'); // имена разные, иначе падает route:cache
        Route::post('/toggle', 'toggle')->name('.toggle');
        Route::post('/{round}/support', 'support')->whereNumber('round')->name('.support');
        Route::post('/{round}/topup', 'topUp')->whereNumber('round')->name('.topup');
        Route::delete('/{round}', 'stop')->whereNumber('round')->name('.stop');
    });

// Гостевая ссылка на эфир урока — без входа на сайт (LiveChat\GuestController).
Route::prefix('live/{token}')->where(['token' => '[A-Za-z0-9]{16,40}'])
    ->middleware('throttle:120,1')
    ->name('live-guest.')
    ->controller(\App\Http\Controllers\LiveChat\GuestController::class)
    ->group(function () {
        Route::get('/', 'show')->name('show');
        Route::post('/messages', 'send')->name('send');
        Route::post('/name', 'rename')->name('name');
        Route::post('/messages/{message}/reactions', 'react')->name('react');
        Route::post('/poll/vote', 'vote')->name('vote');
        Route::post('/emotions/{emotion}/support', 'support')->name('support');
        Route::delete('/emotions/{emotion}/support', 'unsupport')->name('unsupport');
    });

// Сдача домашки студентом — пошагово, по одному вопросу на странице.
// billing.current — на всех шагах, не только на входе (submissions.create):
// продолжение уже начатой попытки раньше не перепроверяло доступ вовсе,
// студент с оплатой, просрочившейся прямо во время визарда, мог дойти до
// конца (EnsureCourseBillingCurrent::resolveCourse() умеет резолвить курс
// через {submission} — см. её же комментарий).
Route::middleware(['auth', 'billing.current'])
    ->prefix('student')
    ->name('student.')
    ->group(function () {
        Route::get('/homeworks/{homework}/submit', [StudentSubmissionController::class, 'create'])
            ->name('submissions.create');

        Route::get('/submissions/{submission}/questions/{position}', [StudentSubmissionController::class, 'question'])
            ->name('submissions.question')
            ->whereNumber('position');
        Route::post('/submissions/{submission}/questions/{position}', [StudentSubmissionController::class, 'check'])
            ->name('submissions.question.check')
            ->whereNumber('position');
        Route::post('/submissions/{submission}/questions/{position}/save', [StudentSubmissionController::class, 'save'])
            ->name('submissions.question.save')
            ->whereNumber('position');
        Route::post('/submissions/{submission}/questions/{position}/hint', [StudentSubmissionController::class, 'hint'])
            ->name('submissions.question.hint')
            ->whereNumber('position');

        Route::get('/submissions/{submission}/finish', [StudentSubmissionController::class, 'finish'])
            ->name('submissions.finish');
        Route::post('/submissions/{submission}/finish', [StudentSubmissionController::class, 'finishSubmit'])
            ->name('submissions.finish.submit');
        Route::post('/submissions/{submission}/cancel', [StudentSubmissionController::class, 'cancel'])
            ->name('submissions.cancel');
    });

// Самостоятельное прорешивание банка заданий в личном кабинете — один вопрос
// за раз, не через Submission (см. app/Models/TaskAttempt).
use App\Http\Controllers\Student\TaskPracticeController;

Route::middleware(['auth'])
    ->prefix('student/tasks')
    ->name('student.tasks.')
    ->group(function () {
        Route::get('/', [TaskPracticeController::class, 'index'])->name('index');
        Route::get('/{task}', [TaskPracticeController::class, 'show'])->name('show');
        Route::post('/{task}/check', [TaskPracticeController::class, 'check'])->name('check');
    });

// Тренажёр терминов (задание 18). Вместо billing.current — свой terms.access:
// тренажёр не привязан к одному курсу в URL, доступ считается по всем курсам
// ученика сразу (см. App\Service\Terms\TermAccess).
use App\Http\Controllers\Student\TermTrainerController;

Route::middleware(['auth', 'terms.access'])
    ->prefix('student/terms')
    ->name('student.terms.')
    ->group(function () {
        Route::get('/', [TermTrainerController::class, 'index'])->name('index');
        Route::post('/start/{kind}', [TermTrainerController::class, 'start'])
            ->whereIn('kind', ['learn', 'review', 'free'])
            ->name('start');

        Route::get('/sessions/{termSession}', [TermTrainerController::class, 'show'])->name('session');
        Route::post('/sessions/{termSession}/card', [TermTrainerController::class, 'card'])->name('session.card');
        Route::post('/sessions/{termSession}/hint', [TermTrainerController::class, 'hint'])->name('session.hint');
        Route::post('/sessions/{termSession}/answer', [TermTrainerController::class, 'answer'])->name('session.answer');
        Route::post('/sessions/{termSession}/choose', [TermTrainerController::class, 'choose'])->name('session.choose');
        Route::post('/sessions/{termSession}/next', [TermTrainerController::class, 'next'])->name('session.next');
        Route::post('/sessions/{termSession}/report', [TermTrainerController::class, 'report'])
            ->middleware('throttle:20,1')
            ->name('session.report');

        Route::get('/{term}', [TermTrainerController::class, 'term'])->whereNumber('term')->name('show');
    });

// Тренажёр дат по истории — устроен как тренажёр терминов, доступ свой
// (dates.access, см. App\Service\Dates\HistAccess).
use App\Http\Controllers\Student\DateTrainerController;

Route::middleware(['auth', 'dates.access'])
    ->prefix('student/dates')
    ->name('student.dates.')
    ->group(function () {
        Route::get('/', [DateTrainerController::class, 'index'])->name('index');
        Route::post('/start/{kind}', [DateTrainerController::class, 'start'])
            ->whereIn('kind', ['learn', 'review', 'free'])
            ->name('start');

        Route::get('/sessions/{histSession}', [DateTrainerController::class, 'show'])->name('session');
        Route::post('/sessions/{histSession}/card', [DateTrainerController::class, 'card'])->name('session.card');
        Route::post('/sessions/{histSession}/hint', [DateTrainerController::class, 'hint'])->name('session.hint');
        Route::post('/sessions/{histSession}/answer', [DateTrainerController::class, 'answer'])->name('session.answer');
        Route::post('/sessions/{histSession}/choose', [DateTrainerController::class, 'choose'])->name('session.choose');
        Route::post('/sessions/{histSession}/next', [DateTrainerController::class, 'next'])->name('session.next');
        Route::post('/sessions/{histSession}/report', [DateTrainerController::class, 'report'])
            ->middleware('throttle:20,1')
            ->name('session.report');

        Route::get('/{histEvent}', [DateTrainerController::class, 'item'])->whereNumber('histEvent')->name('show');
    });

// Тренажёр личностей по истории — устроен как тренажёр дат, доступ тот же
// (persons.access → App\Service\Dates\HistAccess).
use App\Http\Controllers\Student\PersonTrainerController;

Route::middleware(['auth', 'persons.access'])
    ->prefix('student/persons')
    ->name('student.persons.')
    ->group(function () {
        Route::get('/', [PersonTrainerController::class, 'index'])->name('index');
        Route::post('/start/{kind}', [PersonTrainerController::class, 'start'])
            ->whereIn('kind', ['learn', 'review', 'free'])
            ->name('start');

        Route::get('/sessions/{personSession}', [PersonTrainerController::class, 'show'])->name('session');
        Route::post('/sessions/{personSession}/card', [PersonTrainerController::class, 'card'])->name('session.card');
        Route::post('/sessions/{personSession}/hint', [PersonTrainerController::class, 'hint'])->name('session.hint');
        Route::post('/sessions/{personSession}/answer', [PersonTrainerController::class, 'answer'])->name('session.answer');
        Route::post('/sessions/{personSession}/choose', [PersonTrainerController::class, 'choose'])->name('session.choose');
        Route::post('/sessions/{personSession}/match', [PersonTrainerController::class, 'match'])->name('session.match');
        Route::post('/sessions/{personSession}/next', [PersonTrainerController::class, 'next'])->name('session.next');
        Route::post('/sessions/{personSession}/report', [PersonTrainerController::class, 'report'])
            ->middleware('throttle:20,1')
            ->name('session.report');

        Route::get('/all', [PersonTrainerController::class, 'all'])->name('all');
        Route::get('/{person}', [PersonTrainerController::class, 'item'])->whereNumber('person')->name('show');
    });

// Тренажёр культуры по истории (docs/culture/Тренажёр культуры — механика.md):
// экскурсии по залам-эпохам, повторение, «Мой музей». Доступ — как у дат
// (culture.access → App\Service\Dates\HistAccess).
use App\Http\Controllers\Student\CultureTrainerController;

Route::middleware(['auth', 'culture.access'])
    ->prefix('student/culture')
    ->name('student.culture.')
    ->group(function () {
        Route::get('/', [CultureTrainerController::class, 'index'])->name('index');
        Route::post('/start/{kind}', [CultureTrainerController::class, 'start'])
            ->whereIn('kind', ['learn', 'review'])
            ->name('start');

        Route::get('/sessions/{cultureSession}', [CultureTrainerController::class, 'show'])->name('session');
        Route::post('/sessions/{cultureSession}/card', [CultureTrainerController::class, 'card'])->name('session.card');
        Route::post('/sessions/{cultureSession}/choose', [CultureTrainerController::class, 'choose'])->name('session.choose');
        Route::post('/sessions/{cultureSession}/pick', [CultureTrainerController::class, 'pick'])->name('session.pick');
        Route::post('/sessions/{cultureSession}/match', [CultureTrainerController::class, 'match'])->name('session.match');
        Route::post('/sessions/{cultureSession}/next', [CultureTrainerController::class, 'next'])->name('session.next');
        Route::post('/sessions/{cultureSession}/report', [CultureTrainerController::class, 'report'])
            ->middleware('throttle:20,1')
            ->name('session.report');

        Route::get('/museum', [CultureTrainerController::class, 'museum'])->name('museum');
        Route::get('/{cultureItem}', [CultureTrainerController::class, 'item'])->whereNumber('cultureItem')->name('show');
    });

// Тренажёр «Верные суждения» — две станции одного тренажёра: зал
// обществоведов (/student/statements, доступ как у терминов) и зал
// историков (/student/history-statements, доступ как у дат); третья — ОГЭ
// (/student/oge-statements, курс обществознания ОГЭ). Предмет —
// defaults 'subject' (App\Service\Statements\StatementSubject), доступ —
// statements.access по нему же.
use App\Http\Controllers\Student\StatementTrainerController;

foreach (['social' => 'statements', 'history' => 'history-statements', 'oge' => 'oge-statements'] as $statementSubject => $statementSlug) {
    Route::middleware(['auth', 'statements.access'])
        ->prefix('student/'.$statementSlug)
        ->name('student.'.$statementSlug.'.')
        ->group(function () use ($statementSubject) {
            Route::get('/', [StatementTrainerController::class, 'index'])->name('index')
                ->defaults('subject', $statementSubject);
            Route::post('/start', [StatementTrainerController::class, 'start'])->name('start')
                ->defaults('subject', $statementSubject);
            Route::get('/sessions/{statementSession}', [StatementTrainerController::class, 'show'])->name('session')
                ->defaults('subject', $statementSubject);
            Route::post('/sessions/{statementSession}/answer', [StatementTrainerController::class, 'answer'])
                ->middleware('throttle:120,1')
                ->name('session.answer')
                ->defaults('subject', $statementSubject);
            Route::post('/sessions/{statementSession}/mistakes', [StatementTrainerController::class, 'mistakes'])->name('mistakes')
                ->defaults('subject', $statementSubject);
            Route::post('/sessions/{statementSession}/report', [StatementTrainerController::class, 'report'])
                ->middleware('throttle:20,1')
                ->name('session.report')
                ->defaults('subject', $statementSubject);
        });
}

// Станция «Задания» — три: /student/ege (обществознание),
// /student/history-ege (история, с 18.12.2026; доступ как у дат) и
// /student/oge-tasks (ОГЭ, с 22.12.2026; доступ — OgeAccess). Предмет —
// defaults 'subject' (App\Service\Bank\TaskSubject). Первая часть раундами, вторая —
// подходами с самопроверкой или отправкой куратору. Доступ — курс
// обществознания (tasks.access → App\Service\Terms\TermAccess).
use App\Http\Controllers\Student\TaskStationController;

foreach (['social' => 'ege', 'history' => 'history-ege', 'oge' => 'oge-tasks'] as $taskSubject => $taskSlug) {
    Route::middleware(['auth', 'tasks.access'])
        ->prefix('student/'.$taskSlug)
        ->name('student.'.$taskSlug.'.')
        ->group(function () use ($taskSubject) {
            Route::get('/', [TaskStationController::class, 'index'])->name('index')->defaults('subject', $taskSubject);
            Route::post('/rounds', [TaskStationController::class, 'start'])->name('start')->defaults('subject', $taskSubject);
            Route::get('/rounds/{taskRound}', [TaskStationController::class, 'round'])->name('round')->defaults('subject', $taskSubject);
            Route::post('/rounds/{taskRound}/answer', [TaskStationController::class, 'answer'])
                ->middleware('throttle:120,1')
                ->name('round.answer')->defaults('subject', $taskSubject);
            Route::post('/rounds/{taskRound}/mistakes', [TaskStationController::class, 'mistakes'])->name('mistakes')->defaults('subject', $taskSubject);
            Route::post('/report', [TaskStationController::class, 'report'])
                ->middleware('throttle:20,1')
                ->name('report')->defaults('subject', $taskSubject);

            Route::post('/written', [TaskStationController::class, 'writtenStart'])->name('written.start')->defaults('subject', $taskSubject);
            Route::get('/written/{taskReview}', [TaskStationController::class, 'written'])->name('written')->defaults('subject', $taskSubject);
            Route::post('/written/{taskReview}/draft', [TaskStationController::class, 'writtenDraft'])
                ->middleware('throttle:60,1')
                ->name('written.draft')->defaults('subject', $taskSubject);
            Route::post('/written/{taskReview}/self', [TaskStationController::class, 'writtenSelf'])->name('written.self')->defaults('subject', $taskSubject);
            Route::post('/written/{taskReview}/send', [TaskStationController::class, 'writtenSend'])->name('written.send')->defaults('subject', $taskSubject);
            Route::post('/written/{taskReview}/marks', [TaskStationController::class, 'writtenMarks'])
                ->middleware('throttle:60,1')
                ->name('written.marks')->defaults('subject', $taskSubject);
        });
}

// Библиотека (docs/library/Библиотека — механика.md): книги-темы с
// карточками. Доступ зависит от книги и предмета — проверяет контроллер
// (App\Service\Library\Library::allows).
use App\Http\Controllers\Student\LibraryController;

Route::middleware(['auth', 'feature:library'])->prefix('student/library')->name('student.library.')->group(function () {
    Route::get('/', [LibraryController::class, 'index'])->name('index');
    Route::get('/review', [LibraryController::class, 'review'])->name('review');
    Route::get('/bookmarks', [LibraryController::class, 'bookmarks'])->name('bookmarks');
    Route::get('/books/{libraryBook}', [LibraryController::class, 'book'])->name('book');
    Route::get('/books/{libraryBook}/proof', [LibraryController::class, 'proof'])->name('proof');
    Route::get('/books/{libraryBook}/chapters/{chapter}', [LibraryController::class, 'chapter'])->name('chapter');
    Route::post('/books/{libraryBook}/chapters/{chapter}', [LibraryController::class, 'step'])->middleware('throttle:120,1')->name('step');
    Route::post('/books/{libraryBook}/check', [LibraryController::class, 'check'])->middleware('throttle:120,1')->name('check');
    Route::post('/books/{libraryBook}/bookmark', [LibraryController::class, 'bookmark'])->middleware('throttle:120,1')->name('bookmark');
    Route::post('/books/{libraryBook}/level', [LibraryController::class, 'level'])->name('level');
    Route::post('/books/{libraryBook}/final', [LibraryController::class, 'final'])->name('final');
    Route::post('/books/{libraryBook}/publish', [LibraryController::class, 'publish'])->name('publish');
});

// Общая страница тренажёров — кнопка «Тренажёры» у рыбы ведёт сюда, когда
// ученику открыто больше одного тренажёра (см. App\Service\Trainers\TrainerHub).
Route::middleware(['auth'])
    ->get('/student/trainers', [\App\Http\Controllers\Student\TrainersController::class, 'index'])
    ->name('student.trainers.index');
Route::middleware(['auth'])
    ->post('/student/trainers/norm', [\App\Http\Controllers\Student\TrainersController::class, 'norm'])
    ->name('student.trainers.norm');

// Управление демо-режимом (показ курса покупателям) — только из
// демо-аккаунта, остальным 404 (App\Http\Controllers\DemoController).
Route::middleware(['auth'])->prefix('demo')->group(function () {
    Route::get('/', [\App\Http\Controllers\DemoController::class, 'show'])->name('demo.show');
    Route::post('/next-day', [\App\Http\Controllers\DemoController::class, 'nextDay'])->name('demo.next-day');
    Route::post('/reset', [\App\Http\Controllers\DemoController::class, 'reset'])->name('demo.reset');
});

// Проверка домашних ментором
Route::middleware(['auth', 'mentor'])
    ->prefix('mentor')
    ->name('mentor.')
    ->group(function () {
        Route::get('/submissions', [MentorSubmissionController::class, 'index'])->name('submissions.index');
        Route::get('/submissions/{submission}', [MentorSubmissionController::class, 'show'])->name('submissions.show');
        Route::post('/submissions/{submission}', [MentorSubmissionController::class, 'update'])->name('submissions.update');
        // Удаление попытки — только админ (проверка внутри контроллера, 'mentor'
        // middleware пускает и кураторов тоже, им это действие не должно быть доступно).
        Route::delete('/submissions/{submission}', [MentorSubmissionController::class, 'destroy'])->name('submissions.destroy');

        // Ответы второй части со станции «Задания».
        Route::get('/task-reviews/{taskReview}', [\App\Http\Controllers\Mentor\TaskReviewController::class, 'show'])->name('task-reviews.show');
        Route::put('/task-reviews/{taskReview}', [\App\Http\Controllers\Mentor\TaskReviewController::class, 'update'])->name('task-reviews.update');
        Route::post('/task-reviews/{taskReview}/unlock', [\App\Http\Controllers\Mentor\TaskReviewController::class, 'unlock'])->name('task-reviews.unlock');
    });

Route::middleware(['auth'])->group(function () {
    Route::get('/student/submissions/{submission}', [SubmissionController::class, 'show'])
        ->name('student.submissions.show');
});

// ==== РЕВЬЮ КУРАТОРА ====
use App\Http\Controllers\Mentor\SubmissionReviewController;

Route::prefix('mentor/review')
    ->name('mentor.review.')
    ->middleware(['auth', 'mentor'])
    ->group(function () {
        Route::get('/inbox', [SubmissionReviewController::class, 'inbox'])->name('inbox');
        Route::post('/ai-batch', [\App\Http\Controllers\Mentor\AiBatchController::class, 'store'])->name('ai_batch');
        Route::post('/ai-desktop/export', [\App\Http\Controllers\Mentor\AiDesktopController::class, 'export'])->name('ai_desktop.export');
        Route::post('/ai-desktop/import', [\App\Http\Controllers\Mentor\AiDesktopController::class, 'import'])->name('ai_desktop.import');
        Route::post('/ai-desktop/{batch}/redownload', [\App\Http\Controllers\Mentor\AiDesktopController::class, 'redownload'])->whereNumber('batch')->name('ai_desktop.redownload');
        Route::post('/ai-desktop/{batch}/cancel', [\App\Http\Controllers\Mentor\AiDesktopController::class, 'cancel'])->whereNumber('batch')->name('ai_desktop.cancel');
        Route::get('/ai-desktop/skill', [\App\Http\Controllers\Mentor\AiDesktopController::class, 'skill'])->name('ai_desktop.skill');
        Route::get('/{submission}', [SubmissionReviewController::class, 'show'])->name('show');

        // СНАЧАЛА — специфичные
        Route::post('/{submission}/task/{taskId}/regen', [ReviewAiController::class, 'regen'])
            ->where('taskId', '[^/]+')
            ->name('task.regen');

        Route::post('/{submission}/task/{taskId}/skip', [SubmissionReviewController::class, 'skipTask'])
            ->where('taskId', '[^/]+')
            ->name('task.skip');

        Route::post('/{submission}/task/{taskId}/unskip', [SubmissionReviewController::class, 'unskipTask'])
            ->where('taskId', '[^/]+')
            ->name('task.unskip');

        // ПОТОМ — общий
        Route::post('/{submission}/task/{taskId}', [SubmissionReviewController::class, 'saveTask'])
            ->where('taskId', '[^/]+')
            ->name('task.save');

        Route::post('/{submission}/finish', [SubmissionReviewController::class, 'finish'])->name('finish');
        Route::post('/{submission}/finish-and-next', [SubmissionReviewController::class, 'finishAndNext'])->name('finish_next');
    });

use App\Http\Controllers\Admin\TaskController;
use App\Http\Controllers\Admin\TaskImportController;
use App\Http\Controllers\Admin\TaskPreviewController;

// --- Банк заданий (только админ) ---
// 'admin' — тот же гейт, что и у остальных admin.*-групп; раньше тут стоял
// только 'auth', а роль проверял вручную assertAdmin() в каждом методе
// TaskController/TaskImportController — рабочий, но хрупкий подход: один
// забытый вызов в новом методе тихо открыл бы бан заданий любому
// залогиненному пользователю.
Route::prefix('admin/tasks')->middleware(['auth', 'admin'])->group(function () {

    Route::get('/', [TaskController::class, 'index'])->name('admin.tasks.index');
    Route::get('/create', [TaskController::class, 'create'])->name('admin.tasks.create');
    Route::post('/', [TaskController::class, 'store'])->name('admin.tasks.store');

    // Live-превью «как видит студент» прямо в форме — до сохранения, без модели.
    Route::post('/preview', TaskPreviewController::class)->name('admin.tasks.preview');

    // Массовая загрузка через JSON-файл — литеральные пути ДО /{task},
    // иначе роутер примет "import"/"preview" за значение {task}.
    Route::get('/import', [TaskImportController::class, 'create'])->name('admin.tasks.import');
    Route::post('/import', [TaskImportController::class, 'store'])->name('admin.tasks.import.store');
    Route::get('/import/example', [TaskImportController::class, 'example'])->name('admin.tasks.import.example');

    // Живая проверка "есть ли уже критерии/баллы у этого номера" — форма
    // спрашивает при вводе номера, не блокируя сохранение.
    Route::get('/criteria-check', [TaskController::class, 'criteriaCheck'])->name('admin.tasks.criteria-check');

    // Предпросмотр задания по ID для поля "Задание из банка" в конструкторе
    // домашки (см. TaskController::lookup) — литеральный префикс "/lookup/"
    // ДО /{task}, иначе роутер принял бы это за show(task="lookup").
    Route::get('/lookup/{task}', [TaskController::class, 'lookup'])->name('admin.tasks.lookup');

    Route::get('/{task}', [TaskController::class, 'show'])->name('admin.tasks.show');
    Route::get('/{task}/edit', [TaskController::class, 'edit'])->name('admin.tasks.edit');
    Route::put('/{task}', [TaskController::class, 'update'])->name('admin.tasks.update');
    Route::post('/{task}/duplicate', [TaskController::class, 'duplicate'])->name('admin.tasks.duplicate');

    // Критерии проверки — намеренно отдельная страница от содержания задания.
    Route::get('/{task}/criteria', [TaskController::class, 'editCriteria'])->name('admin.tasks.criteria.edit');
    Route::put('/{task}/criteria', [TaskController::class, 'updateCriteria'])->name('admin.tasks.criteria.update');
});

use App\Http\Controllers\Auth\EmailAuthController;
use App\Http\Controllers\Auth\PhoneAuthController;
use App\Http\Controllers\Onboarding\ProfileController;
use Illuminate\Support\Facades\Http;

// Телефонный вход/регистрация (публичные)
Route::get('/auth/phone', [PhoneAuthController::class, 'showPhoneForm'])->name('auth.phone.show');
Route::post('/auth/phone', [PhoneAuthController::class, 'sendCode'])->name('auth.phone.send');
Route::get('/auth/phone/verify', [PhoneAuthController::class, 'showVerifyForm'])->name('auth.phone.verify.show');
Route::post('/auth/phone/verify', [PhoneAuthController::class, 'verifyCode'])->name('auth.phone.verify');
Route::post('/auth/phone/resend', [PhoneAuthController::class, 'resend'])->name('auth.phone.resend');

// Онбординг (только для аутентифицированных)
Route::middleware('auth')->group(function () {
    Route::get('/onboarding/profile', [ProfileController::class, 'show'])->name('onboarding.profile.show');
    Route::post('/onboarding/profile', [ProfileController::class, 'save'])->name('onboarding.profile.save');
});

// E-mail вход/регистрация (гостевые)
Route::middleware('guest')->group(function () {
    // Шаг 1: форма e-mail
    Route::get('/auth/email', [EmailAuthController::class, 'showEmailForm'])->name('auth.email.show');
    Route::post('/auth/email', [EmailAuthController::class, 'send'])->name('auth.email.send');

    // Шаг 2А: ввод кода из письма
    Route::get('/auth/email/verify', [EmailAuthController::class, 'showVerifyForm'])->name('auth.email.verify.show');
    Route::post('/auth/email/verify', [EmailAuthController::class, 'verify'])->name('auth.email.verify');

    // Повторная отправка
    Route::post('/auth/email/resend', [EmailAuthController::class, 'resend'])->name('auth.email.resend');

    // Статус доставки письма (JS-поллинг на странице ввода кода — письмо уходит через
    // очередь, см. VerifyEmailWithCode)
    Route::get('/auth/email/status', [EmailAuthController::class, 'status'])->name('auth.email.status');

    // Шаг 2Б: подтверждение по подписанной ссылке
    Route::get('/auth/email/link/{id}', [EmailAuthController::class, 'verifyByLink'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('auth.email.link');

    // Вход по ссылке-приглашению (Admin\User\StoreController + InviteLinkMail) —
    // отдельный роут от auth.email.link, т.к. ведёт себя иначе (сразу на дашборд,
    // не на онбординг) и не должен затрагивать поведение самостоятельной регистрации.
    Route::get('/auth/invite/{id}', [EmailAuthController::class, 'inviteLogin'])
        ->middleware(['signed', 'throttle:6,1'])
        ->name('auth.invite.link');
});

Route::get('/dev/ip-https', function () {
    return Http::withOptions([
        'verify' => false, // только для теста
        'curl' => [CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4],
    ])->get('https://api.ipify.org')->body();
});

// Auth::routes(['verify' => true]);

// Выключаем штатную /register, оставляем остальное (login, reset, verify)
Auth::routes(['verify' => true, 'register' => false]);

// Постоянная ссылка для входа без пароля (Профиль → Аккаунт) — вне guest:
// из чужого открытого аккаунта переключает на владельца ссылки.
Route::get('/enter/{token}', \App\Http\Controllers\Auth\LoginLinkController::class)
    ->where('token', '[A-Za-z0-9]{48}')
    ->middleware('throttle:10,1')
    ->name('auth.login-link');

// На всякий случай перенаправим старые ссылки на наш новый поток
Route::get('/register', fn () => redirect()->route('auth.email.show'))->name('register');

use App\Http\Controllers\HomeRedirectController;

// Без 'verified': это только редирект в кабинет по роли, а самостоятельной
// регистрации больше нет — иначе вошедшие по телефону (почта-заглушка
// @phone.local) попадали на страницу подтверждения несуществующей почты.
Route::get('/home', HomeRedirectController::class)
    ->middleware(['auth'])
    ->name('home');

use App\Http\Controllers\LeadController;

Route::post('/lead', [LeadController::class, 'store'])
    ->name('lead.store')
    ->middleware('throttle:10,1'); // необязательно, но полезно

// Форма «Записаться» (имя + логин Telegram или телефон) на пробных уроках —
// заявка уходит в админ-группу бота воронки (см. SiteLeadController).
Route::post('/zayavka', [\App\Http\Controllers\SiteLeadController::class, 'store'])
    ->name('site-lead.store')
    ->middleware('throttle:10,1');

Route::view('/thank-you', 'thank-you');

// Тренажёр карт по истории (docs/maps/Тренажёр карт — механика.md): эпохи →
// уровни → карты, у карты пять этапов по дням. Доступ — как у дат
// (maps.access → App\Service\Dates\HistAccess).
use App\Http\Controllers\Student\MapTrainerController;

Route::middleware(['auth', 'feature:maps', 'maps.access'])
    ->prefix('student/maps')
    ->name('student.maps.')
    ->group(function () {
        Route::get('/', [MapTrainerController::class, 'index'])->name('index');
        Route::get('/{map}', [MapTrainerController::class, 'show'])->whereNumber('map')->name('show');
        Route::get('/{map}/run', [MapTrainerController::class, 'run'])->whereNumber('map')->name('run');
        Route::post('/{map}/finish', [MapTrainerController::class, 'finish'])->whereNumber('map')
            ->middleware('throttle:30,1')->name('finish');
    });

// Страница родителя по ссылке без входа (Parent\ParentPageController) и
// возврат из ЮKassa после оплаты (Payments\ReturnController) — родитель на
// сайте не авторизован, поэтому без 'auth'.
Route::middleware('throttle:30,1')->group(function () {
    Route::get('/p/{token}', [\App\Http\Controllers\Parent\ParentPageController::class, 'show'])
        ->middleware('feature:parent_page')
        ->name('parent.show');
    Route::post('/p/{token}/pay/{offer}', [\App\Http\Controllers\Parent\ParentPageController::class, 'pay'])
        ->where('offer', '[tc][0-9]+')
        ->middleware(['feature:parent_page', 'feature:payments', 'throttle:10,1'])
        ->name('parent.pay');
    // Личная ссылка на оплату (Payments\PayLink) — тоже без входа.
    Route::get('/pay/{token}', [\App\Http\Controllers\Payments\PayLinkController::class, 'show'])
        ->where('token', '[A-Za-z0-9]{24}')
        ->middleware('feature:payments')
        ->name('pay.link');
    Route::post('/pay/{token}/{offer}', [\App\Http\Controllers\Payments\PayLinkController::class, 'start'])
        ->where(['token' => '[A-Za-z0-9]{24}', 'offer' => '[tc][0-9]+'])
        ->middleware(['feature:payments', 'throttle:10,1'])
        ->name('pay.link.start');
    Route::get('/pay/return/{uuid}', \App\Http\Controllers\Payments\ReturnController::class)
        ->middleware('feature:payments')
        ->whereUuid('uuid')
        ->name('pay.return');
});
