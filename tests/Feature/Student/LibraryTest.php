<?php

namespace Tests\Feature\Student;

use App\Models\Category;
use App\Models\LibraryBook;
use App\Models\LibraryReview;
use App\Models\Task;
use App\Models\TaskRound;
use App\Models\User;
use App\Service\Bank\BankImporter;
use App\Service\Library\Library;
use App\Service\Library\LibraryImporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Библиотека: доступ, чтение, повторение ошибок, финал с кормом один раз. */
class LibraryTest extends TestCase
{
    private function book(string $status = LibraryBook::PUBLISHED): LibraryBook
    {
        $question = fn (string $key) => ['key' => $key, 'kind' => 'check', 'card' => 'card-1', 'question' => 'Вопрос?', 'options' => ['а', 'б'], 'answer' => 1, 'why' => 'Потому.'];
        $data = [
            'subject' => 'history', 'key' => 'b1', 'title' => 'Первая книга', 'section' => 'Раздел',
            'final' => ['themes' => ['тема']],
            'chapters' => [
                ['key' => 'c1', 'title' => 'Глава один', 'steps' => [['key' => 'card-1', 'kind' => 'page', 'title' => 'Карточка', 'blocks' => [['t' => 'p', 'text' => 'Текст'], ['t' => 'p', 'text' => 'Подробность', 'level' => 2]]], $question('q-1')]],
                ['key' => 'c2', 'title' => 'Глава два', 'steps' => [$question('q-2'), ['key' => 'card-2', 'kind' => 'page', 'level' => 2, 'title' => 'Подробнее', 'blocks' => [['t' => 'p', 'text' => 'Текст']]]]],
                ['key' => 'c3', 'title' => 'Глава три', 'steps' => [['key' => 'card-3', 'kind' => 'page', 'level' => 2, 'title' => 'Для продвинутого', 'blocks' => [['t' => 'p', 'text' => 'Текст']]]]],
            ],
        ];
        $this->assertSame([], LibraryImporter::validate($data));
        app(LibraryImporter::class)->apply($data);
        $book = LibraryBook::firstOrFail();
        $book->update(['status' => $status]);

        return $book;
    }

    private function student(string $table = 'hist_trainer_users'): User
    {
        $user = User::factory()->create(['role' => User::ROLE_READER, 'fish_corm_balance' => 0]);
        DB::table($table)->insert(['user_id' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return $user;
    }

    private function bank(): void
    {
        $tasks = [];
        foreach ([1, 2, 3, 5, 6, 7] as $n) {
            $tasks[] = ['ext' => $n, 'number' => $n, 'block' => '1', 'theme' => 'тема', 'explanation' => 'Разбор.', 'status' => 'active', 'also' => [],
                'type' => 'test', 'question' => 'Задание '.$n, 'options' => ['а', 'б', 'в'], 'answer' => '1'];
        }
        app(BankImporter::class)->apply(
            ['subject' => 'history', 'max_by_number' => array_fill_keys(range(1, 7), 1), 'tasks' => $tasks],
            Category::create(['title' => 'История'])
        );
    }

    private function read(User $user, LibraryBook $book): void
    {
        foreach (['c1' => 'q-1', 'c2' => 'q-2'] as $chapter => $step) {
            $this->actingAs($user)->postJson(route('student.library.step', [$book, $chapter]), ['step' => $step, 'done' => true])->assertOk();
        }
    }

    private function playFinal(User $user, LibraryBook $book, int $wrong): TaskRound
    {
        $this->actingAs($user)->post(route('student.library.final', $book))->assertRedirect();
        $round = TaskRound::where('user_id', $user->id)->latest('id')->firstOrFail();
        foreach (array_keys($round->items) as $i) {
            $url = route('student.history-ege.round.answer', $round);
            $this->actingAs($user)->postJson($url, ['position' => $i, 'answer' => $i < $wrong ? '2' : '1'])->assertOk();
            if ($i < $wrong) {
                $this->actingAs($user)->postJson($url, ['position' => $i, 'mode' => 'reveal'])->assertOk();
            }
        }

        return $round->fresh();
    }

    public function test_drafts_and_foreign_subject_are_closed(): void
    {
        $book = $this->book(LibraryBook::DRAFT);
        $student = $this->student();
        $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);

        $this->actingAs($student)->get(route('student.library.index'))->assertForbidden();
        $this->actingAs($student)->get(route('student.library.book', $book))->assertNotFound();
        $this->actingAs($student)->post(route('student.library.publish', $book))->assertForbidden();
        $this->actingAs($admin)->get(route('student.library.index'))->assertOk()->assertSee('Черновик');
        $this->actingAs($admin)->get(route('student.library.proof', $book))->assertOk()->assertSee('Потому.');
        $this->actingAs($admin)->post(route('student.library.publish', $book))->assertRedirect();

        $this->actingAs($student)->get(route('student.library.index'))->assertOk()->assertSee('Первая книга')->assertDontSee('Черновик');
        $this->actingAs($student)->get(route('student.library.proof', $book))->assertNotFound();
        $this->actingAs($student)->get(route('student.trainers.index'))->assertOk()->assertSee(route('student.library.index'));
        $this->actingAs($this->student('term_trainer_users'))->get(route('student.library.book', $book))->assertNotFound();
        $this->actingAs($this->student('term_trainer_users'))->get(route('student.trainers.index'))->assertDontSee(route('student.library.index'));
    }

    public function test_reading_is_remembered_and_bookmarks_work(): void
    {
        $book = $this->book();
        $user = $this->student();
        $library = app(Library::class);

        $this->actingAs($user)->postJson(route('student.library.step', [$book, 'c1']), ['step' => 'q-1'])->assertOk()->assertJson(['read' => false]);
        $this->assertSame('q-1', $library->progress($user, $book)->chapters['c1']['step']);
        $this->get(route('student.library.index'))->assertOk()->assertSee('33%')->assertSee('Глава один');
        $this->get(route('student.library.chapter', [$book, 'c1']))->assertOk();
        $this->get(route('student.library.chapter', [$book, 'нет']))->assertNotFound();

        // Запись места, пришедшая позже «дочитано», главу не открывает заново.
        $this->read($user, $book);
        $this->postJson(route('student.library.step', [$book, 'c1']), ['step' => 'card-1'])->assertOk()->assertJson(['read' => true]);
        $this->assertSame(100, $library->percent($book, $library->progress($user, $book), 1));

        $this->postJson(route('student.library.bookmark', $book), ['card' => 'card-1', 'on' => true])->assertOk();
        $this->postJson(route('student.library.bookmark', $book), ['card' => 'card-1', 'on' => true])->assertOk();
        $this->postJson(route('student.library.bookmark', $book), ['card' => 'q-1', 'on' => true])->assertStatus(422);
        $this->assertSame(['card-1'], $library->progress($user, $book)->bookmarks);
        $this->get(route('student.library.bookmarks'))->assertOk()->assertSee('Первая книга');
        $this->postJson(route('student.library.bookmark', $book), ['card' => 'card-1', 'on' => false])->assertOk();
        $this->assertSame([], $library->progress($user, $book)->bookmarks);
    }

    public function test_levels_add_chapters_steps_and_blocks(): void
    {
        $book = $this->book();
        $user = $this->student();
        $library = app(Library::class);
        $this->actingAs($user)->get(route('student.library.book', $book))->assertOk()->assertSee('Глава два')->assertDontSee('Глава три');
        $this->get(route('student.library.chapter', [$book, 'c1']))->assertOk()->assertDontSee('Подробность');
        $this->get(route('student.library.chapter', [$book, 'c3']))->assertNotFound();
        $this->read($user, $book);

        $this->post(route('student.library.level', $book), ['level' => 3])->assertSessionHasErrors('level');
        $this->post(route('student.library.level', $book), ['level' => 2])->assertRedirect();
        $this->get(route('student.library.book', $book))->assertSee('Глава три')->assertSee('на этом уровне есть новое');
        $this->get(route('student.library.chapter', [$book, 'c1']))->assertOk()->assertSee('Подробность');
        // Дочитанное на базовом остаётся, финал не закрывается.
        $row = $library->progress($user, $book);
        $this->assertNotNull($row->read_at);
        $this->assertTrue($library->isDone($row, 'c1', 1));
        $this->assertFalse($library->isDone($row, 'c1', 2));
    }

    public function test_going_back_keeps_the_furthest_place(): void
    {
        $book = $this->book();
        $user = $this->student();
        foreach (['q-1', 'card-1'] as $step) {
            $this->actingAs($user)->postJson(route('student.library.step', [$book, 'c1']), ['step' => $step])->assertOk();
        }
        $state = app(Library::class)->progress($user, $book)->chapters['c1'];
        $this->assertSame(['card-1', 'q-1'], [$state['step'], $state['far']]);
        $this->postJson(route('student.library.step', [$book, 'c1']), ['step' => 'card-2'])->assertStatus(422);
    }

    public function test_wrong_checks_come_back_by_schedule(): void
    {
        $book = $this->book();
        $user = $this->student();
        $answer = fn (string $key, bool $ok) => $this->actingAs($user)->postJson(route('student.library.check', $book), ['check' => $key, 'correct' => $ok])->assertOk();

        $answer('q-1', false);
        $answer('q-2', true);
        $this->assertSame(1, LibraryReview::count());
        // Верный ответ в тот же день срок не двигает.
        $answer('q-1', true);
        $this->assertSame(0, app(Library::class)->shelf($user, 'history')['due']);

        foreach ([1, 3, 7] as $days) {
            $this->travel($days)->days();
            $this->assertCount(1, app(Library::class)->due($user, 'history'));
            $this->get(route('student.library.review'))->assertOk()->assertSee('Потому.');
            $answer('q-1', true);
            $this->assertSame([], app(Library::class)->due($user, 'history'));
        }
        $this->assertNull(LibraryReview::first()->due_on);
    }

    public function test_final_opens_after_reading_and_pays_once(): void
    {
        $this->bank();
        $book = $this->book();
        $user = $this->student();
        $this->actingAs($user)->post(route('student.library.final', $book))->assertRedirect(route('student.library.book', $book));
        $this->assertSame(0, TaskRound::count());

        $this->read($user, $book);
        $failed = $this->playFinal($user, $book, 3);
        $this->assertSame([5, 0, 2], [(int) $failed->total, (int) $failed->corm_awarded, (int) $failed->score]);
        $this->assertNull(app(Library::class)->progress($user, $book)->gold_at);

        $passed = $this->playFinal($user, $book, 1);
        $this->assertSame(3, (int) $passed->corm_awarded);
        $this->assertNotNull(app(Library::class)->progress($user, $book)->gold_at);
        // Не попавшееся в первом финале задание пришло во втором.
        $this->assertNotEmpty(array_diff($passed->items, $failed->items));

        $again = $this->playFinal($user, $book, 0);
        $this->assertSame(0, (int) $again->corm_awarded);
        $this->assertSame(3, (int) $user->fresh()->fish_corm_balance);
        $this->get(route('student.history-ege.round', $again))->assertOk()->assertSee(route('student.library.book', $book));
        // Финал не попадает в повторы станции «Задания».
        $this->assertSame(0, DB::table('user_tasks')->count());
    }

    public function test_final_and_station_round_do_not_interrupt_each_other(): void
    {
        $this->bank();
        $book = $this->book();
        $user = $this->student();
        $this->read($user, $book);
        $this->actingAs($user)->post(route('student.library.final', $book));
        $final = TaskRound::firstOrFail();
        $this->post(route('student.history-ege.start'), ['numbers' => [1]]);

        $this->assertSame(TaskRound::IN_PROGRESS, $final->fresh()->status);
        $this->assertNotSame($final->id, TaskRound::latest('id')->first()->id);
        // Незаконченный финал продолжается, а не выдаётся заново.
        $this->post(route('student.library.final', $book))->assertRedirect(route('student.history-ege.round', $final));
        $this->assertSame(2, TaskRound::count());
    }

    public function test_pick_final_prefers_unseen_and_different_numbers(): void
    {
        $pool = [['id' => 1, 'number' => 5], ['id' => 2, 'number' => 5], ['id' => 3, 'number' => 2], ['id' => 4, 'number' => 7]];
        $this->assertSame([3, 1, 4], array_column(Library::pickFinal($pool, [], 3), 'id'));
        $this->assertSame([3, 2, 4], array_column(Library::pickFinal($pool, [1], 3), 'id'));
    }

    public function test_shipped_books_are_valid_and_reimport_keeps_status(): void
    {
        Storage::fake('public');
        $this->artisan('library:import')->assertSuccessful();
        $files = glob(base_path('docs/library/*/*.json'));
        $this->assertSame(count($files), LibraryBook::where('status', LibraryBook::DRAFT)->count());

        LibraryBook::query()->update(['status' => LibraryBook::PUBLISHED]);
        $this->artisan('library:import')->expectsOutputToContain('новых 0, изменённых 0')->assertSuccessful();
        $this->assertSame(count($files), LibraryBook::where('status', LibraryBook::PUBLISHED)->count());

        // Темы финалов есть в банке: опечатка в теме молча оставила бы книгу без финала.
        foreach (['history' => 'docs/bank_history/tasks.json', 'social' => 'docs/bank/tasks.json'] as $subject => $bank) {
            $themes = array_flip(array_filter(array_column(json_decode(file_get_contents(base_path($bank)), true)['tasks'], 'theme')));
            foreach (LibraryBook::where('subject', $subject)->get() as $book) {
                foreach ($book->content['final']['themes'] ?? [] as $theme) {
                    $this->assertArrayHasKey($theme, $themes, $book->title);
                }
            }
        }
    }
}
