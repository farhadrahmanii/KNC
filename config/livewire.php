<?php

return [

    'temporary_file_upload' => [
        'disk' => null,
        // Every Filament page (login included) can issue upload URLs, so only file types the forms accept may reach livewire-tmp.
        'rules' => [
            'required',
            'file',
            'max:12288',
            'mimes:jpg,jpeg,png,gif,webp,pdf,xls,xlsx,csv,txt',
            'extensions:jpg,jpeg,png,gif,webp,pdf,xls,xlsx,csv',
        ],
        'directory' => null,
        'middleware' => null,
        'preview_mimes' => ['png', 'gif', 'jpg', 'jpeg', 'webp'],
        'max_upload_time' => 5,
        'cleanup' => true,
    ],

];
