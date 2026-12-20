@php
    $isEdit = isset($document) && !empty($document['slug']);
    $contentValue = old('content', $isEdit ? $document['content'] : '');
@endphp

@if(!$isEdit)
    <div class="mb-3">
        <label class="form-label fw-semibold">Legal Document</label>
        <select name="document" class="form-select" required>
            @forelse($availableDocuments as $option)
                <option value="{{ $option['slug'] }}" @selected(old('document') === $option['slug'])>{{ $option['title'] }}</option>
            @empty
                @foreach($documents as $option)
                    <option value="{{ $option['slug'] }}" @selected(old('document') === $option['slug'])>{{ $option['title'] }}</option>
                @endforeach
            @endforelse
        </select>
        <div class="form-text">Choose the legal document this content belongs to.</div>
    </div>
@else
    <div class="mb-3">
        <label class="form-label fw-semibold">Legal Document</label>
        <input type="text" class="form-control" value="{{ $document['title'] }}" readonly>
    </div>
@endif

<div class="row g-4">
    <div class="col-lg-7">
        <label class="form-label fw-semibold">HTML Content</label>
        <div class="legal-editor-toolbar btn-group btn-group-sm mb-2" role="group" aria-label="HTML tools">
            <button type="button" class="btn btn-outline-secondary" data-html-wrap="strong">B</button>
            <button type="button" class="btn btn-outline-secondary" data-html-wrap="em">I</button>
            <button type="button" class="btn btn-outline-secondary" data-html-block="p">P</button>
            <button type="button" class="btn btn-outline-secondary" data-html-list>List</button>
        </div>
        <textarea name="content" id="legalContentInput" class="form-control" rows="16" placeholder="{{ $isEdit ? $document['placeholder'] : '<h2>Legal Title</h2>' . "\n" . '<p>Write the legal content in HTML.</p>' }}" required>{{ $contentValue }}</textarea>
        <div class="form-text">Allowed content is saved as HTML and rendered on legal screens.</div>
    </div>
    <div class="col-lg-5">
        <label class="form-label fw-semibold">Preview</label>
        <div class="legal-preview border rounded p-3" id="legalContentPreview"></div>
    </div>
</div>

<div class="row g-3 mt-1">
    <div class="col-md-6">
        <label class="form-label fw-semibold">Legal Contact Email</label>
        <input type="email" name="legal_contact_email" class="form-control" value="{{ old('legal_contact_email', $settings['legal_contact_email'] ?? ($settings['contact_email'] ?? config('mail.from.address'))) }}">
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const input = document.getElementById('legalContentInput');
    const preview = document.getElementById('legalContentPreview');
    if (!input || !preview) return;

    const syncPreview = () => {
        preview.innerHTML = input.value.trim() || '<p class="text-muted mb-0">Preview appears here.</p>';
    };

    const replaceSelection = (value) => {
        const start = input.selectionStart;
        const end = input.selectionEnd;
        input.value = input.value.slice(0, start) + value + input.value.slice(end);
        input.focus();
        input.setSelectionRange(start + value.length, start + value.length);
        syncPreview();
    };

    document.querySelectorAll('[data-html-wrap]').forEach((button) => {
        button.addEventListener('click', () => {
            const tag = button.dataset.htmlWrap;
            const selected = input.value.slice(input.selectionStart, input.selectionEnd) || 'Text';
            replaceSelection(`<${tag}>${selected}</${tag}>`);
        });
    });

    document.querySelectorAll('[data-html-block]').forEach((button) => {
        button.addEventListener('click', () => {
            const tag = button.dataset.htmlBlock;
            const selected = input.value.slice(input.selectionStart, input.selectionEnd) || 'Text';
            replaceSelection(`<${tag}>${selected}</${tag}>`);
        });
    });

    document.querySelectorAll('[data-html-list]').forEach((button) => {
        button.addEventListener('click', () => {
            const selected = input.value.slice(input.selectionStart, input.selectionEnd) || 'List item';
            replaceSelection(`<ul>\n<li>${selected}</li>\n</ul>`);
        });
    });

    input.addEventListener('input', syncPreview);
    syncPreview();
});
</script>
@endpush
