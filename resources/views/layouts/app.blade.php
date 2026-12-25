@php
    $roleKey = auth()->user()->role->value;
    $pageStyle = trim($__env->yieldContent('page-style'));
    $pageClass = trim($__env->yieldContent('page-class'));
    $pageScript = trim($__env->yieldContent('page-script'));
    $viteEntries = [
        'resources/css/app.css',
        'resources/css/layouts/authenticated-bundle.css',
        'resources/js/app.js',
    ];

    if ($pageStyle !== '') {
        $viteEntries[] = $pageStyle;
    }

    if ($pageScript !== '') {
        $viteEntries[] = $pageScript;
    }
@endphp
<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <title>@yield('title') | 品川高等学院 LMS</title>
    @vite($viteEntries)
    @stack('head')
</head>
<body class="lms-body lms-role-{{ $roleKey }} {{ $pageClass }}" data-app-shell @if(session()->hasOldInput()) data-retry-edit @endif>
    @include('layouts._navigation')
    <div class="portal-main">
        @include('layouts._topbar',['dashboard'=>false])
        <main class="lms-content">
            <h1 class="portal-title">@yield('header-title')</h1>
                @if (session()->has('status'))
                    <x-feedback type="success" :message="session('status')" />
                @endif
                @if (session()->has('success'))
                    <x-feedback type="success" :message="session('success')" />
                @endif
                @if (session()->has('error'))
                    <x-feedback type="error" :message="session('error')" />
                @endif
                @if (request()->routeIs('google-workspace.*') && $errors->any())
                    @foreach (array_unique($errors->all()) as $message)
                        <x-feedback type="error" :message="$message" />
                    @endforeach
                @endif

                @yield('content')
        </main>
    </div>
    <dialog id="portal-search" aria-labelledby="portal-search-title">
        <div><h2 id="portal-search-title">メニューを検索</h2><button type="button" aria-label="閉じる">×</button></div>
        <input type="search" aria-label="メニュー名" placeholder="メニュー名を入力" autofocus>
        <nav aria-label="検索結果"></nav>
        <p role="status" hidden>該当するメニューはありません。</p>
    </dialog>
    @include('layouts._session-warning')
</body>
</html>
