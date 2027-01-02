@if ($flash = session('flash'))
<x-flash :type="$flash['type']">{{ $flash['message'] }}</x-flash>
@endif
@error('form')
<x-flash type="danger">{{ $message }}</x-flash>
@enderror
