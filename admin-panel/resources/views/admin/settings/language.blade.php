@extends('layouts.admin')

@section('title', 'Language Setting')
@section('header', 'Language Setting')
@section('subtitle', 'Create supported languages and maintain translation JSON files.')

@section('content')
<div class="d-flex justify-content-end gap-2 mb-3">
    <a href="{{ route('admin.settings.language.create') }}" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1"></i>Add Language
    </a>
</div>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card h-100">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Language JSON Files</h5>
                <small class="text-muted">Languages available in the platform translation registry.</small>
            </div>
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table align-middle">
                        <thead>
                            <tr>
                                <th>Language</th>
                                <th>Locale</th>
                                <th>Direction</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($supportedLanguages as $code => $language)
                                <tr>
                                    <td>
                                        <div class="fw-semibold">{{ $language['name'] ?? $code }}</div>
                                        <small class="text-muted">{{ $language['native'] ?? $code }}</small>
                                    </td>
                                    <td><code>{{ $code }}</code></td>
                                    <td>{{ ($language['rtl'] ?? false) ? 'Right to left' : 'Left to right' }}</td>
                                    <td class="text-end">
                                        <div class="btn-group btn-group-sm">
                                            <a href="{{ route('admin.languages.download', $code) }}" class="btn btn-outline-secondary">Download</a>
                                            @if($code !== 'en')
                                                <form method="POST" action="{{ route('admin.languages.destroy', $code) }}" onsubmit="return confirm('Delete this language and its JSON files?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="btn btn-outline-danger rounded-start-0">Delete</button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="4" class="text-center text-muted">No language files found.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header bg-transparent">
                <h5 class="mb-0 fw-bold">Extract Translation JSON</h5>
                <small class="text-muted">Generate a translation file from Blade text.</small>
            </div>
            <div class="card-body d-flex flex-column gap-3">
                <p class="text-muted mb-0">Download a base JSON file for translators before creating a new locale.</p>
                <a href="{{ route('admin.languages.extract-download') }}" class="btn btn-outline-primary mt-auto">
                    <i class="bi bi-download me-1"></i>Download JSON
                </a>
            </div>
        </div>
    </div>
</div>
@endsection