@extends('layouts.app')

@section('content')
<style>
    .faculty-analysis__hero {
        background:
            radial-gradient(circle at 90% 15%, rgb(255 255 255 / 13%) 0 4.5rem, transparent 4.6rem),
            linear-gradient(125deg, #2c070e 0%, #701b2b 58%, #8a2c3d 100%);
        border: 1px solid rgb(255 255 255 / 18%);
        border-radius: 1.15rem;
        box-shadow: 0 1rem 2rem rgb(74 14 23 / 16%);
        color: #fff;
        padding: clamp(1.25rem, 3vw, 2rem);
    }

    .faculty-analysis__eyebrow {
        color: #f1dce0;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .14em;
        text-transform: uppercase;
    }

    .faculty-analysis__filter-bar,
    .faculty-analysis__table-wrap {
        background: #fff;
        border: 1px solid #e2e8f0;
        border-radius: 1rem;
        box-shadow: 0 .65rem 1.4rem rgb(15 23 42 / 6%);
        overflow: hidden;
    }

    .faculty-analysis__applied-filter {
        background: #fbf3f5;
        border: 1px solid #f1dce0;
        border-radius: 999px;
        color: #4a0e17;
        display: inline-flex;
        font-size: .82rem;
        font-weight: 700;
        gap: .45rem;
        padding: .55rem .85rem;
    }

    .faculty-analysis__modal {
        border: 0;
        border-radius: 1.1rem;
        max-height: min(92dvh, 58rem);
        overflow: hidden;
    }

    .faculty-analysis__question-review-modal {
        border-radius: .9rem;
    }

    .faculty-analysis__modal .modal-header {
        background: linear-gradient(145deg, #fff9fa, #fbf3f5);
        border-bottom: 1px solid #e2e8f0;
        padding: 1.35rem 1.5rem;
    }

    .faculty-analysis__modal .modal-body {
        overflow-y: auto;
        padding: 1.5rem;
    }

    .faculty-analysis__question-review-modal .modal-header {
        background: #fff;
        border-bottom: 1px solid #e8edf5;
        padding: .75rem 1.25rem;
    }

    .faculty-analysis__question-review-modal .modal-body {
        padding: 1rem 1.25rem;
    }

    .faculty-analysis__modal .modal-footer {
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        padding: 1rem 1.5rem;
    }

    .faculty-analysis__question-dialog {
        --bs-modal-width: 74rem;
    }

    .faculty-analysis__question-card,
    .faculty-analysis__response-summary {
        background: #fff;
        border: 1px solid #e1e7f2;
        border-radius: .75rem;
        box-shadow: 0 .25rem .8rem rgb(15 23 42 / 3%);
    }

    .faculty-analysis__question-card {
        background: linear-gradient(145deg, #f9faff, #f2f5fc);
        padding: .75rem;
    }

    .faculty-analysis__question-eyebrow {
        align-items: center;
        background: #eaf2ff;
        border: 1px solid #e6c6cc;
        border-radius: 999px;
        color: #701b2b;
        display: inline-flex;
        font-size: .64rem;
        gap: .35rem;
        letter-spacing: .03em;
        padding: .25rem .55rem;
    }

    .faculty-analysis__question-layout {
        align-items: stretch;
        display: grid;
        gap: .85rem;
        grid-template-columns: minmax(0, 1fr) minmax(11rem, 12.75rem);
    }

    .faculty-analysis__section-label {
        color: #64748b;
        font-size: .66rem;
        font-weight: 800;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .faculty-analysis__question-options {
        display: grid;
        gap: .08rem;
        list-style: none;
        margin: 0;
        padding: 0;
    }

    .faculty-analysis__question-option {
        border: 1px solid transparent;
        border-radius: .55rem;
        color: #334155;
        padding: .12rem .25rem;
    }

    .faculty-analysis__answer-key {
        align-items: flex-start;
        background: linear-gradient(145deg, #e9f0ff, #dfeaff);
        border: 1px solid #e6c6cc;
        border-radius: .8rem;
        color: #4a0e17;
        display: flex;
        gap: .55rem;
        height: 100%;
        padding: .8rem;
    }

    .faculty-analysis__answer-key-icon {
        align-items: center;
        background: #059669;
        border-radius: 50%;
        color: #fff;
        display: inline-flex;
        flex: 0 0 1.4rem;
        height: 1.4rem;
        justify-content: center;
    }

    .faculty-analysis__answer-key-label {
        color: #16834f;
        font-size: .78rem;
        font-weight: 750;
    }

    .faculty-analysis__answer-key-value {
        color: #2c070e;
        font-size: .82rem;
        font-weight: 750;
    }

    .faculty-analysis__response-summary {
        padding: .7rem .8rem;
    }

    .faculty-analysis__response-summary-layout {
        align-items: center;
        display: grid;
        gap: 1rem;
        grid-template-columns: minmax(0, .87fr) minmax(0, 1fr);
    }

    .faculty-analysis__response-distribution {
        border-right: 1px solid #e3e8f1;
        min-width: 0;
        padding-left: .9rem;
        padding-right: 1rem;
    }

    .faculty-analysis__response-chart {
        align-items: center;
        display: flex;
        gap: 2rem;
        min-width: 0;
    }

    .faculty-analysis__response-summary-results {
        min-width: 0;
        padding-left: .2rem;
    }

    .faculty-analysis__response-summary-title {
        font-size: .875rem;
        line-height: 1.2;
    }

    .faculty-analysis__response-summary-metrics {
        display: grid;
        gap: .45rem;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .faculty-analysis__response-summary-metric {
        align-items: center;
        background: #f1f5f9;
        border: 1px solid #dce3ed;
        border-radius: .5rem;
        display: flex;
        flex-direction: column;
        justify-content: center;
        min-height: 4.1rem;
        padding: .55rem .35rem;
        text-align: center;
    }

    .faculty-analysis__response-summary-metric[data-result="correct"] {
        background: #e8f7f0;
        border-color: #b6e6d1;
        color: #087443;
    }

    .faculty-analysis__response-summary-metric[data-result="incorrect"] {
        background: #fff0f1;
        border-color: #ffc9ce;
        color: #be123c;
    }

    .faculty-analysis__response-summary-metric[data-result="unanswered"] {
        background: #f0f3fa;
        border-color: #d7deec;
        color: #334155;
    }

    .faculty-analysis__response-summary-count {
        font-size: 1.25rem;
        font-variant-numeric: tabular-nums;
        font-weight: 800;
        line-height: 1.1;
    }

    .faculty-analysis__response-summary-label {
        font-size: .7rem;
        font-weight: 700;
        margin-top: .2rem;
    }

    .faculty-analysis__response-summary-label i {
        font-size: .65rem;
        margin-left: .15rem;
        vertical-align: .04em;
    }

    .faculty-analysis__student-toolbar {
        align-items: center;
        display: grid;
        gap: .5rem;
        grid-template-columns: minmax(11rem, 1fr) auto minmax(9rem, 10.125rem);
        min-height: 3.25rem;
    }

    .faculty-analysis__student-response-heading h3 {
        font-size: 1.125rem;
        line-height: 1.2;
    }

    .faculty-analysis__student-response-heading > span {
        font-size: .9rem;
        line-height: 1.2;
    }

    .faculty-analysis__student-search {
        min-width: 0;
        position: relative;
    }

    .faculty-analysis__student-search .form-control {
        border-color: #d8deed;
        height: 1.9rem;
        line-height: 1.2;
        border-radius: 999px;
        padding: .15rem .6rem .15rem 1.8rem;
        font-size: .72rem;
    }

    .faculty-analysis__student-search-icon {
        color: #64748b;
        font-size: .72rem;
        left: .65rem;
        pointer-events: none;
        position: absolute;
        top: 50%;
        transform: translateY(-50%);
    }

    .faculty-analysis__student-avatar {
        align-items: center;
        background: #f3e2e5;
        border-radius: 50%;
        color: #4a0e17;
        display: inline-flex;
        flex: 0 0 1.65rem;
        font-size: .75rem;
        font-weight: 800;
        height: 1.65rem;
        justify-content: center;
        width: 1.65rem;
    }

    .faculty-analysis__student-responses {
        border-color: #e0e6f0 !important;
        border-radius: .7rem !important;
    }

    .faculty-analysis__student-responses thead th {
        background: #e9edf8;
        color: #53617f;
        font-size: .62rem;
        font-weight: 800;
        letter-spacing: .04em;
        padding: .55rem .9rem;
        text-transform: uppercase;
    }

    .faculty-analysis__student-responses tbody td {
        border-color: #edf0f6;
        font-size: .76rem;
        padding: .45rem .9rem;
    }

    .faculty-analysis__student-responses tbody tr:nth-child(even):not([data-faculty-response-empty]) td {
        background: #fafbff;
    }

    .faculty-analysis__student-responses tbody small {
        font-size: .68rem;
    }

    .faculty-analysis__student-result-badge {
        align-items: center;
        border: 1px solid transparent;
        border-radius: .55rem;
        display: inline-flex;
        font-size: .7rem;
        font-weight: 750;
        gap: .3rem;
        padding: .3rem .55rem;
        white-space: nowrap;
    }

    .faculty-analysis__student-result-badge[data-result="correct"] {
        background: #e8f7f0;
        border-color: #c6ead9;
        color: #087443;
    }

    .faculty-analysis__student-result-badge[data-result="incorrect"] {
        background: #fff0f1;
        border-color: #ffd1d5;
        color: #be123c;
    }

    .faculty-analysis__student-result-badge[data-result="unanswered"] {
        background: #eef1f8;
        border-color: #dce2ee;
        color: #465579;
    }

    .faculty-analysis__question-bank-link {
        align-items: center;
        background: #eaf2ff;
        border: 1px solid #e6c6cc;
        border-radius: .55rem;
        color: #8a2c3d;
        display: flex;
        font-size: .78rem;
        gap: .45rem;
        min-height: 2.5rem;
        padding: .45rem .7rem;
        text-decoration: none;
        transition: background-color 140ms ease, border-color 140ms ease;
    }

    .faculty-analysis__question-bank-link:hover,
    .faculty-analysis__question-bank-link:focus-visible {
        background: #f7ecee;
        border-color: #f1dce0;
        color: #701b2b;
    }

    .faculty-analysis__question-bank-link:focus-visible {
        outline: 2px solid #8a2c3d;
        outline-offset: 2px;
    }

    .faculty-analysis__filter-icon {
        align-items: center;
        background: #f7ecee;
        border: 1px solid #f1dce0;
        border-radius: .8rem;
        color: #701b2b;
        display: inline-flex;
        flex: 0 0 2.8rem;
        font-size: 1.15rem;
        height: 2.8rem;
        justify-content: center;
    }

    .faculty-analysis__field {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: .85rem;
        padding: 1rem;
    }

    .faculty-analysis__select-options.show {
        display: block;
        margin-top: .5rem;
        max-height: 11rem;
        overflow-y: auto;
        overscroll-behavior: contain;
        position: static;
        scrollbar-gutter: stable;
        transform: none !important;
        width: 100%;
    }

    .faculty-analysis__select-options .dropdown-item {
        min-height: 44px;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .faculty-analysis__table {
        --bs-table-bg: #fff;
        --bs-table-color: #1e293b;
        min-width: 780px;
    }

    .faculty-analysis__table thead th {
        background: #f8fafc;
        border-bottom-color: #e2e8f0;
        color: #475569;
        font-size: .72rem;
        font-weight: 800;
        letter-spacing: .06em;
        padding: .9rem 1rem;
        text-transform: uppercase;
        white-space: nowrap;
    }

    .faculty-analysis__table tbody td {
        border-color: #eef2f7;
        padding: 1rem;
    }

    .faculty-analysis__table tbody tr.is-difficult > td {
        background: #fffbeb;
    }

    .faculty-analysis__question {
        min-width: 16rem;
        overflow-wrap: anywhere;
    }

    .faculty-analysis__student-table {
        table-layout: fixed;
        width: 100%;
    }

    .faculty-analysis__student-table th:first-child,
    .faculty-analysis__student-table td:first-child {
        width: 36%;
    }

    .faculty-analysis__student-table th:nth-child(2),
    .faculty-analysis__student-table td:nth-child(2) {
        width: 38%;
    }

    .faculty-analysis__student-table th:last-child,
    .faculty-analysis__student-table td:last-child {
        width: 26%;
    }

    .faculty-analysis__student-responses {
        max-height: min(24rem, 45dvh);
        overflow: auto;
        overscroll-behavior: contain;
        scrollbar-gutter: stable;
    }

    .faculty-analysis__student-responses thead th {
        position: sticky;
        top: 0;
        z-index: 1;
    }

    .faculty-analysis__student-responses td {
        overflow-wrap: anywhere;
    }

    .faculty-analysis__percent {
        color: #64748b;
        font-size: .8rem;
        white-space: nowrap;
    }

    .faculty-analysis__no-responses {
        align-items: flex-start;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: .9rem;
        color: #334155;
        display: flex;
        gap: .9rem;
        padding: 1rem;
    }

    .faculty-analysis__no-responses-icon {
        align-items: center;
        background: #f7ecee;
        border-radius: .75rem;
        color: #701b2b;
        display: inline-flex;
        flex: 0 0 2.5rem;
        height: 2.5rem;
        justify-content: center;
    }

    .analysis-response-pie {
        border: 1px solid #e2e8f0;
        border-radius: 50%;
        flex: 0 0 5.85rem;
        height: 5.85rem;
        width: 5.85rem;
    }

    .modal.show .analysis-response-pie {
        animation: faculty-response-chart-enter 560ms cubic-bezier(.2, .75, .25, 1) both;
    }

    .modal.show .faculty-analysis__response-summary-metric {
        animation: faculty-response-metric-enter 360ms ease-out both;
    }

    .modal.show .faculty-analysis__response-summary-metric:nth-child(2) {
        animation-delay: 45ms;
    }

    .modal.show .faculty-analysis__response-summary-metric:nth-child(3) {
        animation-delay: 90ms;
    }

    @keyframes faculty-response-chart-enter {
        from {
            clip-path: circle(0% at 50% 50%);
            opacity: .7;
            transform: scale(.86);
        }

        to {
            clip-path: circle(50% at 50% 50%);
            opacity: 1;
            transform: scale(1);
        }
    }

    @keyframes faculty-response-metric-enter {
        from {
            opacity: .5;
            transform: translateY(.35rem);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    .analysis-response-legend {
        flex: 1 1 0;
        list-style: none;
        margin: 0;
        max-height: 5.85rem;
        min-width: 0;
        overflow-y: auto;
        padding: 0;
        scrollbar-width: thin;
    }

    .analysis-response-legend li {
        align-items: center;
        border-bottom: 1px solid #e2e8f0;
        display: grid;
        gap: .25rem .4rem;
        grid-template-columns: minmax(0, 1fr) auto;
        padding: .25rem 0;
    }

    .analysis-response-choice {
        align-items: center;
        background: transparent;
        border: 0;
        border-radius: .4rem;
        color: inherit;
        cursor: pointer;
        display: flex;
        font-size: .72rem;
        gap: .4rem;
        min-width: 0;
        padding: 0;
        text-align: left;
        transition: background-color 140ms ease, color 140ms ease;
        width: 100%;
    }

    .analysis-response-choice:hover,
    .analysis-response-choice[aria-pressed="true"] {
        background: #fbf3f5;
        color: #4a0e17;
    }

    .analysis-response-choice:focus-visible {
        outline: 2px solid #701b2b;
        outline-offset: 2px;
    }

    .analysis-response-choice:disabled {
        cursor: default;
    }

    .analysis-response-choice__details {
        display: flex;
        flex-direction: column;
        gap: .25rem;
        min-width: 0;
    }

    .analysis-response-choice__label {
        overflow-wrap: anywhere;
    }

    .analysis-response-count {
        font-size: .62rem;
        text-align: right;
        white-space: nowrap;
    }

    .faculty-analysis__student-response-heading {
        min-width: 0;
    }

    .faculty-analysis__response-filter-cards {
        display: flex;
        flex-wrap: nowrap;
        gap: .25rem;
    }

    .faculty-analysis__response-filter-card {
        align-items: center;
        display: inline-flex;
        background: #fff;
        border: 1px solid #d5dced;
        border-radius: 999px;
        color: #334155;
        cursor: pointer;
        gap: .15rem;
        justify-content: center;
        min-height: 1.9rem;
        min-width: 0;
        padding: .2rem .5rem;
        transition: background-color 140ms ease, border-color 140ms ease, box-shadow 140ms ease;
    }

    .faculty-analysis__response-filter-card:hover,
    .faculty-analysis__response-filter-card:focus-visible {
        box-shadow: 0 0 0 .15rem rgb(112 27 43 / 14%);
    }

    .faculty-analysis__response-filter-card:focus-visible {
        outline: 2px solid #701b2b;
        outline-offset: 2px;
    }

    .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="all"] {
        background: #8a2c3d;
        border-color: #8a2c3d;
        color: #fff;
    }

    .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="correct"] {
        background: #ecfdf5;
        border-color: #86efac;
        color: #166534;
    }

    .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="incorrect"] {
        background: #fff1f2;
        border-color: #fda4af;
        color: #9f1239;
    }

    .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="unanswered"] {
        background: #f1f5f9;
        border-color: #94a3b8;
        color: #334155;
    }

    .faculty-analysis__response-filter-count {
        font-size: .72rem;
        font-weight: 750;
        line-height: 1.2;
    }

    .faculty-analysis__response-filter-label {
        font-size: .72rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .analysis-response-swatch {
        border-radius: 50%;
        flex: 0 0 .65rem;
        height: .65rem;
        width: .65rem;
    }

    .faculty-analysis__review {
        background: #fef3c7;
        border: 1px solid #fde68a;
        border-radius: 999px;
        color: #92400e;
        cursor: pointer;
        font-size: .75rem;
        font-weight: 700;
        padding: .45rem .7rem;
        white-space: nowrap;
        transition: background-color 140ms ease, box-shadow 140ms ease;
    }

    .faculty-analysis__review:hover,
    .faculty-analysis__review:focus-visible {
        background: #fde68a;
        box-shadow: 0 0 0 .2rem rgb(245 158 11 / 20%);
    }

    .faculty-analysis__insight {
        background: #fbf3f5;
        border: 1px solid #f1dce0;
        border-radius: 999px;
        color: #4a0e17;
        cursor: pointer;
        font-size: .75rem;
        font-weight: 700;
        padding: .45rem .7rem;
        white-space: nowrap;
        transition: background-color 140ms ease, box-shadow 140ms ease;
    }

    .faculty-analysis__insight:hover,
    .faculty-analysis__insight:focus-visible {
        background: #f7ecee;
        box-shadow: 0 0 0 .2rem rgb(112 27 43 / 18%);
    }

    .faculty-analysis__empty {
        padding: 2.75rem 1.25rem !important;
        text-align: center;
    }

    @media (max-width: 767.98px) {
        .faculty-analysis__table {
            min-width: 0;
        }

        .faculty-analysis__table thead {
            display: none;
        }

        .faculty-analysis__table tbody tr:not(:has(> td[colspan])) {
            border-bottom: 1px solid #e2e8f0;
            display: grid;
            gap: .1rem;
            padding: .5rem;
        }

        .faculty-analysis__table tbody tr:last-child {
            border-bottom: 0;
        }

        .faculty-analysis__table tbody td {
            align-items: start;
            border: 0;
            display: grid;
            gap: .75rem;
            grid-template-columns: 8.5rem minmax(0, 1fr);
            padding: .55rem .65rem;
            text-align: right;
        }

        .faculty-analysis__table tbody td::before {
            color: #64748b;
            content: attr(data-label);
            font-size: .7rem;
            font-weight: 700;
            text-align: left;
            text-transform: uppercase;
        }

        .faculty-analysis__question {
            min-width: 0;
        }

        .faculty-analysis__modal .modal-header,
        .faculty-analysis__modal .modal-body {
            padding-left: 1rem;
            padding-right: 1rem;
        }

        .faculty-analysis__question-review-modal .modal-header,
        .faculty-analysis__question-review-modal .modal-body {
            padding-left: 1.25rem;
            padding-right: 1.25rem;
        }
    }

    @media (max-width: 575.98px) {
        .faculty-analysis__response-summary-layout {
            grid-template-columns: minmax(0, 1fr);
        }

        .faculty-analysis__response-distribution {
            border-bottom: 1px solid #e3e8f1;
            border-right: 0;
            padding-bottom: .85rem;
            padding-left: 0;
            padding-right: 0;
        }

        .faculty-analysis__response-chart {
            gap: 1rem;
        }

        .faculty-analysis__question-layout,
        .faculty-analysis__student-toolbar {
            grid-template-columns: minmax(0, 1fr);
        }

        .faculty-analysis__student-toolbar {
            min-height: 0;
        }

        .faculty-analysis__response-filter-cards {
            flex-wrap: wrap;
        }

        .faculty-analysis__response-filter-cards,
        .faculty-analysis__student-search {
            width: 100%;
        }
    }

    html[data-bs-theme="dark"] .faculty-analysis__filter-bar,
    html[data-bs-theme="dark"] .faculty-analysis__table-wrap,
    html[data-bs-theme="dark"] .faculty-analysis__field,
    html[data-bs-theme="dark"] .faculty-analysis__question-card,
    html[data-bs-theme="dark"] .faculty-analysis__response-summary {
        background: #1e293b;
        border-color: #334155;
    }

    html[data-bs-theme="dark"] .faculty-analysis__applied-filter,
    html[data-bs-theme="dark"] .faculty-analysis__filter-icon {
        background: #4a0e17;
        border-color: #701b2b;
        color: #f1dce0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__exam-options {
        background: #1e293b;
        border-color: #334155;
    }

    html[data-bs-theme="dark"] .faculty-analysis__exam-options .dropdown-item {
        color: #e2e8f0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__exam-options .dropdown-item:hover,
    html[data-bs-theme="dark"] .faculty-analysis__exam-options .dropdown-item:focus {
        background: #273449;
    }

    html[data-bs-theme="dark"] .faculty-analysis__modal .modal-header,
    html[data-bs-theme="dark"] .faculty-analysis__modal .modal-footer {
        background: #172033;
        border-color: #334155;
    }

    html[data-bs-theme="dark"] .faculty-analysis__question-eyebrow {
        background: #2c070e;
        border-color: #4a0e17;
        color: #bfdbfe;
    }

    html[data-bs-theme="dark"] .faculty-analysis__question-review-modal .modal-header {
        background: #172033;
        border-color: #334155;
    }

    html[data-bs-theme="dark"] .faculty-analysis__question-option {
        color: #cbd5e1;
    }

    html[data-bs-theme="dark"] .faculty-analysis__answer-key {
        background: #2c070e;
        border-color: #4a0e17;
        color: #f3e2e5;
    }

    html[data-bs-theme="dark"] .faculty-analysis__answer-key-label {
        color: #86efac;
    }

    html[data-bs-theme="dark"] .faculty-analysis__answer-key-value {
        color: #f3e2e5;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-distribution {
        border-color: #334155;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-responses {
        border-color: #334155 !important;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-responses thead th {
        background: #172033;
        color: #cbd5e1;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-responses tbody tr:nth-child(even):not([data-faculty-response-empty]) td {
        background: #172033;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-result-badge[data-result="correct"] {
        background: #064e3b;
        border-color: #16a34a;
        color: #bbf7d0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-result-badge[data-result="incorrect"] {
        background: #4c0519;
        border-color: #e11d48;
        color: #fecdd3;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-result-badge[data-result="unanswered"] {
        background: #172033;
        border-color: #475569;
        color: #cbd5e1;
    }

    html[data-bs-theme="dark"] .faculty-analysis__question-bank-link {
        background: #2c070e;
        border-color: #4a0e17;
        color: #bfdbfe;
    }

    html[data-bs-theme="dark"] .faculty-analysis__question-bank-link:hover,
    html[data-bs-theme="dark"] .faculty-analysis__question-bank-link:focus-visible {
        background: #4a0e17;
        border-color: #701b2b;
        color: #fbf3f5;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-summary-metric[data-result="correct"] {
        background: #064e3b;
        border-color: #16a34a;
        color: #bbf7d0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-summary-metric[data-result="incorrect"] {
        background: #4c0519;
        border-color: #e11d48;
        color: #fecdd3;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-summary-metric[data-result="unanswered"] {
        background: #172033;
        border-color: #475569;
        color: #cbd5e1;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-avatar {
        background: #2c070e;
        color: #bfdbfe;
    }

    @media (prefers-reduced-motion: reduce) {
        .modal.show .analysis-response-pie,
        .modal.show .faculty-analysis__response-summary-metric {
            animation: none;
        }
    }

    html[data-bs-theme="dark"] .faculty-analysis__table {
        --bs-table-bg: #1e293b;
        --bs-table-color: #e2e8f0;
        --bs-table-hover-bg: #273449;
        --bs-table-hover-color: #e2e8f0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__table thead th {
        background: #172033;
        border-color: #334155;
        color: #cbd5e1;
    }

    html[data-bs-theme="dark"] .faculty-analysis__table tbody td,
    html[data-bs-theme="dark"] .faculty-analysis__table tbody tr {
        border-color: #334155;
    }

    html[data-bs-theme="dark"] .faculty-analysis__table tbody tr.is-difficult > td {
        background: #422006;
    }

    html[data-bs-theme="dark"] .faculty-analysis__no-responses {
        background: #172033;
        border-color: #475569;
        color: #cbd5e1;
    }

    html[data-bs-theme="dark"] .faculty-analysis__no-responses-icon {
        background: #4a0e17;
        color: #f1dce0;
    }

    html[data-bs-theme="dark"] .analysis-response-choice:hover,
    html[data-bs-theme="dark"] .analysis-response-choice[aria-pressed="true"] {
        background: #4a0e17;
        color: #f1dce0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-filter-card {
        background: #1e293b;
        border-color: #475569;
        color: #e2e8f0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__student-search .form-control {
        background: #1e293b;
        border-color: #475569;
        color: #e2e8f0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="all"] {
        background: #4a0e17;
        border-color: #701b2b;
        color: #f1dce0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="correct"] {
        background: #064e3b;
        border-color: #16a34a;
        color: #bbf7d0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="incorrect"] {
        background: #4c0519;
        border-color: #e11d48;
        color: #fecdd3;
    }

    html[data-bs-theme="dark"] .faculty-analysis__response-filter-card[aria-pressed="true"][data-faculty-result-filter="unanswered"] {
        background: #334155;
        border-color: #94a3b8;
        color: #e2e8f0;
    }

    html[data-bs-theme="dark"] .faculty-analysis__review {
        background: #422006;
        border-color: #854d0e;
        color: #fde68a;
    }

    html[data-bs-theme="dark"] .faculty-analysis__insight {
        background: #4a0e17;
        border-color: #701b2b;
        color: #f1dce0;
    }
</style>

<main class="container faculty-analysis">
    <header class="faculty-analysis__hero mb-4">
        <div class="faculty-analysis__eyebrow mb-2">Assessment insights</div>
        <h1 class="h2 fw-bold mb-2">Item Analysis</h1>
        <p class="text-white-50 mb-0">Find learning gaps, review question performance, and plan focused follow-up.</p>
    </header>

    <section class="faculty-analysis__filter-bar d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 p-md-4 mb-4" aria-label="Item analysis filter">
        <div>
            <div class="small text-uppercase text-muted fw-bold mb-1">Current analysis</div>
        @if ($selectedTest)
            <span class="faculty-analysis__applied-filter"><i class="bi bi-mortarboard" aria-hidden="true"></i>{{ $selectedTest->course->name ?? 'Program' }}@if ($selectedTest->major) · {{ $selectedTest->major->name }}@endif · {{ $selectedTest->title }}</span>
        @else
            <span class="faculty-analysis__applied-filter"><i class="bi bi-journal" aria-hidden="true"></i>Choose a program and examination</span>
        @endif
        </div>
        <button class="btn btn-primary rounded-3 px-4" type="button" data-bs-toggle="modal" data-bs-target="#selectFacultyExamModal">
            <i class="bi bi-sliders me-1" aria-hidden="true"></i> Choose Program and Examination
        </button>
    </section>

    <div class="modal fade" id="selectFacultyExamModal" tabindex="-1" aria-labelledby="select-faculty-exam-heading" aria-hidden="true">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable faculty-analysis__question-dialog">
            <div class="modal-content faculty-analysis__modal shadow-lg">
                <form method="GET" action="{{ route('admin.item-analysis.index') }}">
                    <div class="modal-header">
                        <div class="d-flex align-items-start gap-3">
                            <span class="faculty-analysis__filter-icon" aria-hidden="true"><i class="bi bi-funnel"></i></span>
                            <div>
                                <span class="faculty-analysis__eyebrow text-primary">Explore performance</span>
                                <h2 class="modal-title h4 fw-bold mt-1 mb-1" id="select-faculty-exam-heading">Choose a program and examination</h2>
                                <p class="small text-muted mb-0">Choose a program first, then select an examination to load its analysis and matching topic filters.</p>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="faculty-analysis__field mb-3">
                            <label for="faculty-program-picker" class="form-label fw-semibold"><i class="bi bi-mortarboard me-1 text-primary" aria-hidden="true"></i>Program</label>
                            <input id="faculty-program" name="course_id" type="hidden" value="{{ $selectedCourseId }}">
                            <div class="dropdown">
                                <button
                                    id="faculty-program-picker"
                                    class="form-select text-start"
                                    type="button"
                                    data-bs-toggle="dropdown"
                                    data-bs-display="static"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="faculty-program-options"
                                    @disabled($courses->isEmpty())
                                >
                                    <span data-faculty-program-label>{{ $courses->firstWhere('id', $selectedCourseId)?->name ?? 'Choose a program' }}</span>
                                </button>
                                <ul id="faculty-program-options" class="dropdown-menu faculty-analysis__select-options" role="listbox" aria-labelledby="faculty-program-picker">
                                    @foreach ($courses as $course)
                                        <li>
                                            <button
                                                @class([
                                                    'dropdown-item d-flex align-items-center justify-content-between gap-2',
                                                    'active' => (int) $selectedCourseId === $course->id,
                                                ])
                                                type="button"
                                                role="option"
                                                aria-selected="{{ (int) $selectedCourseId === $course->id ? 'true' : 'false' }}"
                                                data-faculty-program-option
                                                data-value="{{ $course->id }}"
                                                data-label="{{ $course->name }}"
                                            >
                                                <span class="text-truncate">{{ $course->name }}</span>
                                                <i
                                                    @class([
                                                        'bi bi-check2',
                                                        'd-none' => (int) $selectedCourseId !== $course->id,
                                                    ])
                                                    data-faculty-option-check
                                                    aria-hidden="true"
                                                ></i>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        <div class="faculty-analysis__field mb-3">
                            <label for="faculty-major" class="form-label fw-semibold"><i class="bi bi-diagram-3 me-1 text-primary" aria-hidden="true"></i>Major</label>
                            <select id="faculty-major" name="major_id" class="form-select">
                                <option value="">All majors</option>
                                <option value="none" @selected($selectedMajorId === 'none')>No major assigned</option>
                                @foreach ($majors as $major)
                                    <option
                                        value="{{ $major->id }}"
                                        data-course-id="{{ $major->course_id }}"
                                        @selected((string) $selectedMajorId === (string) $major->id)
                                    >{{ $major->course?->name }} — {{ $major->name }}</option>
                                @endforeach
                            </select>
                            <p class="form-text mb-0 mt-2">Limit shared examination results to students in one major.</p>
                        </div>
                        <div class="faculty-analysis__field">
                            <label for="faculty-exam-picker" class="form-label fw-semibold"><i class="bi bi-journal-check me-1 text-primary" aria-hidden="true"></i>Examination</label>
                            <input id="faculty-exam" name="test_id" type="hidden" value="{{ $selectedTest?->id }}">
                            <div class="dropdown faculty-analysis__exam-picker">
                                <button
                                    id="faculty-exam-picker"
                                    class="form-select text-start"
                                    type="button"
                                    data-bs-toggle="dropdown"
                                    data-bs-display="static"
                                    aria-haspopup="listbox"
                                    aria-expanded="false"
                                    aria-controls="faculty-exam-options"
                                    @disabled($selectedCourseId === null || !$tests->contains('course_id', $selectedCourseId))
                                >
                                    <span data-faculty-exam-label>{{ $selectedTest ? $selectedTest->title.' · '.$selectedTest->scheduleStatus().' · '.$selectedTest->results_count.' result(s)' : ($selectedCourseId === null ? 'Choose a program first' : 'Choose an examination') }}</span>
                                </button>
                                <ul id="faculty-exam-options" class="dropdown-menu faculty-analysis__select-options" role="listbox" aria-labelledby="faculty-exam-picker">
                                    <li class="d-none" data-faculty-exam-empty>
                                        <span class="dropdown-item-text small text-muted">Choose a program first</span>
                                    </li>
                                    @foreach ($tests as $test)
                                        <li @class(['d-none' => (int) $selectedCourseId !== $test->course_id])>
                                            <button
                                                @class([
                                                    'dropdown-item d-flex align-items-center justify-content-between gap-2',
                                                    'active' => $selectedTest?->id === $test->id,
                                                ])
                                                type="button"
                                                role="option"
                                                aria-selected="{{ $selectedTest?->id === $test->id ? 'true' : 'false' }}"
                                                data-faculty-exam-option
                                                data-value="{{ $test->id }}"
                                                data-course-id="{{ $test->course_id }}"
                                                data-label="{{ $test->title }} · {{ $test->scheduleStatus() }} · {{ $test->results_count }} result(s)"
                                                title="{{ $test->title }} · {{ $test->scheduleStatus() }} · {{ $test->results_count }} result(s)"
                                            >
                                                <span class="text-truncate">{{ $test->title }} · {{ $test->scheduleStatus() }} · {{ $test->results_count }} result(s)</span>
                                                <i
                                                    @class([
                                                        'bi bi-check2',
                                                        'd-none' => $selectedTest?->id !== $test->id,
                                                    ])
                                                    data-faculty-option-check
                                                    aria-hidden="true"
                                                ></i>
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                        @if ($courses->isEmpty())
                            <div class="alert alert-info mt-3 mb-0" role="status"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>No programs are available for your college.</div>
                        @elseif ($tests->isEmpty())
                            <div class="alert alert-info mt-3 mb-0" role="status"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>No scheduled examinations are available for programs in your college.</div>
                        @endif
                    </div>
                    <div class="modal-footer">
                        <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    @if ($selectedTest)
        <section class="row g-3 mb-3" aria-label="Examination summary">
            <div class="col-sm-6 col-xl-3">
                <article class="faculty-analysis__filter-bar h-100 p-3 p-md-4">
                    <div class="small text-uppercase text-muted fw-bold mb-1">Participation</div>
                    <div class="h3 fw-bold mb-1 font-monospace" id="analysis-participation">
                        {{ $summary['participants'] }}@if ($summary['eligible_students'] > 0) / {{ $summary['eligible_students'] }}@endif
                    </div>
                    <p class="small text-muted mb-0">
                        @if ($summary['completion_percentage'] !== null)
                            {{ $summary['completion_percentage'] }}% of approved students submitted
                        @else
                            Student enrollment is unavailable for this exam.
                        @endif
                    </p>
                </article>
            </div>
            <div class="col-sm-6 col-xl-3">
                <article class="faculty-analysis__filter-bar h-100 p-3 p-md-4">
                    <div class="small text-uppercase text-muted fw-bold mb-1">Average score</div>
                    <div class="h3 fw-bold mb-1 font-monospace" id="analysis-average-score">
                        {{ $summary['average_score_percentage'] !== null ? $summary['average_score_percentage'].'%' : '—' }}
                    </div>
                    <p class="small text-muted mb-0">Mean percentage on each student's latest attempt</p>
                </article>
            </div>
            <div class="col-sm-6 col-xl-3">
                <article class="faculty-analysis__filter-bar h-100 p-3 p-md-4">
                    <div class="small text-uppercase text-muted fw-bold mb-1">Flagged for review</div>
                    <div class="h3 fw-bold mb-1 font-monospace">{{ $summary['questions_to_review'] }}</div>
                    <p class="small text-muted mb-0">Questions with at least 50% incorrect responses</p>
                </article>
            </div>
            <div class="col-sm-6 col-xl-3">
                <article class="faculty-analysis__filter-bar h-100 p-3 p-md-4">
                    <div class="small text-uppercase text-muted fw-bold mb-1">Questions</div>
                    <div class="h3 fw-bold mb-1 font-monospace">{{ $summary['question_count'] }}</div>
                    <p class="small text-muted mb-0">Items included in this examination</p>
                </article>
            </div>
        </section>

        <section class="faculty-analysis__filter-bar d-flex flex-wrap justify-content-between align-items-center gap-3 p-3 p-md-4 mb-3">
            <span class="badge rounded-pill text-bg-light border mb-2">Status: {{ $selectedTest->scheduleStatus() }} · {{ $selectedTest->results_count }} result(s)</span>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <a class="btn btn-outline-primary" href="{{ route('admin.question-bank.index', ['course_id' => $selectedTest->course_id]) }}">
                    <i class="bi bi-journal-text me-1" aria-hidden="true"></i>Open Question Bank
                </a>
                <a class="btn btn-primary" href="{{ route('admin.item-analysis.export', array_filter(['test_id' => $selectedTest->id, 'major_id' => $selectedMajorId])) }}">
                    <i class="bi bi-download me-1" aria-hidden="true"></i>Export CSV
                </a>
            </div>
            <div class="w-100">
                <h2 class="h4 fw-bold mb-1">{{ $selectedTest->title }}</h2>
                <p class="small text-muted mb-0"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>Analysis uses each student's latest submitted attempt. Only answers recorded for an item are included in its response totals.</p>
            </div>
        </section>
        <div class="faculty-analysis__table-wrap">
            @php
                $activeFilterCount = count(array_filter([
                    $filters['topic'] !== '',
                    $filters['difficulty'] !== 'all',
                    $filters['review'] !== 'all',
                    $filters['sort'] !== 'default',
                ]));
            @endphp
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 px-3 px-md-4 py-3 border-bottom">
                <div>
                    <h3 class="h5 fw-bold mb-1">Question performance</h3>
                    <p class="small text-muted mb-0">A high miss rate is a review signal, not proof that a question is flawed.</p>
                </div>
                <div class="d-flex align-items-center gap-2">
                    <span class="badge rounded-pill text-bg-light border px-3 py-2">{{ count($analysis) }} of {{ $summary['question_count'] }} questions</span>
                    <button
                        class="btn btn-outline-primary"
                        type="button"
                        data-bs-toggle="modal"
                        data-bs-target="#analysisFiltersModal"
                        aria-label="Open question filters{{ $activeFilterCount > 0 ? ', '.$activeFilterCount.' active' : '' }}"
                    >
                        <i class="bi bi-funnel" aria-hidden="true"></i>
                        @if ($activeFilterCount > 0)
                            <span class="badge rounded-pill text-bg-primary ms-1">{{ $activeFilterCount }}</span>
                        @endif
                    </button>
                </div>
            </div>
            <div class="modal fade" id="analysisFiltersModal" tabindex="-1" aria-labelledby="analysis-filters-heading" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                    <div class="modal-content faculty-analysis__modal shadow-lg">
                        <form method="GET" action="{{ route('admin.item-analysis.index') }}">
                            <input type="hidden" name="test_id" value="{{ $selectedTest->id }}">
                            @if ($selectedMajorId !== null)
                                <input type="hidden" name="major_id" value="{{ $selectedMajorId }}">
                            @endif
                            <div class="modal-header">
                                <div>
                                    <span class="faculty-analysis__eyebrow text-primary">Refine your results</span>
                                    <h2 class="modal-title h4 fw-bold mt-1 mb-1" id="analysis-filters-heading">Filter questions</h2>
                                    <p class="small text-muted mb-0">Choose how to narrow and order this examination's question analysis.</p>
                                </div>
                                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                            </div>
                            <div class="modal-body">
                                <div class="mb-3">
                                    <label class="form-label fw-semibold" for="analysis-topic">Topic</label>
                                    <select class="form-select" id="analysis-topic" name="topic">
                                        <option value="">All topics</option>
                                        @foreach ($topics as $topic)
                                            <option value="{{ $topic }}" @selected($filters['topic'] === $topic)>{{ $topic }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold" for="analysis-difficulty">Difficulty</label>
                                    <select class="form-select" id="analysis-difficulty" name="difficulty">
                                        <option value="all" @selected($filters['difficulty'] === 'all')>All difficulties</option>
                                        <option value="easy" @selected($filters['difficulty'] === 'easy')>Easy</option>
                                        <option value="moderate" @selected($filters['difficulty'] === 'moderate')>Moderate</option>
                                        <option value="hard" @selected($filters['difficulty'] === 'hard')>Hard</option>
                                    </select>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label fw-semibold" for="analysis-review">Review status</label>
                                    <select class="form-select" id="analysis-review" name="review">
                                        <option value="all" @selected($filters['review'] === 'all')>All questions</option>
                                        <option value="needs-review" @selected($filters['review'] === 'needs-review')>Flagged only</option>
                                    </select>
                                </div>
                                <div>
                                    <label class="form-label fw-semibold" for="analysis-sort">Sort by</label>
                                    <select class="form-select" id="analysis-sort" name="sort">
                                        <option value="default" @selected($filters['sort'] === 'default')>Question order</option>
                                        <option value="most-correct" @selected($filters['sort'] === 'most-correct')>Most correct</option>
                                        <option value="most-incorrect" @selected($filters['sort'] === 'most-incorrect')>Most incorrect</option>
                                        <option value="fewest-responses" @selected($filters['sort'] === 'fewest-responses')>Fewest responses</option>
                                    </select>
                                </div>
                            </div>
                            <div class="modal-footer justify-content-between">
                                <a class="btn btn-outline-secondary" href="{{ route('admin.item-analysis.index', array_filter(['test_id' => $selectedTest->id, 'major_id' => $selectedMajorId])) }}">Clear filters</a>
                                <div class="d-flex gap-2">
                                    <button class="btn btn-light" type="reset" data-bs-dismiss="modal">Cancel</button>
                                    <button class="btn btn-primary px-4" type="submit"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Apply Filter</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 faculty-analysis__table">
                    <thead class="table-light">
                        <tr><th scope="col">Question</th><th scope="col">Topic</th><th scope="col">Responses recorded</th><th scope="col">Correct</th><th scope="col">Incorrect</th><th scope="col">Review</th></tr>
                    </thead>
                    <tbody>
                        @forelse ($analysis as $row)
                            <tr class="{{ $row['is_difficult'] ? 'is-difficult' : '' }}">
                                <td data-label="Question" class="faculty-analysis__question fw-semibold">{{ $row['question'] }}</td>
                                <td data-label="Topic">{{ $row['topic'] ?: '—' }}</td>
                                <td data-label="Responses recorded"><span class="fw-semibold">{{ $row['total'] }}</span></td>
                                <td data-label="Correct"><span class="text-success fw-bold">{{ $row['correct'] }}</span><span class="faculty-analysis__percent"> ({{ $row['correct_percentage'] }}%)</span></td>
                                <td data-label="Incorrect"><span class="text-danger fw-bold">{{ $row['incorrect'] }}</span><span class="faculty-analysis__percent"> ({{ $row['incorrect_percentage'] }}%)</span></td>
                                <td data-label="Review">
                                    <button
                                        @class([
                                            'faculty-analysis__review' => $row['is_difficult'],
                                            'faculty-analysis__insight' => ! $row['is_difficult'],
                                        ])
                                        type="button"
                                        data-bs-toggle="modal"
                                        data-bs-target="#facultyQuestionReview{{ $loop->index }}"
                                        aria-label="Review question: {{ $row['question'] }}"
                                    >
                                        <i class="bi {{ $row['is_difficult'] ? 'bi-exclamation-circle-fill' : 'bi-graph-up' }} me-1" aria-hidden="true"></i>
                                        Review question
                                    </button>
                                    <div class="modal fade" id="facultyQuestionReview{{ $loop->index }}" tabindex="-1" aria-labelledby="facultyQuestionReviewTitle{{ $loop->index }}" aria-hidden="true">
                                        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable faculty-analysis__question-dialog">
                                            <div class="modal-content faculty-analysis__modal faculty-analysis__question-review-modal shadow-lg">
                                                <div class="modal-header">
                                                    <div>
                                                        <span class="faculty-analysis__eyebrow faculty-analysis__question-eyebrow"><i class="bi bi-bar-chart-fill" aria-hidden="true"></i>QUESTION REVIEW</span>
                                                        <h2 class="modal-title h5 fw-bold mt-1 mb-0" id="facultyQuestionReviewTitle{{ $loop->index }}">Question {{ $loop->iteration }}</h2>
                                                    </div>
                                                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                </div>
                                                <div class="modal-body">
                                                    @php
                                                        $answerKeyLabel = $row['correct_answer'];
                                                        $answerKey = trim((string) ($row['correct_answer'] ?? ''));
                                                        foreach ($row['options'] as $optionIndex => $option) {
                                                            $optionLabel = trim((string) $option);
                                                            if (
                                                                $answerKey !== ''
                                                                && (
                                                                    strcasecmp($answerKey, $optionLabel) === 0
                                                                    || (strlen($answerKey) === 1 && strtoupper($answerKey) === chr(65 + $optionIndex))
                                                                )
                                                            ) {
                                                                $answerKeyLabel = $optionLabel;
                                                                break;
                                                            }
                                                        }
                                                        $studentResponseCount = count($row['student_responses']);
                                                        $unansweredStudentResponseCount = count(array_filter(
                                                            $row['student_responses'],
                                                            fn (array $studentResponse): bool => $studentResponse['answer'] === 'Unanswered',
                                                        ));
                                                        $responseFilterCounts = [
                                                            'all' => $studentResponseCount,
                                                            'correct' => $row['correct'],
                                                            'incorrect' => $studentResponseCount - $row['correct'] - $unansweredStudentResponseCount,
                                                            'unanswered' => $unansweredStudentResponseCount,
                                                        ];
                                                        $responseColors = ['#8a2c3d', '#10a981', '#f59e0b', '#e11d48', '#0f766e', '#64748b'];
                                                        $responseSegments = [];
                                                        $responseColorsByIndex = [];
                                                        $responseColorIndex = 0;
                                                        $responseStart = 0;
                                                        foreach ($row['response_breakdown'] as $responseIndex => $response) {
                                                            if ($response['count'] === 0) {
                                                                continue;
                                                            }
                                                            if ($response['label'] === 'Unanswered') {
                                                                $responseColor = '#a3b1cf';
                                                            } else {
                                                                $responseColor = $responseColors[$responseColorIndex % count($responseColors)];
                                                                $responseColorIndex++;
                                                            }
                                                            $responseColorsByIndex[$responseIndex] = $responseColor;
                                                            $responseEnd = $row['total'] > 0
                                                                ? $responseStart + ($response['count'] / $row['total']) * 100
                                                                : $responseStart;
                                                            $responseSegments[] = $responseColor.' '.$responseStart.'% '.$responseEnd.'%';
                                                            $responseStart = $responseEnd;
                                                        }
                                                    @endphp
                                                    <section class="faculty-analysis__question-card mb-2" aria-label="Examination question">
                                                        <div class="faculty-analysis__question-layout">
                                                            <div>
                                                                <span class="faculty-analysis__section-label">Examination question</span>
                                                                <h3 class="h6 fw-bold mt-1 mb-2">{{ $row['question'] }}</h3>
                                                                @if ($row['options'] !== [])
                                                                    <ol class="faculty-analysis__question-options">
                                                                        @foreach ($row['options'] as $optionIndex => $option)
                                                                            <li class="faculty-analysis__question-option">
                                                                                <span class="text-secondary me-1">{{ chr(65 + $optionIndex) }}.</span>{{ $option }}
                                                                            </li>
                                                                        @endforeach
                                                                    </ol>
                                                                @else
                                                                    <p class="small text-secondary mb-0">Answer choices are not available for this question.</p>
                                                                @endif
                                                            </div>
                                                            <div>
                                                                <div class="faculty-analysis__answer-key">
                                                                    <span class="faculty-analysis__answer-key-icon" aria-hidden="true">
                                                                        <i class="bi bi-check-lg"></i>
                                                                    </span>
                                                                    <div>
                                                                        <span class="faculty-analysis__answer-key-label d-block mb-1">Correct Answer</span>
                                                                        <span class="faculty-analysis__answer-key-value">{{ $answerKeyLabel ?: 'Answer key not available' }}</span>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </section>

                                                    @if ($row['total'] > 0)
                                                        <section class="faculty-analysis__response-summary mb-2" aria-labelledby="facultyResponseSummary{{ $loop->index }}">
                                                            <div class="faculty-analysis__response-summary-layout">
                                                                <div class="faculty-analysis__response-distribution">
                                                                    <div class="faculty-analysis__response-chart">
                                                                        <div
                                                                            class="analysis-response-pie"
                                                                            role="img"
                                                                            aria-label="Pie chart showing answer selections for Question {{ $loop->iteration }}"
                                                                            style="background: conic-gradient({{ implode(', ', $responseSegments) }});"
                                                                        ></div>
                                                                        <ul class="analysis-response-legend">
                                                                            @foreach ($row['response_breakdown'] as $responseIndex => $response)
                                                                                @continue($response['count'] === 0)
                                                                                @php
                                                                                    $responseColor = $responseColorsByIndex[$responseIndex];
                                                                                @endphp
                                                                                <li>
                                                                                    <button
                                                                                        class="analysis-response-choice"
                                                                                        type="button"
                                                                                        data-faculty-answer-filter="{{ $response['label'] }}"
                                                                                        aria-label="Filter students who chose {{ $response['label'] }}"
                                                                                        aria-pressed="false"
                                                                                        @disabled($row['student_responses'] === [])
                                                                                    >
                                                                                        <span class="analysis-response-swatch" style="background-color: {{ $responseColor }};" aria-hidden="true"></span>
                                                                                        <span class="analysis-response-choice__details">
                                                                                            <span class="analysis-response-choice__label">{{ $response['label'] }}</span>
                                                                                        </span>
                                                                                    </button>
                                                                                    <span class="analysis-response-count small text-muted">{{ $response['count'] }} {{ $response['count'] === 1 ? 'response' : 'responses' }} · {{ $response['percentage'] }}%</span>
                                                                                </li>
                                                                            @endforeach
                                                                        </ul>
                                                                    </div>
                                                                </div>
                                                                <div class="faculty-analysis__response-summary-results">
                                                                    <h3 class="h6 fw-bold mb-1 faculty-analysis__response-summary-title" id="facultyResponseSummary{{ $loop->index }}">Response Summary</h3>
                                                                    <div class="faculty-analysis__response-summary-metrics" aria-label="Correct, incorrect, and unanswered response counts">
                                                                        <div class="faculty-analysis__response-summary-metric" data-result="correct" data-count="{{ $responseFilterCounts['correct'] }}">
                                                                            <span class="faculty-analysis__response-summary-count">{{ $responseFilterCounts['correct'] }}</span>
                                                                            <span class="faculty-analysis__response-summary-label">Correct <i class="bi bi-check-circle-fill" aria-hidden="true"></i></span>
                                                                        </div>
                                                                        <div class="faculty-analysis__response-summary-metric" data-result="incorrect" data-count="{{ $responseFilterCounts['incorrect'] }}">
                                                                            <span class="faculty-analysis__response-summary-count">{{ $responseFilterCounts['incorrect'] }}</span>
                                                                            <span class="faculty-analysis__response-summary-label">Incorrect <i class="bi bi-x-circle-fill" aria-hidden="true"></i></span>
                                                                        </div>
                                                                        <div class="faculty-analysis__response-summary-metric" data-result="unanswered" data-count="{{ $responseFilterCounts['unanswered'] }}">
                                                                            <span class="faculty-analysis__response-summary-count">{{ $responseFilterCounts['unanswered'] }}</span>
                                                                            <span class="faculty-analysis__response-summary-label">Unanswered <i class="bi bi-dash-circle-fill" aria-hidden="true"></i></span>
                                                                        </div>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </section>
                                                    @else
                                                        <section class="faculty-analysis__no-responses mb-3" role="status">
                                                            <span class="faculty-analysis__no-responses-icon" aria-hidden="true">
                                                                <i class="bi bi-hourglass-split"></i>
                                                            </span>
                                                            <div>
                                                                <h4 class="h6 fw-bold mb-1">No student responses yet</h4>
                                                                <p class="small mb-0">Answer counts and individual student records will appear here once students answer this question.</p>
                                                            </div>
                                                        </section>
                                                    @endif

                                                    @if ($row['student_responses'] !== [])
                                                        <section class="mt-3" data-faculty-question-review>
                                                            <div class="faculty-analysis__student-toolbar mb-2">
                                                                <div class="faculty-analysis__student-response-heading">
                                                                    <h3 class="h6 fw-bold mb-1">Individual Student Responses</h3>
                                                                    <span class="small text-muted">{{ $studentResponseCount }} {{ $studentResponseCount === 1 ? 'student' : 'students' }} · Latest submitted attempt</span>
                                                                </div>
                                                                <div class="faculty-analysis__response-filter-cards" role="group" aria-label="Filter student responses by result">
                                                                    <button class="faculty-analysis__response-filter-card" type="button" data-faculty-result-filter="all" aria-pressed="true">
                                                                        <span class="faculty-analysis__response-filter-label">All (<span class="faculty-analysis__response-filter-count" data-faculty-result-count>{{ $responseFilterCounts['all'] }}</span>)</span>
                                                                    </button>
                                                                    <button class="faculty-analysis__response-filter-card" type="button" data-faculty-result-filter="correct" aria-pressed="false">
                                                                        <span class="faculty-analysis__response-filter-label">Correct (<span class="faculty-analysis__response-filter-count" data-faculty-result-count>{{ $responseFilterCounts['correct'] }}</span>)</span>
                                                                    </button>
                                                                    <button class="faculty-analysis__response-filter-card" type="button" data-faculty-result-filter="incorrect" aria-pressed="false">
                                                                        <span class="faculty-analysis__response-filter-label">Incorrect (<span class="faculty-analysis__response-filter-count" data-faculty-result-count>{{ $responseFilterCounts['incorrect'] }}</span>)</span>
                                                                    </button>
                                                                    <button class="faculty-analysis__response-filter-card" type="button" data-faculty-result-filter="unanswered" aria-pressed="false">
                                                                        <span class="faculty-analysis__response-filter-label">Unanswered (<span class="faculty-analysis__response-filter-count" data-faculty-result-count>{{ $responseFilterCounts['unanswered'] }}</span>)</span>
                                                                    </button>
                                                                </div>
                                                                <label class="faculty-analysis__student-search">
                                                                    <i class="bi bi-search faculty-analysis__student-search-icon" aria-hidden="true"></i>
                                                                    <span class="visually-hidden">Search students</span>
                                                                    <input class="form-control form-control-sm" type="search" placeholder="Search student..." data-faculty-student-search>
                                                                </label>
                                                            </div>
                                                            <div class="table-responsive border rounded-3 faculty-analysis__student-responses" role="region" aria-label="Individual student responses" tabindex="0">
                                                                <table class="table table-sm table-hover align-middle mb-0 faculty-analysis__student-table">
                                                                    <thead>
                                                                        <tr><th scope="col">Student</th><th scope="col">Selected answer</th><th scope="col">Result</th></tr>
                                                                    </thead>
                                                                    <tbody>
                                                                        @foreach ($row['student_responses'] as $studentResponse)
                                                                            @php
                                                                                $studentResult = $studentResponse['is_correct']
                                                                                    ? 'correct'
                                                                                    : ($studentResponse['answer'] === 'Unanswered' ? 'unanswered' : 'incorrect');
                                                                                $studentSearchText = mb_strtolower(implode(' ', array_filter([
                                                                                    $studentResponse['student_name'],
                                                                                    $studentResponse['student_id_number'],
                                                                                    $studentResponse['answer'],
                                                                                ])));
                                                                            @endphp
                                                                            <tr
                                                                                data-student-answer="{{ $studentResponse['answer'] }}"
                                                                                data-student-result="{{ $studentResult }}"
                                                                                data-student-search="{{ $studentSearchText }}"
                                                                            >
                                                                                <td>
                                                                                    <div class="d-flex align-items-center gap-2">
                                                                                        <span class="faculty-analysis__student-avatar" aria-hidden="true">{{ strtoupper(substr($studentResponse['student_name'], 0, 1)) }}</span>
                                                                                        <span class="min-w-0">
                                                                                            <strong class="d-block">{{ $studentResponse['student_name'] }}</strong>
                                                                                            <small class="text-muted">{{ $studentResponse['student_id_number'] ?: 'ID not assigned' }}</small>
                                                                                        </span>
                                                                                    </div>
                                                                                </td>
                                                                                <td>{{ $studentResponse['answer'] === 'Unanswered' ? 'No answer submitted' : $studentResponse['answer'] }}</td>
                                                                                <td>
                                                                                    @if ($studentResult === 'correct')
                                                                                        <span class="faculty-analysis__student-result-badge" data-result="correct"><i class="bi bi-check-circle-fill" aria-hidden="true"></i>Correct</span>
                                                                                    @elseif ($studentResult === 'unanswered')
                                                                                        <span class="faculty-analysis__student-result-badge" data-result="unanswered"><i class="bi bi-dash-circle-fill" aria-hidden="true"></i>Unanswered</span>
                                                                                    @else
                                                                                        <span class="faculty-analysis__student-result-badge" data-result="incorrect"><i class="bi bi-x-circle-fill" aria-hidden="true"></i>Incorrect</span>
                                                                                    @endif
                                                                                </td>
                                                                            </tr>
                                                                        @endforeach
                                                                        <tr data-faculty-response-empty hidden>
                                                                            <td colspan="3" class="small text-muted text-center py-3" role="status">No students match these filters.</td>
                                                                        </tr>
                                                                    </tbody>
                                                                </table>
                                                            </div>
                                                            <p class="visually-hidden" data-faculty-response-filter-status aria-live="polite">Showing all student responses.</p>
                                                        </section>
                                                    @endif

                                                    <div class="mt-3">
                                                        @if ($selectedTest->course_id && $row['topic_id'])
                                                            <a class="faculty-analysis__question-bank-link" href="{{ route('admin.question-bank.index', ['course_id' => $selectedTest->course_id, 'topic_id' => $row['topic_id']]) }}">
                                                                <i class="bi bi-book" aria-hidden="true"></i>Review related Question Bank topic<i class="bi bi-box-arrow-up-right ms-auto" aria-hidden="true"></i>
                                                            </a>
                                                        @else
                                                            <a class="faculty-analysis__question-bank-link" href="{{ route('admin.question-bank.index', ['course_id' => $selectedTest->course_id]) }}">
                                                                <i class="bi bi-book" aria-hidden="true"></i>Open Question Bank<i class="bi bi-box-arrow-up-right ms-auto" aria-hidden="true"></i>
                                                            </a>
                                                        @endif
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="faculty-analysis__empty text-muted">
                                    <i class="bi bi-bar-chart-line fs-3 d-block mb-2" aria-hidden="true"></i>
                                    @if ($summary['question_count'] === 0)
                                        No question-level responses are recorded for this examination yet.
                                    @else
                                        No questions match these filters.
                                        <a href="{{ route('admin.item-analysis.index', ['test_id' => $selectedTest->id]) }}">Clear filters</a>
                                    @endif
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</main>
<script>
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('[data-faculty-question-review]').forEach((responsePanel) => {
            const answerButtons = Array.from(responsePanel.closest('.modal')?.querySelectorAll('[data-faculty-answer-filter]') ?? []);
            const resultButtons = Array.from(responsePanel.querySelectorAll('[data-faculty-result-filter]'));
            const studentRows = Array.from(responsePanel.querySelectorAll('[data-student-result]'));
            const emptyMessage = responsePanel.querySelector('[data-faculty-response-empty]');
            const filterStatus = responsePanel.querySelector('[data-faculty-response-filter-status]');
            const searchInput = responsePanel.querySelector('[data-faculty-student-search]');

            if (studentRows.length === 0 || resultButtons.length === 0) {
                return;
            }

            let selectedAnswer = null;
            let selectedResult = 'all';
            let searchTerm = '';

            const updateResponses = () => {
                const normalizedAnswer = selectedAnswer?.trim().toLowerCase() ?? null;
                const normalizedSearch = searchTerm.trim().toLowerCase();
                const answerMatchingRows = studentRows.filter((studentRow) => {
                    const rowAnswer = studentRow.dataset.studentAnswer?.trim().toLowerCase() ?? '';
                    const rowSearchText = studentRow.dataset.studentSearch?.trim().toLowerCase() ?? '';

                    return (normalizedAnswer === null || rowAnswer === normalizedAnswer)
                        && (normalizedSearch === '' || rowSearchText.includes(normalizedSearch));
                });
                let visibleCount = 0;

                studentRows.forEach((studentRow) => {
                    const rowAnswer = studentRow.dataset.studentAnswer?.trim().toLowerCase() ?? '';
                    const rowSearchText = studentRow.dataset.studentSearch?.trim().toLowerCase() ?? '';
                    const matchesAnswer = normalizedAnswer === null || rowAnswer === normalizedAnswer;
                    const matchesResult = selectedResult === 'all' || studentRow.dataset.studentResult === selectedResult;
                    const matchesSearch = normalizedSearch === '' || rowSearchText.includes(normalizedSearch);
                    const isVisible = matchesAnswer && matchesResult && matchesSearch;

                    studentRow.hidden = !isVisible;
                    visibleCount += isVisible ? 1 : 0;
                });

                if (emptyMessage) {
                    emptyMessage.hidden = visibleCount > 0;
                }

                answerButtons.forEach((button) => {
                    const isSelected = selectedAnswer === button.dataset.facultyAnswerFilter;

                    button.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
                });

                resultButtons.forEach((button) => {
                    const resultFilter = button.dataset.facultyResultFilter ?? 'all';
                    const isSelected = selectedResult === resultFilter;
                    const resultCount = resultFilter === 'all'
                        ? answerMatchingRows.length
                        : answerMatchingRows.filter((studentRow) => studentRow.dataset.studentResult === resultFilter).length;
                    const countElement = button.querySelector('[data-faculty-result-count]');

                    button.setAttribute('aria-pressed', isSelected ? 'true' : 'false');
                    if (countElement) {
                        countElement.textContent = String(resultCount);
                    }
                });

                const resultLabel = selectedResult === 'all' ? '' : `${selectedResult} `;
                const answerLabel = selectedAnswer === null ? '' : ` for "${selectedAnswer}"`;
                const searchLabel = normalizedSearch === '' ? '' : ` matching "${searchTerm.trim()}"`;

                if (filterStatus) {
                    filterStatus.textContent = `Showing ${visibleCount} ${resultLabel}response${visibleCount === 1 ? '' : 's'}${answerLabel}${searchLabel}.`;
                }
            };

            answerButtons.forEach((button) => {
                button.addEventListener('click', () => {
                    selectedAnswer = selectedAnswer === button.dataset.facultyAnswerFilter
                        ? null
                        : button.dataset.facultyAnswerFilter;
                    updateResponses();
                });
            });

            resultButtons.forEach((button) => {
                button.addEventListener('click', () => {
                    selectedResult = button.dataset.facultyResultFilter ?? 'all';
                    updateResponses();
                });
            });

            searchInput?.addEventListener('input', () => {
                searchTerm = searchInput.value;
                updateResponses();
            });
        });

        const programInput = document.getElementById('faculty-program');
        const majorPicker = document.getElementById('faculty-major');
        const programLabel = document.querySelector('[data-faculty-program-label]');
        const examPicker = document.getElementById('faculty-exam-picker');
        const examInput = document.getElementById('faculty-exam');
        const examLabel = document.querySelector('[data-faculty-exam-label]');
        const examForm = examPicker?.closest('form');
        const examOptions = Array.from(document.querySelectorAll('[data-faculty-exam-option]'));
        const emptyExamOption = document.querySelector('[data-faculty-exam-empty]');

        if (!programInput || !programLabel || !examPicker || !examInput || !examLabel || !examForm) {
            return;
        }

        const setSelectedOption = (options, selectedOption) => {
            options.forEach((option) => {
                const selected = option === selectedOption;
                option.classList.toggle('active', selected);
                option.setAttribute('aria-selected', selected ? 'true' : 'false');
                option.querySelector('[data-faculty-option-check]')?.classList.toggle('d-none', !selected);
            });
        };

        const updateExamOptions = () => {
            const selectedProgram = programInput.value;
            let selectedExamOption = null;
            let hasProgramExams = false;

            examOptions.forEach((option) => {
                const isVisible = selectedProgram !== '' && option.dataset.courseId === selectedProgram;
                option.closest('li')?.classList.toggle('d-none', !isVisible);
                hasProgramExams = hasProgramExams || isVisible;

                if (isVisible && option.dataset.value === examInput.value) {
                    selectedExamOption = option;
                }
            });

            if (selectedExamOption === null) {
                examInput.value = '';
                examLabel.textContent = selectedProgram === ''
                    ? 'Choose a program first'
                    : (hasProgramExams ? 'Choose an examination' : 'No examinations for this program');
            } else {
                examLabel.textContent = selectedExamOption.dataset.label;
            }

            examPicker.disabled = selectedProgram === '' || !hasProgramExams;
            if (emptyExamOption) {
                emptyExamOption.classList.toggle('d-none', hasProgramExams);
                emptyExamOption.querySelector('.dropdown-item-text').textContent = selectedProgram === ''
                    ? 'Choose a program first'
                    : 'No examinations are available for this program';
            }

            setSelectedOption(examOptions, selectedExamOption);
        };

        const programOptions = Array.from(document.querySelectorAll('[data-faculty-program-option]'));
        const updateMajorOptions = () => {
            if (!majorPicker) {
                return;
            }

            const selectedProgram = programInput.value;
            Array.from(majorPicker.options).forEach((option) => {
                if (!option.dataset.courseId) {
                    return;
                }

                option.hidden = option.dataset.courseId !== selectedProgram;
            });
            majorPicker.disabled = selectedProgram === '';
            if (majorPicker.selectedOptions[0]?.dataset.courseId
                && majorPicker.selectedOptions[0].dataset.courseId !== selectedProgram) {
                majorPicker.value = '';
            }
        };
        updateMajorOptions();
        programOptions.forEach((option) => {
            option.addEventListener('click', () => {
                const previousMajorId = majorPicker?.value ?? '';
                programInput.value = option.dataset.value;
                programLabel.textContent = option.dataset.label;
                updateMajorOptions();
                setSelectedOption(programOptions, option);
                updateExamOptions();
                if (previousMajorId !== '' && majorPicker?.value === '') {
                    examForm.requestSubmit();
                }
            });
        });

        majorPicker?.addEventListener('change', () => {
            examInput.value = '';
            examForm.requestSubmit();
        });

        examOptions.forEach((option) => {
            option.addEventListener('click', () => {
                if (examInput.value === option.dataset.value) {
                    bootstrap.Modal.getOrCreateInstance(document.getElementById('selectFacultyExamModal')).hide();

                    return;
                }

                examInput.value = option.dataset.value;
                programInput.value = option.dataset.courseId;
                examLabel.textContent = option.dataset.label;
                updateExamOptions();
                examForm.requestSubmit();
            });
        });

        updateExamOptions();
    });
</script>
@if ($errors->any())
    <script>
        document.addEventListener('DOMContentLoaded', () => {
            bootstrap.Modal.getOrCreateInstance(document.getElementById('selectFacultyExamModal')).show();
        });
    </script>
@endif
@endsection
