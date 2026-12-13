<?php

return [
    'revision' => substr((string) env('RENDER_GIT_COMMIT', 'api-datos-v1'), 0, 12),
    'api_url' => 'https://vetlink-api.onrender.com',
    'supabase_url' => rtrim((string) env('SUPABASE_URL', ''), '/'),
    'supabase_key' => (string) env('SUPABASE_PUBLISHABLE_KEY', ''),
    'timeout' => (int) env('SUPABASE_TIMEOUT', 20),
];
