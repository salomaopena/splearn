{{-- The user's photo, or their initials. --}}
@props(['user'])
@if ($src = App\Support\Avatar::url($user))
<span {{ $attributes->class(['avatar', 'avatar--img']) }}><img src="{{ $src }}" alt="" loading="lazy" decoding="async"></span>
@else
<span {{ $attributes->class('avatar') }}>{{ $user->initials() }}</span>
@endif
