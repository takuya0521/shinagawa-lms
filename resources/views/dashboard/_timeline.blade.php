                <article class="pad" id="timeline">
                    <h2><x-nav-icon name="calendar"/>時限別の出欠登録</h2>
                    @forelse ($eligible->groupBy('period_no')->sortKeys() as $period=>$slots)
                        <button class="event flex between" data-find="{{ $period }}時限">
                            <span>{{ $slots->pluck('start_time')->filter()->map(fn ($time) => substr($time,0,5))->unique()->sort()->implode(' / ') }}　{{ $period }}時限</span>
                            <span>{{ $slots->where('missing_count',0)->count() }} / {{ $slots->count() }} 授業 <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M9 6l6 6-6 6"/></svg></span>
                        </button>
                    @empty
                        <p>対象授業なし</p>
                    @endforelse
                </article>
