<?php

define('SUPABASE_URL', 'https://igfydpuizotsbxmuknad.supabase.co');

// Use Vercel environment variable when available.
// Otherwise, load the local XAMPP secret file.
$secretFromEnvironment = getenv('SUPABASE_SECRET_KEY');

if ($secretFromEnvironment !== false && $secretFromEnvironment !== '') {
    define('SUPABASE_SECRET_KEY', $secretFromEnvironment);
} else {
    require_once __DIR__ . '/secrets.php';
}

function supabaseRequest(
    string $method,
    string $table,
    ?array $data = null,
    string $filters = ''
): array {

    if (SUPABASE_URL === '' || SUPABASE_SECRET_KEY === '') {
        return [
            'success' => false,
            'status' => 0,
            'data' => 'Missing Supabase environment variables'
        ];
    }

    $url = rtrim(SUPABASE_URL, '/')
         . '/rest/v1/'
         . $table
         . $filters;

    $headers = [
        'apikey: ' . SUPABASE_SECRET_KEY,
        'Content-Type: application/json',
        'Accept: application/json'
    ];
        if (strtoupper($method) === 'POST') {
        $headers[] = 'Prefer: return=representation';
        }
    $curl = curl_init($url);

    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_TIMEOUT => 15
    ]);

    if ($data !== null) {
        curl_setopt(
            $curl,
            CURLOPT_POSTFIELDS,
            json_encode($data)
        );
    }

    $response = curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_HTTP_CODE);

    if ($response === false) {
        $error = curl_error($curl);
        curl_close($curl);

        return [
            'success' => false,
            'status' => 0,
            'data' => $error
        ];
    }

    curl_close($curl);

    return [
        'success' => $status >= 200 && $status < 300,
        'status' => $status,
        'data' => json_decode($response, true)
    ];
}
