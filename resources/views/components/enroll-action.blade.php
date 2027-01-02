{{-- The button to join a course, the request that is waiting, or the "closed" message. --}}
@props(['course', 'status', 'size' => ''])
@if ($status === 'pending')
<span class="enroll-state enroll-state--pending"><i class="bi bi-hourglass-split" aria-hidden="true"></i> {{ __('enroll.pending') }}</span>
<form method="post" action="{{ route('enrollment.destroy', $course->slug) }}" class="enroll-form">
  @csrf @method('delete')
  <button class="btn btn-sm btn-ghost" type="submit"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>{{ __('enroll.cancel_request') }}<span class="visually-hidden">: {{ $course->title() }}</span></button>
</form>
@elseif ($course->enrollmentMode() === 'closed')
<span class="enroll-state"><i class="bi bi-lock" aria-hidden="true"></i> {{ __('enroll.closed') }}</span>
@else
@php($open = $course->enrollmentMode() === 'open')
<form method="post" action="{{ route('enrollment.store', $course->slug) }}" class="enroll-form">
  @csrf
  <button class="btn {{ $size }} btn-grad" type="submit"><i class="bi {{ $open ? 'bi-person-plus' : 'bi-send' }} me-1" aria-hidden="true"></i>{{ __($open ? 'enroll.enroll' : 'enroll.request') }}<span class="visually-hidden">: {{ $course->title() }}</span></button>
</form>
@endif
