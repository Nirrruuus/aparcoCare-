<?php

/**
 * Convert text into individual lowercase words.
 */
function complaintMiningTokens(
    $text,
    bool $removeStopWords = true
): array
{
    $text = (string) ($text ?? '');

    $text = function_exists('mb_strtolower')
        ? mb_strtolower($text, 'UTF-8')
        : strtolower($text);

    $words = preg_split(
        '/[^\p{L}\p{N}]+/u',
        $text,
        -1,
        PREG_SPLIT_NO_EMPTY
    ) ?: [];

    if (!$removeStopWords) {
        return $words;
    }

    // Common English and Malay words.
    $stopWords = [
        'a', 'an', 'the', 'is', 'are', 'was', 'were',
        'be', 'been', 'being', 'of', 'to', 'in', 'on',
        'at', 'for', 'from', 'with', 'and', 'or',
        'this', 'that', 'it', 'has', 'have', 'had',
        'my', 'our', 'there', 'please', 'very',

        'yang', 'dan', 'di', 'ke', 'dari', 'daripada',
        'untuk', 'dengan', 'ini', 'itu', 'ada',
        'saya', 'kami', 'sangat', 'tolong'
    ];
    return array_values(
        array_diff($words, $stopWords)
    );
}

/**
 * Check whether a phrase exists within the given words.
 */
function complaintMiningContainsPhrase(
    array $words,
    string $phrase
): bool
{
    $phraseWords = complaintMiningTokens($phrase);

    if (empty($phraseWords)) {
        return false;
    }

    return strpos(
        ' ' . implode(' ', $words) . ' ',
        ' ' . implode(' ', $phraseWords) . ' '
    ) !== false;
}

/**
 * Initial knowledge of common residential complaint categories.
 *
 * These keywords support the search when there is limited
 * historical complaint data.
 */
function complaintMiningDictionary(): array
{
    return [

        [
            'categories' => [
                'plumbing', 'water supply', 'paip',
                'bekalan air'
            ],
            'keywords' => [
                'water', 'pipe', 'pipes', 'leak',
                'leaking', 'leakage', 'tap', 'faucet',
                'sink', 'toilet', 'water pressure',
                'burst pipe', 'air', 'paip', 'bocor',
                'tandas', 'sinki', 'tekanan air'
            ]
        ],

        [
            'categories' => [
                'electrical', 'electricity', 'electrik',
                'elektrik', 'lighting'
            ],
            'keywords' => [
                'electricity', 'electric', 'power',
                'blackout', 'wiring', 'socket',
                'light', 'lights', 'lighting',
                'switch', 'short circuit',
                'elektrik', 'lampu', 'soket',
                'suis', 'wayar', 'litar pintas'
            ]
        ],

        [
            'categories' => [
                'cleaning', 'cleanliness', 'housekeeping',
                'kebersihan'
            ],
            'keywords' => [
                'dirty', 'dust', 'rubbish', 'garbage',
                'cleaning', 'litter', 'smell',
                'unhygienic', 'kotor', 'habuk',
                'sampah', 'bau'
            ]
        ],

        [
            'categories' => [
                'security', 'safety', 'keselamatan'
            ],
            'keywords' => [
                'security', 'guard', 'theft',
                'stolen', 'suspicious', 'cctv',
                'trespassing', 'intruder',
                'pengawal', 'kecurian', 'curi',
                'penceroboh', 'mencurigakan'
            ]
        ],

        [
            'categories' => [
                'lift', 'elevator', 'lif'
            ],
            'keywords' => [
                'lift', 'elevator', 'lif',
                'trapped', 'lift stuck',
                'lift door', 'terperangkap',
                'lif rosak'
            ]
        ],

        [
            'categories' => [
                'parking', 'car park', 'tempat letak kereta'
            ],
            'keywords' => [
                'parking', 'vehicle', 'car',
                'illegal parking', 'blocked parking',
                'car park', 'kereta', 'kenderaan',
                'parkir'
            ]
        ],

        [
            'categories' => [
                'waste management', 'waste',
                'pengurusan sisa'
            ],
            'keywords' => [
                'waste', 'bin', 'garbage',
                'rubbish', 'disposal',
                'garbage collection',
                'overflowing bin', 'sampah',
                'tong sampah', 'kutipan sampah'
            ]
        ],

        [
            'categories' => [
                'pest control', 'pest',
                'kawalan perosak'
            ],
            'keywords' => [
                'pest', 'cockroach', 'cockroaches',
                'rat', 'rats', 'mouse', 'mosquito',
                'termite', 'ants', 'insects',
                'lipas', 'tikus', 'nyamuk',
                'anai anai', 'semut', 'serangga'
            ]
        ],

        [
            'categories' => [
                'drainage', 'drain', 'saliran', 'longkang'
            ],
            'keywords' => [
                'drain', 'drainage', 'flood',
                'flooding', 'blocked drain',
                'clogged drain', 'stagnant water',
                'longkang', 'banjir', 'saliran',
                'tersumbat', 'air bertakung'
            ]
        ],

        [
            'categories' => [
                'common area', 'facilities',
                'shared facilities', 'kemudahan'
            ],
            'keywords' => [
                'corridor', 'staircase', 'hallway',
                'playground', 'shared area',
                'facilities', 'koridor', 'tangga',
                'taman permainan', 'kemudahan'
            ]
        ],

        [
            'categories' => [
                'landscaping', 'garden', 'landskap'
            ],
            'keywords' => [
                'garden', 'grass', 'tree', 'plants',
                'overgrown', 'fallen branches',
                'rumput', 'pokok', 'taman',
                'dahan'
            ]
        ],

        [
            'categories' => [
                'structural', 'building',
                'structure', 'struktur'
            ],
            'keywords' => [
                'wall crack', 'crack', 'ceiling',
                'roof', 'floor', 'tiles',
                'building damage', 'dinding',
                'retak', 'siling', 'bumbung',
                'lantai', 'jubin'
            ]
        ],

        [
            'categories' => [
                'internet', 'communication',
                'network', 'komunikasi'
            ],
            'keywords' => [
                'internet', 'wifi', 'wi fi',
                'network', 'connection',
                'intercom', 'rangkaian',
                'sambungan'
            ]
        ],

        [
            'categories' => [
                'swimming pool', 'pool',
                'kolam renang'
            ],
            'keywords' => [
                'swimming', 'pool', 'pool water',
                'chlorine', 'pool pump',
                'kolam', 'klorin', 'berenang'
            ]
        ]

    ];
}


/**
 * Identify the categories with the highest matching score.
 */
function complaintMiningBestCategories(array $scores): array
{
    if (empty($scores)) {
        return [];
    }
    $highestScore = max($scores);
    if ($highestScore <= 0) {
        return [];
    }
    $matchedIds = [];
    foreach ($scores as $categoryId => $score) {

        if (abs($score - $highestScore) < 0.000000001) {
            $matchedIds[] = (string) $categoryId;
        }

    }
    return $matchedIds;
}

/**
 * Find related categories using category names and
 * the initial keyword dictionary.
 */
function complaintMiningDictionaryMatch(
    array $categories,
    array $queryWords
): array
{
    $dictionary = complaintMiningDictionary();
    $scores = [];

    $queryWords = array_values(
        array_unique($queryWords)
    );

    foreach ($categories as $category) {

        $categoryId = (string) ($category['categoryId'] ?? '');

        $categoryName = (string) ($category['categoryName'] ?? '');

        $categoryWords = complaintMiningTokens($categoryName);

        if ($categoryId === '' || empty($categoryWords)) {
            continue;
        }

        $matchedWords = [];

        // Match against the existing category name.
        if (empty(array_diff($queryWords, $categoryWords))) {

            $matchedWords = $queryWords;

        }

        // Match against known residential keywords.
        foreach ($dictionary as $entry) {

            $relatedCategory = false;

            foreach ($entry['categories'] as $alias) {

                if (
                    complaintMiningContainsPhrase(
                        $categoryWords,
                        $alias
                    )
                ) {
                    $relatedCategory = true;
                    break;
                }

            }

            if (!$relatedCategory) {
                continue;
            }

            foreach ($entry['keywords'] as $keyword) {

                if (
                    complaintMiningContainsPhrase(
                        $queryWords,
                        $keyword
                    )
                ) {

                    $matchedWords = array_merge(
                        $matchedWords,
                        complaintMiningTokens($keyword)
                    );

                }

            }

        }

        $scores[$categoryId] = count(
            array_unique($matchedWords)
        );

    }

    return complaintMiningBestCategories($scores);
}


/**
 * Automatically identify related categories from historical
 * complaint titles and descriptions using TF-IDF.
 *
 * Each category is treated as a document containing
 * the complaint text associated with that category.
 */
function complaintMiningTFIDF(
    array $complaints,
    array $categories,
    array $queryWords
): array
{
    $categoryDocuments = [];
    $validCategoryIds = [];

    foreach ($categories as $category) {

        $categoryId = (string) ($category['categoryId'] ?? '');

        $validCategoryIds[$categoryId] = true;

    }

    // Collect historical complaint text by category.
    foreach ($complaints as $complaint) {

        $categoryId = (string) ($complaint['categoryId'] ?? '');

        if (!isset($validCategoryIds[$categoryId])) {
            continue;
        }

        $text =
            ($complaint['title'] ?? '') . ' ' .
            ($complaint['description'] ?? '');

        $words = complaintMiningTokens($text);

        if (empty($words)) {
            continue;
        }

        if (!isset($categoryDocuments[$categoryId])) {

            $categoryDocuments[$categoryId] = [
                'totalWords' => 0,
                'frequency' => []
            ];

        }

        foreach ($words as $word) {

            $categoryDocuments[$categoryId]['totalWords']++;

            $categoryDocuments[$categoryId]['frequency'][$word] =
                ($categoryDocuments[$categoryId]['frequency'][$word] ?? 0)
                + 1;

        }

    }

    $documentCount = count($categoryDocuments);

    if ($documentCount === 0) {
        return [];
    }

    $scores = [];

    $queryWords = array_unique($queryWords);

    foreach ($queryWords as $word) {

        // Document Frequency:
        // Number of categories containing this word.
        $documentFrequency = 0;

        foreach ($categoryDocuments as $document) {

            if (isset($document['frequency'][$word])) {

                $documentFrequency++;

            }

        }

        if ($documentFrequency === 0) {
            continue;
        }

        // Inverse Document Frequency with smoothing.
        $idf = log(
            ($documentCount + 1) /
            ($documentFrequency + 1)
        ) + 1;

        foreach ($categoryDocuments as $categoryId => $document) {

            $wordFrequency = $document['frequency'][$word] ?? 0;

            if ($wordFrequency === 0) {
                continue;
            }

            // Term Frequency.
            $tf = $wordFrequency / $document['totalWords'];

            // Calculate TF-IDF score.
            $tfidf = $tf * $idf;

            $scores[$categoryId] =
                ($scores[$categoryId] ?? 0) + $tfidf;

        }

    }

    return complaintMiningBestCategories($scores);
}


/**
 * Main complaint text-mining search function.
 */
function complaintMiningSearch(
    array $complaints,
    array $categories,
    string $keyword
): array
{
    $keyword = trim($keyword);

    if ($keyword === '') {

        return [
            'complaints' => $complaints,
            'matchedCategories' => [],
            'method' => ''
        ];

    }

    $queryWords = complaintMiningTokens($keyword);

    if (empty($queryWords)) {

        $queryWords = complaintMiningTokens($keyword, false);

    }

    if (empty($queryWords)) {

        return [
            'complaints' => [],
            'matchedCategories' => [],
            'method' => ''
        ];

    }

    // First, check category names and known keywords.
    $matchedCategoryIds = complaintMiningDictionaryMatch(
        $categories,
        $queryWords
    );

    $method = 'Keyword matching';

    // If no known category matches, analyse historical complaints.
    if (empty($matchedCategoryIds)) {

        $matchedCategoryIds = complaintMiningTFIDF(
            $complaints,
            $categories,
            $queryWords
        );

        $method = 'TF-IDF';

    }

    $matchedCategories = [];
    $categoryNames = [];

    foreach ($categories as $category) {

        $categoryId = (string) ($category['categoryId'] ?? '');

        $categoryName = (string) ($category['categoryName'] ?? '');

        $categoryNames[$categoryId] = $categoryName;

        if (in_array($categoryId, $matchedCategoryIds, true)) {

            $matchedCategories[] = $categoryName;

        }

    }

    $matchedComplaints = [];

    foreach ($complaints as $complaint) {

        $categoryId = (string) ($complaint['categoryId'] ?? '');

        // Search the actual complaint text and category name.
        $text =
            ($complaint['title'] ?? '') . ' ' .
            ($complaint['description'] ?? '') . ' ' .
            ($categoryNames[$categoryId] ?? '');

        $complaintWords = complaintMiningTokens($text, false);

        $directMatch = empty(
            array_diff($queryWords, $complaintWords)
        );

        $categoryMatch = in_array(
            $categoryId,
            $matchedCategoryIds,
            true
        );

        if ($directMatch || $categoryMatch) {

            $matchedComplaints[] = $complaint;

        }

    }

    return [
        'complaints' => $matchedComplaints,
        'matchedCategories' => $matchedCategories,
        'method' => !empty($matchedCategories)
            ? $method
            : 'Direct text matching'
    ];
}