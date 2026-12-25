@extends('layouts.app')

@section('page-class', 'page-pattern-timetable page-admin-timetable-slots-index')

@section('title', '時間割管理')
@section('header-title', '時間割管理')

@section('content')
    @php
    $context = ['academic_year'=>$selectedAcademicYear, 'grade'=>$selectedGrade, 'class_group_id'=>$selectedClassGroupId];
    $allSlots = $weeklySlots->flatten(1);
    $extended = $allSlots->contains(fn($slot) => $slot->period_no > 3 || $slot->day_of_week->value > 5);
    $filtered = $keyword !== '' || $selectedDayOfWeek || $selectedStatus;
    $list = !$showWeeklyGrid || request('view') === 'list' || $filtered;
@endphp
<section class="tt" id="tt">
    <form class="tt-box" id="tt-filter" data-groups="{{ $groups->map(fn($g)=>[$g->academic_year,$g->grade->value,$g->class_group_id])->toJson() }}" action="{{ route('admin.timetable-slots.index') }}">
        <div class="tt-row">
            <label>年度<select name="academic_year" id="academic_year">
                <option value="">すべて</option>
                @foreach($academicYears as $year)
                    <option value="{{ $year }}" @selected($selectedAcademicYear == $year)>{{ $year }}年度</option>
                @endforeach
            </select></label>
            <label>学年<select name="grade" id="grade">
                <option value="">すべて</option>
                @foreach($grades as $grade)
                    <option value="{{ $grade->value }}" @selected($selectedGrade == $grade->value)>{{ $grade->label() }}</option>
                @endforeach
            </select></label>
            <label>クラス・時間帯<select name="class_group_id" id="class_group_id">
                <option value="">すべて</option>
                @foreach($classGroups as $group)
                    <option value="{{ $group->id }}" @selected($selectedClassGroupId == $group->id)>{{ $group->class_name }}（{{ $group->class_code }}）</option>
                @endforeach
            </select></label>
            <button type="button" class="tt-btn" id="tt-more" aria-expanded="{{ $filtered?'true':'false' }}">絞り込み ▾</button>
            <a class="tt-btn tt-main" href="{{ route('admin.timetable-slots.create',$context) }}">＋ 時間割を登録</a>
        </div>
        <input type="hidden" name="view" value="{{ request('view') === 'list' ? 'list' : 'week' }}">
        <div class="tt-row" id="tt-extra" @if(!$filtered) hidden @endif>
            <label>キーワード<input type="search" name="keyword" id="keyword" value="{{ $keyword }}" placeholder="授業名・科目・担当教員"></label>
            <label>曜日<select id="day_of_week" name="day_of_week"><option value="">すべて</option>
                @foreach($daysOfWeek as $day)
                    <option value="{{ $day->value }}" @selected($selectedDayOfWeek == $day->value)>{{ $day->label() }}</option>
                @endforeach
            </select></label>
            <label>状態<select id="status" name="status"><option value="">すべて</option>
                @foreach($statuses as $status)
                    <option value="{{ $status->value }}" @selected($selectedStatus == $status->value)>{{ $status->label() }}</option>
                @endforeach
            </select></label>
            <button class="tt-btn tt-main">一覧で検索</button>
            <a class="tt-btn" href="{{ route('admin.timetable-slots.index',$context) }}">クリア</a>
        </div>
        <noscript><button>表示</button></noscript>
    </form>
    <div class="tt-box">
        <div class="tt-actions">
            <a class="tt-btn" @if(!$list) aria-current="page" @endif href="{{ route('admin.timetable-slots.index',$showWeeklyGrid?$context:[]) }}">週間時間割</a>
            <a class="tt-btn" @if($list) aria-current="page" @endif href="{{ route('admin.timetable-slots.index',[...$context,'view'=>'list']) }}">一覧表示</a>
            @if(!$list)
                <button id="tt-wide" class="tt-btn" aria-expanded="{{ $extended?'true':'false' }}" @disabled($extended)>土日・4〜6限を表示</button>
                <small>{{ $weeklySlots->count() }} コマ登録済み</small>
            @else
                <a class="tt-btn" href="{{ route('admin.timetable-slots.index',['view'=>'list']) }}">全クラス</a>
                <small>{{ $timetableSlots->total() }} 件</small>
            @endif
        </div>
        @if(!$list)
            <div class="tt-days">
                @foreach($daysOfWeek as $day)
                    <button class="tt-btn" data-pick="{{ $day->value }}" @if($day->value>5) data-extra @endif>{{ $day->shortLabel() }}</button>
                @endforeach
            </div>
            <div class="tt-grid {{ $extended?'wide':'' }}">
                <strong>時限</strong>
                @foreach($daysOfWeek as $day)
                    <strong @if($day->value>5) data-extra @endif>{{ $day->shortLabel() }}</strong>
                @endforeach
                @foreach($periods as $period)
                    <b @if($period>3) data-extra @endif>{{ $period }}限</b>
                    @foreach($daysOfWeek as $day)
                        @php
                            $pos = ['day_of_week'=>$day->value,'period_no'=>$period];
                            $slots = $weeklySlots->get($period.'-'.$day->value,collect());
                        @endphp
                        <div class="tt-cell" data-day="{{ $day->value }}" @if($day->value>5 || $period>3) data-extra @endif>
                            @forelse($slots as $slot)
                                <a class="tt-slot" draggable="true" href="{{ route('admin.timetable-slots.edit',[$slot,...$context]) }}">
                                    <small>{{ $slot->course->subject->subject_name }} {{ $slot->status->value==='inactive'?'（無効）':'' }}</small>
                                    <b>{{ $slot->course->course_name }}</b>
                                    <small>{{ $slot->course->teacher?->user?->name ?? '担当未設定' }}</small>
                                    @if($slot->start_time && $slot->end_time)
                                        <small>{{ substr($slot->start_time,0,5) }}–{{ substr($slot->end_time,0,5) }}</small>
                                    @endif
                                </a>
                            @empty
                                <a class="tt-empty" aria-label="{{ $day->label() }} {{ $period }}限に登録" href="{{ route('admin.timetable-slots.create',[...$context,...$pos]) }}">＋</a>
                            @endforelse
                        </div>
                    @endforeach
                @endforeach
            </div>
            <p class="tt-note">＋ で登録、授業を選んで編集できます。空きコマにドラッグすると移動先を確認してから保存できます。</p>
        @endif
    </div>
    @if($list)
        <div id="tt-list" class="overflow-hidden lms-panel">
            <div class="border-b lms-border-neutral-subtle px-6 py-5">
                <h2 class="text-lg font-bold lms-text-neutral-strong">
                    時間割一覧
                </h2>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y lms-divide-neutral-subtle lms-table lms-table--balanced">
                    <thead class="lms-bg-neutral-subtle">
                        <tr>
                            <th
                                class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted lms-table-col--medium"
                            >
                                対象
                            </th>

                            <th
                                class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted"
                            >
                                授業
                            </th>

                            <th
                                class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted lms-table-col--medium"
                            >
                                曜日・時限
                            </th>

                            <th
                                class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted lms-table-col--medium"
                            >
                                時刻
                            </th>

                            <th
                                class="px-5 py-3 text-left text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted lms-table-col--wide"
                            >
                                担当教員
                            </th>

                            <th
                                class="px-5 py-3 text-center text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted lms-table-col--status"
                            >
                                状態
                            </th>

                            <th
                                class="px-5 py-3 text-center text-xs font-semibold uppercase tracking-wider
                                    lms-text-neutral-muted lms-table-col--action"
                            >
                                操作
                            </th>
                        </tr>
                    </thead>

                    <tbody class="divide-y lms-divide-neutral-subtle lms-bg-surface">
                        @forelse ($timetableSlots as $timetableSlot)
                            <tr class="lms-hover-bg-neutral-subtle">
                                <td class="whitespace-nowrap px-5 py-4 text-sm lms-text-neutral-secondary">
                                    <div class="font-semibold lms-text-neutral-strong">
                                        {{ $timetableSlot->course->academic_year }}年度
                                        /
                                        {{ $timetableSlot->course->grade->label() }}
                                    </div>

                                    <div class="mt-1 text-xs lms-text-neutral-muted">
                                        {{ $timetableSlot->course->classGroup->class_code }}
                                        /
                                        {{ $timetableSlot->course->classGroup->class_name }}
                                    </div>
                                </td>

                                <td class="px-5 py-4 text-sm lms-text-neutral-secondary">
                                    <div class="font-semibold lms-text-neutral-strong">
                                        {{ $timetableSlot->course->course_name }}
                                    </div>

                                    <div class="mt-1 text-xs lms-text-neutral-muted">
                                        {{ $timetableSlot->course->subject->subject_code }}
                                        /
                                        {{ $timetableSlot->course->subject->subject_name }}
                                    </div>
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-sm lms-text-neutral-secondary">
                                    <div class="font-semibold lms-text-neutral-strong">
                                        {{ $timetableSlot->day_of_week->label() }}
                                    </div>

                                    <div class="mt-1 text-xs lms-text-neutral-muted">
                                        {{ $timetableSlot->period_no }}時限
                                    </div>
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-sm lms-text-neutral-secondary">
                                    @if (
                                        $timetableSlot->start_time !== null
                                        && $timetableSlot->end_time !== null
                                    )
                                        {{ substr($timetableSlot->start_time, 0, 5) }}
                                        ～
                                        {{ substr($timetableSlot->end_time, 0, 5) }}
                                    @else
                                        <span class="lms-text-neutral-disabled">
                                            未設定
                                        </span>
                                    @endif
                                </td>

                                <td class="px-5 py-4 text-sm lms-text-neutral-secondary">
                                    @if ($timetableSlot->course->teacher !== null)
                                        <div class="font-medium lms-text-neutral-strong">
                                            {{ $timetableSlot->course->teacher->user->name }}
                                        </div>

                                        <div class="lms-table-cell--email mt-1 text-xs lms-text-neutral-muted">
                                            {{ $timetableSlot->course->teacher->user->email }}
                                        </div>
                                    @else
                                        <span class="lms-text-neutral-disabled">
                                            未設定
                                        </span>
                                    @endif
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-sm text-center">
                                    <span
                                        @class([
                                            'inline-flex whitespace-nowrap rounded-full',
                                            'px-2.5 py-1 text-xs font-semibold',
                                            'lms-bg-success-muted lms-text-success-strong' => $timetableSlot->status
                                            === \App\Enums\MasterStatus::Active,
                                            'lms-bg-neutral-muted lms-text-neutral-secondary' => $timetableSlot->status
                                            === \App\Enums\MasterStatus::Inactive,
                                        ])
                                    >
                                        {{ $timetableSlot->status->label() }}
                                    </span>
                                </td>

                                <td class="whitespace-nowrap px-5 py-4 text-center text-sm">
                                    <a
                                        href="{{ route(
                                            'admin.timetable-slots.edit',
                                            ['timetableSlot'=>$timetableSlot,...$context,'view'=>'list'],
                                        ) }}"
                                        class="font-semibold lms-link-primary"
                                    >
                                        編集
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td
                                    colspan="7"
                                    class="px-6 py-12 text-center text-sm lms-text-neutral-muted"
                                >
                                    条件に一致する時間割はありません。
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($timetableSlots->hasPages())
                <div class="border-t lms-border-neutral-subtle px-6 py-4">
                    {{ $timetableSlots->links() }}
                </div>
            @endif
        </div>
    @endif
</section>
@endsection
