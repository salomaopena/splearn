@extends('layouts.app', ['title' => $lesson->title(), 'heading' => false])
@php($here = route('lessons.show', [$course->slug, $lesson->id]))
@php($bytes = $media->bytes())
@push('styles')
<link href="{{ shared_asset('css/lessons.css') }}" rel="stylesheet">
@endpush
@section('content')
<div class="lesson">
  <div class="lesson__main">
    @if ($media->mode === 'text')
    <section class="lesson__text panel" aria-labelledby="textModeTitle">
      <div class="panel__head">
        <h2 class="panel__title" id="textModeTitle"><i class="bi bi-file-text" aria-hidden="true"></i> {{ __('media.transcript') }}</h2>
        <a class="btn btn-sm btn-ghost" href="{{ $here }}?mode=video"><i class="bi bi-play-btn me-1" aria-hidden="true"></i>{{ __('media.watch_video') }}</a>
      </div>
      @if ($transcript)
      <div class="transcript transcript--read">
        @foreach ($transcript as $cue)
        <p><time>{{ fmt_clock($cue['start']) }}</time> {{ $cue['text'] }}</p>
        @endforeach
      </div>
      @else
      <p class="panel__body text-body-secondary mb-0">{{ __('media.no_transcript') }}</p>
      @endif
    </section>
    @endif
    @include('lessons.player')

    <div class="lesson__head">
      <div class="lesson__kicker">{{ __('lesson.module_n', ['n' => $lesson->module]) }} · {{ $lesson->moduleTitle() }}
        <span class="lesson__dot">·</span> {{ __('lesson.lesson_of', ['n' => $lesson->position, 'total' => count($lessons)]) }}</div>
      <h1 class="lesson__title">{{ $lesson->title() }}</h1>
      <div class="lesson__actions">
        <a @class(['btn', 'btn-ghost', 'disabled' => ! $previous]) @if ($previous) href="{{ route('lessons.show', [$course->slug, $previous->id]) }}" @else aria-disabled="true" @endif aria-label="{{ __('lesson.prev') }}">
          <i class="bi bi-chevron-left" aria-hidden="true"></i><span class="d-none d-sm-inline ms-1">{{ __('lesson.prev') }}</span>
        </a>
        <button class="btn btn-ghost lesson__done" type="button" id="btnDone" aria-pressed="false">
          <i class="bi bi-check2-circle me-1" aria-hidden="true"></i><span>{{ __('lesson.mark_done') }}</span>
        </button>
        <a @class(['btn', 'btn-grad', 'disabled' => ! $next]) @if ($next) href="{{ route('lessons.show', [$course->slug, $next->id]) }}" @else aria-disabled="true" @endif aria-label="{{ __('lesson.next') }}">
          <span class="d-none d-sm-inline me-1">{{ __('lesson.next') }}</span><i class="bi bi-chevron-right" aria-hidden="true"></i>
        </a>
      </div>
    </div>

    <nav class="lesson__modes" aria-label="{{ __('media.label') }}">
      <span class="lesson__modes-label">{{ __('media.label') }}</span>
      <div class="seg">
        @foreach (['video' => 'bi-play-btn', 'audio' => 'bi-headphones', 'text' => 'bi-file-text'] as $mode => $icon)
        @continue(! $media->has($mode))
        <a @class(['seg__item', 'is-active' => $media->mode === $mode]) href="{{ $here }}?mode={{ $mode }}" @if ($media->mode === $mode) aria-current="true" @endif><i class="bi {{ $icon }}" aria-hidden="true"></i><span>{{ __('media.'.$mode) }}</span>@if ($size = $media->bytes($mode))<small>{{ fmt_mb($size) }}</small>@endif</a>
        @endforeach
      </div>
    </nav>

    <div class="lesson__offline">
      <button class="btn btn-sm btn-ghost" type="button" id="btnOffline" aria-pressed="false" data-urls="{{ json_encode($media->files()) }}" data-course="{{ $course->title() }}" data-url="{{ $here }}" @if ($bytes) data-size="{{ $bytes }}" @endif @if (! $media->canSave()) hidden @endif>
        <i class="bi bi-cloud-download me-1" aria-hidden="true"></i><span>{{ __('offline.save') }}</span>
      </button>
      <small class="text-body-secondary" id="offlineState" aria-live="polite" @if (! $media->canSave()) hidden @endif>{{ $bytes ? __('offline.size', ['size' => fmt_mb($bytes)]) : '' }}</small>
      @if (count($module['lessons']) > 1)
      @php($info = __('offline.module_info', ['n' => count($module['lessons'])]).($module['bytes'] ? ' · '.fmt_mb($module['bytes']) : ''))
      <button class="btn btn-sm btn-ghost" type="button" id="btnOfflineModule" aria-pressed="false" data-lessons="{{ json_encode($module['lessons']) }}">
        <i class="bi bi-collection-play me-1" aria-hidden="true"></i><span>{{ __('offline.module_save') }}</span>
      </button>
      <small class="text-body-secondary" id="offlineModuleState" aria-live="polite" data-info="{{ $info }}">{{ $info }}</small>
      @endif
      @if (save_data())
      <small class="lesson__saver"><i class="bi bi-speedometer me-1" aria-hidden="true"></i>{{ __('offline.saver_on') }}</small>
      @endif
    </div>

    @php($panes = ['About' => __('lesson.tab_about')] + ($transcript && $media->mode !== 'text' ? ['Transcript' => __('media.transcript')] : []) + ['Notes' => __('lesson.tab_notes')])
    <ul class="nav lesson-tabs" role="tablist">
      @foreach ($panes as $pane => $label)
      <li class="nav-item" role="presentation">
        <button @class(['nav-link', 'active' => $loop->first]) data-bs-toggle="tab" data-bs-target="#pane{{ $pane }}" id="tab{{ $pane }}" type="button" role="tab" aria-controls="pane{{ $pane }}" aria-selected="{{ $loop->first ? 'true' : 'false' }}">{{ $label }}@if ($pane === 'Notes') <span class="counter" id="notesCount">0</span>@endif</button>
      </li>
      @endforeach
    </ul>
    <div class="tab-content lesson-panes">
      <div class="tab-pane fade show active" id="paneAbout" role="tabpanel" aria-labelledby="tabAbout" tabindex="0">
        <p>{{ __('lesson.about_text') }}</p>
        <h2 class="h5">{{ __('lesson.goals') }}</h2>
        <ul class="goal-list">
          @foreach ([1, 2, 3] as $n)
          <li><i class="bi bi-check2" aria-hidden="true"></i>{{ __('lesson.goal_'.$n) }}</li>
          @endforeach
        </ul>
        <p class="lesson__meta d-none d-md-block"><i class="bi bi-keyboard me-1" aria-hidden="true"></i>{{ __('player.shortcuts') }}</p>
        @if ($credit = $lesson->video['credit'] ?? null)
        <p class="lesson__meta">{{ __('lesson.video_credit') }}: @if ($link = $lesson->video['credit_url'] ?? null)<a href="{{ $link }}" target="_blank" rel="noopener">{{ $credit }}</a>@else{{ $credit }}@endif</p>
        @endif
      </div>
      @isset($panes['Transcript'])
      <div class="tab-pane fade" id="paneTranscript" role="tabpanel" aria-labelledby="tabTranscript" tabindex="0">
        <p class="lesson__meta">{{ __('media.transcript_hint') }}</p>
        <ol class="transcript" id="transcript">
          @foreach ($transcript as $cue)
          <li><button type="button" class="transcript__cue" data-t="{{ $cue['start'] }}"><time>{{ fmt_clock($cue['start']) }}</time><span>{{ $cue['text'] }}</span></button></li>
          @endforeach
        </ol>
      </div>
      @endisset
      <div class="tab-pane fade" id="paneNotes" role="tabpanel" aria-labelledby="tabNotes" tabindex="0">
        <form class="note-form" id="noteForm">
          <textarea class="form-control" id="noteText" rows="2" maxlength="2000" placeholder="{{ __('lesson.notes_ph') }}" aria-label="{{ __('lesson.tab_notes') }}"></textarea>
          <button class="btn btn-sm btn-grad" type="submit"><i class="bi bi-bookmark-plus me-1" aria-hidden="true"></i>{{ __('lesson.notes_add') }} <span id="noteTime">0:00</span></button>
        </form>
        <p class="lesson__meta" id="notesEmpty">{{ __('lesson.notes_empty') }}</p>
        <ul class="note-list" id="noteList"></ul>
      </div>
    </div>
  </div>
  <aside class="lesson__side">@include('lessons.playlist')</aside>
</div>
<script type="application/json" id="lessonData">{!! json_encode($script, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) !!}</script>
@endsection
@push('scripts')
@if ($media->youtube())
<script src="{{ shared_asset('js/youtube.js') }}"></script>
@endif
<script src="{{ shared_asset('js/player.js') }}"></script>
@endpush
