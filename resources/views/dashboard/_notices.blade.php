<article class="pad" id="board">
    <h2><x-nav-icon name="bell"/>学校からのお知らせ</h2>
    @forelse ($announcements as $notice)
        <a class="news" href="{{ route($audience.'.announcements.show',$notice) }}">
            <small>@if ($notice->is_important)<strong class="link">重要　</strong>@endif{{ ($notice->publish_start_at ?? $notice->created_at)?->format('Y/m/d') }}　{{ $notice->notice_type->label() }}</small>
            {{ $notice->title }}
        </a>
    @empty
        <p>掲載中のお知らせはありません。</p>
    @endforelse
    <a class="news link" href="{{ route($audience.'.announcements.index') }}">お知らせ一覧 →</a>
</article>
