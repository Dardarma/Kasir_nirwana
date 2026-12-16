<?php

return [
    'enabled' => filter_var(env('THERMAL_PRINT_ENABLED', false), FILTER_VALIDATE_BOOL),
    'agent_token' => env('THERMAL_PRINT_AGENT_TOKEN', ''),
    'paper_width' => (int) env('THERMAL_PRINT_PAPER_WIDTH', 58),
    'store_name' => env('THERMAL_PRINT_STORE_NAME', 'KASIR NIRWANA'),
    'store_subtitle' => env('THERMAL_PRINT_STORE_SUBTITLE', 'NOTA PENJUALAN'),
    'footer_text' => env('THERMAL_PRINT_FOOTER', 'Terima kasih telah berbelanja di Nirwana.'),
    'job_ttl_minutes' => (int) env('THERMAL_PRINT_JOB_TTL_MINUTES', 10),
    'feed_lines' => (int) env('THERMAL_PRINT_FEED_LINES', 4),
    'auto_cut' => filter_var(env('THERMAL_PRINT_AUTO_CUT', true), FILTER_VALIDATE_BOOL),
];
