{{-- Previous and next page of a long list. --}}
@props(['items'])
@if ($items->hasPages())
<nav class="pager" aria-label="{{ __('pager.label') }}">
  @if ($items->onFirstPage())<span></span>@else<a class="btn btn-sm btn-ghost" href="{{ $items->previousPageUrl() }}" rel="prev"><i class="bi bi-chevron-left me-1" aria-hidden="true"></i>{{ __('pager.previous') }}</a>@endif
  <span>{{ __('pager.page', ['n' => $items->currentPage(), 'of' => $items->lastPage()]) }}</span>
  @if ($items->hasMorePages())<a class="btn btn-sm btn-ghost" href="{{ $items->nextPageUrl() }}" rel="next">{{ __('pager.next') }}<i class="bi bi-chevron-right ms-1" aria-hidden="true"></i></a>@else<span></span>@endif
</nav>
@endif
