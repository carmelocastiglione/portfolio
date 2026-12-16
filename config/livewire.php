<?php

return [
    'temporary_file_upload' => [
        'disk' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', 'local'),
        'rules' => ['required', 'file', 'max:51200'],
        'middleware' => ['auth', 'throttle:300,1'],
        'preview_mimes' => [],
        'max_upload_time' => 15,
        'cleanup' => env('LIVEWIRE_TEMPORARY_FILE_UPLOAD_DISK', 'local') !== 'shared-uploads',
    ],
];
