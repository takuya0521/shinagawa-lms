@if (!$lessonSession || !$selectedSlot || $students->isEmpty() || $lessonSession->status === \App\Enums\LessonStatus::Cancelled)
    <p>出欠を登録できる授業がありません。画面を更新してください。</p>
@else
    <p>{{ $selectedSlot->course->course_name }}　{{ $selectedSlot->course->classGroup->class_name }}　{{ $lessonDate }}　{{ $selectedSlot->period_no }}時限</p>
    <form method="POST" action="{{ route(request()->routeIs('teacher.attendance.edit') ? 'teacher.attendance.update' : 'admin.attendance.update',$lessonSession) }}">
        @csrf
        @method('PUT')
        <button type="button" class="link" data-present>全員を出席にする</button>
        @foreach ($students as $i=>$student)
            @php($record = $attendanceRecords->get($student->id))
            <div class="entry">
                <input type="hidden" name="records[{{ $loop->index }}][student_id]" value="{{ $student->id }}">
                <label>{{ $student->student_name }}<small>{{ $student->student_no }}</small>
                    <select aria-label="{{ $student->student_name }}さんの出欠区分" required name="records[{{ $loop->index }}][attendance_status]">
                        <option value="">未登録</option>
                        @foreach ($attendanceStatuses as $status)
                            <option value="{{ $status->value }}" @selected($record?->attendance_status === $status)>{{ $status->label() }}</option>
                        @endforeach
                    </select>
                </label>
                <input maxlength="255" placeholder="備考（任意）" aria-label="{{ $student->student_name }}さんの備考" name="records[{{ $loop->index }}][note]" value="{{ $record?->note }}">
            </div>
        @endforeach
        <div class="save-area"><p role="alert"></p><button class="btn primary" type="submit">出欠を保存</button></div>
    </form>
@endif
