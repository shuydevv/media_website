{{-- Варианты с одним ответом: $labels — тексты, $owners — подпись под
     вариантом после ответа (что это / чьё это). Разметка как у личностей:
     общий скрипт анимирует .term-option, [data-pulse], .term-option-faded. --}}
<div class="term-options space-y-2">
  @foreach($labels as $i => $label)
    @if($answered)
      <div @if($i === $correctIndex) data-pulse @endif
           class="w-full text-left rounded-xl border px-4 py-3 text-sm sm:text-base
                  {{ $i === $correctIndex ? 'bg-emerald-50 border-emerald-300 text-emerald-800' : ($i === $chosenIndex ? 'bg-amber-50 border-amber-300 text-amber-800' : ($correct ? 'term-option-faded bg-surface border-gray-200 text-zinc-300' : 'bg-surface border-gray-200 text-zinc-500')) }}">
        {{ $label }}
        @if(($owners[$i] ?? null) && !($correct && $i !== $correctIndex))
          <span class="cul-owner {{ $i === $correctIndex ? 'is-right' : '' }}">{{ $owners[$i] }}</span>
        @endif
      </div>
    @else
      <button type="button"
              class="term-option w-full text-left rounded-xl border border-zinc-300 bg-surface px-4 py-3 text-sm sm:text-base text-zinc-900 hover:bg-zinc-50 active:bg-zinc-100 transition"
              hx-post="{{ route('student.culture.session.choose', $session) }}"
              hx-vals='{"choice": {{ $i }}}'
              hx-target="#terms-app" hx-swap="innerHTML"
              hx-disabled-elt=".term-option">
        {{ $label }}
      </button>
    @endif
  @endforeach
</div>
