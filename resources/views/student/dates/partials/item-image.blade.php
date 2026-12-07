{{-- Картинка события (4:3) или портрет правителя (квадрат) справа от названия.
     Нет картинки — ничего. $small — уменьшенная (шаги с вопросами).
     id с префиксом term-photo- и hx-preserve — как у фото терминов и личностей:
     пока на экране тот же элемент, htmx не пересоздаёт картинку и она не мигает. --}}
@if($src = $item->imageUrl())
  @php
    $small = $small ?? false;
    $box = $item->isReign()
        ? ($small ? 'w-16 h-16 sm:w-20 sm:h-20' : 'w-20 h-20 sm:w-28 sm:h-28')
        : ($small ? 'w-24 sm:w-32 aspect-[4/3]' : 'w-28 sm:w-48 aspect-[4/3]');
  @endphp
  <img id="term-photo-d{{ $item->id }}-{{ $small ? 's' : 'l' }}" hx-preserve="true" src="{{ $src }}" alt=""
       class="{{ $box }} shrink-0 rounded-xl object-cover bg-gray-100 border border-gray-200"
       loading="lazy" decoding="async">
@endif
