@extends('layouts.app')
@section('hide-navbar', true)
@section('title', 'Choose a new password | LEMU')

@push('styles')
<style>
    .password-change-screen {
        --password-accent: #701b2b;
        --password-accent-rgb: 112, 27, 43;
        display: grid;
        min-height: 100vh;
        min-height: 100dvh;
        grid-template-columns: minmax(0, 1.08fr) minmax(360px, .92fr);
        background: #f7f5f4;
    }

    .password-change-form-panel {
        display: flex;
        min-width: 0;
        grid-column: 2;
        grid-row: 1;
        align-items: center;
        justify-content: center;
        padding: clamp(2rem, 5vw, 5rem);
    }

    .password-change-form-content {
        width: min(100%, 35rem);
        animation: password-content-in .26s ease-out both;
    }

    .password-change-brand-panel {
        position: relative;
        display: flex;
        min-width: 0;
        min-height: 100vh;
        min-height: 100dvh;
        grid-column: 1;
        grid-row: 1;
        flex-direction: column;
        justify-content: space-between;
        overflow: hidden;
        isolation: isolate;
        padding: clamp(1.75rem, 4vw, 3.5rem);
        background: linear-gradient(145deg, #4e0014, #701b2b 62%, #8d2640);
        color: #fff;
    }

    .password-change-brand-panel::before {
        position: absolute;
        z-index: 0;
        top: 17%;
        right: -14rem;
        width: 34rem;
        height: 34rem;
        border: 1px solid rgba(255, 255, 255, .1);
        border-radius: 50%;
        box-shadow: 0 0 0 3rem rgba(255, 255, 255, .025), 0 0 0 7rem rgba(255, 255, 255, .018);
        content: "";
        pointer-events: none;
    }

    .password-change-brand-header,
    .password-change-brand-content,
    .password-change-brand-footer {
        position: relative;
        z-index: 1;
    }

    .password-change-brand-logo {
        display: flex;
        align-items: center;
        gap: .85rem;
        color: #fff;
    }

    .password-change-brand-logo img {
        width: 3.25rem;
        height: 3.25rem;
        border: 1px solid rgba(255, 255, 255, .28);
        border-radius: .9rem;
        background: #fff;
        object-fit: contain;
        padding: .25rem;
    }

    .password-change-brand-wordmark {
        display: flex;
        flex-direction: column;
        line-height: 1.2;
    }

    .password-change-brand-wordmark strong {
        font-size: 1.1rem;
        letter-spacing: .03em;
    }

    .password-change-brand-wordmark small {
        margin-top: .2rem;
        color: rgba(255, 255, 255, .72);
    }

    .password-change-brand-content {
        width: min(100%, 34rem);
        margin-block: auto;
        padding-block: 2rem;
    }

    .password-change-brand-mark {
        display: inline-flex;
        width: 4rem;
        height: 4rem;
        align-items: center;
        justify-content: center;
        margin-bottom: 1.5rem;
        border: 1px solid rgba(255, 255, 255, .22);
        border-radius: 1.15rem;
        background: rgba(255, 255, 255, .1);
        color: #f2d28f;
        font-size: 1.65rem;
    }

    .password-change-brand-kicker {
        margin-bottom: .75rem;
        color: #f2d28f;
        font-size: .75rem;
        font-weight: 800;
        letter-spacing: .16em;
        text-transform: uppercase;
    }

    .password-change-brand-title {
        max-width: 15ch;
        margin-bottom: 1rem;
        font-size: clamp(2rem, 3.4vw, 3rem);
        font-weight: 800;
        letter-spacing: -.045em;
        line-height: 1.04;
    }

    .password-change-brand-description {
        max-width: 40ch;
        color: rgba(255, 255, 255, .76);
        font-size: 1rem;
        line-height: 1.7;
    }

    .password-change-checklist {
        display: grid;
        gap: .6rem;
        margin-top: 1.5rem;
        padding: 1rem 1.1rem;
        border: 1px solid rgba(255, 255, 255, .16);
        border-radius: 1rem;
        background: rgba(255, 255, 255, .08);
        list-style: none;
    }

    .password-change-checklist-title {
        margin: 0 0 .1rem;
        font-weight: 750;
    }

    .password-change-checklist li {
        display: flex;
        align-items: center;
        gap: .65rem;
        color: rgba(255, 255, 255, .84);
        font-size: .9rem;
    }

    .password-change-checklist li i {
        color: #f2d28f;
    }

    .password-change-brand-footer {
        color: rgba(255, 255, 255, .64);
        font-size: .8rem;
    }

    .password-change-icon {
        display: inline-flex;
        width: 2.75rem;
        height: 2.75rem;
        align-items: center;
        justify-content: center;
        border-radius: .85rem;
        background: #f7e9ed;
        color: var(--password-accent);
    }

    .password-change-eyebrow {
        color: var(--password-accent);
        letter-spacing: .1em;
    }

    .password-change-description {
        max-width: 38ch;
        line-height: 1.55;
    }

    .password-change-screen .form-label {
        margin-bottom: .45rem;
        color: #30343b;
    }

    .password-change-screen .form-control {
        min-height: 3.1rem;
        border-color: #d8d1d3;
        border-radius: .65rem;
    }

    .password-change-screen .form-control:focus {
        border-color: rgba(var(--password-accent-rgb), .58);
        box-shadow: 0 0 0 .22rem rgba(var(--password-accent-rgb), .15);
    }

    .password-change-screen .form-text {
        color: #666b73;
        line-height: 1.45;
    }

    .password-change-screen .password-visibility-toggle {
        color: #8a5360;
    }

    .password-change-screen .password-visibility-toggle:hover {
        color: var(--password-accent);
    }

    .password-change-submit {
        min-height: 3.25rem;
        border: 1px solid var(--password-accent);
        border-radius: .7rem;
        background: var(--password-accent);
        color: #fff;
        box-shadow: 0 .35rem .8rem rgba(var(--password-accent-rgb), .17);
        transition: background-color .18s ease, box-shadow .18s ease, transform .18s ease;
    }

    .password-change-submit:hover {
        border-color: #571321;
        background: #571321;
        color: #fff;
        transform: translateY(-1px);
        box-shadow: 0 .5rem 1rem rgba(var(--password-accent-rgb), .22);
    }

    .password-change-submit:focus-visible {
        outline: 3px solid rgba(var(--password-accent-rgb), .3);
        outline-offset: 3px;
    }

    .password-change-signout {
        color: #6b6870;
        transition: color .18s ease;
    }

    .password-change-signout:hover,
    .password-change-signout:focus-visible {
        color: var(--password-accent);
    }

    @keyframes password-content-in {
        from {
            opacity: 0;
            transform: translateY(6px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    @media (max-width: 991.98px) {
        .password-change-screen {
            grid-template-columns: minmax(0, 1fr);
            grid-template-rows: auto 1fr;
        }

        .password-change-brand-panel {
            min-height: 0;
            grid-column: 1;
            grid-row: 1;
            gap: 1.25rem;
            padding: 1.25rem 1.5rem;
        }

        .password-change-brand-content {
            width: 100%;
            margin: 0;
            padding: 0;
        }

        .password-change-brand-mark,
        .password-change-brand-kicker,
        .password-change-checklist,
        .password-change-brand-footer {
            display: none;
        }

        .password-change-brand-title {
            max-width: none;
            margin: 0 0 .35rem;
            font-size: 1.25rem;
            letter-spacing: -.02em;
        }

        .password-change-brand-description {
            margin: 0;
            font-size: .88rem;
            line-height: 1.5;
        }

        .password-change-form-panel {
            grid-column: 1;
            grid-row: 2;
            padding: 2.5rem 1.5rem;
        }
    }

    @media (max-width: 575.98px) {
        .password-change-form-panel {
            padding: 2rem 1.25rem;
        }

        .password-change-form-content {
            width: 100%;
        }
    }

    @media (prefers-reduced-motion: reduce) {
        .password-change-form-content,
        .password-change-submit,
        .password-change-signout {
            animation: none;
            transition: none;
        }

        .password-change-submit:hover {
            transform: none;
        }
    }
</style>
@endpush

@section('content')
<div class="password-change-screen">
    <section class="password-change-form-panel" aria-labelledby="student-password-heading">
        <div class="password-change-form-content">
            <div class="password-change-icon mb-3" aria-hidden="true">
                <i class="bi bi-shield-lock fs-5"></i>
            </div>
            <p class="password-change-eyebrow small text-uppercase fw-bold mb-2">Account security</p>
            <h1 class="h3 fw-bold mb-2" id="student-password-heading">Choose a new password</h1>
            <p class="password-change-description text-secondary mb-4">
                Your temporary password was issued by your faculty or administrator. Replace it now to secure your account.
            </p>

            @if ($errors->any())
                <div class="alert alert-danger rounded-3" role="alert">
                    <ul class="mb-0 ps-3">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <form action="{{ route('student.password.update') }}" method="POST">
                @csrf
                @method('PUT')
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="current_password">Temporary password</label>
                    <input
                        class="form-control form-control-lg"
                        type="password"
                        id="current_password"
                        name="current_password"
                        autocomplete="current-password"
                        required
                    >
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="password">New password</label>
                    <input
                        class="form-control form-control-lg"
                        type="password"
                        id="password"
                        name="password"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                    <div class="form-text">Use at least 8 characters, including an uppercase letter and a symbol.</div>
                </div>
                <div class="mb-4">
                    <label class="form-label fw-semibold" for="password_confirmation">Confirm new password</label>
                    <input
                        class="form-control form-control-lg"
                        type="password"
                        id="password_confirmation"
                        name="password_confirmation"
                        autocomplete="new-password"
                        minlength="8"
                        required
                    >
                </div>
                <button class="btn btn-lg w-100 fw-semibold password-change-submit" type="submit">
                    Update password
                    <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                </button>
            </form>

            <form action="{{ route('logout') }}" method="POST" class="text-center mt-3">
                @csrf
                <button class="btn btn-link btn-sm text-decoration-none password-change-signout" type="submit">
                    <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>
                    Sign out
                </button>
            </form>
        </div>
    </section>

    <aside class="password-change-brand-panel" aria-label="LEMU account security information">
        <div class="password-change-brand-header">
            <div class="password-change-brand-logo">
                <img src="{{ asset('storage/images/systemlogo.jpg') }}" alt="LEMU logo">
                <span class="password-change-brand-wordmark">
                    <strong>LEMU</strong>
                    <small>Student Learning Platform</small>
                </span>
            </div>
        </div>

        <div class="password-change-brand-content">
            <div class="password-change-brand-mark" aria-hidden="true">
                <i class="bi bi-shield-lock"></i>
            </div>
            <p class="password-change-brand-kicker">Your learning journey, protected</p>
            <h2 class="password-change-brand-title">Secure your account. Get back to learning.</h2>
            <p class="password-change-brand-description">
                A strong, private password helps protect your modules, results, and study progress.
            </p>

            <ul class="password-change-checklist" aria-label="New password requirements">
                <li class="password-change-checklist-title">Your new password should include:</li>
                <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>At least 8 characters</li>
                <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>An uppercase letter</li>
                <li><i class="bi bi-check-circle-fill" aria-hidden="true"></i>At least one symbol</li>
            </ul>
        </div>

        <small class="password-change-brand-footer">&copy; {{ date('Y') }} LEMU · Student Learning Platform</small>
    </aside>
</div>
@endsection
