<?php

return [
    'attachments' => [
        'ticket' => [
            'disk'               => env('HELPDESK_TICKET_ATTACHMENT_DISK', env('FILESYSTEM_DISK', 's3')),
            'directory'          => env('HELPDESK_TICKET_ATTACHMENT_DIRECTORY', 'helpdesk/tickets'),
            // Unset follows the disk: private with signed URLs on S3.
            'visibility'         => env('HELPDESK_TICKET_ATTACHMENT_VISIBILITY'),
            'max_size'           => (int) env('HELPDESK_TICKET_ATTACHMENT_MAX_SIZE', 10240),
            'max_files'          => (int) env('HELPDESK_TICKET_ATTACHMENT_MAX_FILES', 5),
            'allowed_extensions' => explode(',', (string) env(
                'HELPDESK_TICKET_ATTACHMENT_ALLOWED_EXTENSIONS',
                'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,txt'
            )),
        ],
        'comment' => [
            'disk'               => env('HELPDESK_COMMENT_ATTACHMENT_DISK', env('FILESYSTEM_DISK', 's3')),
            'directory'          => env('HELPDESK_COMMENT_ATTACHMENT_DIRECTORY', 'helpdesk/comments'),
            // Unset follows the disk: private with signed URLs on S3.
            'visibility'         => env('HELPDESK_COMMENT_ATTACHMENT_VISIBILITY'),
            'max_size'           => (int) env('HELPDESK_COMMENT_ATTACHMENT_MAX_SIZE', 10240),
            'max_files'          => (int) env('HELPDESK_COMMENT_ATTACHMENT_MAX_FILES', 5),
            'allowed_extensions' => explode(',', (string) env(
                'HELPDESK_COMMENT_ATTACHMENT_ALLOWED_EXTENSIONS',
                'jpg,jpeg,png,webp,pdf,doc,docx,xls,xlsx,csv,txt'
            )),
        ],
    ],
];
