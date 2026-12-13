{{-- Плитка экспоната: квадрат картинки (или значок вида) и название. --}}
<span class="cul-tile-pic">
  @if($tile->wallUrl())
    <img src="{{ $tile->wallUrl() }}" alt="" loading="lazy" decoding="async">
  @else
    <span aria-hidden="true">{{ $tile->kindIcon() }}</span>
  @endif
</span>
<span>{{ $tile->title }}</span>
