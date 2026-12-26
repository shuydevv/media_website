{{-- Личная ссылка на оплату (Payments\PayLink). $user, $payUrl --}}
<div class="flex flex-wrap items-center gap-2 mb-1">
    <input type="text" readonly value="{{ $payUrl }}" class="ui-input flex-1 min-w-[240px] text-sm" id="pay-link-input"
           onclick="this.select()" aria-label="Ссылка на оплату">
    <x-ui.button size="xs" type="button"
                 onclick="(function(b){var i=document.getElementById('pay-link-input');navigator.clipboard.writeText(i.value).then(function(){b.textContent='Скопировано';setTimeout(function(){b.textContent='Скопировать'},1500)})})(this)">Скопировать</x-ui.button>
    <x-ui.button size="xs" variant="ghost" href="{{ $payUrl }}" target="_blank" rel="noopener">Открыть</x-ui.button>
</div>
<div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-zinc-500">
    <span>Постоянная, работает без входа: можно отправить ученику или родителю. Отчёта об учёбе там нет.</span>
    <form method="POST" action="{{ route('admin.user.pay-link.store', $user) }}" data-confirm="Сделать новую ссылку? Старая перестанет работать.">
        @csrf
        <button class="text-apple-blue-700 hover:underline">Новая ссылка</button>
    </form>
</div>
