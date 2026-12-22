{{-- Строка домашки/пробника на странице родителя. $w — из ParentReport::course(). --}}
@php [$text, $tone] = $badges[$w['state']]; @endphp
<div class="pp-row">
    <div class="pp-row__main">
        <div class="pp-row__title">{{ $w['title'] }}</div>
        <div class="pp-row__sub">
            @if($w['submittedAt'])
                сдано {{ $w['submittedAt']->format('d.m.Y') }}@if($w['late']) · после срока@endif
            @elseif($w['dueAt'])
                срок {{ $w['dueAt']->format('d.m.Y') }}
            @elseif($w['date'])
                {{ $w['date']->format('d.m.Y') }}
            @endif
        </div>
    </div>
    <div class="pp-row__side">
        @if($w['percent'] !== null && $w['state'] === 'checked')
            <div class="pp-row__score">
                {{ $w['percent'] }}%
                <small>{{ $w['score'] }} из {{ $w['max'] }}</small>
            </div>
        @endif
        <x-ui.badge :tone="$tone">{{ $text }}</x-ui.badge>
    </div>
</div>
