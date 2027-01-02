{{-- A chart drawn by assets/js/reports.js from #reportData. --}}
@props(['name', 'title'])
<section class="panel mb-3">
  <div class="panel__head"><h2 class="panel__title">{{ $title }}</h2></div>
  <div class="panel__body"><div class="chart-box"><canvas data-chart="{{ $name }}" role="img" aria-label="{{ $title }}"></canvas></div></div>
</section>
