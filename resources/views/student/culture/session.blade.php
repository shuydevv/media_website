{{-- Сессия тренажёра культуры: экскурсия или повторение. Каркас и общий
     скрипт — как у терминов, дат и личностей
     (student/terms/partials/session-script); свои — стили .cul-*,
     соответствие, отметка нескольких ответов и «Проявка». --}}
@extends('layouts.main')

@section('title', $kindLabel.' — Школа Полтавского')

@section('back_url', route('student.culture.index'))

@section('content')
<style>
  @media (max-width: 1279px) {
    #student-bottom-nav, #student-bottom-nav-reveal { display: none !important; }
    body.student-portal { padding-bottom: 0 !important; }
  }
</style>
@include('student.culture.partials.styles')
<div id="terms-app">
  @include('student.culture.partials.region')
</div>
@endsection

@push('page-scripts')
  @include('student.terms.partials.session-script')
  @include('student.culture.partials.match-script')
  @include('student.culture.partials.session-extra')
@endpush
