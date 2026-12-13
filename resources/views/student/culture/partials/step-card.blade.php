{{-- Экскурсия: карточка экспоната. После всех карточек — «экзамен смотрителя». --}}
<div class="cul-step-no mb-3">Экспонат {{ $cardNo }} из {{ $cardsTotal }}</div>
@include('student.culture.partials.item-card', ['item' => $item])

<form class="mt-6" method="POST" action="{{ route('student.culture.session.card', $session) }}"
      hx-post="{{ route('student.culture.session.card', $session) }}"
      hx-target="#terms-app" hx-swap="innerHTML" hx-disabled-elt="find button">
  @csrf
  <x-ui.button type="submit" variant="game-main" class="relative cul-next-btn" data-autofocus>
    <span class="btn-label">{{ $cardsLeft > 1 ? 'Дальше' : 'К экзамену смотрителя' }}</span>
    @include('student.terms.partials.spinner')
  </x-ui.button>
</form>
