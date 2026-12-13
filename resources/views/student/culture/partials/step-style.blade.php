{{-- «Определи стиль»: здание или картина по картинке, у литературы — название
     и автор → направление. После ошибки — подсказка: признаки и пример. --}}
@php $isLit = $item->kind === 'literature'; @endphp
@if($isLit)
  <span class="cul-kind">📜 Литература · {{ $item->whenText() }}</span>
  <div class="cul-title">{{ $item->title }}</div>
  <div class="mt-1 text-zinc-600">{{ $item->author }}</div>
@else
  @include('student.culture.partials.picture', ['item' => $item, 'h' => 300])
  <div class="mt-3 sans-medium text-zinc-900">{{ $item->title }}</div>
  {{-- Под названием — то, что в этом задании не спрашивается (решение автора
       09.12.2026): когда (часть века, не точные годы) и автор, если его спрашивают в ЕГЭ. --}}
  <div class="mt-0.5 text-sm text-zinc-500">{{ $item->whenText() }}@if($item->askedAuthor()) · {{ $item->askedAuthor() }}@endif</div>
@endif

<div class="cul-q">{{ $isLit ? 'Какое это литературное направление?' : 'Какой это стиль?' }}</div>

@include('student.culture.partials.choice-options', ['labels' => $current['options'], 'owners' => []])

@if($hint ?? null)
  <div class="cul-hint">
    <span aria-hidden="true">💡</span>
    <div class="min-w-0">
      <div>{{ $hint }}</div>
      @if($hintExample ?? null)
        <figure class="cul-hint-ex">
          <img src="{{ $hintExample->frameUrl() }}" alt="{{ $hintExample->title }}" loading="lazy" decoding="async">
          <figcaption>{{ $hintExample->title }}</figcaption>
        </figure>
      @endif
    </div>
  </div>
@endif
@include('student.culture.partials.answer-footer')
