@extends('layouts.guest')
@section('title', '管理者の多要素認証')
@section('page-style', 'resources/css/pages/auth/login.css')
@section('page-class', 'auth-page')
@section('content')
<main class="mfa-shell">
    <section class="auth-card mfa-panel">
        <header class="auth-card__header">
            <p class="auth-card__school-name">品川高等学院 LMS　管理者</p>
            <h1 class="auth-card__title">{{ isset($codes) ? '復旧コードの保存' : ($key ? '認証アプリの登録' : '本人確認') }}</h1>
        </header>
        @isset($codes)
            <p>登録が完了しました。端末を紛失したときのために、以下の8個のコードを端末とは別の安全な場所に保存してください。</p>
            <ul class="mfa-codes">
                @foreach($codes as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
            <p>表示は今回限りです。各コードは1回だけ使えます。再登録すると以前のコードはすべて無効になります。</p>
            <a class="auth-submit" href="{{ route('dashboard') }}">保存してからトップへ進む</a>
        @else
            @if($key)
                <p>Google Authenticator などの認証アプリで次のQRコードを読み取り、表示された6桁の数字を入力してください。</p>
                <div class="mfa-qr" aria-hidden="true">{!! $qr !!}</div>
                <details><summary>手動で登録する場合</summary>時間ベースの鍵（他人に共有しないでください）<br><code id="setup-key">{{ $key }}</code></details>
            @else
                <p>認証アプリに表示された6桁の数字を入力してください。</p>
                <details><summary>端末を紛失した場合</summary>下の欄に復旧コードをハイフン付きで入力し、新しい端末を登録してください。使用したコードは登録を中断しても再利用できません。</details>
            @endif
            <form method="post" action="{{ route('admin-mfa.verify') }}" class="auth-form">
                @csrf
                <label for="code">{{ $key ? '認証コード' : '認証コードまたは復旧コード' }}</label>
                <input class="auth-input" id="code" name="code" autocomplete="one-time-code"
                       autocapitalize="none" spellcheck="false" maxlength="{{ $key ? 6 : 21 }}" required @if($key) inputmode="numeric" @endif>
                @error('code')<p class="auth-error" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="auth-submit">確認する</button>
            </form>
            <p>パスワード入力から10分以内に完了してください。管理者のログイン状態はブラウザの再起動用に保存されません。</p>
            <form method="post" action="{{ route('admin-mfa.cancel') }}">
                @csrf
                <button type="submit">中断してログインに戻る</button>
            </form>
        @endisset
    </section>
</main>
@endsection
