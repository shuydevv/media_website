{{-- «Что это?»: картинка → название из четырёх. Без картинки — по описанию
     (fact). «Проявка» — картинка под сеткой, плитки открываются по одной
     (скрипт partials/session-extra), отвечать можно в любой момент. --}}
@php $develop = ($current['develop'] ?? false) && !$answered; @endphp

@if($current['develop'] ?? false)<span class="cul-tag mb-3">🔍 Проявка</span>@endif

@if($current['mode'] === 'image')
  @include('student.culture.partials.picture', ['item' => $item, 'h' => 300, 'develop' => $develop])
@else
  <span class="cul-kind">{{ $item->kindIcon() }} {{ $item->kindLabel() }} · {{ $item->whenText() }}</span>
  <div class="cul-fact">{{ $item->fact }}</div>
@endif

<div class="cul-q">Что это?</div>

@include('student.culture.partials.choice-options', [
  'labels' => array_map(fn ($o) => $o?->title, $options),
  'owners' => array_map(fn ($o) => $o ? ($o->askedAuthor() ? $o->askedAuthor().', ' : '').$o->whenText() : null, $options),
])
@include('student.culture.partials.answer-footer')
