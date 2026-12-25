@if (request()->attributes->has('lms_idle_seconds'))
    <aside hidden id="lms-idle" role="status" aria-live="polite"
        data-seconds="{{ request()->attributes->get('lms_idle_seconds') }}"
        data-extend="{{ route('account.session.extend', [], false) }}"
        data-token="{{ csrf_token() }}">
        <span>まもなくログインの有効期限が切れます。</span>
        <button type="button">ログインを延長</button>
        <a hidden href="{{ route('login') }}" target="_blank" rel="noopener">別タブでログイン</a>
    </aside>
@endif
