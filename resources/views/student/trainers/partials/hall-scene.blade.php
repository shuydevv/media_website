{{-- Зал «Качалки»: по секции на зал (видна одна — активная). В зале —
     полоса стены сверху, под ней пол, станции рядами только на полу в
     порядке из config/trainers.php. До 13.12.2026 снаряды стояли по координатам
     x/y, но на фоне перестало хватать места; теперь ряды переносятся и
     зал растёт вниз — удлиняется пол, стена та же (решение автора от
     13.12.2026). Одна и та же разметка на ПК и на телефоне (.gym-mini —
     снаряды мельче).
     Ждёт $halls, $active, $icons, $badgeColor из index.blade.php. --}}
@foreach($halls as $hall)
  <section class="gym-hall" data-hall-panel="{{ $hall['key'] }}" aria-label="{{ $hall['title'] }}" style="--accent: {{ $hall['accent'] }}; --wall-k: {{ $hall['wall_k'] }};" @if($hall['key'] !== $active) hidden @endif>
    @if($hall['wall'])
      <div class="gym-clip" style="--wall-img: url('{{ $hall['wall'] }}'); --wall-ratio: {{ $hall['wall_ratio'] }}; --floor-img: url('{{ $hall['floor'] }}'); --floor-color: {{ $hall['floor_color'] }};">
        <div class="gym-wall"></div>
        <div class="gym-ground"></div>
        <div class="gym-shade"></div>
      </div>
    @else
      <div class="gym-clip is-empty"></div>
    @endif

    @if($hall['locked'])
      <div class="gym-locked">
        <span class="gym-locked-icon">{!! $icons['lock'] !!}</span>
        <div>
          <div class="gym-locked-title">{{ $hall['title'] }} закрыт</div>
          <div class="gym-locked-note">{{ $hall['locked_note'] }}</div>
        </div>
      </div>
    @endif

    <div class="gym-floor">
      @foreach($hall['stations'] as $s)
        <div class="gym-station is-{{ $s['state'] }}" style="--z: {{ $s['size'] }}; --mz: {{ $s['msize'] }};">
          @if($s['state'] === 'open')
            <a href="{{ $s['url'] }}" class="gym-hit" aria-label="{{ $s['title'] }}: {{ $s['quest'] ?? $s['note'] }}">
          @else
            <button type="button" class="gym-hit" data-station-toggle aria-expanded="false">
          @endif
              <span class="gym-object">
                @if($s['badge'])<span class="gym-ring"></span>@endif
                <span class="gym-spot"></span>
                @if($s['image'])
                  <img src="{{ $s['image'] }}" alt="">
                @else
                  <span class="gym-ph" aria-hidden="true">{{ $s['emoji'] ?: '🏋️' }}</span>
                @endif
                @if($s['state'] === 'soon')<span class="gym-soon">скоро</span>@endif
              </span>
              <span class="gym-tag">
                @if($s['emoji'])<span class="gym-tag-emoji" aria-hidden="true">{{ $s['emoji'] }}</span>@endif{{ $s['title'] }}
                @if($s['badge'])
                  <span class="gym-count" style="background: {{ $badgeColor($s['situation']) }}">{{ $s['badge'] }}</span>
                @elseif($s['state'] === 'open' && empty($s['off_plan']))
                  <span class="gym-done" title="На сегодня всё">{!! $icons['check'] !!}</span>
                @endif
              </span>
          @if($s['state'] === 'open')
            </a>
          @else
            </button>
          @endif
          {{-- Подсказка — по наведению на ПК; на телефоне не показывается
               (открытая станция по тапу сразу ведёт в тренажёр). --}}
          <div class="gym-tip" role="tooltip">
            @if($s['state'] === 'soon')<span class="gym-tip-soon">В разработке</span>@endif
            <div class="gym-tip-title">{{ $s['title'] }}</div>
            <div>
              @if($s['state'] === 'locked')
                Нет доступа. {{ $hall['locked_note'] }}
              @else
                {{ $s['note'] }}
              @endif
            </div>
            @if($s['state'] === 'open')<div class="gym-tip-cta">{{ $s['cta'] }} →</div>@endif
          </div>
        </div>
      @endforeach
    </div>
  </section>
@endforeach
