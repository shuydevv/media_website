{{-- Заход в этап карты. Задания собирает скрипт из данных карты
     (partials/run-script), итог уходит на student.maps.finish. --}}
@extends('layouts.main')

@section('title', $map->title.' — '.$payload['stageTitle'])

@section('back_url', route('student.maps.show', $map))

@section('content')
<style>
  @media (max-width: 1279px) {
    #student-bottom-nav, #student-bottom-nav-reveal { display: none !important; }
    body.student-portal { padding-bottom: 0 !important; }
  }
</style>
@include('student.maps.partials.styles')
<div class="mp-run">
  <div class="mp-run-top">
    <a href="{{ route('student.maps.show', $map) }}" class="mp-btn mp-btn--ghost" style="padding:8px 12px" aria-label="Выйти">✕</a>
    <div class="mp-bar"><i id="mp-bar"></i></div>
    <span class="mp-muted" id="mp-count"></span>
  </div>
  <div class="mp-muted">{{ $payload['stageTitle'] }} · {{ $map->title }}</div>
  <div id="mp-screen" class="mp-panel" style="margin-top:10px"></div>
</div>
@endsection

@push('page-scripts')
<script>window.MP_DATA = @json($payload);</script>
@include('student.maps.partials.run-script')
@endpush
