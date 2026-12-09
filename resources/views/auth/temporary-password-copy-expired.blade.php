@extends('layouts.app')
@section('hide-navbar', true)
@section('title', 'Link unavailable | LEMU')

@section('content')
<main class="d-flex align-items-center justify-content-center min-vh-100 bg-body-tertiary px-3 py-5">
    <section class="card border-0 shadow-sm rounded-4 w-100" style="max-width: 32rem;" aria-labelledby="expired-password-heading">
        <div class="card-body p-4 p-md-5">
            <div class="d-inline-flex align-items-center justify-content-center rounded-circle bg-warning-subtle text-warning-emphasis mb-4" style="width: 3rem; height: 3rem;" aria-hidden="true">
                <i class="bi bi-clock-history fs-5"></i>
            </div>
            <h1 class="h3 fw-bold mb-2" id="expired-password-heading">This link is no longer available</h1>
            <p class="text-secondary mb-4">
                The secure copy link has expired or is invalid. Ask your faculty or college administrator to send a new temporary password.
            </p>
            <a class="btn btn-primary w-100 fw-semibold" href="{{ route('login') }}">Go to sign in</a>
        </div>
    </section>
</main>
@endsection
