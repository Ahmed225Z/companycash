<?php

return [

    /*
    |--------------------------------------------------------------------------
    | When an export stops being a download
    |--------------------------------------------------------------------------
    |
    | Up to this many rows the file is built inside the request and handed
    | straight to the browser. Above it the work goes to a queue, the file
    | is written to the disk below, and the tray in the topbar offers it
    | when it is ready — because a request that spends two minutes building
    | a workbook is a request that times out behind a web server nobody has
    | tuned for it. The specification names the figure.
    |
    */

    'queue_threshold' => (int) env('EXPORT_QUEUE_THRESHOLD', 5000),

    /*
    |--------------------------------------------------------------------------
    | Where a queued export waits
    |--------------------------------------------------------------------------
    |
    | The private disk, under a directory per account: an export holds the
    | whole company's spending, so it is served by a route behind the auth
    | middleware and never by a public URL — the same rule the expense
    | attachments follow.
    |
    */

    'disk' => env('EXPORT_DISK', 'local'),

    'directory' => 'exports',

    /*
    |--------------------------------------------------------------------------
    | How many finished files the tray offers
    |--------------------------------------------------------------------------
    |
    | Newest first. Older files stay on the disk rather than being deleted
    | out from under somebody who has not collected them yet.
    |
    */

    'tray_limit' => 10,

];
