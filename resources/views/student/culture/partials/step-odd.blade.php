{{-- «Лишний»: у трёх общее (автор, век или стиль), найти четвёртый.
     Признак показывается после ответа. --}}
<div class="cul-q mt-0">Что здесь лишнее?<small>У трёх экспонатов есть общее, у одного — нет</small></div>

<div class="cul-tiles">
  @foreach($options as $i => $tile)
    @if($answered)
      <div class="cul-tile {{ $i === $correctIndex ? 'is-right' : ($i === $chosenIndex ? 'is-wrong' : 'is-faded') }}" @if($i === $correctIndex) data-pulse @endif>
        @include('student.culture.partials.tile', ['tile' => $tile])
        <span class="cul-tile-year">{{ $tile->whenText() }}</span>
      </div>
    @else
      <button type="button" class="cul-tile term-option"
              hx-post="{{ route('student.culture.session.choose', $session) }}" hx-vals='{"choice": {{ $i }}}'
              hx-target="#terms-app" hx-swap="innerHTML" hx-disabled-elt=".term-option">
        @include('student.culture.partials.tile', ['tile' => $tile])
      </button>
    @endif
  @endforeach
</div>

@if($answered)
  <div class="cul-label">{{ $current['label'] }}</div>
@endif
@include('student.culture.partials.answer-footer')
