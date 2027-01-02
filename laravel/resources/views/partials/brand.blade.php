@if ($logo = $theme?->asset('logo'))
@if ($dark = $theme->asset('logo_dark'))
<img class="brand__logo brand__logo--light" src="{{ $logo }}" alt="{{ config('splearn.name') }}"><img class="brand__logo brand__logo--dark" src="{{ $dark }}" alt="{{ config('splearn.name') }}">
@else
<img class="brand__logo" src="{{ $logo }}" alt="{{ config('splearn.name') }}">
@endif
@else
<span class="mono">&lt;</span>SP<span class="mono">/&gt;</span>
@endif
