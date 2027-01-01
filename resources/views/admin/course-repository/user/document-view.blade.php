@extends('admin.layouts.master')

@section('title', 'Document View | Course Repository Admin')

@section('setup_content')
@php
    $position = $sessionDocuments->search(fn ($file) => $file->pk === $pdfDocument->pk);
    $viewUrl = fn ($file) => route('admin.course-repository.user.document-view', ['documentId' => $document->pk, 'doc' => $file->pk]);
    $previousFile = $sessionDocuments->get($position - 1);
    $nextFile = $sessionDocuments->get($position + 1);
@endphp
<div class="document-viewer-wrapper cru-page">
    <div class="pdf-viewer-header">
        <div class="container-fluid">
            <x-breadcrum title="{{ $pdfDocument->upload_document ?? $pdfDocument->file_title ?? 'Document' }} View " :showBack="true"></x-breadcrum>
            <div class="d-flex align-items-center justify-content-between">
                <div class="d-flex align-items-center gap-3">
                    @if($sessionDocuments->count() > 1)
                        <div class="dropdown">
                            <button class="btn btn-sm btn-link" type="button" data-bs-toggle="dropdown"
                                aria-expanded="false" aria-label="Files in this session" title="Files in this session">
                                <span class="material-icons material-symbols-rounded" aria-hidden="true">menu</span>
                            </button>
                            <ul class="dropdown-menu">
                                @foreach($sessionDocuments as $file)
                                    <li>
                                        <a class="dropdown-item cru-session-file {{ $loop->index === $position ? 'active' : '' }}"
                                            href="{{ $viewUrl($file) }}" @if($loop->index === $position) aria-current="page" @endif>
                                            {{ $loop->iteration }}. {{ $file->file_title ?: $file->upload_document }}
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <span class="fw-semibold text-truncate">{{ $pdfDocument->upload_document ?? $pdfDocument->file_title ?? 'Document' }}</span>
                </div>
                @if($sessionDocuments->count() > 1)
                    <div class="d-flex align-items-center gap-2">
                        <a class="btn btn-outline-secondary" href="{{ route('course-repository.session.download', $document->pk) }}"
                            title="Download all {{ $sessionDocuments->count() }} files (ZIP)">
                            <i class="bi bi-file-earmark-zip me-1" aria-hidden="true"></i>Download all
                        </a>
                        @if($previousFile)
                            <a class="btn btn-outline-secondary cru-session-file" href="{{ $viewUrl($previousFile) }}"
                                aria-label="Previous file" title="Previous file">
                                <i class="bi bi-chevron-left" aria-hidden="true"></i>
                            </a>
                        @else
                            <button class="btn btn-outline-secondary" type="button" disabled aria-label="Previous file">
                                <i class="bi bi-chevron-left" aria-hidden="true"></i>
                            </button>
                        @endif
                        <span class="btn btn-outline-secondary disabled small px-3">{{ $position + 1 }} / {{ $sessionDocuments->count() }}</span>
                        @if($nextFile)
                            <a class="btn btn-outline-secondary cru-session-file" href="{{ $viewUrl($nextFile) }}"
                                aria-label="Next file" title="Next file">
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </a>
                        @else
                            <button class="btn btn-outline-secondary" type="button" disabled aria-label="Next file">
                                <i class="bi bi-chevron-right" aria-hidden="true"></i>
                            </button>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    <div class="pdf-viewer-content">
        <div class="container-fluid px-4 py-4">
            <div class="row justify-content-center">
                <div class="col-xl-10">
                    <div class="pdf-container bg-white shadow-sm rounded-3 p-3 p-md-4">
                        @if(!empty($pdfViewUrl))
                            <iframe src="{{ $pdfViewUrl }}"
                                    class="w-100 rounded-2"
                                    style="height: 80vh; border: none;"
                                    title="PDF Document Viewer">
                            </iframe>
                        @else
                            <div class="text-center py-5">
                                <i class="bi bi-file-earmark-pdf text-danger display-4 d-block mb-3" aria-hidden="true"></i>
                                <p class="text-muted mb-0">PDF document not available</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@include('admin.course-repository.user.partials.assets')

@push('scripts')
<script>
// Moving between the session's files replaces the history entry, so Back leaves the
// viewer instead of stepping through the files already seen. Captured on window because
// single-click-links.blade.php takes every link click at document.
window.addEventListener('click', function (e) {
    var link = e.target.closest('.cru-session-file');
    if (!link || e.ctrlKey || e.metaKey || e.shiftKey) return;
    e.preventDefault();
    e.stopPropagation();
    window.location.replace(link.href);
}, true);
</script>
@endpush
@endsection
