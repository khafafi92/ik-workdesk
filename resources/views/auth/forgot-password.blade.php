<x-guest-layout>
    <section class="wd-login-card" aria-labelledby="recovery-title">
        <div class="wd-login-card-heading">
            <h2 id="recovery-title">{{ __('Forgot your password?') }}</h2>
            <p id="recovery-help">{{ __('Enter your work email to receive a password reset link.') }}</p>
        </div>
        <x-auth-session-status role="status" class="wd-login-status" :status="session('status')" />
        <form method="POST" action="{{ route('password.email') }}" class="wd-login-form">
            @csrf
            <div>
                <label for="email">Email</label>
                <div class="wd-login-input-wrap">
                    <input id="email" type="email" name="email" value="{{ old('email') }}"
                        autocomplete="email" required autofocus
                        aria-describedby="recovery-help{{ $errors->has('email') ? ' recovery-error' : '' }}"
                        @error('email') aria-invalid="true" @enderror>
                </div>
                <x-input-error id="recovery-error" role="alert" :messages="$errors->get('email')" class="wd-login-error" />
            </div>
            <button type="submit" class="wd-login-submit">{{ __('Send reset link') }}</button>
        </form>
        <div class="wd-login-card-foot">
            <span></span>
            <a href="{{ route('login') }}">{{ __('Back to sign in') }}</a>
            <span></span>
        </div>
    </section>
</x-guest-layout>
