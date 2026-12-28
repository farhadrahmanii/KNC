<?php

// Rules that are not listed here fall back to English.
return [
    'required' => ':attribute ضروري دی، مهرباني وکړئ ډک یې کړئ.',
    'numeric' => ':attribute باید یوازې عدد وي.',
    'image' => ':attribute باید انځور وي.',
    'mimetypes' => 'د :attribute د فایل ډول سم نه دی.',
    'unique' => ':attribute مخکې ثبت شوی دی.',
    'max' => [
        'array' => ':attribute باید له :max څخه زیات نه وي.',
        'file' => ':attribute باید له :max کیلوبایټه لوی نه وي.',
        'numeric' => ':attribute باید له :max څخه زیات نه وي.',
        'string' => ':attribute باید له :max تورو زیات نه وي.',
    ],
];
