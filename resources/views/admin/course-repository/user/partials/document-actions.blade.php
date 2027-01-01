@php
    $detailPk = $detailPk ?? ($detail?->pk ?? $doc?->course_repository_details_pk ?? $doc?->detail?->pk ?? null);
    $detail = $detail ?? ($doc?->detail ?? null);
    $fileDoc = $fileDoc ?? ($doc ?? null);
    $videoLink = trim((string) ($detail->videolink ?? ''));
    $hasVideo = $videoLink !== '';
    $videoCount = $hasVideo ? count($detail->video_links) : 0;
    $videoLabel = $videoCount > 1 ? "View {$videoCount} videos" : 'View video';
    // Admin decides per video whether it may be taken away; watching is never
    // gated by it. Absent detail (older callers) reads as allowed, which is the
    // column's own default.
    $videoDownloadAllowed = ! $detail || (bool) ($detail->video_download_enabled ?? true);
    $sessionFileCount = $detail ? $detail->documents->where('del_type', 1)->count() : 0;
    $hasPdfView = $detailPk || ($fileDoc?->public_file_url ?? null);
    $hasFileDownload = $fileDoc && ($fileDoc->pk ?? null);
    $isDirectVideoFile = $hasVideo && preg_match('/\.(mp4|webm|ogg|mov|m4v)(\?.*)?$/i', $videoLink);
@endphp
<div class="d-inline-flex align-items-center justify-content-center gap-2 cru-table-actions">
    @if($hasPdfView)
        @if($detailPk)
            <a href="{{ route('admin.course-repository.user.document-view', array_filter(['documentId' => $detailPk, 'doc' => ($fileDoc->del_type ?? 1) == 1 ? ($fileDoc->pk ?? null) : null])) }}"
               class="btn btn-link btn-sm text-primary p-0 cru-btn-view"
               title="View document"
               aria-label="View document">
                <i class="bi bi-eye fs-5" aria-hidden="true"></i>
            </a>
        @elseif($fileDoc?->public_file_url)
            <a href="{{ $fileDoc->public_file_url }}"
               class="btn btn-link btn-sm text-primary p-0 cru-btn-view"
               target="_blank"
               rel="noopener noreferrer"
               title="View document"
               aria-label="View document in new tab">
                <i class="bi bi-eye fs-5" aria-hidden="true"></i>
            </a>
        @endif
    @endif

    @if($hasVideo)
        @php $videoDetailPk = $detailPk ?? $detail?->pk; @endphp
        @if($videoDetailPk)
        <a href="{{ route('admin.course-repository.user.document-video', $videoDetailPk) }}"
           class="btn btn-link btn-sm text-danger p-0 cru-btn-video"
           title="{{ $videoLabel }}"
           aria-label="{{ $videoLabel }}">
            <i class="bi bi-play-btn fs-5" aria-hidden="true"></i>
        </a>
        {{-- With several videos each has its own button on the video page. --}}
        @if($videoDownloadAllowed && $videoCount === 1)
        <a href="{{ $videoLink }}"
           class="btn btn-link btn-sm text-danger p-0 cru-btn-video-download"
           @if($isDirectVideoFile) download @endif
           target="_blank"
           rel="noopener noreferrer"
           title="{{ $isDirectVideoFile ? 'Download video' : 'Open video link' }}"
           aria-label="{{ $isDirectVideoFile ? 'Download video' : 'Open video link' }}">
            <i class="bi bi-download fs-5" aria-hidden="true"></i>
        </a>
        @endif
        @else
        @if($videoDownloadAllowed)
        <a href="{{ $videoLink }}"
           class="btn btn-link btn-sm text-danger p-0 cru-btn-video-download"
           @if($isDirectVideoFile) download @endif
           target="_blank"
           rel="noopener noreferrer"
           title="{{ $isDirectVideoFile ? 'Download video' : 'Open video link' }}"
           aria-label="{{ $isDirectVideoFile ? 'Download video' : 'Open video link' }}">
            <i class="bi bi-download fs-5" aria-hidden="true"></i>
        </a>
        @endif
        @endif
    @endif

    @if($hasFileDownload)
        <a href="{{ route('course-repository.document.download', $fileDoc->pk) }}?file={{ urlencode($fileDoc->upload_document) }}"
           class="btn btn-link btn-sm text-primary p-0 cru-btn-download"
           title="Download this file"
           aria-label="Download this file">
            <i class="bi bi-download fs-5 fw-bold" aria-hidden="true"></i>
        </a>
    @endif

    @if($sessionFileCount > 1)
        <a href="{{ route('course-repository.session.download', $detail->pk) }}"
           class="btn btn-link btn-sm text-primary p-0 cru-btn-download-all"
           title="Download all {{ $sessionFileCount }} files of this session (ZIP)"
           aria-label="Download all {{ $sessionFileCount }} files of this session (ZIP)">
            <i class="bi bi-file-earmark-zip fs-5" aria-hidden="true"></i>
        </a>
    @endif
</div>
