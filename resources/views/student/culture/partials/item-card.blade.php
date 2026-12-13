{{-- Карточка экспоната: картинка (или табличка) и паспорт — автор, дата,
     город, стиль, одна фраза из fact. Одна и та же на экскурсии и в музее. --}}
@php
  $tracks = $item->audioTracks();
  // Музыка с отрывками — вместо таблички мини-плеер с обложкой (колонка слева).
  $shape = $item->imageShape() ?? ($tracks && !$item->image_path ? 'player' : 'plaque');
  // Книги, наука, театр и пр.: картинка (портрет автора или изобретение) — квадратная обложка на ПК.
  // Нет своей картинки и нет плеера/отрывков фильма — иллюстрация (только здесь и в музее, не в заданиях).
  $ill = !$item->image_path && !$tracks && !$item->videoTracks() ? $item->illustrationUrl() : null;
  if ($ill) {
      $shape = 'cover';
  }
  if ($item->image_path && in_array($item->kind, ['literature', 'music', 'science', 'other', 'theatre'], true)) {
      $shape = 'cover';
  }
@endphp
{{-- На компьютере: широкая картина — сверху во всю ширину, узкая/квадратная —
     слева. На телефоне всегда одно и то же: картинка, под ней текст. --}}
{{-- Широкие здания и памятники на ПК — в половину ширины (картины — во всю). --}}
<div @class(['cul-card', 'cul-card--'.$shape, 'cul-card--half' => $shape === 'wide' && in_array($item->kind, ['architecture', 'sculpture'], true)])>
  <div class="cul-card-media">
    @if($ill)
      <figure class="cul-ill">
        <img src="{{ $ill }}" alt="" decoding="async">
        @if($item->illustrationCaption())<figcaption>{{ $item->illustrationCaption() }}</figcaption>@endif
      </figure>
    @elseif($shape === 'player')
      @include('student.culture.partials.player-audio', ['tracks' => $tracks])
    @else
      @include('student.culture.partials.picture', ['item' => $item, 'h' => $shape === 'wide' ? 420 : 440, 'details' => true])
    @endif
  </div>
  <div class="cul-card-info min-w-0">
    @php [$egeBars, $egeLabel] = $item->egeBadge(); @endphp
    <div class="cul-kind-row">
      <span class="cul-kind">{{ $item->kindIcon() }} {{ $item->kindLabel() }}</span>
      <span class="cul-ege cul-ege-{{ $egeBars }}" title="Как часто встречается в заданиях ЕГЭ">
        <span class="cul-ege-bars" aria-hidden="true"><i></i><i></i><i></i></span>{{ $egeLabel }}
      </span>
    </div>
    <div class="cul-title">{{ $item->title }}</div>
    <div class="cul-card-body">
    {{-- Два списка: «кто и когда» и «при ком, где, как». У широкой картины
         на компьютере стоят двумя колонками, иначе сливаются в один столбец. --}}
    <div class="cul-facts">
    <dl class="cul-facts-col">
      @if($item->author)
        <dt>Автор</dt>
        <dd>{{ $item->author }}@unless($item->authorAsked())<span class="cul-unasked">имя в ЕГЭ не спрашивают</span>@endunless</dd>
      @endif
      {{-- Когда: часть века / десятилетие крупно, точные годы — мелко (решение
           автора 09.12.2026: точный год в ЕГЭ почти не спрашивают). --}}
      <dt>Когда</dt>
      <dd>
        @if($item->when_label && $item->when_label !== $item->date_label)
          {{ \Illuminate\Support\Str::ucfirst($item->when_label) }}<span class="cul-years">{{ $item->date_label }}</span>
        @else
          {{ $item->date_label }}
        @endif
      </dd>
    </dl>
    <dl class="cul-facts-col">
      @if($item->ruler)<dt>{{ $item->year_from >= 1917 ? 'Глава страны' : 'Правление' }}</dt><dd>{{ $item->ruler }}</dd>@endif
      @if($item->city)<dt>Где</dt><dd>{{ $item->city }}</dd>@endif
      @if($item->style_group)
        <dt>{{ $item->kind === 'literature' ? 'Направление' : 'Стиль' }}</dt><dd>{{ $item->style_group }}</dd>
      @endif
      @if($item->genre)<dt>Жанр</dt><dd>{{ $item->genre }}</dd>@endif
    </dl>
    </div>
    <div class="cul-fact">{{ $item->fact }}</div>
    @if($tracks && $shape !== 'player')
      {{-- Отрывки у экспоната с картинкой — тот же мини-плеер под паспортом. --}}
      <div class="cul-listen">@include('student.culture.partials.player-audio', ['tracks' => $tracks])</div>
    @endif
    </div>
  </div>
</div>
