<section class="gw-async-state gw-async-state--error" role="alert">
    <x-google-icon name="warning" :size="24" />
    <div>
        <strong>Googleデータを読み込めませんでした</strong>
        <p>{{ $message }}</p>
        @if ($requiresReauthentication ?? false)
            <a class="gw-button gw-button--primary" href="{{ route('google-workspace.connect') }}">
                Google連携を再承認
            </a>
        @endif
    </div>
</section>
