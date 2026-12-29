import {
    pipeline,
    env
} from 'https://cdn.jsdelivr.net/npm/@huggingface/transformers@3.8.1';

// Download pretrained models from Hugging Face.
env.allowLocalModels = false;

// Reuse downloaded model files where browser caching is available.
env.useBrowserCache = true;

// Use a compatible CPU configuration.
env.backends.onnx.wasm.numThreads = 1;

let extractor = null;

/*
|--------------------------------------------------------------------------
| Load Multilingual Semantic Model
|--------------------------------------------------------------------------
*/

async function loadSemanticModel() {

    if (extractor !== null) {
        return extractor;
    }

    self.postMessage({
        type: 'progress',
        message: 'Loading semantic search model...'
    });

    extractor = await pipeline(
        'feature-extraction',
        'Xenova/paraphrase-multilingual-MiniLM-L12-v2',
        {
            device: 'wasm',
            dtype: 'q8',

            progress_callback: function (progress) {

                if (
                    progress.status === 'progress' &&
                    progress.file === 'model_quantized.onnx' &&
                    Number.isFinite(progress.progress)
                ) {

                    self.postMessage({
                        type: 'progress',
                        message:
                            'Downloading semantic model: ' +
                            Math.round(progress.progress) + '%'
                    });

                }

            }
        }
    );

    return extractor;
}


/*
|--------------------------------------------------------------------------
| Generate Text Embeddings
|--------------------------------------------------------------------------
*/

async function generateEmbeddings(texts) {

    const model = await loadSemanticModel();

    const output = await model(
        texts,
        {
            pooling: 'mean',
            normalize: true
        }
    );

    return output.tolist();
}


/*
|--------------------------------------------------------------------------
| Calculate Cosine Similarity
|--------------------------------------------------------------------------
*/

function cosineSimilarity(vectorA, vectorB) {

    let dotProduct = 0;
    let magnitudeA = 0;
    let magnitudeB = 0;

    for (let i = 0; i < vectorA.length; i++) {

        dotProduct += vectorA[i] * vectorB[i];

        magnitudeA += vectorA[i] * vectorA[i];

        magnitudeB += vectorB[i] * vectorB[i];

    }

    const denominator =
        Math.sqrt(magnitudeA) *
        Math.sqrt(magnitudeB);

    if (denominator === 0) {
        return 0;
    }

    return dotProduct / denominator;
}


/*
|--------------------------------------------------------------------------
| Perform Semantic Search
|--------------------------------------------------------------------------
*/

async function semanticSearch(keyword, categories) {

    if (!keyword.trim() || categories.length === 0) {
        return [];
    }

    await loadSemanticModel();

    self.postMessage({
        type: 'progress',
        message: 'Analysing search meaning...'
    });

    // Generate an embedding for the admin's search input.
    const queryEmbeddings = await generateEmbeddings([keyword]);

    const queryVector = queryEmbeddings[0];

    const results = [];

    // Process categories in small batches.
    const batchSize = 8;

    for (
        let start = 0;
        start < categories.length;
        start += batchSize
    ) {

        const batch = categories.slice(
            start,
            start + batchSize
        );

        const categoryEmbeddings = await generateEmbeddings(
            batch.map(category => category.name)
        );

        batch.forEach(function (category, index) {

            const similarity = cosineSimilarity(
                queryVector,
                categoryEmbeddings[index]
            );

            results.push({
                categoryId: category.id,
                categoryName: category.name,
                similarity: similarity
            });

        });

    }

    // Sort categories from highest to lowest similarity.
    results.sort(function (a, b) {

        return b.similarity - a.similarity;

    });

    const highestScore = results[0]?.similarity ?? 0;

    // Select sufficiently relevant categories.
    // These thresholds can be adjusted after testing.
    const matchedCategories = results.filter(function (category) {

        return (
            Number.isFinite(category.similarity) &&
            category.similarity >= 0.45 &&
            category.similarity >= highestScore - 0.10
        );

    });

    return matchedCategories.slice(0, 3);
}


/*
|--------------------------------------------------------------------------
| Receive Search Request
|--------------------------------------------------------------------------
*/

self.addEventListener('message', async function (event) {

    try {

        const keyword = String(event.data.keyword ?? '');

        const categories = Array.isArray(event.data.categories)
            ? event.data.categories
            : [];

        const results = await semanticSearch(
            keyword,
            categories
        );

        self.postMessage({
            type: 'result',
            data: results
        });

    } catch (error) {

        self.postMessage({
            type: 'error',
            message: error.message
        });

    }

});