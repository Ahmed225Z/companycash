<?php

/*
| The daily backup (§13, P12.15). It is the same file the button on the
| data screen downloads, written to the private disk by the scheduler.
*/

return [
    'disk' => env('BACKUP_DISK', 'local'),

    'directory' => 'backups',

    // When it is taken, in the application's own time zone.
    'at' => env('BACKUP_AT', '02:00'),

    // How many daily files are kept. Zero keeps them all.
    'keep' => (int) env('BACKUP_KEEP', 30),
];
