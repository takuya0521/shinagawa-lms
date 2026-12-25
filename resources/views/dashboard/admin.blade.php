<!doctype html>
<html lang="ja">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>管理者ダッシュボード | 品川高等学院 LMS</title>
    @vite(['resources/css/pages/dashboard/admin.css','resources/js/app.js','resources/js/admin-day.js'])
</head>
@php
    $eligible = $todaySlots->filter(fn ($s) => !$s->is_cancelled && $s->target_count > 0);
    $total = $eligible->count();
    $done = $total - $unregisteredAttendanceCount;
    $rate = $total ? round(100 * $done / $total) : 0;
    $items = collect(config('lms_navigation.roles.admin.sections'))->pluck('items')->flatten(1)->keyBy('route');
    $groups = [
        '概要'=>['admin.dashboard'],
        '授業・学習'=>['admin.timetable-slots.index','admin.attendance.index','admin.evaluations.index'],
        '学校管理'=>['admin.students.index','admin.teachers.index','admin.courses.index'],
        '運営'=>['admin.announcements.index','admin.operation-logs.index'],
    ];
    $others = $items->except(array_merge(...array_values($groups)));
    $user = auth()->user();
@endphp
<body class="lms-role-admin" data-app-shell>
<aside id="nav" aria-label="管理メニュー">
    <div class="brand">
        <img src="{{ asset('images/auth/logo.png') }}" alt="">
        <div>品川高等学院<small>LMS　管理者</small></div>
        <button class="menu" data-sidebar-close aria-label="閉じる">×</button>
    </div>
    <nav class="lms-nav">
        @foreach ($groups as $group=>$routes)
            <small>{{ $group }}</small>
            @foreach ($routes as $route)
                @php $item = $items->get($route); @endphp
                <a href="{{ route($route) }}" title="{{ $item['label'] }}" @if ($route==='admin.dashboard') class="active" aria-current="page" @endif>
                    <x-nav-icon :name="$item['icon']"/><span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        @endforeach
        <details>
            <summary>その他のメニュー</summary>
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
            <button class="flex search" data-search aria-label="授業・教員を検索">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 17a7 7 0 1 0-.01 0 M15 15l6 6"/></svg>
                <span>授業・教員を検索</span><span>Ctrl K</span>
            </button>
        </div>
        <div class="flex">
            <button data-dashboard-theme aria-pressed="false"><span data-dashboard-theme-label>ダーク表示</span></button>
            <a id="bell" href="#board" aria-label="重要なお知らせ"><x-nav-icon name="bell"/></a>
            <div class="avatar">{{ mb_substr($user->name,0,1) }}</div>
            <b class="desktop">{{ $user->name }}<small>{{ $user->role->label() }}</small></b>
        </div>
    </header>
    <div class="wrap">
        <div class="flex between">
            <div><h1>ダッシュボード</h1><p>{{ $today->isoFormat('YYYY年M月D日（ddd）') }}</p></div>
            <button class="btn primary" data-missing aria-label="出欠未登録を確認"><x-nav-icon name="check"/>未登録を確認</button>
        </div>
        <p role="status" id="saved" hidden></p>
        <div class="cards">
            <button class="card hero" data-all>本日の出欠登録
                <b>{{ $done }} <em>/ {{ $total }} 授業</em></b>
                <small>{{ $total ? '出欠未登録　'.$unregisteredAttendanceCount.'件' : '対象授業なし' }}</small>
                <span class="ring" style="--v:{{ $rate }}%"><strong>{{ $total ? $rate.'%' : '—' }}</strong></span>
            </button>
            <a class="card" href="{{ route('admin.students.index',['status'=>'active']) }}">
                在籍生徒<span class="icon"><x-nav-icon name="student"/></span>
                <b>{{ $activeStudentCount }}<em>名</em></b><small>生徒一覧へ →</small>
            </a>
            <a class="card" href="{{ route('admin.evaluations.index',['academic_year'=>$academicYear,'missing_only'=>1]) }}">
                未確定評価<span class="icon"><x-nav-icon name="chart"/></span>
                <b>{{ $unconfirmedEvaluationCount }}<em>件</em></b><small>{{ $academicYear }}年度・通年 →</small>
            </a>
        </div>
        <div class="columns">
            <article id="lessons">
                <div class="pad flex between"><h2>本日の授業</h2><button class="link" data-search>授業を検索</button></div>
                <div class="tabs">
                    @foreach (['all'=>'すべて　'.$todaySlots->count(),'missing'=>'未登録　'.$unregisteredAttendanceCount,'done'=>'登録済み　'.$done] as $key=>$label)
                        <button data-day-filter="{{ $key }}" aria-pressed="{{ $key==='all'?'true':'false' }}" class="{{ $key==='all'?'pink':'muted' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="row head"><span>時限</span><span>授業・クラス</span><span>担当教員</span><span>出欠状況</span></div>
                <div id="list">
                    @foreach ($todaySlots as $slot)
                        @php
                            $state = $slot->is_cancelled ? 'off' : ($slot->target_count < 1 ? 'none' : ($slot->missing_count > 0 ? 'missing' : 'done'));
                            $label = match ($state) {'off'=>'休講','none'=>'対象外','missing'=>'未登録','done'=>'登録済み'};
                            $name = $slot->course->teacher?->user?->name ?? '未設定';
                        @endphp
                        <a class="row" data-state="{{ $state }}" data-period="{{ $slot->period_no }}"
                            @if (in_array($state,['missing','done']))
                                href="{{ route('admin.attendance.edit',['timetable_slot_id'=>$slot->id,'lesson_date'=>$today->toDateString()]) }}"
                                aria-haspopup="dialog"
                            @endif
                        >
                            <span>{{ $slot->period_no }}時限<small>{{ substr($slot->start_time ?? '',0,5) }}</small></span>
                            <span>{{ $slot->course->course_name }}<small>{{ $slot->course->classGroup->class_name }}</small><small class="mobile-name">{{ $name }}</small></span>
                            <span class="teacher">{{ $name }}</span>
                            <span class="tag {{ $state }}" title="{{ $state==='missing' ? $slot->missing_count.'名が未登録' : $label }}">{{ $label }}</span>
                            @if (in_array($state,['missing','done']))
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                            @endif
                        </a>
                    @endforeach
                    <p class="pad" id="empty" @if ($todaySlots->isNotEmpty()) hidden @endif>{{ $todaySlots->isEmpty()?'本日の授業はありません。':'条件に一致する授業はありません。' }}</p>
                </div>
            </article>
            <div class="side">
                <article class="pad" id="timeline">
                    <h2><x-nav-icon name="calendar"/>時限別の出欠登録</h2>
                    @forelse ($eligible->groupBy('period_no')->sortKeys() as $period=>$slots)
                        <button class="event flex between" data-find="{{ $period }}時限">
                            <span>{{ $slots->pluck('start_time')->filter()->map(fn ($time) => substr($time,0,5))->unique()->sort()->implode(' / ') }}　{{ $period }}時限</span>
                            <span>{{ $slots->where('missing_count',0)->count() }} / {{ $slots->count() }} 授業 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span>
                        </button>
                    @empty
                        <p>対象授業なし</p>
                    @endforelse
                </article>
                <article class="pad" id="board">
                    <h2><x-nav-icon name="bell"/>重要なお知らせ</h2>
                    @forelse ($importantAnnouncements as $notice)
                        <a class="news" href="{{ route('admin.announcements.edit',$notice) }}"><small>{{ $notice->publish_start_at?->format('m/d') ?? '即時' }}　{{ $notice->notice_type->label() }}</small>{{ $notice->title }}</a>
                    @empty
                        <p>掲載中の重要なお知らせはありません。</p>
                    @endforelse
                    <a class="news link" href="{{ route('admin.announcements.index') }}">掲示板管理 →</a>
                </article>
                <article class="pad"><a class="flex between" href="{{ route('admin.users.index',['status'=>\App\Enums\UserStatus::Suspended->value]) }}">利用停止ユーザー<span>{{ $suspendedUserCount }}人　›</span></a></article>
            </div>
        </div>
    </div>
</main>
<dialog id="panel" aria-labelledby="panel-title">
    <div class="flex between"><h2 id="panel-title"></h2><button class="btn" data-close aria-label="閉じる">×</button></div>
    <div id="panel-body"></div>
</dialog>
</body></html>
