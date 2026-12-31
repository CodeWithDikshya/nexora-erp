<?php

return [
    'show_warnings' => false,
    'public_path' => null,
    'convert_entities' => true,
    'options' => [
        'font_dir' => storage_path('fonts'),
        'font_cache' => storage_path('fonts'),
        'temp_dir' => sys_get_temp_dir(),
        'chroot' => realpath(base_path()),
        'enable_php' => false,
        'enable_javascript' => false,
        'enable_remote' => false, // user text in a PDF can never make the server fetch a URL
        'default_paper_size' => 'a4',
        'default_font' => 'dejavu sans',
        'dpi' => 96,
    ],
];
