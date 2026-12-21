<?php

/*
 * OMR module settings (merged as config('omr') by Omr\OmrServiceProvider).
 */
return [
    // Image disk and folders (Sargam's private `local` disk: storage/app)
    'disk' => env('OMR_DISK', 'local'),
    'chunk_dir' => 'omr-chunks',
    'sheet_dir' => 'omr-sheets',

    // Chunk size sent by the browser uploader (keep below PHP upload_max_filesize)
    'chunk_size' => (int) env('OMR_CHUNK_SIZE', 1024 * 1024),
    'max_file_mb' => (int) env('OMR_MAX_FILE_MB', 40),
    'allowed_extensions' => ['jpg', 'jpeg', 'png', 'pdf'],

    // Sheet geometry (generated from the LBSNAA 150-question sheet design)
    'template' => dirname(__DIR__).'/resources/omr/template.json',

    // Reading thresholds — tune only after testing on real scans
    'engine' => [
        'working_width' => (int) env('OMR_WORKING_WIDTH', 1240),
        'mark_threshold' => (float) env('OMR_MARK_THRESHOLD', 0.45),
        'review_low' => (float) env('OMR_REVIEW_LOW', 0.33),
        'clear_margin' => (float) env('OMR_CLEAR_MARGIN', 0.30),
    ],

    // Resolution used when splitting PDF scans into pages (needs the Imagick extension)
    'pdf_dpi' => 150,

    // Queue that reads uploaded scans. sync (default) = each sheet is read during its upload,
    // so no `jobs` table or worker is needed.
    'queue_connection' => env('OMR_QUEUE_CONNECTION', 'sync'),

    // Marks (component scale) and Pass / Fail on the exam results page and its CSV export. Off for now
    // (client): the marks go to the faculty's Result Entry and Pass / Fail comes later from Merit &
    // Ranking. Result Entry still gets the marks either way (App\Services\COE\OmrMarks).
    'show_marks_and_result' => (bool) env('OMR_SHOW_MARKS_RESULT', false),

    // Custom sheets carry a version mark of their design (text, logo, layout). On: a scan that is not
    // the current print of the exam's design is refused at upload / not read. Off: any print is read.
    'sheet_version_check' => (bool) env('OMR_SHEET_VERSION_CHECK', true),

    // Should a double-marked answer attract negative marks?
    'multiple_counts_as_wrong' => true,
];
