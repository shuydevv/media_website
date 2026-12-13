{{-- «Чьих рук дело?»: название (и картинка) → автор из четырёх. После
     ответа под каждым автором — его работа из базы. --}}
<div class="grid gap-4 sm:grid-cols-[minmax(0,14rem)_minmax(0,1fr)] sm:items-center">
  @include('student.culture.partials.picture', ['item' => $item, 'h' => 220])
  <div class="min-w-0">
    <span class="cul-kind">{{ $item->kindIcon() }} {{ $item->kindLabel() }} · {{ $item->whenText() }}</span>
    <div class="cul-title">{{ $item->title }}</div>
  </div>
</div>

<div class="cul-q">Чьих рук дело?</div>

@include('student.culture.partials.choice-options', [
  'labels' => array_map(fn ($o) => $o?->author, $options),
  'owners' => array_map(fn ($o) => $o?->title, $options),
])
@include('student.culture.partials.answer-footer')
