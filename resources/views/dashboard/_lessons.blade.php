            <article id="lessons">
                <div class="pad flex between"><h2>{{ $isTeacher ? '本日の担当授業' : '本日の授業' }}</h2><button class="link" data-search>授業を検索</button></div>
                <div class="tabs">
                    @foreach (['all'=>'すべて　'.$todaySlots->count(),'missing'=>'未登録　'.$unregisteredAttendanceCount,'done'=>'登録済み　'.$done] as $key=>$label)
                        <button data-day-filter="{{ $key }}" aria-pressed="{{ $key==='all'?'true':'false' }}" class="{{ $key==='all'?'pink':'muted' }}">{{ $label }}</button>
                    @endforeach
                </div>
                <div class="row head"><span>時限</span><span>授業・クラス</span><span>{{ $isTeacher ? '登録人数' : '担当教員' }}</span><span>出欠状況</span></div>
                <div id="list">
                    @foreach ($todaySlots as $slot)
                        @php
                            $state = $slot->is_cancelled ? 'off' : ($slot->target_count < 1 ? 'none' : ($slot->missing_count > 0 ? 'missing' : 'done'));
                            $label = match ($state) {'off'=>'休講','none'=>'対象外','missing'=>'未登録','done'=>'登録済み'};
                            $name = $isTeacher ? $slot->recorded_count.'/'.$slot->target_count.'名' : ($slot->course->teacher?->user?->name ?? '未設定');
                        @endphp
                        <a class="row" data-state="{{ $state }}" data-period="{{ $slot->period_no }}"
                            @if (in_array($state,['missing','done']))
                                href="{{ route($isTeacher ? 'teacher.attendance.edit' : 'admin.attendance.edit',['timetable_slot_id'=>$slot->id,'lesson_date'=>$today->toDateString()]) }}"
                                aria-haspopup="dialog"
                            @endif
                        >
                            <span>{{ $slot->period_no }}時限<small>{{ substr($slot->start_time ?? '',0,5) }}@if($isTeacher && $slot->end_time)〜{{ substr($slot->end_time,0,5) }}@endif</small></span>
                            <span>{{ $slot->course->course_name }}<small>{{ $slot->course->classGroup->class_name }}@if($isTeacher) · {{ $slot->course->subject->subject_name }}@endif</small><small class="mobile-name">{{ $name }}</small></span>
                            <span class="teacher">{{ $name }}</span>
                            <span class="tag {{ $state }}" title="{{ $state==='missing' ? $slot->missing_count.'名が未登録' : $label }}">{{ $isTeacher && $state==='missing' ? '未登録 '.$slot->missing_count.'名' : $label }}</span>
                            @if (in_array($state,['missing','done']))
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg>
                            @endif
                        </a>
                    @endforeach
                    <p class="pad" id="empty" @if ($todaySlots->isNotEmpty()) hidden @endif>{{ $todaySlots->isEmpty()?'本日の授業はありません。':'条件に一致する授業はありません。' }}</p>
                </div>
            </article>
