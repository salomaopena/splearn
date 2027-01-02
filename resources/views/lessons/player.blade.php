{{-- The player. assets/js/player.js runs it, and assets/js/youtube.js when the video is on YouTube: keep the ids and data-act. --}}
@php($youtube = $media->youtube())
<div @class(['player', 'is-paused', 'player--audio' => $media->mode === 'audio', 'player--yt' => $youtube]) id="player" role="region" aria-label="{{ __('player.label') }}" @if ($media->mode === 'text') hidden @endif>
  @if ($youtube)
  <div id="video" class="player__yt" data-youtube="{{ $youtube }}" data-start="{{ (int) $position }}" @if ($media->posterUrl()) style="background-image:url('{{ $media->posterUrl() }}')" @endif></div>
  @else
  <video id="video" preload="{{ save_data() || $media->mode === 'text' ? 'none' : 'metadata' }}" playsinline @if ($media->posterUrl()) poster="{{ $media->posterUrl() }}" @endif>
    @if ($media->url())
    <source src="{{ $media->url() }}" @if ($media->type()) type="{{ $media->type() }}" @endif>
    @endif
    @if ($media->captionsUrl())
    <track kind="captions" src="{{ $media->captionsUrl() }}" srclang="{{ app()->getLocale() }}" label="{{ __('player.captions_lang') }}">
    @endif
  </video>
  @endif

  <button class="player__big" type="button" data-act="toggle" aria-label="{{ __('player.play') }}"><i class="bi bi-play-fill" aria-hidden="true"></i></button>
  <div class="player__spinner" aria-hidden="true"></div>
  <div class="player__toast" id="playerToast" role="status" hidden></div>
  <div class="player__error" id="playerError" hidden>
    <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
    <p>{{ __('player.error') }}</p>
  </div>

  @if ($next)
  <div class="player__end" id="playerEnd" hidden>
    <div class="player__end-card">
      <small>{{ __('lesson.up_next') }}</small>
      <strong>{{ $next->title() }}</strong>
      <span id="nextCountdown"></span>
      <div class="d-flex gap-2 mt-2">
        <a class="btn btn-sm btn-grad" href="{{ route('lessons.show', [$course->slug, $next->id]) }}"><i class="bi bi-play-fill me-1" aria-hidden="true"></i>{{ __('lesson.play_now') }}</a>
        <button class="btn btn-sm btn-ghost text-white" type="button" data-act="cancel-next">{{ __('lesson.cancel') }}</button>
      </div>
    </div>
  </div>
  @endif

  <div class="player__controls">
    <div class="player__timeline">
      <div class="player__buffer" id="playerBuffer"></div>
      <input class="player__seek" id="playerSeek" type="range" min="0" max="1000" step="1" value="0" aria-label="{{ __('player.seek') }}">
      <span class="player__hover-time" id="playerHoverTime" hidden></span>
    </div>
    <div class="player__bar">
      <button class="pbtn" type="button" data-act="toggle" id="btnPlay" aria-label="{{ __('player.play') }}" title="{{ __('player.play') }}"><i class="bi bi-play-fill" aria-hidden="true"></i></button>
      <button class="pbtn" type="button" data-act="back" aria-label="{{ __('player.back') }}" title="{{ __('player.back') }}"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i></button>
      <button class="pbtn" type="button" data-act="fwd" aria-label="{{ __('player.fwd') }}" title="{{ __('player.fwd') }}"><i class="bi bi-arrow-clockwise" aria-hidden="true"></i></button>
      <div class="player__volume">
        <button class="pbtn" type="button" data-act="mute" id="btnMute" aria-label="{{ __('player.mute') }}" title="{{ __('player.mute') }}"><i class="bi bi-volume-up-fill" aria-hidden="true"></i></button>
        <input type="range" id="playerVolume" min="0" max="1" step="0.05" value="1" aria-label="{{ __('player.volume') }}">
      </div>
      <span class="player__time"><span id="timeCur">0:00</span> / <span id="timeDur">{{ $lesson->duration() ?: '0:00' }}</span></span>
      <span class="flex-grow-1"></span>
      <div class="dropup">
        <button class="pbtn pbtn--text" type="button" data-bs-toggle="dropdown" aria-expanded="false" id="btnSpeed" aria-label="{{ __('player.speed') }}" title="{{ __('player.speed') }}">1×</button>
        <ul class="dropdown-menu dropdown-menu-end player__menu">
          <li class="dropdown-header">{{ __('player.speed') }}</li>
          @foreach (App\Courses\Progress::RATES as $rate)
          <li><button @class(['dropdown-item', 'active' => $rate === 1.0]) type="button" data-rate="{{ $rate }}">{{ $rate === 1.0 ? __('player.normal') : fmt_number($rate).'×' }}</button></li>
          @endforeach
        </ul>
      </div>
      <button class="pbtn" type="button" data-act="captions" id="btnCaptions" aria-pressed="false" aria-label="{{ __('player.captions') }}" title="{{ __('player.captions') }}"><i class="bi bi-badge-cc" aria-hidden="true"></i></button>
      <button class="pbtn d-none" type="button" data-act="pip" id="btnPip" aria-label="{{ __('player.pip') }}" title="{{ __('player.pip') }}"><i class="bi bi-pip" aria-hidden="true"></i></button>
      <button class="pbtn" type="button" data-act="fullscreen" id="btnFull" aria-label="{{ __('player.fullscreen') }}" title="{{ __('player.fullscreen') }}"><i class="bi bi-fullscreen" aria-hidden="true"></i></button>
    </div>
  </div>
</div>
@if ($youtube)
<p class="lesson__yt"><i class="bi bi-youtube" aria-hidden="true"></i> <span>{{ __('lesson.youtube_note') }}
  <a href="https://www.youtube.com/watch?v={{ $youtube }}" target="_blank" rel="noopener">{{ __('lesson.youtube_open') }}</a></span></p>
@endif
