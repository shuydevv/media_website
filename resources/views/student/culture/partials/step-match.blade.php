{{-- «Соответствие как в ЕГЭ»: 4 памятника и 6 авторов (или описаний), два
     лишних. Ответ — цифры в клеточки бланка (скрипт partials/match-script),
     каждая буква засчитывается отдельно. На расписание и корм не влияет. --}}
@php $answered = $result !== null; @endphp

<div id="cul-match" data-answered="{{ $answered ? 1 : 0 }}" data-rows="{{ count($rows) }}" data-options="{{ count($options) }}">
  <span class="cul-tag">🎓 Как в ЕГЭ</span>
  <div class="cul-task">
    {{ $isAuthor ? 'Установите соответствие между памятниками культуры и их авторами.' : 'Установите соответствие между памятниками культуры и их характеристиками.' }}
  </div>

  <div class="cul-match">
    <div>
      <div class="cul-col-title">Памятники</div>
      <div class="cul-left">
        @foreach($rows as $row)
          <div class="cul-lrow {{ $answered ? ($row['ok'] ? 'r-ok' : 'r-bad') : '' }}" @if($answered && $row['ok']) data-pulse @endif>
            <b>{{ $row['letter'] }})</b>{{ $row['text'] }}
            @if($answered && !$row['ok'])
              <div class="cul-lrow-fix">Верно: {{ $row['right'] }}{{ $isAuthor ? ' — '.$options[$row['right'] - 1] : '' }}</div>
            @endif
          </div>
        @endforeach
      </div>
    </div>
    <div>
      <div class="cul-col-title">{{ $isAuthor ? 'Авторы' : 'Характеристики' }}</div>
      <ol class="cul-right">
        @foreach($options as $j => $text)
          <li class="{{ $answered && !in_array($optionIds[$j], $matchedIds, true) ? 'is-extra' : '' }}">
            <span>{{ $j + 1 }})</span><span>{{ $text }}</span>
          </li>
        @endforeach
      </ol>
    </div>
  </div>

  @if(!$answered)
    <form id="cul-match-form" class="cul-answer" method="POST" action="{{ route('student.culture.session.match', $session) }}"
          hx-post="{{ route('student.culture.session.match', $session) }}"
          hx-target="#terms-app" hx-swap="innerHTML" hx-disabled-elt="find button">
      @csrf
      <input type="hidden" name="answer" id="cul-match-answer" value="">
      <div class="pin-field">
        <div class="pin-boxes">
          @foreach($rows as $row)
            <div class="cul-cell"><span class="cul-cell-l">{{ $row['letter'] }}</span><div class="pin-box" data-box></div></div>
          @endforeach
        </div>
        <input id="cul-match-input" class="cul-pin-input" type="text" inputmode="numeric" autocomplete="off"
               maxlength="{{ count($rows) }}" aria-label="Ответ: цифры по буквам">
      </div>
      <x-ui.button type="submit" variant="game-main" class="cul-check-btn relative text-sm sm:text-base" disabled>
        <span class="btn-label">Проверить</span>
        @include('student.terms.partials.spinner')
      </x-ui.button>
    </form>
  @else
    <div class="cul-answer" aria-label="Ответ">
      <div class="pin-field">
        <div class="pin-boxes">
          @foreach($rows as $row)
            <div class="cul-cell">
              <span class="cul-cell-l">{{ $row['letter'] }}</span>
              <div class="pin-box filled {{ $row['ok'] ? 'is-ok' : 'is-bad' }}">{{ $row['chosen'] ?: '–' }}</div>
            </div>
          @endforeach
        </div>
      </div>
    </div>
    @include('student.culture.partials.next-button', ['label' => 'Далее'])
  @endif

  @unless($answered)
    @include('student.culture.partials.report')
  @endunless
</div>
