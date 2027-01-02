{{-- A page that needs neither the database, the theme nor other files. --}}
@props(['title'])
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>{{ $title }} · SP.learn</title>
<style>
  body { font: 16px/1.5 system-ui, sans-serif; background: #0B1120; color: #E2E8F0; display: grid; place-items: center; min-height: 100vh; margin: 0; padding: 1rem; box-sizing: border-box; }
  main { max-width: 520px; } h1 { font-size: 1.5rem; margin: .25rem 0 .75rem; } .name { color: #22D3EE; font-weight: 700; margin: 0; } a { color: #22D3EE; }
  pre { background: #131C31; padding: 1rem; border-radius: 8px; overflow: auto; }
</style></head>
<body><main><p class="name">SP.learn</p><h1>{{ $title }}</h1>{{ $slot }}</main></body>
</html>
