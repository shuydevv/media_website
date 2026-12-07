{{--
    Поля содержания урока — общие для create.blade.php и edit.blade.php.
    $lesson — редактируемый урок или null при создании.
    Привязка к курсу/сессии сюда не входит: при создании она выбирается, при
    редактировании только показывается.
--}}
@php
    $lesson = $lesson ?? null;
    $kinescopeHint = 'Только код видео — то, что идёт после https://kinescope.io/';
@endphp

<x-ui.card class="space-y-4">
    <x-ui.input name="title" label="Тема урока" value="{{ old('title', $lesson?->title) }}" required />

    <x-ui.textarea name="description" label="Описание" rows="4">{{ old('description', $lesson?->description) }}</x-ui.textarea>

    <x-ui.select name="lesson_type" label="Тип урока">
        <option value="">— не выбран —</option>
        <option value="theory" @selected(old('lesson_type', $lesson?->lesson_type) === 'theory')>Теория</option>
        <option value="practice" @selected(old('lesson_type', $lesson?->lesson_type) === 'practice')>Практика</option>
    </x-ui.select>
</x-ui.card>

<x-ui.card class="space-y-4">
    <h2 class="sans-medium text-lg text-zinc-900">Видео и материалы</h2>

    <x-ui.input name="meet_link" label="Трансляция" value="{{ old('meet_link', $lesson?->meet_link) }}" :hint="$kinescopeHint" autocomplete="off" />

    {{-- Наш чат или чат Kinescope (lessons.live_chat). Скрытый 0 — снятая галочка тоже уходит в форму. --}}
    <div>
        <input type="hidden" name="live_chat" value="0">
        <x-ui.checkbox name="live_chat" :checked="(bool) old('live_chat', $lesson?->live_chat ?? true)">Наш чат трансляции (без галочки — чат Kinescope)</x-ui.checkbox>
    </div>

    <x-ui.input name="recording_link" label="Запись" value="{{ old('recording_link', $lesson?->recording_link) }}" :hint="$kinescopeHint" autocomplete="off" />

    @if ($lesson)
        <x-ui.input type="number" name="chat_shift_seconds" label="Сдвиг чата в записи, ±сек"
                    value="{{ old('chat_shift_seconds', \App\Models\LessonChat::where('lesson_id', $lesson->id)->value('shift_seconds') ?? 0) }}"
                    hint="Обычно 0. Если в записи сообщения появляются раньше, чем нужно, — поставьте плюс, позже — минус." min="-3600" max="3600" />
        @if ($lesson->meet_link)
            <p class="text-sm"><a href="{{ route('live-chat.console.lesson', $lesson) }}" target="_blank" class="text-blue-600 hover:underline">Пульт чата этого урока ↗</a></p>
        @endif
    @endif

    <x-ui.input name="short_class" label="Выжимка — короткий урок" value="{{ old('short_class', $lesson?->short_class) }}" :hint="$kinescopeHint" autocomplete="off" />

    <x-ui.input type="url" name="notes_link" label="Конспект" value="{{ old('notes_link', $lesson?->notes_link) }}"
                hint="Полная ссылка на файлообменник." placeholder="https://" inputmode="url" />

    {{-- Ужимается в браузере до отправки (public/js/image-shrink.js), на сервере — WebP до 1600px. --}}
    <x-ui.input type="file" name="image" :label="$lesson ? 'Новое изображение' : 'Изображение'" accept="image/*"
                data-shrink="1600" data-shrink-quality="0.85"
                data-shrink-webp="{{ \App\Service\ImageCompressor::webpSupported() ? 1 : 0 }}" />
    <script src="{{ asset('js/image-shrink.js') }}" defer></script>

    @if ($lesson?->image)
        <div>
            <p class="ui-hint mt-0 mb-1.5">Текущее изображение:</p>
            <img src="{{ asset('storage/' . $lesson->image) }}" alt="Изображение урока" class="w-32 rounded-lg border border-gray-200">
        </div>
    @endif
</x-ui.card>
