<?php

/*
|--------------------------------------------------------------------------
| Complaint Photo Storage Configuration
|--------------------------------------------------------------------------
*/

function complaintPhotoConfig(string $name): string
{
    $value = defined($name)
        ? constant($name)
        : ($_ENV[$name] ?? $_SERVER[$name] ?? getenv($name));

    return is_string($value) ? trim($value) : '';
}

/*
|--------------------------------------------------------------------------
| Supabase Storage Connection
|--------------------------------------------------------------------------
*/

function complaintPhotoStorageRequest(
    string $method,
    string $endpoint,
    ?string $body = null,
    ?string $contentType = null
): array
{
    $url = rtrim(
        complaintPhotoConfig('SUPABASE_URL'),
        '/'
    );

    $key = '';

    $keyNames = [
        'SUPABASE_SECRET_KEY',
        'SUPABASE_SERVICE_ROLE_KEY',
        'SUPABASE_SERVICE_KEY',
        'SUPABASE_SECRET',
        'SUPABASE_KEY',
        'SUPABASE_API_KEY'
    ];

    foreach ($keyNames as $keyName) {

        $candidate = complaintPhotoConfig($keyName);

        if (str_starts_with($candidate, 'sb_secret_')) {

            $key = $candidate;
            break;

        }

        // Support legacy service role JWT keys.
        $parts = explode('.', $candidate);

        if (count($parts) === 3) {

            $payload = json_decode(
                base64_decode(
                    strtr($parts[1], '-_', '+/')
                ),
                true
            );

            if (($payload['role'] ?? '') === 'service_role') {

                $key = $candidate;
                break;

            }

        }

    }

    if ($url === '' || $key === '') {

        error_log('Complaint photo storage configuration is missing.');

        return [
            'success' => false,
            'status' => 0,
            'body' => ''
        ];

    }

    $headers = [
        'apikey: ' . $key
    ];

    // Legacy service role keys also use Bearer authentication.
    if (!str_starts_with($key, 'sb_secret_')) {

        $headers[] = 'Authorization: Bearer ' . $key;

    }

    if ($contentType !== null) {

        $headers[] = 'Content-Type: ' . $contentType;

    }

    if ($method === 'POST') {

        $headers[] = 'x-upsert: false';

    }

    $curl = curl_init(
        $url . '/storage/v1/' . ltrim($endpoint, '/')
    );

    curl_setopt_array(
        $curl,
        [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20
        ]
    );

    if ($body !== null) {

        curl_setopt(
            $curl,
            CURLOPT_POSTFIELDS,
            $body
        );

    }

    $response = curl_exec($curl);

    $status = curl_getinfo(
        $curl,
        CURLINFO_HTTP_CODE
    );

    curl_close($curl);

    return [

        'success' => (
            $response !== false &&
            $status >= 200 &&
            $status < 300
        ),

        'status' => $status,

        'body' => $response !== false
            ? $response
            : ''

    ];
}

/*
|--------------------------------------------------------------------------
| Validate and Upload Complaint Photo
|--------------------------------------------------------------------------
*/

function complaintPhotoUpload(?array $file): array
{
    // Photo attachment is optional.
    if (
        $file === null ||
        ($file['error'] ?? null) === UPLOAD_ERR_NO_FILE
    ) {

        return [
            'success' => true,
            'photoPath' => null,
            'message' => ''
        ];

    }

    if (($file['error'] ?? null) !== UPLOAD_ERR_OK) {

        return [
            'success' => false,
            'photoPath' => null,
            'message' => 'Unable to upload the photo. Please select an image smaller than 2 MB.'
        ];

    }

    $temporaryPath = $file['tmp_name'] ?? '';

    if (
        !is_string($temporaryPath) ||
        !is_uploaded_file($temporaryPath)
    ) {

        return [
            'success' => false,
            'photoPath' => null,
            'message' => 'Invalid photo attachment.'
        ];

    }

    $fileSize = filesize($temporaryPath);

    $maximumSize = 2 * 1024 * 1024;

    if (
        $fileSize === false ||
        $fileSize <= 0 ||
        $fileSize > $maximumSize
    ) {

        return [
            'success' => false,
            'photoPath' => null,
            'message' => 'The photo must not exceed 2 MB.'
        ];

    }

    // Check the actual file type.
    $finfo = new finfo(FILEINFO_MIME_TYPE);

    $mimeType = $finfo->file($temporaryPath);

    $allowedTypes = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp'
    ];

    if (
        !isset($allowedTypes[$mimeType]) ||
        @getimagesize($temporaryPath) === false
    ) {

        return [
            'success' => false,
            'photoPath' => null,
            'message' => 'Please upload a valid JPG, PNG or WEBP image.'
        ];

    }

    // Generate a unique filename.
    $fileName = bin2hex(random_bytes(16))
        . '.'
        . $allowedTypes[$mimeType];

    $fileContent = file_get_contents($temporaryPath);

    if ($fileContent === false) {

        return [
            'success' => false,
            'photoPath' => null,
            'message' => 'Unable to read the selected photo.'
        ];

    }

    /*
    |--------------------------------------------------------------------------
    | Upload Photo to Supabase Storage
    |--------------------------------------------------------------------------
    */

    $uploadResult = complaintPhotoStorageRequest(

        'POST',

        'object/complaint-photos/' . rawurlencode($fileName),

        $fileContent,

        $mimeType

    );

    if (!$uploadResult['success']) {

        error_log(
            'Complaint photo upload failed. HTTP status: '
            . $uploadResult['status']
        );

        return [
            'success' => false,
            'photoPath' => null,
            'message' => 'Unable to upload your photo. Please try again.'
        ];

    }

    return [
        'success' => true,
        'photoPath' => $fileName,
        'message' => ''
    ];
}

/*
|--------------------------------------------------------------------------
| Validate Stored Photo Path
|--------------------------------------------------------------------------
*/

function complaintPhotoValidPath($path): bool
{
    return is_string($path) &&
        preg_match(
            '/\A[a-f0-9]{32}\.(jpg|png|webp)\z/',
            $path
        ) === 1;
}

/*
|--------------------------------------------------------------------------
| Remove Photo After Confirmed Complaint Creation Failure
|--------------------------------------------------------------------------
*/

function complaintPhotoDelete(?string $photoPath): void
{
    if (!complaintPhotoValidPath($photoPath)) {
        return;
    }

    $result = complaintPhotoStorageRequest(

        'DELETE',

        'object/complaint-photos',

        json_encode([
            'prefixes' => [$photoPath]
        ]),

        'application/json'

    );

    if (!$result['success']) {

        error_log(
            'Unable to remove unused complaint photo. HTTP status: '
            . $result['status']
        );

    }
}