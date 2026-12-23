<?php

return [
    'name' => 'FilesDrive',
    'optimizer' => [
        'timeout' => (int) env('FILESDRIVE_OPTIMIZER_TIMEOUT', 50),
        'qpdf' => env('FILESDRIVE_QPDF_BINARY', 'qpdf'),
        'ghostscript' => env('FILESDRIVE_GHOSTSCRIPT_BINARY', PHP_OS_FAMILY === 'Windows' ? 'gswin64c' : 'gs'),
        'pdf_preset' => env('FILESDRIVE_PDF_PRESET', '/ebook'),
        'optipng' => env('FILESDRIVE_OPTIPNG_BINARY', 'optipng'),
        'pngquant' => env('FILESDRIVE_PNGQUANT_BINARY', 'pngquant'),
        'png_quality_min' => (int) env('FILESDRIVE_PNG_QUALITY_MIN', 70),
        'png_quality_max' => (int) env('FILESDRIVE_PNG_QUALITY_MAX', 85),
        'imagemagick' => env('FILESDRIVE_IMAGEMAGICK_BINARY', 'magick'),
        'image_quality' => (int) env('FILESDRIVE_IMAGE_QUALITY', 65),
        'image_max_dimension' => (int) env('FILESDRIVE_IMAGE_MAX_DIMENSION', 2560),
    ],
];
