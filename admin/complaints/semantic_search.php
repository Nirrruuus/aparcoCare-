<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

header('Content-Type: application/json; charset=UTF-8');
header('Cache-Control: no-store');

/*
|--------------------------------------------------------------------------
| JSON Response
|--------------------------------------------------------------------------
*/

function semanticResponse(
    bool $success,
    array $data = [],
    string $message = '',
    int $status = 200
): void
{
    http_response_code($status);

    echo json_encode(
        [
            'success' => $success,
            'data' => $data,
            'message' => $message
        ],
        JSON_UNESCAPED_UNICODE
    );

    exit;
}

/*
|--------------------------------------------------------------------------
| Request Validation
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {

    semanticResponse(
        false,
        [],
        'Invalid request method.',
        405
    );

}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (stripos($contentType, 'application/json') !== 0) {

    semanticResponse(
        false,
        [],
        'Invalid request format.',
        415
    );

}

$input = json_decode(
    file_get_contents('php://input'),
    true
);

$keyword = is_string($input['keyword'] ?? null)
    ? trim($input['keyword'])
    : '';

if ($keyword === '') {

    semanticResponse(
        false,
        [],
        'Please enter a search keyword.',
        400
    );

}

if (strlen($keyword) > 600) {

    semanticResponse(
        false,
        [],
        'Search keyword is too long.',
        400
    );

}

// Basic privacy protection for the free API.
// This blocks obvious identifiers, numbers and email addresses.
if (preg_match('/[\p{N}@]|https?:\/\//iu', $keyword)) {

    semanticResponse(
        false,
        [],
        'Please use general maintenance terms without numbers or personal identifiers.',
        400
    );

}

/*
|--------------------------------------------------------------------------
| Gemini API Configuration
|--------------------------------------------------------------------------
*/

$apiKey = trim((string) getenv('GEMINI_API_KEY'));

if ($apiKey === '') {

    semanticResponse(
        false,
        [],
        'Gemini API key is not configured.',
        503
    );

}

if (!function_exists('curl_init')) {

    semanticResponse(
        false,
        [],
        'The PHP cURL extension is unavailable.',
        503
    );

}

$model = 'gemini-embedding-001';

$apiUrl =
    'https://generativelanguage.googleapis.com/v1beta/models/'
    . $model
    . ':batchEmbedContents';

/*
|--------------------------------------------------------------------------
| Retrieve Existing Complaint Categories
|--------------------------------------------------------------------------
*/

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName'
);

if (
    empty($categoryResult['success']) ||
    !is_array($categoryResult['data'] ?? null)
) {

    semanticResponse(
        false,
        [],
        'Unable to retrieve complaint categories.',
        500
    );

}

$categories = [];

foreach ($categoryResult['data'] as $category) {

    $categoryId = (string) ($category['categoryId'] ?? '');

    $categoryName = trim(
        (string) ($category['categoryName'] ?? '')
    );

    if ($categoryId === '' || $categoryName === '') {
        continue;
    }

    // Avoid forwarding obvious identifiers to the free API.
    if (preg_match('/[\p{N}@]|https?:\/\//iu', $categoryName)) {
        continue;
    }

    $categories[] = [
        'categoryId' => $categoryId,
        'categoryName' => $categoryName
    ];

}

if (empty($categories)) {

    semanticResponse(
        true,
        [],
        'No complaint categories available.'
    );

}

if (count($categories) > 99) {

    semanticResponse(
        false,
        [],
        'Too many categories for a single semantic search.',
        400
    );

}

/*
|--------------------------------------------------------------------------
| Prepare Embedding Requests
|--------------------------------------------------------------------------
| Only general search text and category names are sent.
| Complaint records and resident details are excluded.
|--------------------------------------------------------------------------
*/

$texts = [$keyword];

foreach ($categories as $category) {

    $texts[] = $category['categoryName'];

}

$requests = [];

foreach ($texts as $text) {

    $requests[] = [

        'model' => 'models/' . $model,

        'content' => [
            'parts' => [
                [
                    'text' => $text
                ]
            ]
        ],

        'taskType' => 'SEMANTIC_SIMILARITY',

        'outputDimensionality' => 768

    ];

}

$requestBody = json_encode(
    [
        'requests' => $requests
    ],
    JSON_UNESCAPED_UNICODE
);

if ($requestBody === false) {

    semanticResponse(
        false,
        [],
        'Unable to prepare semantic search request.',
        400
    );

}

/*
|--------------------------------------------------------------------------
| Send Request to Gemini Embedding API
|--------------------------------------------------------------------------
*/

// Release the session lock while waiting for the external API.
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

$curl = curl_init($apiUrl);

curl_setopt_array(
    $curl,
    [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,

        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . $apiKey
        ],

        CURLOPT_POSTFIELDS => $requestBody,

        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 15
    ]
);

$response = curl_exec($curl);

$httpStatus = curl_getinfo(
    $curl,
    CURLINFO_HTTP_CODE
);

curl_close($curl);

/*
|--------------------------------------------------------------------------
| Handle API Errors
|--------------------------------------------------------------------------
*/

if ($response === false) {

    semanticResponse(
        false,
        [],
        'Unable to connect to Gemini or the request timed out.',
        503
    );

}

if ($httpStatus === 429) {

    semanticResponse(
        false,
        [],
        'The Gemini API usage limit has been reached. Please use normal search.',
        429
    );

}

if ($httpStatus === 401 || $httpStatus === 403) {

    semanticResponse(
        false,
        [],
        'Gemini API authentication failed.',
        503
    );

}

if ($httpStatus < 200 || $httpStatus >= 300) {

    semanticResponse(
        false,
        [],
        'Gemini API returned HTTP status ' . $httpStatus . '.',
        502
    );

}

/*
|--------------------------------------------------------------------------
| Retrieve Generated Embeddings
|--------------------------------------------------------------------------
*/

$result = json_decode($response, true);

$embeddings = $result['embeddings'] ?? [];

if (
    !is_array($embeddings) ||
    count($embeddings) !== count($texts)
) {

    semanticResponse(
        false,
        [],
        'Invalid embedding response from Gemini.',
        502
    );

}

// The first embedding represents the admin's search keyword.
$queryEmbedding = $embeddings[0]['values'] ?? [];

if (!is_array($queryEmbedding) || empty($queryEmbedding)) {

    semanticResponse(
        false,
        [],
        'Unable to generate search embedding.',
        502
    );

}

/*
|--------------------------------------------------------------------------
| Cosine Similarity Calculation
|--------------------------------------------------------------------------
*/

function calculateCosineSimilarity(
    array $vectorA,
    array $vectorB
): float
{
    if (
        empty($vectorA) ||
        count($vectorA) !== count($vectorB)
    ) {
        return 0.0;
    }

    $dotProduct = 0.0;
    $magnitudeA = 0.0;
    $magnitudeB = 0.0;

    for ($i = 0; $i < count($vectorA); $i++) {

        $valueA = (float) $vectorA[$i];

        $valueB = (float) $vectorB[$i];

        $dotProduct += $valueA * $valueB;

        $magnitudeA += $valueA * $valueA;

        $magnitudeB += $valueB * $valueB;

    }

    $denominator =
        sqrt($magnitudeA) *
        sqrt($magnitudeB);

    if ($denominator === 0.0) {
        return 0.0;
    }

    return $dotProduct / $denominator;
}

/*
|--------------------------------------------------------------------------
| Compare Search Keyword with Complaint Categories
|--------------------------------------------------------------------------
*/

$semanticResults = [];

foreach ($categories as $index => $category) {

    $categoryEmbedding =
        $embeddings[$index + 1]['values'] ?? [];

    if (!is_array($categoryEmbedding) || empty($categoryEmbedding)) {
        continue;
    }

    $similarity = calculateCosineSimilarity(
        $queryEmbedding,
        $categoryEmbedding
    );

    $semanticResults[] = [

        'categoryId' => $category['categoryId'],

        'categoryName' => $category['categoryName'],

        'similarity' => $similarity

    ];

}

/*
|--------------------------------------------------------------------------
| Rank Categories by Semantic Similarity
|--------------------------------------------------------------------------
*/

usort(
    $semanticResults,
    function ($a, $b) {

        return $b['similarity'] <=> $a['similarity'];

    }
);

$highestScore =
    $semanticResults[0]['similarity'] ?? 0;

/*
|--------------------------------------------------------------------------
| Select Relevant Categories
|--------------------------------------------------------------------------
| Initial similarity settings:
| - Minimum similarity score: 0.60
| - Within 0.10 of the highest score
| - Maximum three related categories
|--------------------------------------------------------------------------
*/

$matchedCategories = array_values(

    array_filter(

        $semanticResults,

        function ($category) use ($highestScore) {

            return (
                $category['similarity'] >= 0.60 &&
                $category['similarity'] >= $highestScore - 0.10
            );

        }

    )

);

$matchedCategories = array_slice(
    $matchedCategories,
    0,
    3
);

/*
|--------------------------------------------------------------------------
| Return Semantic Search Results
|--------------------------------------------------------------------------
*/

semanticResponse(
    true,
    $matchedCategories,
    'Semantic analysis completed successfully.'
);