@props(['href', 'active' => false, 'icon' => null])
<a href="{{ $href }}" class="sc-nav-link {{ $active ? 'is-active' : '' }}" @if($active) aria-current="page" @endif>
    @if($icon)<img src="{{ asset('images/ui/'.$icon.'.svg') }}" alt="" aria-hidden="true">@endif
    <span>{{ $slot }}</span>
</a>
