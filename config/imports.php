<?php

return [
    /*
    | CSV import limits for the Universal Products catalogue.
    | The server's PHP upload_max_filesize and post_max_size must be at least max_file_mb,
    | (and nginx client_max_body_size, if used), or larger files never reach the app.
    */
    'universal_products' => [
        'max_file_mb' => (int) env('IMPORT_MAX_FILE_MB', 50),
        'max_rows' => (int) env('IMPORT_MAX_ROWS', 300000),
        // Rows saved per database insert.
        'chunk' => 1000,
        // How many rows of each kind the preview sends back to the browser.
        'preview_samples' => ['error' => 500, 'new' => 200, 'duplicate' => 200],
    ],
];
