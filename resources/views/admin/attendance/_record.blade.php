@if ($session->status === \App\Enums\LessonStatus::Cancelled)
    <p>休講の授業のため修正できません。</p>
@else
    <p><strong class="block text-xl">{{ $record->student->student_name }}　{{ $record->student->student_no }}</strong>
        {{ $session->lesson_date->format('Y年m月d日') }}　{{ $slot->period_no }}時限　{{ $slot->course->course_name }}　{{ $slot->course->classGroup->class_name }}</p>
    <form method="POST" action="{{ route('admin.attendance.records.update', $record) }}">
        @csrf
        @method('PUT')
        <input type="hidden" name="records[0][student_id]" value="{{ $record->student_id }}">
        <input type="hidden" name="original_status" value="{{ $record->attendance_status->value }}">
        <input type="hidden" name="original_note" value="{{ $record->note }}">
        <div class="entry">
            <label>出欠区分
                <select name="records[0][attendance_status]" aria-label="{{ $record->student->student_name }}さんの出欠区分" required>
                    @foreach (\App\Enums\AttendanceStatus::cases() as $status)
                        <option value="{{ $status->value }}" @selected($record->attendance_status === $status)>{{ $status->label() }}</option>
                    @endforeach
                </select>
            </label>
            <input name="records[0][note]" value="{{ $record->note }}" maxlength="255" placeholder="備考（任意）" aria-label="備考">
        </div>
        <div class="save-area"><p role="alert"></p><button type="submit">変更内容を確認</button></div>
    </form>
@endif
