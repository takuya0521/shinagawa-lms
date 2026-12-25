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

<aside class="portal-nav" id="nav" aria-label="管理メニュー">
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
                <a href="{{ route($route) }}" title="{{ $item['label'] }}" @if (request()->routeIs($item['active'])) class="active" aria-current="page" @endif>
                    <x-nav-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        @endforeach
        <details @if($role !== 'admin' || $others->contains(fn ($entry) => request()->routeIs($entry['active']))) open @endif>
            <summary>{{ $role==='admin' ? 'その他のメニュー' : 'Google Workspace' }}</summary>
            @foreach ($others as $item)
                <a @if(request()->routeIs($item['active'])) class="active" aria-current="page" @endif href="{{ route($item['route']) }}" title="{{ $item['label'] }}"><x-nav-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span></a>
            @endforeach
        </details>
        <a @if(request()->routeIs('account.password.*')) class="active" aria-current="page" @endif href="{{ route('account.password.edit') }}" title="パスワード変更"><x-nav-icon name="key"/><span>パスワード変更</span></a>
        <form action="{{ route('logout') }}" method="post">
            @csrf
            <button title="ログアウト"><x-nav-icon name="logout"/><span>ログアウト</span></button>
        </form>
    </nav>
</aside>
<button class="overlay" data-sidebar-close aria-label="メニューを閉じる"></button>
