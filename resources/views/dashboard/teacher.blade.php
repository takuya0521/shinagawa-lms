@extends('dashboard.layout')
@section('title','教員ダッシュボード')
@section('content')
@php
    $eligible = $todaySlots->filter(fn ($s) => !$s->is_cancelled && $s->target_count > 0);
    $total = $eligible->count();
    $done = $total - $unregisteredCount;
    $rate = $total ? round(100 * $done / $total) : 0;
@endphp
        <div class="flex between">
            <div><h1>教員ダッシュボード</h1><p>{{ $teacher->user->name }}先生　{{ $today->isoFormat('YYYY年M月D日（ddd）') }}</p></div>
            <button class="btn primary" data-missing aria-label="出欠未登録を確認"><x-nav-icon name="check"/>未登録を確認</button>
        </div>
        <p role="status" id="saved" hidden></p>
        <div class="cards">
            <button class="card hero" data-all>本日の出欠登録
                <b>{{ $done }} <em>/ {{ $total }} 授業</em></b>
                <small>{{ $total ? '本日の出欠未登録　'.$unregisteredCount.'件' : '対象授業なし' }}</small>
                <span class="ring" style="--v:{{ $rate }}%"><strong>{{ $total ? $rate.'%' : '—' }}</strong></span>
            </button>
            <a class="card" href="{{ route('teacher.courses.index') }}">
                担当授業<span class="icon"><x-nav-icon name="book"/></span>
                <b>{{ $assignedCourseCount }}<em>件</em></b><small>担当授業一覧へ →</small>
            </a>
            <a class="card" href="{{ route('teacher.evaluations.index',['academic_year'=>$academicYear]) }}">
                評価未確定<span class="icon"><x-nav-icon name="chart"/></span>
                <b>{{ $evaluationPendingCount }}<em>件</em></b><small>{{ $academicYear }}年度・通年 →</small>
            </a>
        </div>
        <div class="columns">
            @include('dashboard._lessons',['isTeacher'=>true,'unregisteredAttendanceCount'=>$unregisteredCount])
            <div class="side">
                @include('dashboard._timeline')
                @include('dashboard._notices',['audience'=>'teacher'])
                <article class="pad"><a class="flex between" href="{{ route('teacher.interviews.index') }}">面談記録<span>登録・履歴確認　›</span></a></article>
                @if ($todaySlots->contains(fn ($slot) => $slot->course->google_classroom_url))
                    <article class="pad">
                        <h2><x-nav-icon name="book"/>Google Classroom</h2>
                        @foreach ($todaySlots as $slot)
                            @if ($slot->course->google_classroom_url)
                                <a class="news" target="_blank" rel="noopener noreferrer" href="{{ $slot->course->google_classroom_url }}">{{ $slot->period_no }}時限　{{ $slot->course->course_name }} ↗</a>
                            @endif
                        @endforeach
                    </article>
                @endif
            </div>
        </div>
@endsection
