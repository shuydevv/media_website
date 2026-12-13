{{-- Карточка открытого экспоната — из «Моего музея» и итога сессии. --}}
@extends('layouts.main')

@section('title', $item->title.' — Мой музей')

@section('back_url', route('student.culture.museum', ['hall' => $item->hall]))

@section('content')
@include('student.culture.partials.styles')
<div class="max-w-4xl mx-auto px-4 py-6">
  <div class="mb-3 text-sm text-zinc-500">🖼️ Мой музей · {{ $hallTitle }}</div>
  <x-ui.card>
    @include('student.culture.partials.item-card', ['item' => $item])
    <div class="mt-5 flex items-center gap-2 text-xs text-zinc-500">
      <span>Шаг {{ $row->step }} из {{ $maxStep }}</span>
      <span class="flex gap-1">
        @for($i = 1; $i <= $maxStep; $i++)
          <span class="w-1.5 h-1.5 rounded-full {{ $i <= $row->step ? 'bg-blue-500' : 'bg-gray-200' }}"></span>
        @endfor
      </span>
      <span>· повторение {{ $row->due_on->isPast() && !$row->due_on->isToday() ? 'ждёт' : $row->due_on->translatedFormat('j F') }}</span>
    </div>
  </x-ui.card>
</div>
@endsection
