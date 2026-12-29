/*
|--------------------------------------------------------------------------
| Server-Side Gemini Semantic Search
|--------------------------------------------------------------------------
*/

self.addEventListener('message', async function (event) {

    const keyword = String(
        event.data.keyword ?? ''
    ).trim();

    let timeoutId = null;

    try {

        /*
        |--------------------------------------------------------------------------
        | Validate Search Input
        |--------------------------------------------------------------------------
        */

        if (keyword === '') {

            throw new Error(
                'Please enter a search keyword.'
            );

        }

        /*
        |--------------------------------------------------------------------------
        | Display Search Progress
        |--------------------------------------------------------------------------
        */

        self.postMessage({
            type: 'progress',
            message: 'Analysing search meaning using Gemini...'
        });


        /*
        |--------------------------------------------------------------------------
        | Request Timeout
        |--------------------------------------------------------------------------
        */

        const controller = new AbortController();

        timeoutId = setTimeout(function () {

            controller.abort();

        }, 30000);


        /*
        |--------------------------------------------------------------------------
        | Send Search Request to PHP
        |--------------------------------------------------------------------------
        */

        const response = await fetch(
            '/admin/complaints/semantic_search.php',
            {
                method: 'POST',

                credentials: 'same-origin',

                cache: 'no-store',

                headers: {

                    'Content-Type': 'application/json',

                    'Accept': 'application/json'

                },

                body: JSON.stringify({
                    keyword: keyword
                }),

                signal: controller.signal
            }
        );


        /*
        |--------------------------------------------------------------------------
        | Check Authentication Redirect
        |--------------------------------------------------------------------------
        */

        if (response.redirected) {

            throw new Error(
                'Your session may have expired. Please log in again.'
            );

        }


        /*
        |--------------------------------------------------------------------------
        | Retrieve API Results
        |--------------------------------------------------------------------------
        */

        const result = await response.json();

        if (!response.ok || !result.success) {

            throw new Error(
                result.message || 'Semantic search failed.'
            );

        }

        const matchedCategories = Array.isArray(result.data)
            ? result.data
            : [];


        /*
        |--------------------------------------------------------------------------
        | Return Related Categories
        |--------------------------------------------------------------------------
        */

        self.postMessage({

            type: 'result',

            data: matchedCategories

        });

    } catch (error) {

        const message = error.name === 'AbortError'
            ? 'Semantic search timed out. Please try again.'
            : error.message;

        self.postMessage({

            type: 'error',

            message: message

        });

    } finally {

        if (timeoutId !== null) {

            clearTimeout(timeoutId);

        }

    }

});