@extends('layouts.app')
@section('hide-navbar', true)
@section('title', 'Copy temporary password | LEMU')

@section('content')
<main class="d-flex align-items-center justify-content-center min-vh-100 bg-body-tertiary px-3 py-5">
    <section class="card border-0 shadow-sm rounded-4 w-100" style="max-width: 32rem;" aria-labelledby="temporary-password-heading">
        <div class="card-body p-4 p-md-5">
            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-primary-subtle text-primary mb-4" style="width: 3rem; height: 3rem;" aria-hidden="true">
                <i class="bi bi-key fs-5"></i>
            </div>
            <p class="small text-uppercase fw-bold text-primary-emphasis mb-2">Secure password access</p>
            <h1 class="h3 fw-bold mb-2" id="temporary-password-heading">Your temporary password</h1>
            <p class="text-secondary mb-4">
                Use this password to sign in to LEMU. You will be asked to choose a new password before continuing.
            </p>

            <div class="d-flex align-items-center gap-2 mb-3">
                <code class="form-control form-control-lg flex-grow-1 user-select-all" data-temporary-password>{{ $temporaryPassword }}</code>
                <button class="btn btn-primary btn-lg" type="button" data-copy-temporary-password aria-label="Copy temporary password">
                    <i class="bi bi-copy" aria-hidden="true"></i>
                </button>
            </div>
            <p class="small text-secondary mb-4" data-copy-password-status aria-live="polite"></p>

            <a class="btn btn-outline-primary w-100 fw-semibold" href="{{ route('login') }}">
                Continue to sign in
                <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
            </a>
        </div>
    </section>
</main>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const password = document.querySelector('[data-temporary-password]');
        const copyButton = document.querySelector('[data-copy-temporary-password]');
        const status = document.querySelector('[data-copy-password-status]');

        if (!password || !copyButton || !status) {
            return;
        }

        copyButton.addEventListener('click', async function () {
            try {
                await navigator.clipboard.writeText(password.textContent.trim());
                status.textContent = 'Temporary password copied to clipboard.';
            } catch {
                const selection = window.getSelection();
                const range = document.createRange();
                range.selectNodeContents(password);
                selection?.removeAllRanges();
                selection?.addRange(range);
                status.textContent = 'Copy was blocked. The password is selected so you can copy it manually.';
            }
        });
    });
</script>
@endpush
