<?php

return [
    'enabled' => filter_var(env('THERMAL_PRINT_ENABLED', false), FILTER_VALIDATE_BOOL),
    'agent_token' => env('THERMAL_PRINT_AGENT_TOKEN', ''),
    'paper_width' => (int) env('THERMAL_PRINT_PAPER_WIDTH', 58),
    'store_name' => env('THERMAL_PRINT_STORE_NAME', 'KASIR NIRWANA'),
    'store_subtitle' => env('THERMAL_PRINT_STORE_SUBTITLE', 'NOTA PENJUALAN'),
    'store_address' => env('THERMAL_PRINT_STORE_ADDRESS', 'Jl. A. Yani Gg. Serayu 2 No.02 RT02, RW.04, Winong, Kecamatan Pati Kota, Pati Regency, Central Java 59112'),
    'footer_text' => env('THERMAL_PRINT_FOOTER', 'Terima kasih telah berbelanja di Nirwana.'),
    'job_ttl_minutes' => (int) env('THERMAL_PRINT_JOB_TTL_MINUTES', 10),
    'feed_lines' => (int) env('THERMAL_PRINT_FEED_LINES', 8),
    'auto_cut' => filter_var(env('THERMAL_PRINT_AUTO_CUT', true), FILTER_VALIDATE_BOOL),
    'print_logo' => filter_var(env('THERMAL_PRINT_LOGO', true), FILTER_VALIDATE_BOOL),
    'logo_path' => env('THERMAL_PRINT_LOGO_PATH', 'dist/img/nirwana.png'),
];
