@php
    $u = $user;
    $s = $size ?? 36;
    $parts = preg_split('/\s+/', trim((string) $u->name)) ?: [''];
    $initials = strtoupper(mb_substr($parts[0] ?? '', 0, 1) . (count($parts) > 1 ? mb_substr(end($parts), 0, 1) : ''));
    $usePhoto = ($u->avatar_style ?? 'initials') === 'photo' && ! empty($u->avatar_path);
    $color = $u->avatar_color ?: '#212529';
@endphp
@if ($usePhoto)
    <img src="{{ asset('storage/' . $u->avatar_path) }}?v={{ optional($u->updated_at)->timestamp }}" alt=""
         class="rounded-circle flex-shrink-0" style="width:{{ $s }}px;height:{{ $s }}px;object-fit:cover">
@else
    <span class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-bold flex-shrink-0"
          style="width:{{ $s }}px;height:{{ $s }}px;background:{{ $color }};font-size:{{ round($s * 0.4) }}px">{{ $initials }}</span>
@endif