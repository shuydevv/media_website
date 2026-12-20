@extends('admin.layouts.main')

@section('title', 'Тиктоки чата')

@section('content')
<x-ui.page-header title="Тиктоки чата" />

<p class="text-sm text-zinc-600 mb-4 max-w-2xl">
    Ролики, которые ученики включают на эфире за корм: ученик выбирает категорию, ролик из неё выпадает случайный,
    на одном уроке — без повторов, пока есть новые. Вместе набирают {{ config('live_chat.clips.goal') }},
    ролик идёт {{ config('live_chat.clips.show_seconds') }} секунд без звука. Видео подходит любое: вертикальное, квадратное,
    горизонтальное — кадр не обрезается. Сайт сам убирает звук и сжимает до 1–3 МБ. Ролик, который уже был на уроке, не удаляется, а выключается: он нужен записи.
</p>

@unless ($ffmpeg)
<x-ui.card class="mb-4 max-w-2xl">
    <p class="text-sm text-zinc-900">На сервере нет программы ffmpeg, поэтому новые ролики не сожмутся. Установка: <code>sudo apt install ffmpeg</code>.</p>
</x-ui.card>
@endunless

<x-ui.card class="mb-6 max-w-2xl space-y-4">
    <h2 class="sans-medium text-lg text-zinc-900">Добавить ролики</h2>
    <p class="text-sm text-zinc-600">Можно выбрать сразу несколько. Названием станет имя файла, его видно только здесь.</p>
    <div class="flex flex-wrap items-end gap-3">
        <label class="text-sm text-zinc-700">Категория
            <input id="cc-cat" list="cc-cats" maxlength="32" placeholder="Выберите или впишите новую" class="block mt-1 rounded-lg border border-gray-200 px-2 py-1 text-sm">
        </label>
        <label class="text-sm text-zinc-700">Видео
            <input id="cc-files" type="file" accept="video/*" multiple class="block mt-1 text-sm">
        </label>
        <x-ui.button type="button" size="xs" id="cc-send">Загрузить</x-ui.button>
    </div>
    <p id="cc-progress" class="text-sm text-zinc-600" role="status"></p>
</x-ui.card>
<datalist id="cc-cats">@foreach ($categories as $name => $n)<option value="{{ $name }}">@endforeach</datalist>

@if ($categories->isNotEmpty())
<x-ui.card class="mb-6 max-w-2xl space-y-3">
    <h2 class="sans-medium text-lg text-zinc-900">Категории</h2>
    <p class="text-sm text-zinc-600">Новая появляется сама, когда вы загружаете в неё ролик. Если дать имя другой категории, они объединятся.</p>
    @foreach ($categories as $name => $n)
        <form method="POST" action="{{ route('admin.chat-clips.category') }}" class="flex flex-wrap items-center gap-3">
            @csrf @method('PATCH')
            <input type="hidden" name="from" value="{{ $name }}">
            <input type="text" name="to" value="{{ $name }}" maxlength="32" required aria-label="Название категории" class="rounded-lg border border-gray-200 px-2 py-1 text-sm">
            <x-ui.button type="submit" size="xs">Переименовать</x-ui.button>
            <span class="text-sm text-zinc-600">{{ $n ? 'роликов: '.$n : 'готовых роликов нет — ученики её не видят' }}</span>
        </form>
    @endforeach
</x-ui.card>
@endif

@if ($clips->isEmpty())
    <p class="text-sm text-zinc-500">Роликов пока нет.</p>
@else
<x-ui.table>
    <thead>
        <tr>
            <th class="w-20">Ролик</th>
            <th>Название</th>
            <th class="w-40">Категория</th>
            <th class="w-40">Файл</th>
            <th class="w-24">Показов</th>
            <th class="w-16">Вкл</th>
            <th class="w-24"></th>
        </tr>
    </thead>
    <tbody id="cc-rows">
        @foreach ($clips as $c)
            <tr data-id="{{ $c->id }}" data-status="{{ $c->status }}" class="{{ $c->is_active ? '' : 'opacity-50' }}">
                <td>
                    @if ($c->status === 'ready')
                        <video src="{{ $c->src() }}" poster="{{ $c->poster() }}" preload="none" muted loop playsinline title="Нажмите, чтобы посмотреть"
                               class="cc-video rounded-lg cursor-pointer" style="width: 72px; height: 96px; object-fit: contain"></video>
                    @endif
                </td>
                <td><input type="text" value="{{ $c->title }}" maxlength="64" data-field="title" aria-label="Название" class="cc-field w-full max-w-xs rounded-lg border border-gray-200 px-2 py-1 text-sm"></td>
                <td><input type="text" value="{{ $c->category }}" maxlength="32" list="cc-cats" data-field="category" aria-label="Категория" class="cc-field w-full rounded-lg border border-gray-200 px-2 py-1 text-sm"></td>
                <td class="text-sm text-zinc-600">
                    @if ($c->status === 'ready')
                        {{ number_format($c->bytes / 1048576, 1, ',', '') }} МБ · {{ (int) round($c->duration) }} с
                    @elseif ($c->status === 'processing')
                        Сжимается…
                    @else
                        <span class="text-red-700">{{ $c->error }}</span>
                        @if ($c->source_path)
                            <form method="POST" action="{{ route('admin.chat-clips.retry', $c) }}">@csrf<button class="text-blue-600 underline">Повторить</button></form>
                        @endif
                    @endif
                </td>
                <td class="text-sm">{{ $c->shown_count }}</td>
                <td><input type="checkbox" data-field="is_active" aria-label="Включён" class="cc-field w-4 h-4" @checked($c->is_active)></td>
                <td>
                    @unless ($c->rounds_count)
                        <form method="POST" action="{{ route('admin.chat-clips.destroy', $c) }}" data-confirm="Удалить ролик «{{ $c->title }}»?">@csrf @method('DELETE')<button class="text-sm text-red-700">Удалить</button></form>
                    @endunless
                </td>
            </tr>
        @endforeach
    </tbody>
</x-ui.table>
@endif

<script>
(function () {
  const csrf = document.querySelector('meta[name="csrf-token"]').content;
  const rows = document.getElementById('cc-rows');
  const updateUrl = @json(route('admin.chat-clips.update', 0));
  const uploadUrl = @json(route('admin.chat-clips.upload'));
  const progress = document.getElementById('cc-progress');
  const sendBtn = document.getElementById('cc-send');
  const CHUNK = 900 * 1024;
  let busy = false;

  if (rows) {
    rows.addEventListener('change', (e) => {
      const f = e.target.closest('.cc-field');
      if (!f) return;
      const tr = f.closest('tr');
      const value = f.type === 'checkbox' ? f.checked : f.value.trim();
      if (f.type !== 'checkbox' && !value) { f.value = f.defaultValue; return; } // пустым не бывает
      fetch(updateUrl.replace(/\/0$/, '/' + tr.dataset.id), {
        method: 'PATCH', credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
        body: JSON.stringify({ [f.dataset.field]: value }),
      }).then((r) => { if (!r.ok) alert('Не сохранилось'); });
      if (f.dataset.field === 'is_active') tr.classList.toggle('opacity-50', !value);
    });
    rows.addEventListener('click', (e) => {
      const v = e.target.closest('.cc-video');
      if (v) { if (v.paused) v.play(); else v.pause(); }
    });
    // Что-то сжимается — обновить страницу, когда правка и загрузка не идут.
    if (rows.querySelector('[data-status="processing"]')) {
      setInterval(() => { if (!busy && !document.hidden && !document.getElementById('cc-files').files.length && !document.activeElement.closest('input')) location.reload(); }, 8000);
    }
  }

  async function upload(file, cat, label) {
    const id = Array.from(crypto.getRandomValues(new Uint8Array(12)), (b) => b.toString(16).padStart(2, '0')).join('');
    const total = Math.max(1, Math.ceil(file.size / CHUNK));
    for (let i = 0; i < total; i++) {
      const fd = new FormData();
      fd.append('upload', id);
      fd.append('index', i);
      fd.append('total', total);
      fd.append('name', file.name);
      fd.append('category', cat);
      fd.append('chunk', file.slice(i * CHUNK, (i + 1) * CHUNK), 'chunk');
      const r = await fetch(uploadUrl, { method: 'POST', credentials: 'same-origin', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: fd });
      if (!r.ok) throw new Error((await r.json().catch(() => ({}))).message || 'ошибка ' + r.status);
      progress.textContent = label + ' — ' + Math.round(((i + 1) / total) * 100) + '%';
    }
  }
  sendBtn.addEventListener('click', async () => {
    const files = Array.from(document.getElementById('cc-files').files);
    if (!files.length) { progress.textContent = 'Сначала выберите видео'; return; }
    const cat = document.getElementById('cc-cat').value.trim();
    if (!cat) { progress.textContent = 'Укажите категорию: ученики выбирают её, а не ролик'; return; }
    busy = true;
    sendBtn.disabled = true;
    const bad = [];
    for (let i = 0; i < files.length; i++) {
      const label = (i + 1) + ' из ' + files.length + ': ' + files[i].name;
      try { await upload(files[i], cat, label); } catch (e) { bad.push(files[i].name + ' (' + e.message + ')'); }
    }
    if (bad.length < files.length) {
      if (bad.length) alert('Не загрузились: ' + bad.join(', '));
      location.reload();
      return;
    }
    busy = false;
    sendBtn.disabled = false;
    progress.textContent = 'Не загрузились: ' + bad.join(', ');
  });
})();
</script>
@endsection
