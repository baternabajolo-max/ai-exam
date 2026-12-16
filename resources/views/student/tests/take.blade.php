@extends('layouts.app')

@section('hide-navbar', true)
@section('hide-nav', true)

@section('content')
<style>
    :root {
        --slate-900: #0F172A;
        --slate-800: #1E293B;
        --slate-700: #334155;
        --slate-500: #64748B;
        --slate-200: #E2E8F0;
        --slate-100: #F1F5F9;
        --slate-50:  #F8FAFC;
        --indigo-600: #4F46E5;
        --indigo-700: #4338CA;
        --indigo-50:  #EEF2FF;
        --emerald-600: #059669;
        --emerald-50:  #ECFDF5;
        --rose-600:    #E11D48;
        --rose-50:     #FFF1F2;
    }

    body {
        background-color: var(--slate-50);
        color: var(--slate-800);
        font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
    }

    /* Sticky Control HUD */
    .quiz-sticky-header {
        position: sticky;
        top: 0;
        z-index: 1040;
        backdrop-filter: blur(12px);
        background-color: rgba(255, 255, 255, 0.92);
        border-bottom: 1px solid var(--slate-200);
    }

    .exam-countdown {
        font-variant-numeric: tabular-nums;
        min-width: 6.25rem;
        justify-content: center;
    }

    /* Interactive Radio Cards */
    .option-card-label {
        transition: all 160ms cubic-bezier(0.16, 1, 0.3, 1);
        border: 1.5px solid var(--slate-200);
        background-color: #FFFFFF;
        color: var(--slate-700);
        cursor: pointer;
        user-select: none;
    }

    .option-card-label:hover {
        border-color: #94A3B8;
        background-color: #F8FAFC;
        transform: translateY(-1px);
    }

    .form-check-input:checked + .option-card-label {
        border-color: var(--indigo-600) !important;
        background-color: var(--indigo-50) !important;
        color: var(--indigo-700) !important;
        box-shadow: 0 0 0 1px var(--indigo-600), 0 4px 12px rgba(79, 70, 229, 0.12) !important;
    }

    .form-check-input:checked + .option-card-label .option-letter-badge {
        background-color: var(--indigo-600) !important;
        color: #FFFFFF !important;
        border-color: var(--indigo-600) !important;
    }

    .option-letter-badge {
        width: 32px;
        height: 32px;
        font-size: 0.85rem;
        border: 1.5px solid var(--slate-200);
        transition: all 140ms ease;
    }

    /* Identification Inputs */
    .identification-answer-box {
        letter-spacing: 0.08em;
        font-weight: 700;
        border: 2px solid var(--slate-200);
        border-radius: 12px;
        padding: 1rem 1.25rem;
        background-color: #FFFFFF;
        color: var(--slate-900);
        transition: all 150ms ease;
    }

    .identification-answer-box:focus {
        border-color: var(--indigo-600);
        box-shadow: 0 0 0 4px rgba(79, 70, 229, 0.15);
        background-color: #FFFFFF;
        outline: none;
    }

    /* Custom Buttons */
    .btn-indigo {
        background-color: var(--indigo-600);
        border-color: var(--indigo-600);
        color: #FFFFFF;
        font-weight: 600;
        transition: all 150ms ease;
    }

    .btn-indigo:hover, .btn-indigo:focus-visible {
        background-color: var(--indigo-700);
        border-color: var(--indigo-700);
        color: #FFFFFF;
        box-shadow: 0 0 0 3px rgba(79, 70, 229, 0.25);
    }

    /* Step Progress Indicator */
    .batch-step-pill {
        padding: 0.35rem 0.85rem;
        border-radius: 9999px;
        font-size: 0.75rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        background-color: var(--slate-100);
        color: var(--slate-500);
        border: 1px solid var(--slate-200);
    }

    .batch-step-pill.active {
        background-color: var(--indigo-50);
        color: var(--indigo-600);
        border-color: rgba(79, 70, 229, 0.3);
    }

    .assessment-meta-card {
        background:
            radial-gradient(circle at 92% 12%, rgba(218, 241, 222, 0.16) 0 5rem, transparent 5.1rem),
            linear-gradient(
                135deg,
                color-mix(in srgb, var(--student-theme, #235347) 82%, #051f20) 0%,
                var(--student-theme, #235347) 58%,
                color-mix(in srgb, var(--student-theme, #235347) 76%, #8eb69b) 100%
            );
        border: 1px solid rgba(255, 255, 255, 0.14) !important;
        box-shadow: 0 18px 45px rgba(74, 14, 23, 0.16) !important;
        color: #fff;
        position: relative;
    }

    .assessment-meta-card .assessment-label {
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.18);
        color: #fff;
    }

    .assessment-meta-card .assessment-muted {
        color: rgba(255, 255, 255, 0.72) !important;
    }

    .assessment-meta-card h1 {
        color: #fff !important;
    }

    .assessment-count {
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.18) !important;
        color: #fff !important;
        min-width: 7.5rem;
    }

    .exam-layout {
        display: grid;
        grid-template-columns: 15.5rem minmax(0, 1fr);
        gap: 1.25rem;
        align-items: start;
    }

    .exam-progress-rail {
        position: sticky;
        top: 6.25rem;
        background: #fff;
        border: 1px solid var(--slate-200);
        border-radius: 1.25rem;
        box-shadow: 0 12px 32px rgba(15, 23, 42, 0.07);
        padding: 1rem;
    }

    .exam-progress-ring {
        --answered-progress: 0deg;
        align-items: center;
        background:
            radial-gradient(circle, #fff 58%, transparent 59%),
            conic-gradient(var(--indigo-600) var(--answered-progress), #e2e8f0 0);
        border-radius: 50%;
        display: flex;
        flex-direction: column;
        height: 7.25rem;
        justify-content: center;
        width: 7.25rem;
        margin: 0 auto 0.9rem;
    }

    .exam-progress-ring strong {
        color: var(--slate-900);
        font-size: 1.35rem;
        line-height: 1;
    }

    .question-nav {
        display: grid;
        grid-template-columns: repeat(5, minmax(0, 1fr));
        gap: 0.45rem;
        max-height: 14rem;
        overflow-y: auto;
        padding: 0.2rem;
    }

    .question-nav-button {
        align-items: center;
        aspect-ratio: 1;
        background: var(--slate-50);
        border: 1px solid var(--slate-200);
        border-radius: 0.65rem;
        color: var(--slate-700);
        display: flex;
        font-size: 0.75rem;
        font-weight: 800;
        justify-content: center;
        transition: 160ms ease;
    }

    .question-nav-button:hover,
    .question-nav-button:focus-visible {
        border-color: #a5b4fc;
        color: var(--indigo-700);
        outline: none;
        transform: translateY(-1px);
    }

    .question-nav-button.is-answered {
        background: var(--indigo-50);
        border-color: rgba(79, 70, 229, 0.35);
        color: var(--indigo-700);
    }

    .exam-warning {
        background: #fff9e9;
        border: 1px solid #f2d98d;
        border-radius: 1rem;
        color: #7a5911;
        margin-bottom: 1.25rem;
    }

    .exam-batch-card {
        background:
            linear-gradient(135deg, rgba(79, 70, 229, 0.09), rgba(112, 27, 43, 0.035)),
            #fff;
        border: 1px solid rgba(79, 70, 229, 0.16) !important;
    }

    .exam-question-card {
        background:
            linear-gradient(135deg, rgba(255, 255, 255, 1), rgba(248, 250, 252, .72)),
            #fff;
        box-shadow: 0 10px 28px rgba(15, 23, 42, .07) !important;
        position: relative;
        transition: border-color .18s ease, box-shadow .18s ease, transform .18s ease;
    }

    .exam-question-card:hover {
        border-color: color-mix(in srgb, var(--student-theme, #235347) 24%, var(--slate-200)) !important;
        box-shadow: 0 14px 34px rgba(15, 23, 42, .09) !important;
        transform: translateY(-1px);
    }

    .exam-question-card::before {
        background: linear-gradient(180deg, var(--indigo-600), #818cf8);
        border-radius: 999px;
        content: "";
        height: calc(100% - 3rem);
        left: 0;
        opacity: 0;
        position: absolute;
        top: 1.5rem;
        transition: opacity 160ms ease;
        width: 4px;
    }

    .exam-question-card:has(.btn-check:checked)::before,
    .exam-question-card:has(.identification-answer:not(:placeholder-shown))::before {
        opacity: 1;
    }

    .exam-action-bar {
        background: transparent;
        border: 0 !important;
        box-shadow: none !important;
        min-height: 0;
        padding-inline: 0 !important;
        padding-block: .25rem 0 !important;
    }

    .exam-action-bar .prev-batch {
        border-radius: 0.75rem;
        min-height: 2.75rem;
        min-width: 10.5rem;
    }

    .exam-next-button,
    .exam-submit-button {
        border: 0;
        border-radius: 999px;
        min-height: 2.75rem;
        min-width: 11.5rem;
        overflow: hidden;
        position: relative;
    }

    .exam-next-button::after,
    .exam-submit-button::after {
        background: linear-gradient(110deg, transparent 30%, rgba(255, 255, 255, .24) 50%, transparent 70%);
        content: "";
        inset: 0;
        position: absolute;
        transform: translateX(-120%);
        transition: transform .55s ease;
    }

    .exam-next-button:hover::after,
    .exam-submit-button:hover::after {
        transform: translateX(120%);
    }

    .exam-next-button {
        background: var(--student-theme, #235347);
    }

    .exam-submit-button {
        background: linear-gradient(135deg, #235347 0%, #163832 100%);
        box-shadow: 0 8px 18px rgba(22, 56, 50, 0.24);
    }

    .exam-submit-button:hover,
    .exam-submit-button:focus-visible {
        background: linear-gradient(135deg, #163832 0%, #051f20 100%);
        box-shadow: 0 10px 24px rgba(5, 31, 32, 0.28);
        transform: translateY(-1px);
    }

    html[data-bs-theme="dark"] body {
        background-color: #0f172a;
        color: #e2e8f0;
    }

    html[data-bs-theme="dark"] .quiz-sticky-header,
    html[data-bs-theme="dark"] .exam-progress-rail,
    html[data-bs-theme="dark"] .exam-batch-card,
    html[data-bs-theme="dark"] .exam-question-card,
    html[data-bs-theme="dark"] .option-card-label,
    html[data-bs-theme="dark"] .identification-answer-box {
        background: #1e293b !important;
        border-color: #334155 !important;
        color: #e2e8f0 !important;
    }

    html[data-bs-theme="dark"] .exam-progress-ring {
        background:
            radial-gradient(circle, #1e293b 58%, transparent 59%),
            conic-gradient(#818cf8 var(--answered-progress), #334155 0);
    }

    html[data-bs-theme="dark"] .exam-progress-ring strong,
    html[data-bs-theme="dark"] .exam-progress-ring .text-muted,
    html[data-bs-theme="dark"] .question-nav-button,
    html[data-bs-theme="dark"] .exam-question-card h2,
    html[data-bs-theme="dark"] .identification-answer-box {
        color: #e2e8f0 !important;
    }

    html[data-bs-theme="dark"] .question-nav-button,
    html[data-bs-theme="dark"] .batch-step-pill {
        background: #0f172a;
        border-color: #475569;
    }

    html[data-bs-theme="dark"] .question-nav-button.is-answered {
        background: #312e81;
        border-color: #818cf8;
        color: #eef2ff !important;
    }

    html[data-bs-theme="dark"] .option-card-label {
        background: #0f172a !important;
    }

    html[data-bs-theme="dark"] .option-card-label:hover {
        background: #172033 !important;
        border-color: #64748b !important;
    }

    html[data-bs-theme="dark"] .option-letter-badge {
        background: #334155 !important;
        border-color: #475569 !important;
        color: #f8fafc !important;
    }

    html[data-bs-theme="dark"] .form-check-input:checked + .option-card-label {
        background: #312e81 !important;
        border-color: #a5b4fc !important;
        color: #eef2ff !important;
    }

    html[data-bs-theme="dark"] .exam-warning {
        background: #3b321c;
        border-color: #806c38;
        color: #fde68a;
    }

    html[data-bs-theme="dark"] .exam-action-bar .prev-batch {
        background: #1e293b;
        border-color: #64748b;
        color: #f8fafc;
    }

    @media (max-width: 991.98px) {
        .exam-layout {
            display: block;
        }

        .exam-progress-rail {
            display: none;
        }
    }

    @media (max-width: 575.98px) {
        .assessment-meta-card {
            border-radius: 1.1rem !important;
        }

        .exam-action-bar {
            align-items: stretch !important;
            flex-direction: column;
            gap: 0.75rem;
        }

        .exam-action-bar .btn {
            justify-content: center;
            width: 100%;
        }
    }
</style>

{{-- ========================================================================= --}}
{{-- 1. ASYNCHRONOUS OVERLAY (Generation & Response Evaluation)                --}}
{{-- ========================================================================= --}}
<div id="test-status-overlay" 
     data-preparing-title="{{ $test->is_general ? 'AI is generating your general test' : 'AI is generating your topic quiz' }}"
     data-preparing-message="{{ $test->is_general ? 'The AI is generating 30 personalized questions from your available modules and topics. This may take a moment.' : 'The AI is generating 20 practice questions about ' . $test->topic . ' from your reviewer material. This may take a moment.' }}"
     data-evaluating-message="{{ $test->is_general ? 'Your responses are being scored, and the AI is preparing personalized guidance based on your results.' : 'Your responses are being scored and your results are being saved.' }}"
     class="position-fixed top-0 start-0 w-100 h-100 {{ $test->questions->count() === 0 ? 'd-flex' : 'd-none' }} justify-content-center align-items-center bg-slate-900 bg-opacity-75" 
     role="dialog" aria-modal="true" aria-labelledby="test-status-title" aria-describedby="test-status-message"
     style="z-index: 1050; backdrop-filter: blur(8px);">
    <div class="card border-0 shadow-lg p-4 p-md-5 text-center rounded-4 bg-white" style="max-width: 440px;">
        <div id="test-status-spinner" class="spinner-border text-indigo mx-auto mb-4" role="status" style="width: 3rem; height: 3rem; color: var(--indigo-600);"></div>
        <h2 class="h5 fw-bold mb-2" id="test-status-title" style="color: var(--slate-900);">
            {{ $test->questions->count() === 0 ? ($test->is_general ? 'AI is generating your general test' : 'AI is generating your topic quiz') : 'Checking your answers' }}
        </h2>
        <p class="text-muted small mb-0 lh-lg" id="test-status-message">
            {{ $test->questions->count() === 0 ? ($test->is_general ? 'The AI is generating 30 personalized questions from your available modules and topics. This may take a moment.' : 'The AI is generating 20 practice questions about ' . $test->topic . ' from your reviewer material. This may take a moment.') : ($test->is_general ? 'Your responses are being scored, and the AI is preparing personalized guidance based on your results.' : 'Your responses are being scored and your results are being saved.') }}
        </p>
        
        <div id="test-generation-error" class="d-none mt-4" role="alert">
            <p id="test-generation-error-message" class="alert alert-danger text-start mb-3 border-0 small rounded-3" style="background-color: var(--rose-50); color: var(--rose-600); border: 1px solid #FECDD3 !important;"></p>
            <div class="d-flex flex-wrap justify-content-center gap-2">
                <button id="retry-test-generation" type="button" class="btn btn-indigo rounded-pill px-4 py-2 small">Try again</button>
                <a href="{{ route('student.learn.index') }}" class="btn btn-outline-secondary rounded-pill px-4 py-2 small">Back to Learn</a>
            </div>
        </div>
    </div>
</div>

@if($test->questions->count() > 0)
    {{-- ========================================================================= --}}
    {{-- 2. STICKY EXAMINATION HUD                                                --}}
    {{-- ========================================================================= --}}
    <aside class="quiz-sticky-header py-3 mb-4 shadow-sm" aria-label="Assessment Control Bar">
        <div class="container-xl d-flex justify-content-between align-items-center">
            <div class="d-flex align-items-center gap-2">
                <span class="badge rounded-pill fw-bold text-uppercase px-2.5 py-1" style="background-color: var(--indigo-50); color: var(--indigo-600); font-size: 0.72rem; letter-spacing: 0.05em;">
                    Assessment In Progress
                </span>
                <span class="text-muted d-none d-sm-inline">•</span>
                <span class="fw-semibold text-truncate d-none d-sm-inline" style="max-width: 320px; color: var(--slate-800);">
                    {{ $test->title }}
                </span>
            </div>

            <div class="d-flex align-items-center gap-2 gap-sm-3 ms-auto">
                @if($remainingSeconds !== null)
                    <div class="d-flex flex-column align-items-center lh-sm" role="timer" aria-label="Time remaining">
                        <span class="small fw-semibold text-muted d-none d-sm-inline">Time remaining</span>
                        <time id="exam-countdown"
                              class="badge rounded-3 bg-light text-dark border exam-countdown"
                              data-remaining-seconds="{{ $remainingSeconds }}"
                              aria-live="off">{{ gmdate('H:i:s', $remainingSeconds) }}</time>
                    </div>
                @endif
                @unless($test->is_scheduled_exam)
                    <a href="{{ route('student.learn.index') }}"
                       data-confirm-title="Leave this quiz?"
                       data-confirm-text="Your quiz progress will not be saved."
                       data-confirm-button="Exit Quiz"
                       class="btn btn-sm btn-outline-danger d-inline-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill fw-medium">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="12" cy="12" r="10"/><path d="m15 9-6 6"/><path d="m9 9 6 6"/>
                        </svg>
                        <span>Exit Quiz</span>
                    </a>
                @endunless
            </div>
        </div>
    </aside>
@endif

<div class="container-xl py-3 py-md-4">
    
    <!-- Assessment Metadata Header -->
    <header class="assessment-meta-card card border-0 shadow-sm rounded-4 mb-4 overflow-hidden">
        <div class="card-body p-4 p-md-5">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3">
                <div>
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <span class="assessment-label badge rounded-pill fw-semibold" style="font-size: 0.72rem;">
                            {{ $test->is_general ? 'General Assessment' : 'Topic Quiz' }}
                        </span>
                        <span class="assessment-muted small">•</span>
                        <span class="assessment-muted small">{{ $test->questions->count() }} Total Questions</span>
                    </div>
                    <h1 class="h3 fw-bold mb-1" style="letter-spacing: -0.02em;">
                        {{ $test->title }}
                    </h1>
                    <p class="assessment-muted small mb-0">{{ $test->description ?: 'Read each question carefully and select or enter the best answer.' }}</p>
                </div>

                <div class="d-flex align-items-center gap-2 flex-shrink-0">
                    <span class="assessment-count badge rounded-3 px-3 py-2 fw-medium d-inline-flex align-items-center gap-1.5">
                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <span>{{ count($test->questions->chunk(10)) }} Batch Section(s)</span>
                    </span>
                </div>
            </div>
        </div>
    </header>

    @if($test->is_scheduled_exam)
        <div class="exam-warning alert d-flex align-items-start gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i>
            <div>
                <strong>Stay on this exam page.</strong>
                Switching tabs, closing the tab, or leaving this page submits your current answers automatically.
            </div>
        </div>
    @endif

    {{-- ========================================================================= --}}
    {{-- 3. TEST FORM & QUESTION BATCH CONTAINER                                   --}}
    {{-- ========================================================================= --}}
    <div class="exam-layout">
        <aside class="exam-progress-rail" aria-label="Exam progress">
            <div class="exam-progress-ring" id="exam-progress-ring">
                <strong id="exam-progress-count">0 / {{ $test->questions->count() }}</strong>
                <span class="small text-muted mt-1">Answered</span>
            </div>
            <div class="d-flex justify-content-between align-items-center mb-2 px-1">
                <span class="small fw-bold text-uppercase text-muted">Questions</span>
                <span class="badge rounded-pill bg-light text-secondary border" id="exam-progress-percent">0%</span>
            </div>
            <nav class="question-nav" aria-label="Jump to a question">
                @foreach($test->questions as $questionNumber => $question)
                    @php $navBatch = intdiv($questionNumber, 10) + 1; @endphp
                    <button type="button"
                            class="question-nav-button"
                            data-question-id="{{ $question->id }}"
                            data-batch="{{ $navBatch }}"
                            aria-label="Go to question {{ $questionNumber + 1 }}">
                        {{ $questionNumber + 1 }}
                    </button>
                @endforeach
            </nav>
        </aside>

        <div class="exam-main">
            <form id="test-form" action="{{ route('student.tests.submit', $test->id) }}" method="POST">
                @csrf

                <div id="test-batches-container">
            @php
                $chunks = $test->questions->chunk(10);
            @endphp

            @if($chunks->count() > 0)
                @foreach($chunks as $index => $batch)
                    @php $batchNum = $index + 1; @endphp
                    
                    <div class="batch-section" id="batch-{{ $batchNum }}" style="{{ $batchNum > 1 ? 'display:none;' : '' }}">
                        
                        <!-- Batch Banner & Steps HUD -->
                        <div class="exam-batch-card card border-0 shadow-xs rounded-4 mb-4 overflow-hidden">
                            <div class="card-body p-3.5 p-md-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                                <div>
                                    <div class="d-flex align-items-center gap-2 mb-1">
                                        <span class="batch-step-pill active">Batch {{ $batchNum }} of {{ count($chunks) }}</span>
                                    </div>
                                    <div class="fw-bold fs-6" style="color: var(--slate-900);">
                                        Showing items {{ ($index * 10) + 1 }} to {{ min(($index + 1) * 10, $test->questions->count()) }} of {{ $test->questions->count() }}
                                    </div>
                                </div>
                                <div class="progress w-100 style-progress" style="max-width: 180px; height: 8px; background-color: rgba(79, 70, 229, 0.15);">
                                    <div class="progress-bar rounded-pill" role="progressbar" style="width: {{ ($batchNum / count($chunks)) * 100 }}%; background-color: var(--indigo-600);" aria-valuenow="{{ $batchNum }}" aria-valuemin="0" aria-valuemax="{{ count($chunks) }}"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Question Items -->
                        @foreach($batch->values() as $qIndex => $question)
                            @php
                                $questionNumber = ($index * 10) + $qIndex + 1;
                                $cleanQuestion = preg_replace('/^(Q?\d+[\.\)\-:]\s*)+/i', '', trim($question->question));
                                $options = is_string($question->options) ? json_decode($question->options, true) : $question->options;
                                $questionType = $test->is_general
                                    ? \App\Models\Test::QUESTION_TYPE_MULTIPLE_CHOICE
                                    : ($question->question_type ?? $test->question_type);
                            @endphp

                            <article id="question-{{ $question->id }}" class="exam-question-card card border-0 shadow-sm rounded-4 mb-4 overflow-hidden bg-white question-item" data-batch="{{ $batchNum }}" style="border: 1px solid var(--slate-200) !important;">
                                <div class="card-body p-4 p-md-5">
                                    
                                    <div class="d-flex align-items-start gap-3 mb-4">
                                        <span class="badge rounded-pill d-inline-flex justify-content-center align-items-center flex-shrink-0 fw-bold" style="width: 34px; height: 34px; background-color: var(--indigo-50); color: var(--indigo-600); font-size: 0.85rem;">
                                            {{ $questionNumber }}
                                        </span>
                                        <h2 class="h5 fw-bold mb-0 lh-base pt-0.5" style="color: var(--slate-900);">
                                            {{ $cleanQuestion }}
                                        </h2>
                                    </div>
                                    @if ($question->image_path)
                                        <img src="{{ asset('storage/'.$question->image_path) }}" alt="Question illustration" class="img-fluid rounded border mb-4 ms-5" style="max-height: 24rem; object-fit: contain; object-position: left;">
                                    @endif

                                    @if($questionType === \App\Models\Test::QUESTION_TYPE_IDENTIFICATION)
                                        <div class="col-12">
                                            <label class="form-label text-uppercase small fw-semibold text-muted mb-2" for="answer-{{ $question->id }}" style="font-size: 0.72rem; letter-spacing: 0.05em;">
                                                Enter Exact Term or Concept (Auto-Capitalized)
                                            </label>
                                            <input
                                                id="answer-{{ $question->id }}"
                                                type="text"
                                                name="answers[{{ $question->id }}]"
                                                class="form-control identification-answer identification-answer-box question-input-b{{ $batchNum }}"
                                                placeholder="TYPE YOUR ANSWER"
                                                style="text-transform: uppercase;"
                                                autocomplete="off"
                                                autocapitalize="characters"
                                                required
                                            >
                                        </div>
                                    @else
                                        <div class="row g-3">
                                            @foreach($options as $optIndex => $option)
                                                <div class="col-md-6">
                                                    <input 
                                                        type="radio" 
                                                        class="btn-check form-check-input question-input-b{{ $batchNum }}" 
                                                        name="answers[{{ $question->id }}]" 
                                                        id="q{{ $question->id }}_opt{{ $optIndex }}" 
                                                        value="{{ $option }}" 
                                                        required
                                                    >
                                                    <label class="w-100 p-3 rounded-3 option-card-label d-flex align-items-center" for="q{{ $question->id }}_opt{{ $optIndex }}">
                                                        <span class="option-letter-badge rounded-circle d-inline-flex justify-content-center align-items-center me-3 fw-bold flex-shrink-0" style="background-color: var(--slate-100); color: var(--slate-700);">
                                                            {{ chr(65 + $optIndex) }}
                                                        </span>
                                                        <span class="fs-6 fw-medium lh-sm">{{ $option }}</span>
                                                    </label>
                                                </div>
                                            @endforeach
                                        </div>
                                    @endif

                                </div>
                            </article>
                        @endforeach

                        <!-- Batch Navigation Bar -->
                        <div class="exam-action-bar d-flex justify-content-between align-items-center mt-3 mb-5">
                            @if($batchNum > 1)
                                <button type="button" class="btn btn-outline-secondary px-4 py-2.5 rounded-pill fw-semibold prev-batch" data-target="{{ $batchNum - 1 }}">
                                    ← Previous Batch
                                </button>
                            @else
                                <div></div>
                            @endif

                            @if($batchNum < count($chunks))
                                <button type="button" class="exam-next-button btn btn-indigo px-4 py-2.5 fw-bold shadow-sm d-inline-flex align-items-center justify-content-center gap-2 next-batch" data-current="{{ $batchNum }}" data-target="{{ $batchNum + 1 }}">
                                    Next Batch →
                                </button>
                            @else
                                <button type="submit" class="exam-submit-button btn px-4 py-2.5 fw-bold d-inline-flex align-items-center justify-content-center gap-2 text-white" id="submit-btn">
                                    <span>Submit Test</span>
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
                                        <line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/>
                                    </svg>
                                </button>
                            @endif
                        </div>

                    </div>
                @endforeach
            @endif
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const questionCount = {{ $test->questions->count() }};
    const progressRing = document.getElementById('exam-progress-ring');
    const progressCount = document.getElementById('exam-progress-count');
    const progressPercent = document.getElementById('exam-progress-percent');
    const questionNavButtons = Array.from(document.querySelectorAll('.question-nav-button'));

    function updateExamProgress() {
        const allQuestions = Array.from(document.querySelectorAll('.question-item'));
        const answeredCount = allQuestions.filter(questionIsAnswered).length;
        const percentage = questionCount > 0 ? Math.round((answeredCount / questionCount) * 100) : 0;

        if (progressCount) {
            progressCount.textContent = `${answeredCount} / ${questionCount}`;
        }
        if (progressPercent) {
            progressPercent.textContent = `${percentage}%`;
        }
        if (progressRing) {
            progressRing.style.setProperty('--answered-progress', `${percentage * 3.6}deg`);
        }

        allQuestions.forEach(function(question) {
            const navButton = questionNavButtons.find(function(button) {
                return button.dataset.questionId === question.id.replace('question-', '');
            });
            navButton?.classList.toggle('is-answered', questionIsAnswered(question));
        });
    }

    document.querySelectorAll('.question-nav-button').forEach(function(button) {
        button.addEventListener('click', function() {
            const targetBatch = button.dataset.batch;
            document.querySelectorAll('.batch-section').forEach(function(section) {
                section.style.display = 'none';
            });
            const batch = document.getElementById(`batch-${targetBatch}`);
            if (batch) {
                batch.style.display = 'block';
            }
            document.getElementById(`question-${button.dataset.questionId}`)?.scrollIntoView({
                behavior: 'smooth',
                block: 'start',
            });
        });
    });
    const testStatusOverlay = document.getElementById('test-status-overlay');
    const retryTestGenerationButton = document.getElementById('retry-test-generation');
    const testStatusTitle = document.getElementById('test-status-title');
    const testStatusMessage = document.getElementById('test-status-message');
    const testStatusSpinner = document.getElementById('test-status-spinner');
    const testGenerationError = document.getElementById('test-generation-error');
    const testGenerationErrorMessage = document.getElementById('test-generation-error-message');
    const examCountdown = document.getElementById('exam-countdown');
    const isScheduledExam = @json($test->is_scheduled_exam);
    let countdownInterval = null;
    let examSubmissionStarted = false;

    function submitWhenTimeExpires() {
        const form = document.getElementById('test-form');
        if (!form) {
            return;
        }

        if (countdownInterval !== null) {
            window.clearInterval(countdownInterval);
        }
        examSubmissionStarted = true;
        document.getElementById('test-status-title').textContent = 'Time is up';
        document.getElementById('test-status-message').textContent = 'Your answers are being submitted.';
        testStatusOverlay.classList.replace('d-none', 'd-flex');
        HTMLFormElement.prototype.submit.call(form);
    }

    if (examCountdown) {
        let remainingSeconds = Number.parseInt(examCountdown.dataset.remainingSeconds, 10);
        const countdownDeadline = Date.now() + remainingSeconds * 1000;
        const updateCountdown = function() {
            remainingSeconds = Math.max(0, Math.ceil((countdownDeadline - Date.now()) / 1000));
            const hours = Math.floor(remainingSeconds / 3600);
            const minutes = Math.floor((remainingSeconds % 3600) / 60);
            const seconds = remainingSeconds % 60;
            const formattedTime = [hours, minutes, seconds]
                .map((value) => String(value).padStart(2, '0'))
                .join(':');

            examCountdown.textContent = formattedTime;
            examCountdown.dataset.remainingSeconds = String(remainingSeconds);
            examCountdown.classList.toggle('text-danger', remainingSeconds <= 300);
            examCountdown.setAttribute('aria-label', `Time remaining ${formattedTime}`);

            if (remainingSeconds <= 0) {
                submitWhenTimeExpires();
            }
        };

        updateCountdown();
        if (remainingSeconds > 0) {
            countdownInterval = window.setInterval(updateCountdown, 1000);
        }
    }

    if (isScheduledExam) {
        function submitExamOnLeave() {
            const form = document.getElementById('test-form');
            if (examSubmissionStarted || !form) {
                return;
            }

            examSubmissionStarted = true;
            if (countdownInterval !== null) {
                window.clearInterval(countdownInterval);
            }
            const submission = new FormData(form);
            if (!navigator.sendBeacon || !navigator.sendBeacon(form.action, submission)) {
                fetch(form.action, {
                    method: 'POST',
                    body: submission,
                    credentials: 'same-origin',
                    keepalive: true
                }).catch(function (error) {
                    console.error('Could not submit the examination while leaving the page.', error);
                });
            }
        }

        let submittedAfterTabSwitch = false;
        document.addEventListener('visibilitychange', function () {
            if (document.visibilityState === 'hidden') {
                if (!examSubmissionStarted) {
                    submittedAfterTabSwitch = true;
                    submitExamOnLeave();
                }

                return;
            }

            if (submittedAfterTabSwitch) {
                const form = document.getElementById('test-form');
                if (!form) {
                    return;
                }

                submittedAfterTabSwitch = false;
                if (countdownInterval !== null) {
                    window.clearInterval(countdownInterval);
                }
                testStatusTitle.textContent = 'Your exam was submitted';
                testStatusMessage.textContent = 'You left the exam page, so your current answers have been submitted.';
                testStatusOverlay.classList.replace('d-none', 'd-flex');
                HTMLFormElement.prototype.submit.call(form);
            }
        });

        window.addEventListener('pagehide', submitExamOnLeave);
    }

    function showTestGenerationError(message) {
        testStatusSpinner.classList.add('d-none');
        testStatusTitle.textContent = 'We could not prepare your test';
        testStatusMessage.textContent = 'Your answers have not been started or saved. You can try generating the questions again.';
        testGenerationErrorMessage.textContent = message;
        testGenerationError.classList.remove('d-none');
        retryTestGenerationButton.disabled = false;
    }

    async function buildTestQuestions() {
        retryTestGenerationButton.disabled = true;
        testGenerationError.classList.add('d-none');
        testStatusSpinner.classList.remove('d-none');
        testStatusTitle.textContent = testStatusOverlay.dataset.preparingTitle;
        testStatusMessage.textContent = testStatusOverlay.dataset.preparingMessage;
        testStatusOverlay.classList.replace('d-none', 'd-flex');

        try {
            const response = await fetch("{{ route('student.tests.build', $test->id) }}", {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            const data = response.headers.get('content-type')?.includes('application/json')
                ? await response.json()
                : {};

            if (!response.ok || (data.status !== 'success' && data.status !== 'already_generated')) {
                throw new Error(data.message || 'The server could not prepare your test. Please try again.');
            }

            window.location.reload();
        } catch (error) {
            const message = error instanceof Error && !(error instanceof SyntaxError)
                ? error.message
                : 'We could not get a valid response from the server. Check that LM Studio is running, then try again.';
            showTestGenerationError(message);
        }
    }

    if (questionCount === 0) {
        buildTestQuestions();
        retryTestGenerationButton.addEventListener('click', buildTestQuestions);
    }

    function questionIsAnswered(question) {
        const selectedOption = question.querySelector('input[type="radio"]:checked');
        const typedAnswer = question.querySelector('.identification-answer');

        return Boolean(selectedOption || (typedAnswer && typedAnswer.value.trim() !== ''));
    }

    document.querySelectorAll('.identification-answer').forEach(function(input) {
        input.addEventListener('input', function() {
            input.value = input.value.toLocaleUpperCase();
            updateExamProgress();
        });
    });

    document.querySelectorAll('.question-item input[type="radio"]').forEach(function(input) {
        input.addEventListener('change', updateExamProgress);
    });

    updateExamProgress();

    // Batch Navigation & Validation
    document.addEventListener('click', function(e) {
        if (e.target.classList.contains('next-batch')) {
            let currentBatch = e.target.getAttribute('data-current');
            let targetBatch = e.target.getAttribute('data-target');
            
            const questionsInBatch = Array.from(document.querySelectorAll('#batch-' + currentBatch + ' .question-item'));

            if (questionsInBatch.some(question => !questionIsAnswered(question))) {
                window.showToast('Please answer all questions in this batch before proceeding to the next batch.', 'warning', 'Questions still unanswered');
                return;
            }

            document.getElementById('batch-' + currentBatch).style.display = 'none';
            document.getElementById('batch-' + targetBatch).style.display = 'block';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }

        if (e.target.classList.contains('prev-batch')) {
            let targetBatch = e.target.getAttribute('data-target');
            document.querySelectorAll('.batch-section').forEach(el => el.style.display = 'none');
            document.getElementById('batch-' + targetBatch).style.display = 'block';
            window.scrollTo({ top: 0, behavior: 'smooth' });
        }
    });

    // Final Submit Validation across all items
    let testForm = document.getElementById('test-form');
    if (testForm) {
        testForm.addEventListener('submit', function(e) {
            if (examCountdown && Number.parseInt(examCountdown.dataset.remainingSeconds, 10) <= 0) {
                return;
            }

            const allQuestions = Array.from(document.querySelectorAll('.question-item'));
            if (allQuestions.some(question => !questionIsAnswered(question))) {
                e.preventDefault();
                window.showToast('Please answer every question across all batches before submitting.', 'warning', 'Questions still unanswered');
                return;
            }

            document.getElementById('test-status-title').textContent = 'Checking your answers';
            document.getElementById('test-status-message').textContent = document.getElementById('test-status-overlay').dataset.evaluatingMessage;
            document.getElementById('test-status-overlay').classList.replace('d-none', 'd-flex');
            examSubmissionStarted = true;
        });
    }
});
</script>
@endsection