@props(['href', 'active' => false, 'icon' => null, 'primary' => false])
<a href="{{ $href }}" @class(['sc-nav-link', 'is-active' => $active, 'sc-nav-pos' => $primary]) @if($active) aria-current="page" @endif>
    @if($icon)<img src="{{ asset('images/ui/'.$icon.'.svg') }}" alt="" aria-hidden="true">@endif
    <span>{{ $slot }}</span>
</a>
