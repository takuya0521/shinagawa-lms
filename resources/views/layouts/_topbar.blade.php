@php
    $user = auth()->user();
    $role = $user->role->value;
    $searchLabel = $dashboard ? ($role === 'teacher' ? '授業・クラスを検索' : '授業・教員を検索') : 'メニューを検索';
@endphp
    <header class="portal-bar">
        <div class="flex">
            <button class="menu" data-sidebar-open aria-controls="nav" aria-expanded="false" aria-label="メニュー">☰</button>
            <button class="desktop" data-sidebar-toggle aria-expanded="true" aria-label="メニューを折りたたむ">☰</button>
            <button class="flex search" data-search aria-label="{{ $searchLabel }}">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M10 17a7 7 0 1 0-.01 0 M15 15l6 6"/></svg>
                <span>{{ $searchLabel }}</span><span>Ctrl K</span>
            </button>
        </div>
        <div class="flex">
            <button data-dashboard-theme aria-pressed="false"><span data-dashboard-theme-label>ダーク表示</span></button>
            <a id="bell" href="{{ $dashboard ? '#board' : route($role.'.announcements.index') }}" aria-label="お知らせ"><x-nav-icon name="bell"/></a>
            <div class="avatar">{{ mb_substr($user->name,0,1) }}</div>
            <b class="desktop">{{ $user->name }}<small>{{ $user->role->label() }}</small></b>
        </div>
    </header>
