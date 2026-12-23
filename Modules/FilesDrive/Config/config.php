<?php

return [
    'name' => 'FilesDrive',
    'optimizer' => [
        'timeout' => (int) env('FILESDRIVE_OPTIMIZER_TIMEOUT', 0),
        'qpdf' => env('FILESDRIVE_QPDF_BINARY', 'qpdf'),
        'jpegoptim' => env('FILESDRIVE_JPEGOPTIM_BINARY', 'jpegoptim'),
        'optipng' => env('FILESDRIVE_OPTIPNG_BINARY', 'optipng'),
        'pngquant' => env('FILESDRIVE_PNGQUANT_BINARY', 'pngquant'),
        'png_quality_min' => (int) env('FILESDRIVE_PNG_QUALITY_MIN', 90),
        'png_quality_max' => (int) env('FILESDRIVE_PNG_QUALITY_MAX', 95),
        'imagemagick' => env('FILESDRIVE_IMAGEMAGICK_BINARY', 'magick'),
        'image_quality' => (int) env('FILESDRIVE_IMAGE_QUALITY', 82),
    ],
];
