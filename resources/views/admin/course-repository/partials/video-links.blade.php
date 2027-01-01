{{-- Video links of one session: one row per video, "+" adds a row.
     $category: "course" or "other". Rows are built and read by window.crDocEdit. --}}
<label for="video_link_{{ $category }}" class="form-label">Video Links</label>
<div id="video_links_{{ $category }}" class="cr-video-links">
    <div class="cr-video-link-row d-flex align-items-center gap-2 mb-2">
        <input type="url" class="form-control" id="video_link_{{ $category }}"
            name="video_links_{{ $category }}[]" placeholder="https://www.youtube.com/watch?v=..."
            aria-label="Video link 1">
        <button type="button" class="btn cr-btn-remove-row remove-video-link flex-shrink-0 d-none"
            aria-label="Remove video link">
            <i class="bi bi-dash-lg" aria-hidden="true"></i>
        </button>
    </div>
</div>
<small class="text-muted d-block mb-2">
    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Enter video URL (YouTube, Vimeo, etc.). Use + to add more videos.
</small>
<button type="button" class="btn cr-btn-add-row add-video-link" data-category="{{ $category }}"
    aria-label="Add another video link" title="Add another video">
    <i class="bi bi-plus-lg" aria-hidden="true"></i>
</button>
