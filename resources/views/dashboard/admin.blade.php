@extends('dashboard.layout')
@section('title','管理者ダッシュボード')
@section('content')
@php
    $eligible = $todaySlots->filter(fn ($s) => !$s->is_cancelled && $s->target_count > 0);
    $total = $eligible->count();
    $done = $total - $unregisteredAttendanceCount;
    $rate = $total ? round(100 * $done / $total) : 0;
@endphp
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
            @include('dashboard._lessons',['isTeacher'=>false])
            <div class="side">
                @include('dashboard._timeline')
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
@endsection
