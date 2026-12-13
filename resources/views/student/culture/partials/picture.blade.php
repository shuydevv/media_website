{{-- Картинка экспоната целиком ($h — наибольшая высота). У книг, открытий,
     музыки и кино картинки нет — табличка со значком вида ($plaqueTitle —
     подпись на табличке, если показывать название можно). id с префиксом
     term-photo- и hx-preserve — как у портретов: при подмене шага та же
     картинка не мигает. $develop — «Проявка»: сетка 4×4 поверх. $details —
     показать точки деталей (только на карточке экспоната, не в заданиях). --}}
@php $h = $h ?? 340; @endphp
@if($item->image_path)
  @php $spots = ($details ?? false) && !($develop ?? false) ? ($item->details ?? []) : []; @endphp
  <div class="cul-pic" style="--h: {{ $h }}px">
    {{-- Рамка по размеру самой картинки: точки деталей стоят в процентах от неё. --}}
    <span class="cul-pic-frame">
      <img id="term-photo-c{{ $item->id }}-{{ $h }}" @unless($develop ?? false) hx-preserve="true" @endunless src="{{ $item->imageUrl() }}" alt="" decoding="async">
      @foreach($spots as $n => $spot)
        {{-- Под деталью; у нижнего края (где кружку не хватит места) — над ней. --}}
        <button type="button" class="cul-spot{{ $spot['y'] > 88 ? ' cul-spot--up' : '' }}" style="left: {{ $spot['x'] }}%; top: {{ $spot['y'] }}%"
                data-spot="{{ $n }}" data-x="{{ $spot['x'] }}" data-y="{{ $spot['y'] }}" data-fx="{{ $spot['fx'] ?? $spot['x'] }}" data-fy="{{ $spot['fy'] ?? $spot['y'] }}" aria-label="Деталь: {{ $spot['title'] }}">{{ $n + 1 }}</button>
      @endforeach
      @if($spots)
        {{-- Только глаз (и на компьютере, и на телефоне); подпись — во всплывающей подсказке. --}}
        <button type="button" class="cul-spots-toggle" data-spots-toggle title="Скрыть или показать метки" aria-label="Скрыть или показать метки">
          <span data-when-on><x-icon name="eye-off" /></span><span data-when-off><x-icon name="eye" /></span>
        </button>
        {{-- Компьютер: окно с увеличенным фрагментом и подписью, внутри картины. --}}
        <span class="cul-pop" data-spot-pop hidden>
          <button type="button" class="cul-pop-close" data-spot-close aria-label="Закрыть">×</button>
          <span class="cul-zoom" data-spot-zoom></span>
          <span class="cul-pop-body" data-spot-body></span>
        </span>
      @endif
    </span>
    @if($develop ?? false)
      <div class="cul-develop" data-develop aria-hidden="true">@for($i = 0; $i < 16; $i++)<span></span>@endfor</div>
    @endif
  </div>
  @if($spots)
    {{-- Подпись детали: по нажатию на точку (скрипт — в styles.blade.php). --}}
    <div class="cul-spot-cap" data-spot-cap>
      <div class="cul-spot-hint">👆 Нажми на точки — там интересные детали</div>
      {{-- Телефон: увеличенный фрагмент под картиной, подпись ниже. --}}
      <div class="cul-zoom cul-zoom--cap" data-spot-zoom hidden></div>
      @foreach($spots as $n => $spot)
        <div class="cul-spot-text" data-spot-text="{{ $n }}" hidden>
          {{-- Без заголовка: текст сам начинается с того, кто это и что делает. --}}
          <b>{{ $n + 1 }}.</b> {{ $spot['text'] }}
        </div>
      @endforeach
    </div>
  @endif
@else
  @php $videos = ($details ?? false) ? $item->videoTracks() : []; @endphp
  <div @class(['cul-plaque', 'cul-plaque--video' => $videos]) style="--ph: {{ min($h, 170) }}px">
    @if($videos)
      {{-- Фильм с отрывками (только на карточке экспоната): play открывает окно с плеером. --}}
      @if($videos[0]['poster'])<img class="cul-plaque-poster" src="{{ $videos[0]['poster'] }}" alt="" decoding="async">@endif
      <button type="button" class="cul-video-play" data-cul-video='@json($videos)' aria-label="Смотреть отрывок">
        <svg viewBox="0 0 24 24" width="30" height="30" fill="currentColor" aria-hidden="true"><path d="M8 5v14l11-7z"/></svg>
      </button>
      <div class="cul-plaque-kind">🎬 Смотреть {{ count($videos) > 1 ? count($videos).' отрывка' : 'отрывок' }}</div>
    @else
      <div class="cul-plaque-ico" aria-hidden="true">{{ $item->kindIcon() }}</div>
      <div class="cul-plaque-kind">{{ $item->kindLabel() }}</div>
    @endif
  </div>
@endif
