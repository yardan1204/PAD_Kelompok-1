@extends('layouts.guest')

@section('title', 'Login')
@section('inline_error_fields', 'username,email,password,throttle')

@section('content')
    @php($invalidCredentials = session('invalid_credentials', false))
    <form id="login-form" method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf
        <header>
            <h1 class="cs-page-title">Sign In</h1>
            <p class="cs-page-description">Single Account, Single Sign On login</p>
        </header>

        <div>
            <label for="username" class="cs-form-label">Username</label>
            <input id="username" name="username" type="text" value="{{ old('username', old('email')) }}"
                   placeholder="Enter your username" required @unless ($invalidCredentials) autofocus @endunless
                   autocomplete="username" autocapitalize="none" spellcheck="false"
                   class="cs-form-control" @if ($invalidCredentials) aria-invalid="true" @else @error('username') aria-invalid="true" aria-describedby="username-error" @enderror @endif>
            @unless ($invalidCredentials)
                <x-field-error for="username" />
                <x-field-error for="email" />
            @endunless
            <x-field-error for="throttle" />
        </div>

        <div>
            <label for="password" class="cs-form-label">Password</label>
            <div class="cs-password-field">
                <input id="password" name="password" type="password" placeholder="Enter your password" required autocomplete="current-password"
                       class="cs-form-control" @if ($invalidCredentials) aria-invalid="true" @else @error('password') aria-invalid="true" aria-describedby="password-error" @enderror @endif>
                <button type="button" class="cs-password-toggle" data-password-toggle aria-controls="password"
                        aria-label="Tampilkan password" aria-pressed="false" hidden>
                    <x-icon name="eye" class="eye" />
                    <x-icon name="eye-off" class="eye-off" />
                </button>
            </div>
            <x-field-error for="password" />
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2 text-sm">
            <label class="flex items-center gap-2">
                <input type="checkbox" name="remember" value="1" @checked(old('remember'))>
                Remember me
            </label>
            <a class="cs-link" href="https://satu.telkomuniversity.ac.id/auth/forgot-password">Forgot password</a>
        </div>

        <button type="submit" class="cs-btn cs-btn-primary w-full" data-loading-text="Memproses...">
            Login <x-icon name="log-in" />
        </button>
        <p id="login-error" class="cs-form-error" role="alert" @unless ($invalidCredentials) hidden @endunless>{{ $invalidCredentials ? $errors->first() : '' }}</p>
    </form>
    <script defer src="https://cdn.jsdelivr.net/npm/sweetalert2@11.14.5/dist/sweetalert2.all.min.js"></script>
    <script>
        (() => {
            const form = document.getElementById('login-form');
            const username = document.getElementById('username');
            const password = document.getElementById('password');
            const error = document.getElementById('login-error');
            const button = form.querySelector('[type="submit"]');
            const buttonLabel = button.innerHTML;
            const retryMessage = 'Login tidak dapat diproses. Silakan coba lagi.';
            const sweetAlertReady = new Promise(resolve => {
                // Skrip defer sudah selesai atau gagal sebelum DOMContentLoaded.
                document.addEventListener('DOMContentLoaded', resolve, { once: true });
            });

            async function showInvalidCredentials(message) {
                username.setAttribute('aria-invalid', 'true');
                password.setAttribute('aria-invalid', 'true');
                password.value = '';
                await sweetAlertReady;
                if (!window.Swal) {
                    error.textContent = message;
                    error.hidden = false;
                    password.focus({ preventScroll: true });
                    return;
                }

                error.hidden = true;
                return Swal.fire({
                    icon: 'error',
                    title: 'Login failed',
                    text: message,
                    confirmButtonText: 'OK',
                    heightAuto: false,
                    scrollbarPadding: false,
                    returnFocus: false,
                    didClose: () => password.focus({ preventScroll: true })
                });
            }

            if (@js($invalidCredentials)) {
                showInvalidCredentials(error.textContent);
            }

            form.addEventListener('submit', async event => {
                event.preventDefault();
                if (button.disabled) {
                    return;
                }

                const data = new FormData(form);
                button.disabled = true;
                button.setAttribute('aria-busy', 'true');
                button.textContent = button.dataset.loadingText;
                error.hidden = true;
                username.removeAttribute('aria-invalid');
                password.removeAttribute('aria-invalid');

                try {
                    const response = await fetch(form.action, {
                        method: 'POST',
                        headers: { Accept: 'application/json' },
                        body: data
                    });
                    if (response.redirected) {
                        window.location.assign(response.url);
                        return;
                    }

                    const result = await response.json();
                    if (response.ok) {
                        window.location.assign(result.redirect);
                        return;
                    }
                    if (result.invalid_credentials) {
                        await showInvalidCredentials(result.message);
                        return;
                    }

                    error.textContent = response.status >= 500 ? retryMessage : (result.message || retryMessage);
                    error.hidden = false;
                } catch {
                    error.textContent = retryMessage;
                    error.hidden = false;
                } finally {
                    button.disabled = false;
                    button.removeAttribute('aria-busy');
                    button.innerHTML = buttonLabel;
                }
            });
        })();
    </script>
@endsection
