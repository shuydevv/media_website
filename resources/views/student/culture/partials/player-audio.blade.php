{{-- Мини-плеер музыки на карточке экспоната (вместо таблички «Музыка»):
     обложка трека, на ней название и Plyr (play, полоса, время), при
     нескольких отрывках — «назад / вперёд» и список. Скрипт — в styles.blade.php
     (data-cul-player). Отрывки грузятся только по нажатию (preload=none). --}}
@php $first = $tracks[0]; @endphp
<div class="cul-player" data-cul-player data-tracks='@json($tracks)'>
  {{-- Название и управление — прямо на обложке, на затемнении снизу. --}}
  <div class="cul-player-cover">
    @if($first['cover'])
      <img src="{{ $first['cover'] }}" alt="" data-player-cover decoding="async">
    @else
      <span class="cul-player-cover-ico" aria-hidden="true">🎵</span>
    @endif
    <div class="cul-player-over">
      <div class="cul-player-now">
        <span class="cul-player-kicker">🎧 Послушать @if(count($tracks) > 1)<span data-player-pos>1</span> из {{ count($tracks) }}@endif</span>
        <span class="cul-player-title" data-player-title>{{ $first['label'] }}</span>
      </div>
      <div class="cul-player-row">
        @if(count($tracks) > 1)
          <button type="button" class="cul-player-skip" data-player-prev aria-label="Предыдущий отрывок">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M6 5h2v14H6zM20 5v14L9 12z"/></svg>
          </button>
        @endif
        <div class="cul-player-plyr"><audio preload="none" src="{{ $first['url'] }}"></audio></div>
        @if(count($tracks) > 1)
          <button type="button" class="cul-player-skip" data-player-next aria-label="Следующий отрывок">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true"><path d="M16 5h2v14h-2zM4 5l11 7-11 7z"/></svg>
          </button>
        @endif
      </div>
    </div>
  </div>
  @if(count($tracks) > 1)
    <ol class="cul-player-list">
      @foreach($tracks as $n => $t)
        <li><button type="button" data-player-track="{{ $n }}" @class(['is-on' => $n === 0])>{{ $t['label'] }}</button></li>
      @endforeach
    </ol>
  @endif
  <div class="cul-player-credit" data-player-credit>{{ collect([$first['credit'], $first['cover_credit']])->filter()->implode(' · ') }}</div>
</div>
