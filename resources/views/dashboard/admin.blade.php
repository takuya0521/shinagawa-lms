@extends('layouts.app')
@section('page-class', 'page-pattern-dashboard page-dashboard-admin')
@section('title', '管理者ダッシュボード')
@section('header-title', '管理者ダッシュボード')

@section('content')
@php
    $eligible = $todaySlots->filter(fn ($s) => !$s->is_cancelled && $s->target_count > 0);
    $total = $eligible->count();
    $done = $total - $unregisteredAttendanceCount;
    $rate = $total ? round(100 * $done / $total) : 0;
@endphp
<div class="school-day" data-school-day>
    <div class="day-line">
        <time datetime="{{ $today->toDateString() }}">{{ $today->isoFormat('YYYY年M月D日（ddd）') }}</time>
        <button type="button" class="day-action" data-missing>出欠未登録を確認</button>
    </div>
    <div class="day-cards">
        <a href="#day-list" class="day-card day-pink">
            本日の出欠登録
            <b>{{ $done }} <small>/ {{ $total }} 授業</small></b>
            <small>{{ $total ? "未登録の授業　{$unregisteredAttendanceCount}件" : '対象授業なし' }}</small>
            <span class="day-ring" style="--day-rate: {{ $rate }}%"><span>{{ $total ? $rate.'%' : '—' }}</span></span>
        </a>
        <a class="day-card day-blue" href="{{ route('admin.students.index', ['status'=>'active']) }}">
            在籍生徒
            <b>{{ $activeStudentCount }}<small> 名</small></b>
            <small>生徒一覧へ →</small>
        </a>
        <a class="day-card" href="{{ route('admin.evaluations.index', ['academic_year'=>$academicYear,'missing_only'=>1]) }}">
            未確定評価
            <b>{{ $unconfirmedEvaluationCount }}<small> 件</small></b>
            <small>{{ $academicYear }}年度・通年 →</small>
        </a>
    </div>
    <div class="day-columns">
        <section id="day-list" class="day-box">
            <div class="day-line">
                <h2>本日の授業</h2>
                <a href="{{ route('admin.attendance.index') }}">出欠管理 →</a>
            </div>
            <input type="search" data-day-search aria-label="授業・教員・クラスを検索" placeholder="授業・教員・クラスを検索">
            <div class="day-tabs">
                @foreach (['all'=>'すべて '.$todaySlots->count(), 'missing'=>'未登録 '.$unregisteredAttendanceCount, 'done'=>'登録済み '.$done] as $key=>$text)
                    <button type="button" data-day-filter="{{ $key }}" aria-pressed="{{ $key==='all'?'true':'false' }}">{{ $text }}</button>
                @endforeach
            </div>
            <div class="day-row day-head"><span>時限</span><span>授業・クラス</span><span>担当教員</span><span>出欠状況</span></div>
            <div class="day-scroll">
                @forelse ($todaySlots as $slot)
                    @php
                        $state = $slot->is_cancelled ? 'off' : ($slot->target_count < 1 ? 'none' : ($slot->missing_count > 0 ? 'missing' : 'done'));
                        $label = match ($state) {
                            'off'=>'休講', 'none'=>'対象外', 'missing'=>'未登録 '.$slot->missing_count.'名', 'done'=>'登録済み',
                        };
                        $teacherName = $slot->course->teacher?->user?->name ?? '未設定';
                    @endphp
                    <a class="day-row" data-day-state="{{ $state }}" data-period="{{ $slot->period_no }}"
                        @if (in_array($state, ['done','missing']))
                            href="{{ route('admin.attendance.edit', ['timetable_slot_id'=>$slot->id,'lesson_date'=>$today->toDateString()]) }}"
                        @endif
                    >
                        <span>{{ $slot->period_no }}時限</span>
                        <span>{{ $slot->course->course_name }}<small>{{ $slot->course->classGroup->class_name }} · {{ $slot->course->subject->subject_name }}</small><small class="day-mobile">{{ $teacherName }}</small></span>
                        <span>{{ $teacherName }}</span>
                        <span class="day-pill">{{ $label }}</span>
                    </a>
                @empty
                    <p class="day-empty">本日の授業はありません。</p>
                @endforelse
                <p class="day-empty" data-empty hidden role="status">条件に一致する授業はありません。</p>
            </div>
        </section>
        <div class="day-side">
            <section class="day-box">
                <h2>時限別の出欠登録</h2>
                @forelse ($eligible->groupBy('period_no')->sortKeys() as $period=>$group)
                    <button class="day-period" type="button" data-day-period="{{ $period }}" aria-pressed="false">
                        {{ $period }}時限 <span>{{ $group->where('missing_count',0)->count() }} / {{ $group->count() }} 授業　›</span>
                    </button>
                @empty
                    <p>対象授業なし</p>
                @endforelse
            </section>
            <section class="day-box">
                <div class="day-line"><h2>重要なお知らせ</h2><a href="{{ route('admin.announcements.index') }}">掲示板管理</a></div>
                @forelse ($importantAnnouncements as $notice)
                    <a class="day-notice" href="{{ route('admin.announcements.edit',$notice) }}">
                        <small>{{ $notice->publish_start_at?->format('m/d') ?? '即時' }}　{{ $notice->notice_type->label() }}</small>{{ $notice->title }}
                    </a>
                @empty
                    <p>掲載中の重要なお知らせはありません。</p>
                @endforelse
            </section>
            <a class="day-box day-line" href="{{ route('admin.users.index', ['status'=>\App\Enums\UserStatus::Suspended->value]) }}">利用停止ユーザー <span>{{ $suspendedUserCount }}人　›</span></a>
        </div>
    </div>
        <section class="p-6 lms-panel">
            <h2 class="text-xl font-bold">管理メニュー</h2>
            <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach ([
                    ['route' => 'admin.users.index', 'label' => 'ユーザー管理'],
                    ['route' => 'admin.students.index', 'label' => '生徒管理'],
                    ['route' => 'admin.teachers.index', 'label' => '教員管理'],
                    ['route' => 'admin.class-groups.index', 'label' => 'クラス管理'],
                    ['route' => 'admin.subjects.index', 'label' => '科目管理'],
                    ['route' => 'admin.courses.index', 'label' => '授業管理'],
                    ['route' => 'admin.course-teacher-assignments.index', 'label' => '担当教員設定'],
                    ['route' => 'admin.timetable-slots.index', 'label' => '時間割管理'],
                    ['route' => 'admin.attendance.index', 'label' => '出欠管理'],
                    ['route' => 'admin.evaluations.index', 'label' => '成績管理'],
                    ['route' => 'admin.interviews.index', 'label' => '面談記録'],
                    ['route' => 'admin.announcements.index', 'label' => '掲示板管理'],
                    ['route' => 'admin.external-links.index', 'label' => '外部リンク管理'],
                    ['route' => 'admin.operation-logs.index', 'label' => '操作ログ確認'],
                ] as $menu)
                    <a
                        href="{{ route($menu['route']) }}"
                        class="rounded-xl border lms-border-neutral-subtle px-4 py-4 font-semibold
                            lms-hover-bg-neutral-subtle"
                    >{{ $menu['label'] }}</a>
                @endforeach
            </div>
        </section>

    </div>
@endsection
