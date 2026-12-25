<!doctype html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>@yield('title') | 品川高等学院 LMS</title>
    @vite(['resources/css/pages/dashboard/admin.css','resources/js/app.js','resources/js/admin-day.js'])
</head>
@php
    $user = auth()->user();
    $role = $user->role->value;
    $items = collect(config("lms_navigation.roles.{$role}.sections"))->pluck('items')->flatten(1)->keyBy('route');
    $groups = match ($role) {
        'teacher' => [
            '概要'=>['teacher.dashboard'],
            '授業・学習'=>['teacher.courses.index','teacher.attendance.index','teacher.evaluations.index'],
            '生徒支援'=>['teacher.interviews.index','teacher.announcements.index'],
        ],
        'student' => [
            '概要'=>['student.dashboard'],
            '授業・学習'=>['student.timetable.index','student.evaluations.index','student.announcements.index'],
            '学校サービス'=>['student.annual-schedule','student.interview-request'],
        ],
        'admin' => [
            '概要'=>['admin.dashboard'],
            '授業・学習'=>['admin.timetable-slots.index','admin.attendance.index','admin.evaluations.index'],
            '学校管理'=>['admin.students.index','admin.teachers.index','admin.courses.index'],
            '運営'=>['admin.announcements.index','admin.operation-logs.index'],
        ],
    };
    $others = $items->except(array_merge(...array_values($groups)));
@endphp
<body class="lms-role-{{ $role }}" data-app-shell>
<aside id="nav" aria-label="管理メニュー">
    <div class="brand">
        <img src="{{ asset('images/auth/logo.png') }}" alt="">
        <div>品川高等学院<small>LMS　{{ $user->role->label() }}</small></div>
        <button class="menu" data-sidebar-close aria-label="閉じる">×</button>
    </div>
    <nav class="lms-nav">
        @foreach ($groups as $group=>$routes)
            <small>{{ $group }}</small>
            @foreach ($routes as $route)
                @php $item = $items->get($route); @endphp
                <a href="{{ route($route) }}" title="{{ $item['label'] }}" @if ($route===$role.'.dashboard') class="active" aria-current="page" @endif>
                    <x-nav-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        @endforeach
        <details @if($role !== 'admin') open @endif>
            <summary>{{ $role==='admin' ? 'その他のメニュー' : 'Google Workspace' }}</summary>
            @foreach ($others as $item)
                <a href="{{ route($item['route']) }}" title="{{ $item['label'] }}"><x-nav-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span></a>
            @endforeach
        </details>
        <a href="{{ route('account.password.edit') }}" title="パスワード変更"><x-nav-icon name="key"/><span>パスワード変更</span></a>
        <form action="{{ route('logout') }}" method="post">
            @csrf
            <button title="ログアウト"><x-nav-icon name="logout"/><span>ログアウト</span></button>
        </form>
    </nav>
</aside>
<button class="overlay" data-sidebar-close aria-label="メニューを閉じる"></button>
<main>
    <header>
        <div class="flex">
            <button class="menu" data-sidebar-open aria-controls="nav" aria-expanded="false" aria-label="メニュー">☰</button>
            <button class="desktop" data-sidebar-toggle aria-expanded="true" aria-label="メニューを折りたたむ">☰</button>
            <button class="flex search" data-search aria-label="{{ $role==='teacher' ? '授業・クラスを検索' : '授業・教員を検索' }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 17a7 7 0 1 0-.01 0 M15 15l6 6"/></svg>
                <span>{{ $role==='teacher' ? '授業・クラスを検索' : '授業・教員を検索' }}</span><span>Ctrl K</span>
            </button>
        </div>
        <div class="flex">
            <button data-dashboard-theme aria-pressed="false"><span data-dashboard-theme-label>ダーク表示</span></button>
            <a id="bell" href="#board" aria-label="お知らせ"><x-nav-icon name="bell"/></a>
            <div class="avatar">{{ mb_substr($user->name,0,1) }}</div>
            <b class="desktop">{{ $user->name }}<small>{{ $user->role->label() }}</small></b>
        </div>
    </header>
    <div class="wrap">
    @yield('content')
    </div>
</main>
<dialog id="panel" aria-labelledby="panel-title">
    <div class="flex between"><h2 id="panel-title"></h2><button class="btn" data-close aria-label="閉じる">×</button></div>
    <div id="panel-body"></div>
</dialog>
</body></html>
