{{-- resources/views/student/library/proof.blade.php
     Вся книга одной страницей, с ответами, — вычитка для автора. Поле шага
     added — что добавлено к конспекту автора: такое место выделено. --}}
@extends('layouts.main')

@section('title', 'Вычитка: '.$book->title)
@section('back_url', route('student.library.book', $book))

@section('content')
@include('student.library.partials.styles')
<style>
  .lb-proof h2.lb-proof-ch { margin: 28px 0 12px; font-size: 20px; font-weight: 600; }
  .lb-proof .lb-card { margin-bottom: 12px; }
  .lb-added { margin: 0 0 12px; padding: 8px 12px; border-radius: 10px; font-size: 14px; background: rgb(var(--d-amber-50, 255 251 235)); border: 1px solid rgb(var(--d-amber-300, 252 211 77)); }
  .lb-proof ul { margin: 0 0 10px; padding-left: 20px; list-style: disc; line-height: 1.5; }
  .lb-proof li.is-right { font-weight: 600; color: rgb(var(--d-green-700, 21 128 61)); }
</style>
<div class="lb lb-mid lb-proof">
  <h1 class="lb-h1">{{ $book->title }}</h1>
  <p class="lb-muted">Темы финала: {{ implode('; ', $book->content['final']['themes'] ?? []) ?: 'не заданы' }}</p>
  @foreach($book->chapters() as $i => $chapter)
    <h2 class="lb-proof-ch">{{ $i + 1 }}. {{ $chapter['title'] }}</h2>
    @foreach($chapter['steps'] as $step)
      @if($step['kind'] === 'check')
        <article class="lb-card">
          <div class="lb-label">Вопрос · {{ config('library.levels.'.($step['level'] ?? 1).'.title') }}</div>
          @if(!empty($step['added']))<div class="lb-added">Добавлено: {{ $step['added'] }}</div>@endif
          <h3 class="lb-title">{{ $step['question'] }}</h3>
          @php $form = $step['form'] ?? 'choice'; @endphp
          @if(!empty($step['quote']))<p>«{{ $step['quote'] }}»</p>@endif
          @if($form === 'choice' && !empty($step['image']))<img src="/storage/{{ $step['image'] }}" alt="" class="lb-q-img">@endif
          <ul>
            @if($form === 'choice')
              @foreach($step['options'] as $n => $option)<li class="{{ $n === $step['answer'] ? 'is-right' : '' }}">{{ $option }}</li>@endforeach
            @elseif($form === 'map')
              @foreach($step['spots'] as $n => $spot)<li class="{{ $n === $step['answer'] ? 'is-right' : '' }}">{{ $spot['name'] }}</li>@endforeach
            @elseif($form === 'order')
              @foreach($step['items'] as $n => $item)<li>{{ $n + 1 }}) {{ $item }}</li>@endforeach
            @else
              @foreach($step['items'] as $item)<li>{{ $item['text'] }} — <b>{{ $item['ok'] ? 'верно' : 'неверно' }}</b>. {{ str_replace('**', '', $item['why']) }}</li>@endforeach
            @endif
          </ul>
          <div class="lb-text">{{ str_replace('**', '', $step['why'] ?? '') }}</div>
        </article>
      @else
        @if(!empty($step['added']))<div class="lb-added">Добавлено: {{ $step['added'] }}</div>@endif
        <div class="lb-muted">{{ config('library.levels.'.($step['level'] ?? 1).'.title') }} уровень</div>
        <div data-card="{{ json_encode($step, JSON_UNESCAPED_UNICODE) }}"></div>
      @endif
    @endforeach
  @endforeach
</div>
@endsection

@push('page-scripts')
<script>
  document.querySelectorAll('[data-card]').forEach(function (n) {
    n.appendChild(window.PTLibrary.card(JSON.parse(n.dataset.card)));
  });
</script>
@endpush
