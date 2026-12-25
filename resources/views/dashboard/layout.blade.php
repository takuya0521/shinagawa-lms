<!doctype html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title') | 品川高等学院 LMS</title>
    @vite(['resources/css/pages/dashboard/admin.css','resources/js/app.js','resources/js/admin-day.js'])
</head>
<body class="lms-role-{{ auth()->user()->role->value }}" data-app-shell>
@include('layouts._navigation')
<main>
    @include('layouts._topbar',['dashboard'=>true])
    <div class="wrap">
    @yield('content')
    </div>
</main>
<dialog id="panel" aria-labelledby="panel-title">
    <div class="flex between"><h2 id="panel-title"></h2><button class="btn" data-close aria-label="閉じる">×</button></div>
    <div id="panel-body"></div>
</dialog>
    @include('layouts._session-warning')
</body></html>
