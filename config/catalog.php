<?php

return [
    'spreadsheet_memory_limit' => env('CATALOG_SPREADSHEET_MEMORY_LIMIT', '512M'),
    'spreadsheet_timeout' => (int) env('CATALOG_SPREADSHEET_TIMEOUT', 600),
];
