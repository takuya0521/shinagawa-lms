@extends('dashboard.layout')
@section('title','生徒トップ')
@section('content')
    @php
        $dashboardAnnouncements = $announcements->take(4);
        $evaluation = $dashboardSummary['evaluation'];
        $attendance = $dashboardSummary['attendance'];
        $formatScore = static function (?float $value): string {
            if ($value === null) {
                return '—';
            }

            return rtrim(rtrim(number_format($value, 1, '.', ''), '0'), '.');
        };
        $classroomLink = $externalLinks->first(
            static fn ($link): bool => $link->link_type === \App\Enums\ExternalLinkType::Classroom,
        );
        $classroomUrl = $classroomLink?->url
            ?? $timetableSlots->first(
                static fn ($slot): bool => $slot->course->google_classroom_url !== null,
            )?->course->google_classroom_url;
        $days = $timetableSlots->groupBy(fn ($slot) => $slot->day_of_week->value)->sortKeys();
        $schedule = route('student.timetable.index',['academic_year'=>$academicYear]);
    @endphp
<div class="flex between">
    <div><h1>{{ $student->student_name }}さん</h1>
        <p>{{ $academicYear }}年度　{{ $student->grade->label() }}　{{ $student->classGroup?->class_name ?? '未設定' }}　学籍番号 {{ $student->student_no ?: '未設定' }}</p>
    </div>
    <a class="btn primary" href="{{ $schedule }}"><x-nav-icon name="calendar"/>週間時間割</a>
</div>
<div class="cards">
    <a class="card hero" href="#attendance">出席率
        <b>{{ $attendance['attended'] }}<em>/ {{ $attendance['total'] }} 件</em></b>
        <small>出席相当・内訳を見る →</small>
        <span class="ring" style="--v:{{ max(0,min(100,(float)$attendance['rate'])) }}%"><strong>{{ $attendance['total'] ? $attendance['rate'].'%' : '—' }}</strong></span>
    </a>
    <a class="card" href="{{ route('student.evaluations.index',['academic_year'=>$academicYear]) }}">
        成績<span class="icon"><x-nav-icon name="chart"/></span>
        <b>{{ $formatScore($evaluation['grade_level']) }}<em>/ 5</em></b>
        <small>{{ $evaluation['count'] ? '確定済み '.$evaluation['count'].'科目の平均' : '確定済みの評価なし' }} →</small>
    </a>
    <a class="card" href="#lessons">
        週の授業<span class="icon"><x-nav-icon name="book"/></span>
        <b>{{ $timetableSlots->count() }}<em>コマ</em></b><small>曜日別に確認 →</small>
    </a>
</div>
<div class="columns">
    <div class="study">
        <article id="lessons">
            <div class="pad flex between"><h2>週間時間割</h2><button class="link" data-search>授業を検索</button></div>
            <div class="tabs">
                <button data-day-filter="all" class="pink" aria-pressed="true">すべて</button>
                @foreach ($days as $day=>$slots)
                    <button data-day-filter="{{ $day }}" class="muted" aria-pressed="false">{{ $slots->first()->day_of_week->shortLabel() }}曜</button>
                @endforeach
            </div>
            <div class="row head"><span>曜日・時限</span><span>授業・科目</span><span>担当教員</span><span>教材・課題</span></div>
            <div id="list">
                @foreach ($timetableSlots as $slot)
                    @php($teacherName = $slot->course->teacher?->user?->name ? $slot->course->teacher->user->name.'先生' : '未設定')
                    <div class="row" data-state="{{ $slot->day_of_week->value }}" data-period="{{ $slot->period_no }}" tabindex="-1">
                        <span>{{ $slot->day_of_week->shortLabel() }}曜 {{ $slot->period_no }}時限
                            @if ($slot->start_time && $slot->end_time)<small>{{ substr($slot->start_time,0,5) }}〜{{ substr($slot->end_time,0,5) }}</small>@endif
                        </span>
                        <span>{{ $slot->course->course_name }}<small>{{ $slot->course->subject->subject_name }}</small><small class="mobile-name">{{ $teacherName }}</small></span>
                        <span class="teacher">{{ $teacherName }}</span>
                        @if ($slot->course->google_classroom_url)
                            <a href="{{ $slot->course->google_classroom_url }}" class="tag done" target="_blank" rel="noopener noreferrer">Classroom ↗</a>
                        @else
                            <span class="muted">—</span>
                        @endif
                    </div>
                @endforeach
                <p class="pad" id="empty" @if($timetableSlots->isNotEmpty()) hidden @endif>時間割に登録された授業はありません。</p>
            </div>
        </article>
        <article class="pad">
            <h2>利用メニュー</h2>
            <div class="services">
                <a href="{{ $classroomUrl ?? $schedule }}" @if($classroomUrl) target="_blank" rel="noopener noreferrer" @endif>Google Classroom {{ $classroomUrl ? '↗' : '・時間割' }}</a>
                <a href="{{ route('student.google-drive.index') }}">Google Drive</a>
                <a href="{{ route('student.google-calendar.index') }}">Google Calendar</a>
                <a href="{{ route('student.google-chat.index') }}">Google Chat</a>
                <a href="{{ route('student.annual-schedule') }}">年間予定</a>
                <a href="{{ route('student.interview-request') }}">面談希望申込</a>
                @foreach ($externalLinks->take(6) as $link)
                    <a href="{{ $link->url }}" target="_blank" rel="noopener noreferrer">{{ $link->link_name }} ↗<small>{{ $link->link_type->label() }}</small></a>
                @endforeach
            </div>
        </article>
    </div>
    <div class="side">
        @include('dashboard._notices',['audience'=>'student','announcements'=>$dashboardAnnouncements])
        <article class="pad" id="attendance">
            <h2><x-nav-icon name="check"/>出欠の内訳</h2>
            <div class="metrics">
                @foreach (['present'=>'出席','absent'=>'欠席','late'=>'遅刻','early_leave'=>'早退'] as $key=>$label)
                    <div><small>{{ $label }}</small><b>{{ $attendance[$key] }}件</b></div>
                @endforeach
            </div>
        </article>
        <article class="pad">
            <h2><x-nav-icon name="chart"/>確定済みの年間評価</h2>
            @if ($evaluation['count'])
                <div class="metrics">
                    @foreach (['total_score'=>'総合点','submission_score'=>'提出物','attendance_score'=>'出欠','attitude_score'=>'授業態度'] as $key=>$label)
                        <div><small>{{ $label }}</small><b>{{ $formatScore($evaluation[$key]) }}点</b></div>
                    @endforeach
                </div>
            @else
                <p>確定済みの評価はありません。</p>
            @endif
        </article>
    </div>
</div>
@endsection
