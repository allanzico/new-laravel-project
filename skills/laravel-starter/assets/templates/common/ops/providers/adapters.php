<?php
// Supported storage, mail and backup provider adapters configuration map
return [
    'storage' => [
        'r2' => ['driver' => 's3', 'region' => 'auto'],
        's3' => ['driver' => 's3'],
        'compatible' => ['driver' => 's3', 'use_path_style_endpoint' => true],
    ],
    'mail' => ['resend', 'postmark', 'ses', 'mailgun', 'smtp'],
    'backup' => ['r2', 'b2', 's3', 'compatible', 'sftp'],
];
