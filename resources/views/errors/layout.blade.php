<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') · {{ rescue(fn () => \App\Models\Setting::get('store_name', 'Restoku'), 'Restoku', false) }}</title>
    @include('partials.favicon')
    <style>
        body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center; background: #f1f5fb; font-family: system-ui, -apple-system, 'Segoe UI', sans-serif; color: #0f1b33; padding: 24px; }
        .box { max-width: 420px; text-align: center; background: #fff; border-radius: 20px; padding: 32px 28px; box-shadow: 0 10px 30px rgba(15, 33, 71, .08); }
        .code { font-size: 3rem; font-weight: 800; color: #2563eb; margin: 0; }
        h1 { font-size: 1.25rem; margin: 8px 0; }
        p { color: #4b5b76; line-height: 1.5; }
        a { display: inline-block; margin-top: 12px; background: #2563eb; color: #fff; text-decoration: none; padding: 10px 18px; border-radius: 10px; font-weight: 600; }
    </style>
</head>
<body>
    <div class="box">
        <p class="code">@yield('code')</p>
        <h1>@yield('title')</h1>
        <p>@yield('message')</p>
        @if(rescue(fn () => auth()->check(), false, false))
            <a href="{{ url('/home') }}">Ke halaman saya</a>
        @else
            <a href="javascript:history.length > 1 ? history.back() : location.assign('/')">Kembali</a>
        @endif
    </div>
</body>
</html>
