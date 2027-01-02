@extends('layouts.app', ['title' => __('search.title')])
@section('content')
@php($mark = App\Http\Controllers\SearchController::mark(...))
<form class="search-page" method="get" action="{{ route('search') }}" role="search">
  <label class="visually-hidden" for="search-q">{{ __('app.search') }}</label>
  <i class="bi bi-search" aria-hidden="true"></i>
  <input class="form-control" type="search" id="search-q" name="q" value="{{ $query }}" placeholder="{{ __('app.search_hint') }}" autofocus maxlength="100">
  <button class="btn btn-grad" type="submit">{{ __('app.search') }}</button>
</form>
@if (! $ready)
<p class="text-body-secondary">{{ __('search.hint') }}</p>
@elseif (! $total)
<div class="panel empty">
  <span class="empty__icon"><i class="bi bi-search" aria-hidden="true"></i></span>
  <h2>{{ __('search.none_title', ['q' => $query]) }}</h2>
  <p>{{ __('search.none_text') }}</p>
</div>
@else
<p class="text-body-secondary" role="status">{{ __('search.count', ['n' => $total, 'q' => $query]) }}</p>
@foreach ($groups as $group => $items)
<section class="panel mb-3" aria-labelledby="g-{{ $loop->index }}">
  <div class="panel__head"><h2 class="panel__title" id="g-{{ $loop->index }}">{{ __($group) }} <span class="counter">{{ count($items) }}</span></h2></div>
  <ul class="search-results">
    @foreach ($items as $r)
    <li>
      <span class="next-list__icon" aria-hidden="true"><i class="bi {{ $r['icon'] }}"></i></span>
      <div class="next-list__body">
        <a href="{{ $r['url'] }}">{!! $mark($r['title'], $query) !!}</a>
        @if ($r['text'] !== '')<small>{!! $mark($r['text'], $query) !!}</small>@endif
      </div>
    </li>
    @endforeach
  </ul>
</section>
@endforeach
@endif
@endsection
