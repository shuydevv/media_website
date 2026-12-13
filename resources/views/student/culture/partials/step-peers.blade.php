{{-- «Современники»: какие из четырёх созданы в том же веке (верных 1–2).
     Отметить плитки и нажать «Проверить» (скрипт partials/session-extra).
     После ответа под плитками — даты. --}}
<div class="grid gap-4 sm:grid-cols-[minmax(0,12rem)_minmax(0,1fr)] sm:items-center">
  @include('student.culture.partials.picture', ['item' => $item, 'h' => 200])
  <div class="min-w-0">
    <span class="cul-kind">{{ $item->kindIcon() }} {{ $item->kindLabel() }}</span>
    <div class="cul-title">{{ $item->title }}</div>
    @if($answered)
      <div class="mt-1 text-sm text-zinc-600">{{ $item->whenText() }}</div>
    @elseif($item->askedAuthor())
      <div class="mt-1 text-sm text-zinc-500">{{ $item->askedAuthor() }}</div>
    @endif
  </div>
</div>

<div class="cul-q">Что создано в том же веке?<small>Отметь всё подходящее</small></div>

<form data-multi method="POST" action="{{ route('student.culture.session.pick', $session) }}"
      hx-post="{{ route('student.culture.session.pick', $session) }}"
      hx-target="#terms-app" hx-swap="innerHTML" hx-disabled-elt="find button">
  @csrf
  <div class="cul-tiles">
    @foreach($options as $i => $tile)
      @php
        $isRight = in_array((int) $tile->id, $right, true);
        $wasPicked = in_array($i, $picked, true);
      @endphp
      @if($answered)
        <div class="cul-tile {{ $isRight ? 'is-right' : ($wasPicked ? 'is-wrong' : 'is-faded') }}" @if($isRight) data-pulse @endif>
          @include('student.culture.partials.tile', ['tile' => $tile])
          <span class="cul-tile-year">{{ $tile->whenText() }}</span>
          @if($isRight && !$wasPicked)<span class="cul-tile-miss">не отмечено</span>@endif
        </div>
      @else
        <button type="button" class="cul-tile" data-pick="{{ $i }}" aria-pressed="false">
          <span class="cul-check" aria-hidden="true">✓</span>
          @include('student.culture.partials.tile', ['tile' => $tile])
        </button>
      @endif
    @endforeach
  </div>
  @unless($answered)
    <x-ui.button type="submit" variant="game-main" class="cul-check-btn relative mt-5 text-sm sm:text-base" data-multi-submit disabled>
      <span class="btn-label">Проверить</span>
      @include('student.terms.partials.spinner')
    </x-ui.button>
  @endunless
</form>
@include('student.culture.partials.answer-footer')
