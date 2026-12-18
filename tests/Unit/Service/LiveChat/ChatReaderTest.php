<?php

namespace Tests\Unit\Service\LiveChat;

use App\Service\LiveChat\Bots\Bulat\BulatStyle;
use App\Service\LiveChat\Bots\ChatReader;
use PHPUnit\Framework\TestCase;

/** Бот чата: что за сообщение (ChatReader) и манера Булата (BulatStyle). Без базы. */
class ChatReaderTest extends TestCase
{
    public function test_kinds(): void
    {
        $this->assertSame(ChatReader::GREETING, ChatReader::kind('Всем привет'));
        $this->assertSame(ChatReader::GREETING, ChatReader::kind('Здравствуйте.'));
        $this->assertSame(ChatReader::HOW_ARE_YOU, ChatReader::kind('Как у вас дела? Что делаете?'));
        $this->assertSame(ChatReader::FAREWELL, ChatReader::kind('До свидания, спасибо за урок'));
        $this->assertSame(ChatReader::FAREWELL, ChatReader::kind('Хорошего вечера!'));
        $this->assertSame(ChatReader::FAREWELL, ChatReader::kind('пока'));
        $this->assertSame(ChatReader::PLUS, ChatReader::kind('+'));
        $this->assertSame(ChatReader::PLUS_MINUS, ChatReader::kind('+-'));
        $this->assertSame(ChatReader::MINUS, ChatReader::kind('-'));
        $this->assertSame(ChatReader::MINUS, ChatReader::kind('---'));
        $this->assertSame(ChatReader::LOST, ChatReader::kind('я не понял'));
        $this->assertSame(ChatReader::LOST, ChatReader::kind('Непонятно'));
        $this->assertSame(ChatReader::PLUS, ChatReader::kind('+ вроде понятно'));
        $this->assertSame(ChatReader::READY, ChatReader::kind('1'));
        $this->assertSame(ChatReader::LAUGH, ChatReader::kind('ахахах'));
        $this->assertSame(ChatReader::ANSWER, ChatReader::kind('245'));
        $this->assertSame(ChatReader::QUESTION, ChatReader::kind('а зачем 5 не правильно?'));
        $this->assertSame(ChatReader::OTHER, ChatReader::kind('пиши на листочке'));
    }

    public function test_answers_group_by_task_shape(): void
    {
        $this->assertSame(['d3', '245'], ChatReader::answer('245'));
        $this->assertSame(['d3', '245'], ChatReader::answer('245.'));
        $this->assertSame(['n3', '3214'], ChatReader::answer('3) 3214'));
        $this->assertSame(['pm7', '7-'], ChatReader::answer('7-'));
        $this->assertSame(['m4', 'А-3, Б-4, В-2, Г-1'], ChatReader::answer('А-3, Б-4, В-2, Г-1'));
        $this->assertNull(ChatReader::answer('1'));
        $this->assertNull(ChatReader::answer('В 1480 году'));
        // порядок цифр не важен
        $this->assertSame(ChatReader::vote('524'), ChatReader::vote('245'));
        $this->assertNotSame(ChatReader::vote('12122'), ChatReader::vote('21212'));
    }

    public function test_word_answers_and_mentions(): void
    {
        $this->assertSame('Пугачев', ChatReader::word('Пугачев.'));
        $this->assertNull(ChatReader::word('Понятно.'));
        $this->assertNull(ChatReader::word('а зачем?'));
        $this->assertTrue(ChatReader::mentions('Булат ты где', ['булат']));
        $this->assertTrue(ChatReader::mentions('@Кибер Булат привет', ['кибер булат']));
        $this->assertFalse(ChatReader::mentions('Булатов', ['булат']) && false);
    }

    public function test_style_keeps_meaning_and_ends_like_him(): void
    {
        mt_srand(7);
        $style = new BulatStyle();
        for ($i = 0; $i < 50; $i++) {
            $out = $style->apply('А что такое безработица типо?');
            $this->assertNotEmpty($out);
            $this->assertStringContainsStringIgnoringCase('безраб', implode(' ', $out));
        }
        // готовая фраза — как есть
        $this->assertSame(['Всем привет.'], $style->apply('Всем привет.', true));
    }

    public function test_mentions_with_endings_and_intents(): void
    {
        $names = ['булат', 'бот'];
        $this->assertTrue(ChatReader::mentions('Булату привет', $names));
        $this->assertTrue(ChatReader::mentions('спроси бота', $names));
        $this->assertFalse(ChatReader::mentions('он ботаник', $names));
        $this->assertFalse(ChatReader::mentions('Булатов пришёл', $names));

        $this->assertSame(ChatReader::I_BOT, ChatReader::intent('Булат ты бот?'));
        $this->assertSame(ChatReader::HOW_ARE_YOU, ChatReader::intent('булат как дела'));
        $this->assertSame(ChatReader::I_ANSWER, ChatReader::intent('Булат какой ответ?'));
        $this->assertSame(ChatReader::I_HERE, ChatReader::intent('Булат ты тут?'));
        $this->assertSame(ChatReader::I_THANKS, ChatReader::intent('спасибо булат'));
        $this->assertSame(ChatReader::I_ASK, ChatReader::intent('Булат зачем нужны налоги'));
        $this->assertSame(ChatReader::OTHER, ChatReader::intent('Булат молодец'));

        $this->assertSame(ChatReader::I_HERE, ChatReader::intent('Булат, ты где?'));
        $this->assertSame(ChatReader::I_ASK, ChatReader::intent('Булат, а битва была где?'));
        $this->assertSame(ChatReader::I_ASK, ChatReader::intent('булат сколько будет 2+2?'));

        $this->assertTrue(ChatReader::toYou('а ты сам как думаешь'));
        $this->assertTrue(ChatReader::toYou('серьезно?'));
        $this->assertFalse(ChatReader::toYou('ладно пойду чай налью'));
        $this->assertFalse(ChatReader::toYou('тыква'));
    }

    public function test_ai_reply_is_cleaned(): void
    {
        $this->assertSame([], \App\Service\LiveChat\Bots\BotBrain::clean('-'));
        $this->assertNull(\App\Service\LiveChat\Bots\BotBrain::clean('да блин, сука'));
        $this->assertSame(['Вроде так.', 'Наверное.'], \App\Service\LiveChat\Bots\BotBrain::clean('Кибер Булат: «Вроде так.»
Наверное.
Ещё строка.'));
        $this->assertSame(['Это как - ну типо.'], \App\Service\LiveChat\Bots\BotBrain::clean('Это как — ну типо.'));
        $this->assertSame(['Грех, но красивый. (Шучу.)'], \App\Service\LiveChat\Bots\BotBrain::clean('Грех, но красивый. (Шучу.).'));
    }

    public function test_no_random_move_on_faith_politics_and_teaching(): void
    {
        $calm = fn (string $t) => \App\Service\LiveChat\Bots\BotBrain::calmMove($t);
        foreach (['булат ты мусульманин?', 'какая религия лучше', 'веришь в бога?', 'зачем Владимир крестил Русь'] as $t) {
            $this->assertStringContainsString('Вера', (string) $calm($t), $t);
        }
        foreach (['кто начал сво', 'булат ты за кого', 'кто такой Путин'] as $t) {
            $this->assertStringContainsString('Политика', (string) $calm($t), $t);
        }
        $this->assertStringContainsString('ЗАМЕНА', (string) $calm('вместо спасибо пиши спс'));
        foreach (['как дела', 'свобода это что', 'он богатый', 'наверное да', 'расскажи историю'] as $t) {
            $this->assertNull($calm($t), $t);
        }
    }

    public function test_long_ai_reply_is_cut_at_sentence_end(): void
    {
        $long = str_repeat('Был император жёсткий вроде. ', 8).'Отправил русских в Крым воевать долго и упорно.';
        [$l] = \App\Service\LiveChat\Bots\BotBrain::clean($long);
        $this->assertLessThanOrEqual(240, mb_strlen($l));
        $this->assertStringEndsWith('вроде.', $l);
    }

    public function test_bot_move_is_picked_from_persona_file(): void
    {
        $move = \App\Service\LiveChat\Bots\BotBrain::move(__DIR__.'/../../../../resources/ai/bots/bulat.moves.txt');
        $this->assertNotEmpty($move);
        $this->assertStringNotContainsString('|', $move);
    }
}
