<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <meta name="description" content="Sign in to your ExamCell academic workspace.">
    <title>{{ config('branding.short_name') }} —
        {{ ui_text($mode === 'login' ? 'authentication.sign_in' : ($mode === 'forgot' ? 'authentication.account_recovery' : 'authentication.reset_password')) }}
    </title><x-assets :theme="false" />@vite(['resources/css/auth-reference.css', 'resources/js/auth-reference.js'])
</head>

<body class="auth-page auth-reference"><a class="skip-link"
        href="#main-content">{{ ui_text('authentication.copy.skip_to_form') }}</a>
    <svg class="ex-auth-backdrop" viewBox="0 0 1555 1011" preserveAspectRatio="none" aria-hidden="true">
        <defs>
            <linearGradient id="auth-pane" x1="850" y1="200" x2="1600" y2="800"
                gradientUnits="userSpaceOnUse">
                <stop stop-color="var(--palette-a7a5fa)" />
                <stop offset=".5" stop-color="var(--palette-eee5ff)" />
                <stop offset="1" stop-color="var(--palette-ccd0ff)" />
            </linearGradient>
            <linearGradient id="auth-bottom" x1="1000" y1="950" x2="1500" y2="1100"
                gradientUnits="userSpaceOnUse">
                <stop stop-color="var(--palette-e7c6fc)" />
                <stop offset="1" stop-color="var(--palette-a4b3ff)" />
            </linearGradient>
        </defs>
        <path class="ex-auth-pane" d="M907 0C743 164 987 378 919 669C893 789 851 928 817 1011H1555V0Z"
            fill="url(#auth-pane)" stroke="var(--palette-e1dfff)" stroke-opacity=".65" stroke-width="1.5" />
        <path d="M1090 1011c108-101 273-28 465-156v156Z" fill="url(#auth-bottom)" stroke="white" stroke-opacity=".65"
            stroke-width="1.3" />
    </svg>
    <div class="ex-auth-frame">
        <section class="ex-auth-story" aria-labelledby="auth-story-title">
            <a class="ex-auth-brand" href="/" aria-label="{{ ui_text('authentication.copy.examcell_home') }}"><img
                    src="{{ asset('brand/logo-login.svg') }}" alt="" width="60"
                    height="60"><span>{{ ui_text('authentication.copy.examcell') }}<small>{{ ui_text('authentication.copy.examination_management') }}</small></span></a>
            <div class="ex-auth-copy">
                <div class="ex-auth-suite"><x-auth-icon name="cap"
                        :size="23" /><span>{{ ui_text('authentication.copy.academic_examination_suite') }}</span>
                </div>
                <h1 id="auth-story-title">{{ ui_text('authentication.copy.every') }}
                    <br>{{ ui_text('authentication.copy.examination') }}
                    <br><span>{{ ui_text('authentication.copy.simplified') }}</span>
                </h1>
                <p>{{ ui_text('authentication.copy.a_unified_secure_and_efficient_platform_to_manage_schedu') }}</p>
            </div>
            <img class="ex-auth-illustration" src="{{ asset('assets/auth/examcell-laptop.webp') }}"
                alt="{{ ui_text('authentication.copy.purple_examination_dashboard_laptop_with_a_floating_grad') }}"
                width="1536" height="1024" fetchpriority="high" decoding="async">
            <div class="ex-auth-features">
                @foreach ([['calendar', 'Plan & Schedule', 'Create and manage exam routines'], ['users', 'Coordinate', 'Keep faculties and students aligned'], ['chart', 'Publish Results', 'Release and track reviewed results'], ['shield', 'Secure & Reliable', 'Role-based access with data security']] as [$icon, $title, $copy])
                    <div><span class="ex-auth-feature-icon">
                            @if ($icon === 'chart')
                            <x-auth-icon name="chart" :size="27" />@else<x-icon :name="$icon"
                                    :size="27" />
                            @endif
                        </span>
                        <h2>{{ $title }}</h2>
                        <p>{{ $copy }}</p>
                    </div>
                @endforeach
            </div>
            <div class="ex-auth-assurance">
                <div class="ex-auth-institution"><x-icon name="shield"
                        :size="31" /><span>{{ ui_text('authentication.copy.built_for') }}<br>{{ ui_text('authentication.copy.academic_institutions') }}</span>
                </div><span class="ex-auth-laurel">{{ ui_text('authentication.copy.secure_access') }}</span><span
                    class="ex-auth-laurel">{{ ui_text('authentication.copy.connected') }}</span><span
                    class="ex-auth-laurel">{{ ui_text('authentication.copy.institution_ready') }}</span>
            </div>
        </section>
        <main class="ex-auth-form-side" id="main-content">
            <div class="ex-auth-card">
                <div class="ex-auth-card-content">
                    <div class="ex-auth-card-brand"><img src="{{ asset('brand/logo-login.svg') }}" alt=""
                            width="64"
                            height="64"><strong>{{ ui_text('authentication.copy.examcell') }}</strong><span>{{ ui_text('authentication.copy.examination_management') }}</span>
                    </div>
                    @php
                        $recoveryTitle = match ($mode) {
                            'login' => 'Welcome Back',
                            'forgot' => 'Forgot Password?',
                            'sent' => 'Check Your Inbox',
                            'reset' => 'Set Your Password',
                            default => 'Link Unavailable',
                        };
                        $recoveryIntro = match ($mode) {
                            'login' => 'Sign in to continue to ExamCell',
                            'forgot' => 'Enter your institution email. We’ll help you get back in.',
                            'sent' => 'If an active account matches your email, a reset link will arrive shortly.',
                            'reset' => 'Choose a new password for your ExamCell account.',
                            default => 'This link is invalid, expired or already used.',
                        };
                    @endphp
                    <header class="ex-auth-welcome">
                        <h2>{{ $recoveryTitle }}</h2>
                        <p>{{ $recoveryIntro }}</p>
                    </header>
                    @if (session('status') && $mode !== 'sent')
                        <div class="ex-auth-notice ex-auth-notice-success" role="status">{{ session('status') }}</div>
                    @endif
                    @if ($errors->any())
                        <div class="ex-auth-notice ex-auth-notice-error" role="alert">
                            <strong>{{ ui_text('authentication.copy.check_the_details_below') }}</strong>
                            <ul>
                                @foreach ($errors->all() as $message)
                                    <li>{{ $message }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    @if (in_array($mode, ['login', 'forgot', 'reset']))
                        <form @if ($mode === 'reset') data-reset-password-form @endif method="POST"
                            action="{{ $mode === 'login' ? '/sign-in' : ($mode === 'forgot' ? '/forgot-password' : '/reset-password') }}"
                            data-auth-form>
                            @csrf
                            <label class="ex-auth-field" for="auth-email"><span><x-auth-icon name="mail"
                                        :size="18" />
                                    {{ ui_text('authentication.copy.institution_email') }}</span><span
                                    class="ex-auth-control"><x-auth-icon name="mail" :size="19" /><input
                                        id="auth-email" name="email" type="email" required
                                        value="{{ old('email', $email ?? '') }}" autocomplete="username"
                                        placeholder="you@institution.edu" @readonly($mode === 'reset')
                                        @if ($errors->has('email')) aria-invalid="true" aria-describedby="auth-email-error" @endif></span></label>
                            @error('email')
                                <p class="ex-auth-field-error" id="auth-email-error">{{ $message }}</p>
                            @enderror
                            @if ($mode !== 'forgot')
                                <label class="ex-auth-field" for="auth-password"><span><x-auth-icon name="lock"
                                            :size="18" />
                                        {{ ui_text('authentication.copy.password') }}</span><span
                                        class="ex-auth-control"><x-auth-icon name="lock" :size="19" /><input
                                            id="auth-password" type="password" name="password" required
                                            autocomplete="{{ $mode === 'reset' ? 'new-password' : 'current-password' }}"
                                            @if ($mode === 'reset') minlength="12" maxlength="255" data-password-strength @endif
                                            placeholder="{{ ui_text('authentication.copy.enter_your_password') }}"
                                            @if ($errors->has('password')) aria-invalid="true" aria-describedby="auth-password-error" @endif><button
                                            type="button" data-auth-password="auth-password"
                                            aria-label="{{ ui_text('authentication.copy.show_password') }}"
                                            aria-controls="auth-password" aria-pressed="false"><span
                                                class="ex-eye-off"><x-auth-icon name="eye-off"
                                                    :size="21" /></span><span class="ex-eye-on"
                                                hidden><x-auth-icon name="eye"
                                                    :size="21" /></span></button></span></label>
                                @error('password')
                                    <p class="ex-auth-field-error" id="auth-password-error">{{ $message }}</p>
                                @enderror
                            @endif
                            @if ($mode === 'reset')
                                <div>
                                    <p class="ex-recovery-requirement" data-recovery-length>
                                        {{ ui_text('authentication.copy.use_at_least_12_characters') }}</p>
                                    <div class="strength-meter"><span data-strength-bar></span></div><small
                                        class="ex-auth-strength" data-strength-label
                                        aria-live="polite">{{ ui_text('authentication.copy.use_at_least_12_characters_08280f') }}</small>
                                </div><input type="hidden" name="token" value="{{ $token }}"><label
                                    class="ex-auth-field" for="auth-password-confirm"><span><x-auth-icon
                                            name="lock" :size="18" />
                                        {{ ui_text('authentication.copy.confirm_password') }}</span><span
                                        class="ex-auth-control"><x-auth-icon name="lock"
                                            :size="19" /><input id="auth-password-confirm" type="password"
                                            name="password_confirmation" required minlength="12" maxlength="255"
                                            autocomplete="new-password"
                                            placeholder="{{ ui_text('authentication.copy.enter_your_password_again') }}"><button
                                            type="button" data-auth-password="auth-password-confirm"
                                            aria-label="{{ ui_text('authentication.copy.show_password') }}"
                                            aria-controls="auth-password-confirm" aria-pressed="false"><span
                                                class="ex-eye-off"><x-auth-icon name="eye-off"
                                                    :size="21" /></span><span class="ex-eye-on"
                                                hidden><x-auth-icon name="eye"
                                                    :size="21" /></span></button></span></label>
                                <p class="ex-recovery-requirement" data-recovery-match>
                                    {{ ui_text('authentication.copy.enter_the_same_password_in_both_fields') }}</p>
                            @endif
                            @if ($mode === 'login')
                                <div class="ex-auth-options"><label><input type="checkbox" name="remember"
                                            value="1"
                                            @checked(old('remember', true))><span>{{ ui_text('authentication.copy.remember_me') }}</span></label><a
                                        href="/forgot-password">{{ ui_text('authentication.copy.forgot_password') }}</a>
                                </div>
                            @endif
                            <button class="ex-auth-submit"
                                type="submit">{{ $mode === 'login' ? 'Sign In' : ($mode === 'forgot' ? 'Send Reset Link' : 'Reset Password') }}<x-icon
                                    name="arrow" :size="19" /></button>
                        </form>
                        @if ($mode === 'login' && config('examcell.quick_role_login'))
                            @php
                                $quickRoles = [
                                    ['Admin', 'Full system control', 'admin@gmail.com', 'shield'],
                                    ['Teacher', 'Courses, marks & duties', 'teacher@gmail.com', 'users'],
                                    ['Student', 'Exams, seats & results', 'student@gmail.com', 'user'],
                                ];
                            @endphp
                            <section class="ex-quick-login" aria-labelledby="quick-login-title">
                                <div class="ex-quick-login-heading"><span></span><h3 id="quick-login-title">Demo Login</h3><span></span></div>
                                <p class="ex-quick-login-description">Choose a role to explore its demo workspace.</p>
                                <div class="ex-quick-login-grid">
                                    @foreach ($quickRoles as [$label, $description, $quickEmail, $icon])
                                        <form method="POST" action="/sign-in" class="ex-quick-login-form">
                                            @csrf
                                            <input type="hidden" name="email" value="{{ $quickEmail }}">
                                            <input type="hidden" name="password" value="{{ config('examcell.demo_password') }}">
                                            <input type="hidden" name="remember" value="1">
                                            <button type="submit" aria-label="Demo login as {{ $label }}" title="{{ $description }}">
                                                <span class="ex-quick-login-icon"><x-icon :name="$icon" :size="18" /></span>
                                                <span><strong>{{ $label }}</strong><small>{{ $description }}</small></span>
                                            </button>
                                        </form>
                                    @endforeach
                                </div>
                            </section>
                        @endif
                    @elseif($mode === 'sent')
                        <div class="ex-recovery-state"><span class="ex-recovery-state-icon"><x-auth-icon
                                    name="mail" :size="32" /></span>
                            <p class="ex-recovery-address">{{ $recoveryEmail }}</p>
                            <p>Check your inbox and spam folder. The link expires in
                                {{ config('auth.passwords.users.expire', 60) }} minutes and can be used once.</p>
                            <form method="POST" action="{{ route('password.email') }}" data-auth-form
                                data-recovery-resend data-resend-after="{{ $resendAfter }}">@csrf<input
                                    type="hidden" name="email" value="{{ $recoveryEmail }}"><button
                                    type="submit" class="ex-auth-submit"
                                    data-resend-button>{{ ui_text('authentication.copy.resend_reset_link') }}</button>
                                <p class="ex-recovery-countdown" data-resend-status></p>
                            </form><a class="ex-auth-back"
                                href="{{ route('password.request') }}">{{ ui_text('authentication.copy.use_a_different_email_address') }}</a>
                        </div>
                    @else
                        <div class="ex-recovery-state"><span class="ex-recovery-state-icon"><x-auth-icon
                                    name="lock" :size="32" /></span>
                            <p>For your security, reset links work once and expire after
                                {{ config('auth.passwords.users.expire', 60) }} minutes. Request a new link to
                                continue.
                            </p><a class="ex-auth-submit"
                                href="{{ route('password.request') }}">{{ ui_text('authentication.copy.request_a_new_reset_link') }}
                                <x-icon name="arrow" :size="18" /></a>
                        </div>
                    @endif
                    @if ($mode === 'login')
                        <div class="ex-auth-help">
                            <p><span>{{ ui_text('authentication.copy.need_an_account') }}</span></p>
                            <div><span class="ex-auth-help-icon"><x-auth-icon name="headset"
                                        :size="22" /></span><span>{{ ui_text('authentication.copy.contact_your_examination_cell_administrator') }}</span>
                            </div>
                    </div>@else<a class="ex-auth-back"
                            href="/sign-in">{{ ui_text('authentication.copy.back_to_sign_in') }}</a>
                    @endif
                </div>
            </div>
        </main>
    </div>
</body>

</html>
