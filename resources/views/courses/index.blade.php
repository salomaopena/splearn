@extends('layouts.app', ['title' => __('catalog.title')])
@section('content')
<p class="text-body-secondary">{{ __('catalog.intro') }}</p>
@if (! $courses)
<div class="panel empty">
  <span class="empty__icon"><i class="bi bi-collection-play" aria-hidden="true"></i></span>
  <h2>{{ __('catalog.none_title') }}</h2>
  <p>{{ __('catalog.none_text') }}</p>
</div>
@else
<ul class="catalog">
  @foreach ($courses as ['course' => $c, 'status' => $status, 'access' => $access, 'progress' => $progress])
  @php($open = route('courses.show', $c->slug))
  <li @class(['panel', 'catalog__card', 'is-current' => session('course') === $c->slug])>
    <a class="catalog__cover" href="{{ $open }}" tabindex="-1" aria-hidden="true" @if ($cover = $c->coverUrl()) style="background-image:url('{{ $cover }}')" @endif>
      @unless ($cover)<span class="catalog__mono">&lt;{{ $c->slug }} /&gt;</span>@endunless
    </a>
    <div class="catalog__body">
      <div class="catalog__badges">
        @if ($c->levelKey())<span class="tag">{{ __($c->levelKey()) }}</span>@endif
        @if ($c->isDraft())<span class="tag tag--warn">{{ __('catalog.draft') }}</span>@endif
        @if ($status === 'active')<span class="tag tag--primary"><i class="bi bi-check2" aria-hidden="true"></i> {{ __('enroll.enrolled') }}</span>@endif
        @if ($access && session('course') === $c->slug)<span class="tag">{{ __('catalog.current') }}</span>@endif
      </div>
      <h2 class="catalog__title"><a href="{{ $open }}">{{ $c->title() }}</a></h2>
      @if ($c->lead())<p class="catalog__lead">{{ $c->lead() }}</p>@endif
      <p class="catalog__meta">
        <span><i class="bi bi-layers" aria-hidden="true"></i> {{ __('catalog.modules_n', ['n' => count($c->modules())]) }}</span>
        <span><i class="bi bi-play-btn" aria-hidden="true"></i> {{ __('course.lessons_n', ['n' => count($c->lessonIds())]) }}</span>
        @if ($c->hours())<span><i class="bi bi-clock" aria-hidden="true"></i> {{ __('course.hours', ['n' => fmt_number($c->hours())]) }}</span>@endif
      </p>
      <div class="catalog__foot">
        @if ($progress > 0)
        <div class="catalog__progress"><span class="bar" aria-hidden="true"><span style="width: {{ $progress }}%"></span></span><small>{{ __('catalog.progress', ['n' => $progress]) }}</small></div>
        @endif
        @if ($access)
        <a class="btn btn-sm {{ $progress > 0 ? 'btn-grad' : 'btn-ghost' }}" href="{{ $open }}">{{ __($progress > 0 ? 'catalog.continue' : 'catalog.start') }}<span class="visually-hidden">: {{ $c->title() }}</span></a>
        @else
        <div class="enroll-actions"><x-enroll-action :course="$c" :status="$status" size="btn-sm" /></div>
        @endif
      </div>
    </div>
  </li>
  @endforeach
</ul>
@endif
@endsection
