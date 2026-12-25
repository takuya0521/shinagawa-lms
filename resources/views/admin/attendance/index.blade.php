@extends('layouts.app')

@section('page-class', 'page-pattern-list page-admin-attendance-index')

@section('title', '出欠管理')
@section('header-title', '出欠管理')

@section('content')
    @foreach (array_unique($errors->all()) as $message)
        <x-feedback type="error" :message="$message" />
    @endforeach
    @php
        $today = now('Asia/Tokyo')->toImmutable();
        $periods = [
            '今日' => [$today, $today],
            '今週' => [$today->startOfWeek(1), $today->endOfWeek(0)],
            '今月' => [$today->startOfMonth(), $today->endOfMonth()],
            '先月' => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
        ];
        $filters = request()->only(['student_id','course_id','grade','class_group_id','attendance_status']);
        $dates = ['date_from'=>$dateFrom->toDateString(), 'date_to'=>$dateTo->toDateString()];
        $listQuery = [...$filters, ...$dates, 'page'=> $attendanceRecords->currentPage()];
        $counts = ['present'=>$statistics->presentCount, 'absent'=>$statistics->absentCount,
            'late'=>$statistics->lateCount, 'early_leave'=>$statistics->earlyLeaveCount];
        $extra = collect($filters)->only(['grade','class_group_id','attendance_status'])->filter()->count();
    @endphp
    <section class="att">
        <div class="att-bar">
            <nav aria-label="集計期間">
                @foreach ($periods as $label => [$start, $end])
                    @php($range = ['date_from'=>$start->toDateString(), 'date_to'=>$end->toDateString()])
                    <a href="{{ route('admin.attendance.index', [...$filters, ...$range]) }}"
                       @if($dates === $range) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <a data-daily href="{{ route('admin.attendance.edit') }}" class="lms-button-primary">授業別に一括登録・修正</a>
        </div>
        <form method="GET" action="{{ route('admin.attendance.index') }}" class="att-filter lms-panel">
            <div class="att-fields">
                    <div>
                        <label
                            for="date_from"
                            class="block text-sm font-semibold lms-text-neutral-secondary"
                        >開始日</label>
                        <input
                            class="lms-form-control mt-2 block w-full rounded-lg border lms-border-neutral-default px-3
                                py-2"
                            id="date_from"
                            name="date_from"
                            type="date"
                            value="{{ $dateFrom->format('Y-m-d') }}"
                        >
                    </div>
                    <div>
                        <label for="date_to" class="block text-sm font-semibold lms-text-neutral-secondary">終了日</label>
                        <input
                            class="lms-form-control mt-2 block w-full rounded-lg border lms-border-neutral-default px-3
                                py-2"
                            id="date_to"
                            name="date_to"
                            type="date"
                            value="{{ $dateTo->format('Y-m-d') }}"
                        >
                    </div>
                    <div>
                        <label
                            for="student_id"
                            class="block text-sm font-semibold lms-text-neutral-secondary"
                        >生徒</label>
                        <select
                            id="student_id"
                            name="student_id"
                            class="mt-2 w-full rounded-lg border px-3 py-2 lms-form-control"
                        >
                            <option value="">すべて</option>
                            @foreach ($students as $student)
                                <option
                                    value="{{ $student->id }}"
                                    @selected((string) $selectedStudentId === (string) $student->id)
                                >{{ $student->student_no }} / {{ $student->student_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="course_id" class="block text-sm font-semibold lms-text-neutral-secondary">授業</label>
                        <select
                            id="course_id"
                            name="course_id"
                            class="mt-2 w-full rounded-lg border px-3 py-2 lms-form-control"
                        >
                            <option value="">すべて</option>
                            @foreach ($courses as $course)
                                <option
                                    value="{{ $course->id }}"
                                    @selected((string) $selectedCourseId === (string) $course->id)
                                >{{ $course->academic_year }} / {{ $course->course_name }}</option>
                            @endforeach
                        </select>
                    </div>
            </div>
            <details @if($extra) open @endif>
                <summary>詳細条件（学年・クラス・出欠区分）@if($extra) {{ $extra }}件指定中 @endif</summary>
                <div class="att-fields">
                    <div>
                        <label for="grade" class="block text-sm font-semibold lms-text-neutral-secondary">学年</label>
                        <select
                            id="grade"
                            name="grade"
                            class="mt-2 w-full rounded-lg border px-3 py-2 lms-form-control"
                        >
                            <option value="">すべて</option>
                            @foreach ($grades as $grade)
                                <option
                                    value="{{ $grade->value }}"
                                    @selected($selectedGrade === $grade)
                                >{{ $grade->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label
                            for="class_group_id"
                            class="block text-sm font-semibold lms-text-neutral-secondary"
                        >クラス</label>
                        <select
                            id="class_group_id"
                            name="class_group_id"
                            class="mt-2 w-full rounded-lg border px-3 py-2 lms-form-control"
                        >
                            <option value="">すべて</option>
                            @foreach ($classGroups as $classGroup)
                                <option
                                    value="{{ $classGroup->id }}"
                                    @selected((string) $selectedClassGroupId === (string) $classGroup->id)
                                >{{ $classGroup->class_name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label
                            for="attendance_status"
                            class="block text-sm font-semibold lms-text-neutral-secondary"
                        >出欠区分</label>
                        <select
                            id="attendance_status"
                            name="attendance_status"
                            class="mt-2 w-full rounded-lg border px-3 py-2 lms-form-control"
                        >
                            <option value="">すべて</option>
                            @foreach ($attendanceStatuses as $attendanceStatus)
                                <option
                                    value="{{ $attendanceStatus->value }}"
                                    @selected($selectedAttendanceStatus === $attendanceStatus)
                                >{{ $attendanceStatus->label() }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
            </details>
            <div class="att-actions">
                <a href="{{ route('admin.attendance.index') }}">クリア</a>
                <button type="submit" class="lms-button-primary">検索</button>
            </div>
        </form>
        <h2>{{ $dateFrom->format('Y/m/d') }} 〜 {{ $dateTo->format('Y/m/d') }} の集計 <small>全出欠区分</small></h2>
        <div class="att-stats">
            <div class="lms-panel">
                <p class="text-sm font-semibold lms-text-neutral-muted">講義日数</p>
                <p class="mt-2 text-3xl font-bold">{{ $statistics->lessonCount }}</p>
            </div>
            <div class="lms-panel">
                <p class="text-sm font-semibold lms-text-neutral-muted">出欠登録</p>
                <p
                    class="mt-2 text-3xl font-bold"
                >{{ $statistics->recordedCount }}/{{ $statistics->expectedRecordCount }}</p>
            </div>
            <div class="lms-panel">
                <p class="text-sm font-semibold lms-text-neutral-muted">未登録</p>
                <p
                    class="mt-2 text-3xl font-bold {{ $statistics->missingCount > 0 ? 'lms-text-warning' :
                        'lms-text-success' }}"
                >{{ $statistics->missingCount }}</p>
            </div>
            <div class="lms-panel">
                <p class="text-sm font-semibold lms-text-neutral-muted">出席率</p>
                <p class="mt-2 text-3xl font-bold">{{ $statistics->attendanceRateLabel() }}</p>
                @unless ($statistics->canCalculateAttendanceRate())
                    <p class="mt-2 text-xs lms-text-neutral-muted">算出に必要なデータが不足しています。</p>
                @endunless
            </div>
        </div>


        <div class="att-records lms-panel">
            <div class="att-bar">
                <h2>出欠記録 <small>{{ $attendanceRecords->total() }} 件</small></h2>
                <nav aria-label="出欠区分で絞り込み">
                    <a href="{{ route('admin.attendance.index', [...$filters, ...$dates, 'attendance_status'=>null]) }}"
                       @if(!$selectedAttendanceStatus) aria-current="page" @endif>すべて</a>
                    @foreach ($attendanceStatuses as $status)
                        <a href="{{ route('admin.attendance.index', [...$filters, ...$dates, 'attendance_status'=>$status->value]) }}"
                           @if($selectedAttendanceStatus === $status) aria-current="page" @endif>
                            {{ $status->label() }} <strong>{{ $counts[$status->value] }}</strong>
                        </a>
                    @endforeach
                </nav>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y lms-divide-neutral-subtle lms-table lms-table--balanced">
                    <thead class="lms-bg-neutral-subtle">
                        <tr>
                            <th
                                class="px-5 py-3 text-left text-xs font-semibold lms-text-neutral-muted
                                    lms-table-col--date"
                            >授業日</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold lms-text-neutral-muted">生徒</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold lms-text-neutral-muted">授業</th>
                            <th
                                class="px-5 py-3 text-center text-xs font-semibold lms-text-neutral-muted
                                    lms-table-col--status"
                            >区分</th>
                            <th class="px-5 py-3 text-left text-xs font-semibold lms-text-neutral-muted">登録・修正者</th>
                            <th
                                class="px-5 py-3 text-center text-xs font-semibold lms-text-neutral-muted
                                    lms-table-col--action-label"
                            >操作</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y lms-divide-neutral-subtle">
                        @forelse ($attendanceRecords as $attendanceRecord)
                            <tr>
                                <td
                                    class="whitespace-nowrap px-5 py-4 text-sm font-semibold lms-text-neutral-strong"
                                >{{ $attendanceRecord->lessonSession->lesson_date->format('Y/m/d') }}</td>
                                <td class="px-5 py-4 text-sm lms-text-neutral-secondary">
                                    <div class="att-student">
                                        <div>
                                            <a class="lms-link-primary font-semibold hover:underline"
                                               title="出欠履歴を見る"
                                               aria-label="{{ $attendanceRecord->student->student_name }}の出欠履歴を見る"
                                               href="{{ route('admin.students.attendance.show', ['student'=>$attendanceRecord->student, ...$dates, 'list'=>$listQuery]) }}">{{ $attendanceRecord->student->student_name }}</a>
                                            <div class="mt-1 text-xs lms-text-neutral-muted">{{ $attendanceRecord->student->student_no }}</div>
                                        </div>
                                        <a class="att-filter-link"
                                           title="{{ $selectedStudentId ? '生徒の絞り込みを解除' : 'この生徒で絞り込む' }}"
                                           aria-label="{{ $selectedStudentId ? '生徒の絞り込みを解除' : 'この生徒で絞り込む（'.$attendanceRecord->student->student_name.'）' }}"
                                           href="{{ route('admin.attendance.index', [...$filters, ...$dates, 'student_id'=>$selectedStudentId ? null : $attendanceRecord->student_id]) }}">
                                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round" aria-hidden="true">
                                                <path d="{{ $selectedStudentId ? 'M6 6L18 18M6 18L18 6' : 'M3 4H21L14 12V19L10 21V12Z' }}"/>
                                            </svg>
                                            {{ $selectedStudentId ? '生徒の絞り込みを解除' : 'この生徒で絞り込む' }}
                                        </a>
                                    </div>
                                </td>
                                <td class="px-5 py-4 text-sm lms-text-neutral-secondary">
                                    <div
                                        class="font-semibold lms-text-neutral-strong"
                                    >{{ $attendanceRecord->lessonSession->timetableSlot->course->course_name }}</div>
                                    <div
                                        class="mt-1 text-xs lms-text-neutral-muted"
                                    >{{ $attendanceRecord->lessonSession->timetableSlot->period_no }}時限 / {{
                                    $attendanceRecord->lessonSession->timetableSlot->course->classGroup->class_name
                                    }}</div>
                                </td>
                                <td
                                    class="whitespace-nowrap px-5 py-4 text-sm font-semibold text-center"
                                ><span class="att-tag" data-state="{{ $attendanceRecord->attendance_status->value }}">{{ $attendanceRecord->attendance_status->label() }}</span></td>
                                <td class="px-5 py-4 text-sm lms-text-neutral-secondary">
                                    {{ $attendanceRecord->recorder->name }}
                                    @if ($attendanceRecord->corrector !== null)
                                        <div
                                            class="mt-1 text-xs lms-text-warning"
                                        >修正: {{ $attendanceRecord->corrector->name }}</div>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-center text-sm">
                                    <a
                                        href="{{
                                            route('admin.attendance.edit', ['lesson_session_id' =>
                                            $attendanceRecord->lesson_session_id, 'record_id' => $attendanceRecord->id])
                                        }}"
                                        class="font-semibold lms-link-primary"
                                    data-daily>個別修正</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-12 text-center text-sm lms-text-neutral-muted">
                                    条件に一致する出欠記録はありません。
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($attendanceRecords->hasPages())
                <div class="border-t lms-border-neutral-subtle px-6 py-4">{{ $attendanceRecords->links() }}</div>
            @endif
        </div>
    </section>
    <dialog id="daily-attendance" aria-labelledby="daily-title">
        <header><h2 id="daily-title">授業別に一括登録・修正</h2><button type="button">閉じる</button></header>
        <div role="alert"></div>
        <div data-daily-body></div>
    </dialog>
@endsection
