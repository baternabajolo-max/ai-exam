<div class="modal fade" id="copyTopicModal{{ $topic->id }}" tabindex="-1" aria-labelledby="copy-topic-heading-{{ $topic->id }}" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered question-bank-modal-dialog">
        <div class="modal-content question-bank-modal border-0 shadow-lg rounded-4">
            <form action="{{ route('admin.question-bank.topics.copy', $topic) }}" method="POST">
                @csrf
                <input type="hidden" name="form_context" value="topic-copy-{{ $topic->id }}">
                @if ($selectedProgramScope !== null)
                    <input type="hidden" name="program_scope" value="{{ $selectedProgramScope }}">
                @else
                    <input type="hidden" name="course_id" value="{{ $course->id }}">
                @endif
                @if ($archiveAcademicYear !== null)
                    <input type="hidden" name="academic_year" value="{{ $archiveAcademicYear }}">
                @endif
                <div class="modal-header px-4 pt-4">
                    <div>
                        <span class="faculty-question-bank__eyebrow text-primary">Copy to active academic year</span>
                        <h2 class="modal-title h4 fw-bold mt-1 mb-0" id="copy-topic-heading-{{ $topic->id }}">{{ $topic->name }}</h2>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body px-4 pb-4">
                    <label for="copy-topic-name-{{ $topic->id }}" class="form-label fw-semibold">New folder name</label>
                    <input
                        id="copy-topic-name-{{ $topic->id }}"
                        name="name"
                        value="{{ old('form_context') === 'topic-copy-'.$topic->id ? old('name') : $topic->name.' (Copy)' }}"
                        class="form-control @if (old('form_context') === 'topic-copy-'.$topic->id) @error('name') is-invalid @enderror @endif"
                        maxlength="255"
                        required
                    >
                    @if (old('form_context') === 'topic-copy-'.$topic->id)
                        @error('name')
                            <div class="invalid-feedback d-block">{{ $message }}</div>
                        @enderror
                    @endif
                    <p class="small text-muted mt-2 mb-0">Questions are copied into a new folder. The archived folder stays unchanged.</p>
                </div>
                <div class="modal-footer justify-content-between px-4 py-3">
                    <button class="btn btn-light rounded-pill px-4" type="button" data-bs-dismiss="modal">Cancel</button>
                    <button class="btn btn-primary rounded-pill px-4 faculty-question-bank__add-button" type="submit">Copy folder</button>
                </div>
            </form>
        </div>
    </div>
</div>
