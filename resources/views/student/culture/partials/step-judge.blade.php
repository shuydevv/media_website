{{-- «Суждения о памятнике»: картинка (название — после ответа) или название,
     отметить все верные. Засчитывается только всё верно, как в ЕГЭ. После
     ответа у неверных подписано, как правильно. --}}
@if($item->image_path)
  @include('student.culture.partials.picture', ['item' => $item, 'h' => 280])
  @if($answered)<div class="mt-3 sans-medium text-zinc-900">{{ $item->title }}</div>@endif
@else
  <span class="cul-kind">{{ $item->kindIcon() }} {{ $item->kindLabel() }}</span>
  <div class="cul-title">{{ $item->title }}</div>
@endif

<div class="cul-q">{{ $item->image_path ? 'Что верно об этом памятнике?' : 'Что верно об этом?' }}<small>Отметь все верные суждения</small></div>

<form data-multi method="POST" action="{{ route('student.culture.session.pick', $session) }}"
      hx-post="{{ route('student.culture.session.pick', $session) }}"
      hx-target="#terms-app" hx-swap="innerHTML" hx-disabled-elt="find button">
  @csrf
  <div class="cul-stmts">
    @foreach($statements as $i => $s)
      @php $wasPicked = in_array($i, $picked, true); @endphp
      @if($answered)
        @php
          $class = $s['ok'] ? ($wasPicked ? 'is-true' : 'is-miss') : ($wasPicked ? 'is-false-picked' : 'is-false');
          $note = $s['ok'] ? ($wasPicked ? 'Верно' : 'Верно — не отмечено') : 'Неверно. Правильно: '.$s['fix'];
        @endphp
        <div class="cul-stmt {{ $class }}" @if($s['ok']) data-pulse @endif>
          <span class="cul-box" aria-hidden="true">{{ $wasPicked ? '✓' : '' }}</span>
          <span>{{ $s['text'] }}<span class="cul-stmt-note">{{ $note }}</span></span>
        </div>
      @else
        <button type="button" class="cul-stmt" data-pick="{{ $i }}" aria-pressed="false">
          <span class="cul-box" aria-hidden="true">✓</span>
          <span>{{ $s['text'] }}</span>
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
