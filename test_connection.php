
<?php

require_once __DIR__ . '/config/supabase.php';

$result = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId&limit=1'
);

if ($result['success']) {
    echo 'SUCCESS: PHP is connected to Supabase!';
} else {
    echo 'Connection failed. HTTP status: '
       . $result['status'];

    echo '<pre>';
    print_r($result['data']);
    echo '</pre>';
}
