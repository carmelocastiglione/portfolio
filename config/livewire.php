<?php

return [
    'temporary_file_upload' => [
        'disk' => 'local',
        'rules' => ['required', 'file', 'max:51200'],
        'middleware' => ['auth', 'throttle:300,1'],
        'preview_mimes' => [],
        'max_upload_time' => 15,
    ],
];
