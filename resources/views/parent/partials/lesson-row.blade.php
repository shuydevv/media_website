{{-- Строка урока на странице родителя. $l — из ParentReport::course(). --}}
@php [$text, $tone] = $badges[$l['state']]; @endphp
<div class="pp-row">
    <div class="pp-row__main">
        <div class="pp-row__title">{{ $l['title'] }}</div>
        <div class="pp-row__sub">{{ $l['date']->format('d.m.Y') }}@if($l['live']) · был(а) на трансляции@endif</div>
    </div>
    <x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>
</div>
