{{-- 登録画面と編集画面で時間割条件を共有し、曜日・時限・授業の組み合わせを同じ規則で扱う。 --}}
@php
    $editing = isset($timetableSlot);

    $resolvedCourseId = old(
        'course_id',
        $editing
            ? $timetableSlot->course_id
            : $selectedCourseId,
    );

    $selectedCourseIdValue = is_scalar($resolvedCourseId)
        ? (string) $resolvedCourseId
        : '';

    $selectedDayOfWeek = \App\Support\OldInput::text(
        'day_of_week',
        $editing
            ? $timetableSlot->day_of_week->value
            : ($preferredDayOfWeek?->value ?? ''),
    );

    $selectedPeriodNo = \App\Support\OldInput::text(
        'period_no',
        $editing
            ? $timetableSlot->period_no
            : ($preferredPeriodNo ?? ''),
    );

    $selectedStartTime = old(
        'start_time',
        $editing && $timetableSlot->start_time !== null
            ? substr($timetableSlot->start_time, 0, 5)
            : '',
    );

    $selectedEndTime = old(
        'end_time',
        $editing && $timetableSlot->end_time !== null
            ? substr($timetableSlot->end_time, 0, 5)
            : '',
    );

    $selectedStatus = old(
        'status',
        $editing
            ? $timetableSlot->status->value
            : \App\Enums\MasterStatus::Active->value,
    );
    $daysOfWeek = array_filter($daysOfWeek, fn($day) => $day->value <= 5 || ($editing && $day === $timetableSlot->day_of_week));
    $periods = array_filter($periods, fn($no) => $no <= 3 || ($editing && $no == $timetableSlot->period_no));
    $back = [];
    foreach (['academic_year','grade','class_group_id','view'] as $key) {
        $value = old($key, request()->query($key));
        if (is_scalar($value)) $back[$key] = (string) $value;
    }
    $moving = $editing && !$errors->any() && request()->integer('move_day') >= 1 && request()->integer('move_day') <= 5
        && request()->integer('move_period') >= 1 && request()->integer('move_period') <= 3;
    if ($moving) {
        $selectedDayOfWeek = (string) request()->integer('move_day');
        $selectedPeriodNo = (string) request()->integer('move_period');
    }
@endphp
@foreach($back as $key=>$value)
    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
@endforeach
<div class="tt tt-edit" id="tt-edit" data-source-period="{{ $moving ? $timetableSlot->period_no : 0 }}">
    @if($editing)
        <dialog id="tt-confirm" aria-labelledby="tt-confirm-title" aria-describedby="tt-summary"
            data-course="{{ $timetableSlot->course_id }}" data-day="{{ $timetableSlot->day_of_week->label() }}"
            data-period="{{ $timetableSlot->period_no }}時限" data-status="{{ $timetableSlot->status->label() }}"
            data-start="{{ substr($timetableSlot->start_time ?? '',0,5) }}" data-end="{{ substr($timetableSlot->end_time ?? '',0,5) }}">
            <header>
                <h2 id="tt-confirm-title">時間割の変更を確認</h2>
                <p id="tt-summary"></p>
            </header>
            <div class="tt-scroll">
                <table aria-label="保存内容の比較">
                    <thead><tr><th scope="col">項目</th><th scope="col">変更前</th><th scope="col">変更後</th></tr></thead>
                    <tbody></tbody>
                </table>
            </div>
            <footer>
                <button type="button" class="tt-btn" id="tt-back" autofocus>編集に戻る</button>
                <button type="button" class="tt-btn tt-main" id="tt-save">この内容で更新</button>
            </footer>
        </dialog>
    @endif
    <div class="tt-fields">
        <label>授業を検索<input type="search" id="tt-find" placeholder="授業名・教員名・クラス"></label>
        <label>授業（必須）
            <select id="course_id" name="course_id" required>
                <button type="button"><selectedcontent></selectedcontent></button>
                <option value="">選択してください</option>
                @foreach($courses as $course)
                    <option value="{{ $course->id }}" @selected($selectedCourseIdValue === (string)$course->id)
                        data-group="{{ $course->academic_year }}-{{ $course->grade->value }}-{{ $course->class_group_id }}"
                        data-class="{{ $course->academic_year }}年度 ／ {{ $course->grade->label() }} ／ {{ $course->classGroup->class_name }}"
                        data-teacher="{{ $course->teacher?->user?->name ?? '担当未設定' }}"
                        data-name="{{ $course->course_name }}"
                        data-info="{{ $course->academic_year }}年度 ／ {{ $course->grade->label() }} ／ {{ $course->classGroup->class_name }} ／ {{ $course->teacher?->user?->name ?? '担当未設定' }}">
                        <span>{{ $course->course_name }}</span><span class="tt-description">  {{ $course->academic_year }}年度 ／ {{ $course->grade->label() }} ／ {{ $course->classGroup->class_name }}（{{ $course->classGroup->class_code }}） ／ {{ $course->subject->subject_name }} ／ {{ $course->teacher?->user?->name }} {{ $course->status->value==='inactive'?'（無効）':'' }}</span>
                    </option>
                @endforeach
            </select>
        </label>
    </div>
    <label id="tt-limit" hidden><input type="checkbox" id="tt-match"> 選択した年度・学年・クラスの授業のみ</label>
    <small id="tt-results" role="status"></small>
    @error('course_id') <p class="lms-text-danger">{{ $message }}</p> @enderror
    <div class="tt-fields">
        <label>曜日（必須）<select id="day_of_week" name="day_of_week" required>
            <option value="">選択してください</option>
            @foreach($daysOfWeek as $day)
                <option value="{{ $day->value }}" @selected($selectedDayOfWeek == $day->value)>{{ $day->label() }}</option>
            @endforeach
        </select></label>
        <label>時限（必須）<select id="period_no" name="period_no" required>
            <option value="">選択してください</option>
            @foreach($periods as $period)
                <option value="{{ $period }}" @selected($selectedPeriodNo == $period)>{{ $period }}時限</option>
            @endforeach
        </select></label>
    </div>
    @error('day_of_week') <p class="lms-text-danger">{{ $message }}</p> @enderror
    @error('period_no') <p class="lms-text-danger">{{ $message }}</p> @enderror
    <div class="tt-actions">
        <b>授業時間</b>
        <button class="tt-btn" type="button" data-clock="0">午前の部</button>
        <button class="tt-btn" type="button" data-clock="1">午後の部</button>
    </div>
    <div class="tt-fields">
        <label>開始時刻<input id="start_time" name="start_time" type="time" value="{{ is_string($selectedStartTime)?$selectedStartTime:'' }}"></label>
        <label>終了時刻<input id="end_time" name="end_time" type="time" value="{{ is_string($selectedEndTime)?$selectedEndTime:'' }}"></label>
    </div>
    <small>1〜3限は午前・午後を選ぶと標準時刻が入ります。手入力する場合は開始・終了の両方を指定してください。</small>
    @error('start_time') <p class="lms-text-danger">{{ $message }}</p> @enderror
    @error('end_time') <p class="lms-text-danger">{{ $message }}</p> @enderror
    <label>状態（必須）<select id="status" name="status" required>
        @foreach($statuses as $status)
            <option value="{{ $status->value }}" @selected($selectedStatus === $status->value)>{{ $status->label() }}</option>
        @endforeach
    </select></label>
    @error('status') <p class="lms-text-danger">{{ $message }}</p> @enderror
    <div class="tt-before tt-after" aria-live="polite" @if($editing) hidden @endif>
        <small>保存内容</small><b id="tt-preview"></b><span id="tt-info"></span>
    </div>
    <div class="tt-actions">
        <button type="reset" class="tt-btn" id="tt-revert">入力を戻す</button>
        <a class="tt-btn" href="{{ route('admin.timetable-slots.index',$back) }}">キャンセル</a>
        <button type="submit" @if($editing) disabled aria-haspopup="dialog" @endif class="tt-btn tt-main">{{ $editing?'更新する':'登録する' }}</button>
    </div>
</div>
