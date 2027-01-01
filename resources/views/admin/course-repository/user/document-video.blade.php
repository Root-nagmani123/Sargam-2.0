@extends('admin.layouts.master')

@section('title', 'Video | Course Repository Admin')

@section('setup_content')
<div class="container-fluid px-4 py-4">
    <div class="row justify-content-center">
        <div class="col-xl-10">
            <div class="card border-0 shadow-sm rounded-3">
                <div class="card-body p-3 p-md-4">
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                        <h4 class="mb-0 fw-bold text-primary">
                            <i class="bi bi-play-btn me-2" aria-hidden="true"></i>Video Content
                        </h4>
                        <button type="button"
                                onclick="window.history.back()"
                                class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Back
                        </button>
                    </div>
                    @forelse($document->video_links as $videoLink)
                        @if($loop->count > 1)
                            <h5 class="h6 fw-semibold mb-2 {{ $loop->first ? '' : 'mt-4 pt-4 border-top' }}">
                                Video {{ $loop->iteration }} of {{ $loop->count }}
                            </h5>
                        @endif
                        <div class="d-flex flex-wrap gap-2 mb-3">
                            <a href="{{ $videoLink }}"
                               class="btn btn-sm btn-outline-primary"
                               target="_blank"
                               rel="noopener noreferrer">
                                <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Open video link
                            </a>
                            {{-- Downloading is the admin's switch to give; watching above
                                 is not gated by it. --}}
                            @if(($document->video_download_enabled ?? true)
                                && preg_match('/\.(mp4|webm|ogg|mov|m4v)(\?.*)?$/i', $videoLink))
                                <a href="{{ $videoLink }}"
                                   class="btn btn-sm btn-primary"
                                   download>
                                    <i class="bi bi-download me-1" aria-hidden="true"></i>Download video
                                </a>
                            @endif
                        </div>
                        <div class="ratio ratio-16x9 rounded-3 overflow-hidden shadow-sm">
                            <iframe src="{{ \App\Models\CourseRepositoryDetail::toVideoEmbedUrl($videoLink) }}"
                                    loading="lazy"
                                    allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture; web-share"
                                    allowfullscreen
                                    title="Video {{ $loop->iteration }}">
                            </iframe>
                        </div>
                    @empty
                        <div class="alert alert-light border text-center rounded-3 py-5 mb-0">
                            <i class="bi bi-info-circle me-2" aria-hidden="true"></i>
                            No video link available for this document.
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>

@include('admin.course-repository.user.partials.assets')
@endsection
