@extends('layouts.app')
@section('title', 'Edit module | LEMU')

@section('content')
<main class="container py-4">
    <div class="mx-auto" style="max-width: 760px;">
        <a href="{{ route('admin.modules.index') }}" class="btn btn-link px-0 mb-3">← Back to Modules</a>
        <section class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-4 p-md-5">
                <p class="text-uppercase small fw-semibold text-secondary mb-1">Module management</p>
                <h1 class="h3 fw-bold mb-4">Edit {{ $module->title }}</h1>

                @if ($errors->any())
                    <div class="alert alert-danger" role="alert">
                        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                    </div>
                @endif

                <form action="{{ route('admin.modules.update', $module) }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    @method('PUT')
                    <div class="mb-3">
                        <label for="module-title" class="form-label fw-semibold">Module name</label>
                        <input id="module-title" name="title" class="form-control" value="{{ old('title', $module->title) }}" required maxlength="255">
                    </div>
                    <div class="mb-3">
                        <label for="module-description" class="form-label fw-semibold">Description</label>
                        <textarea id="module-description" name="description" class="form-control" rows="5">{{ old('description', $module->description) }}</textarea>
                    </div>
                    @if ($module->logo_path)
                        <div class="mb-3">
                            <img src="{{ asset('storage/'.$module->logo_path) }}" alt="" class="rounded-3" style="max-width: 180px; max-height: 120px; object-fit: cover;">
                        </div>
                    @endif
                    <div class="mb-4">
                        <label for="module-logo" class="form-label fw-semibold">Replace module image <span class="text-secondary fw-normal">(optional)</span></label>
                        <input id="module-logo" type="file" name="logo" class="form-control" accept="image/jpeg,image/png,image/webp">
                    </div>
                    @if ($module->academic_term_id === null)
                        <p class="small text-warning-emphasis">This legacy module has no term assignment. Saving it will map it to the currently active term without changing its existing student records.</p>
                    @else
                        <p class="small text-secondary">Term ownership and program assignment are fixed to preserve historical records.</p>
                    @endif
                    <div class="d-flex justify-content-end gap-2">
                        <a href="{{ route('admin.modules.index') }}" class="btn btn-light border">Cancel</a>
                        <button class="btn btn-primary px-4" type="submit">Save changes</button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</main>
@endsection
