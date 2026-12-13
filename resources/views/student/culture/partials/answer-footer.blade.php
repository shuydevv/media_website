{{-- Низ задания после ответа: всегда кнопка «Далее» — автоперехода в культуре
     нет (после ответа ученик рассматривает картинку и читает); до ответа и
     после ошибки — жалоба. --}}
@if($answered)
  @include('student.culture.partials.next-button', ['label' => 'Далее'])
@endif
@unless($answered && $correct)
  @include('student.culture.partials.report')
@endunless
