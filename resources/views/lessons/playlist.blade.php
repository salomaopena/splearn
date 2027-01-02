{{-- Lessons of the course by module. player.js fills in the progress. --}}
<section class="panel playlist">
  <div class="playlist__head">
    <h2 class="panel__title">{{ __('lesson.playlist') }}</h2>
    <div class="bar-row mt-2"><div class="bar"><span id="courseBar" style="width:0%"></span></div></div>
    <small class="text-body-secondary" id="courseCount"></small>
  </div>
  <div class="playlist__body">
    @foreach (collect($lessons)->groupBy('module') as $number => $items)
    @php($open = $number === $lesson->module)
    <div class="pl-module">
      <button @class(['pl-module__btn', 'collapsed' => ! $open]) type="button" data-bs-toggle="collapse" data-bs-target="#plm{{ $number }}" aria-expanded="{{ $open ? 'true' : 'false' }}" aria-controls="plm{{ $number }}">
        <span><small>{{ __('lesson.module_n', ['n' => $number]) }}</small><strong>{{ $items[0]->moduleTitle() }}</strong></span>
        <span class="pl-module__count" data-module-count="{{ $number }}"></span>
        <i class="bi bi-chevron-down" aria-hidden="true"></i>
      </button>
      <div @class(['collapse', 'show' => $open]) id="plm{{ $number }}">
        <ol class="pl-list">
          @foreach ($items as $item)
          <li>
            <a @class(['pl-item', 'is-current' => $item === $lesson]) href="{{ route('lessons.show', [$course->slug, $item->id]) }}" data-lesson-id="{{ $item->id }}" data-module="{{ $number }}" @if ($item === $lesson) aria-current="page" @endif>
              <span class="pl-icon" aria-hidden="true"><i class="bi bi-check-circle-fill pl-icon--done"></i><i class="bi bi-play-circle-fill pl-icon--now"></i><i class="bi bi-circle pl-icon--todo"></i></span>
              <span class="pl-title">{{ $item->title() }}</span>
              <span class="pl-time">{{ $item->duration() }}</span>
            </a>
          </li>
          @endforeach
        </ol>
      </div>
    </div>
    @endforeach
  </div>
</section>
