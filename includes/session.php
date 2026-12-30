<?php

require_once __DIR__ . '/../config/supabase.php';


/*
|--------------------------------------------------------------------------
| Supabase PHP Session Handler
|--------------------------------------------------------------------------
*/

class SupabaseSessionHandler implements
    SessionHandlerInterface,
    SessionUpdateTimestampHandlerInterface
{
    private string $owner;

    private ?string $lockedId = null;

    private string $lockedData = '';

    public bool $writeFailed = false;


    public function __construct()
    {
        $this->owner = bin2hex(random_bytes(16));
    }


    /*
    |--------------------------------------------------------------------------
    | Communicate with Supabase
    |--------------------------------------------------------------------------
    */

    private function request(
        string $action,
        string $id = '',
        string $data = ''
    ): array {

        $result = supabaseRequest(

            'POST',

            'rpc/manage_php_session',

            [

                'p_action' => $action,

                'p_id' => $id !== ''
                    ? hash('sha256', $id)
                    : '',

                'p_owner' => $this->owner,

                'p_data' => $data

            ]

        );

        if (
            empty($result['success']) ||
            !is_array($result['data'] ?? null)
        ) {

            throw new RuntimeException(
                'Unable to access session storage.'
            );

        }

        $response = $result['data'];

        if (
            isset($response[0]) &&
            is_array($response[0])
        ) {

            $response = $response[0];

        }

        if (empty($response['success'])) {

            throw new RuntimeException(
                'Session storage operation failed.'
            );

        }

        return $response;
    }


    /*
    |--------------------------------------------------------------------------
    | Acquire session
    |--------------------------------------------------------------------------
    */

    private function acquire(
        string $id,
        string $action
    ): bool {

        if ($this->lockedId === $id) {
            return true;
        }

        $deadline = microtime(true) + 10;

        do {

            $response = $this->request(
                $action,
                $id
            );

            $status = $response['status'] ?? '';

            if ($status === 'acquired') {

                $encodedData = (string) (
                    $response['data'] ?? ''
                );

                $decodedData = base64_decode(
                    $encodedData,
                    true
                );

                if ($decodedData === false) {

                    $this->request('release', $id);

                    throw new RuntimeException(
                        'Invalid session data.'
                    );

                }

                $this->lockedId = $id;

                $this->lockedData = $decodedData;

                return true;
            }

            if ($status === 'missing') {

                return false;

            }

            if ($status !== 'busy') {

                throw new RuntimeException(
                    'Unexpected session response.'
                );

            }

            // Wait briefly if another request is using this session.
            usleep(250000);

        } while (microtime(true) < $deadline);


        throw new RuntimeException(
            'Session is temporarily busy. Please try again.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Open session
    |--------------------------------------------------------------------------
    */

    public function open(
        string $path,
        string $name
    ): bool {

        $this->writeFailed = false;

        return true;
    }


    /*
    |--------------------------------------------------------------------------
    | Close session
    |--------------------------------------------------------------------------
    */

    public function close(): bool
    {
        try {

            if ($this->lockedId !== null) {

                $this->request(
                    'release',
                    $this->lockedId
                );

            }

            $this->lockedId = null;

            $this->lockedData = '';

            return true;

        } catch (Throwable $e) {

            error_log('Unable to release PHP session lock.');

            return false;

        }
    }


    /*
    |--------------------------------------------------------------------------
    | Validate existing session ID
    |--------------------------------------------------------------------------
    */

    public function validateId(string $id): bool
    {
        return $this->acquire(
            $id,
            'validate'
        );
    }


    /*
    |--------------------------------------------------------------------------
    | Read session information
    |--------------------------------------------------------------------------
    */

    public function read(string $id): string|false
    {
        if (!$this->acquire($id, 'read')) {

            throw new RuntimeException(
                'Unable to read PHP session.'
            );

        }

        return $this->lockedData;
    }


    /*
    |--------------------------------------------------------------------------
    | Write session information
    |--------------------------------------------------------------------------
    */

    public function write(
        string $id,
        string $data
    ): bool {

        try {

            if ($this->lockedId !== $id) {

                if (!$this->acquire($id, 'read')) {

                    throw new RuntimeException(
                        'Unable to acquire PHP session.'
                    );

                }

            }

            $this->request(

                'write',

                $id,

                base64_encode($data)

            );

            $this->lockedId = null;

            $this->lockedData = '';

            return true;

        } catch (Throwable $e) {

            $this->writeFailed = true;

            error_log('Unable to save PHP session.');

            return false;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Refresh session expiration
    |--------------------------------------------------------------------------
    */

    public function updateTimestamp(
        string $id,
        string $data
    ): bool {

        return $this->write(
            $id,
            $data
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Destroy session
    |--------------------------------------------------------------------------
    */

    public function destroy(string $id): bool
    {
        try {

            $this->request(
                'destroy',
                $id
            );

            if ($this->lockedId === $id) {

                $this->lockedId = null;

                $this->lockedData = '';

            }

            return true;

        } catch (Throwable $e) {

            error_log('Unable to destroy PHP session.');

            return false;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Clean expired sessions
    |--------------------------------------------------------------------------
    */

    public function gc(int $maxLifetime): int|false
    {
        try {

            $response = $this->request('gc');

            return (int) (
                $response['deleted'] ?? 0
            );

        } catch (Throwable $e) {

            error_log('Unable to clean expired PHP sessions.');

            return false;

        }

    }

}


/*
|--------------------------------------------------------------------------
| Start secure application session
|--------------------------------------------------------------------------
*/

if (session_status() !== PHP_SESSION_ACTIVE) {

    $isHttps = (

        getenv('VERCEL') === '1'

        ||

        (
            !empty($_SERVER['HTTPS']) &&
            $_SERVER['HTTPS'] !== 'off'
        )

        ||

        (
            ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')
            === 'https'
        )

        ||

        str_ends_with(
            strtolower($_SERVER['HTTP_HOST'] ?? ''),
            '.vercel.app'
        )

    );


    // Use a separate cookie from the previous local PHP sessions.
    session_name('APARCOSESSID');


    // Eight-hour session inactivity limit.
    ini_set('session.gc_maxlifetime', '28800');

    ini_set('session.gc_probability', '1');
    ini_set('session.gc_divisor', '100');

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_cookies', '1');
    ini_set('session.use_trans_sid', '0');

    session_set_cookie_params([

        'lifetime' => 0,

        'path' => '/',

        'domain' => '',

        'secure' => $isHttps,

        'httponly' => true,

        'samesite' => 'Lax'

    ]);


    /*
    |--------------------------------------------------------------------------
    | Register database session handler
    |--------------------------------------------------------------------------
    */

    $aparcoSessionHandler = new SupabaseSessionHandler();

    session_set_save_handler(
        $aparcoSessionHandler,
        true
    );


    /*
    |--------------------------------------------------------------------------
    | Open session
    |--------------------------------------------------------------------------
    */

    try {

        if (!session_start()) {

            throw new RuntimeException(
                'Unable to start PHP session.'
            );

        }

    } catch (Throwable $e) {

        $aparcoSessionHandler->close();

        error_log('aparcoCare session storage unavailable.');

        http_response_code(503);

        header('Retry-After: 5');

        exit(
            'The session service is temporarily unavailable. '
            . 'Please refresh the page and try again.'
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Maximum authenticated session duration
    |--------------------------------------------------------------------------
    */

    if (isset($_SESSION['user_id'])) {

        $issuedAt = (int) (
            $_SESSION['auth_issued_at'] ?? 0
        );

        // Require a fresh login after 24 hours.
        if (
            $issuedAt <= 0 ||
            time() - $issuedAt >= 86400
        ) {

            $_SESSION = [];

            if (!session_regenerate_id(true)) {

                http_response_code(503);

                exit(
                    'Unable to renew the session. '
                    . 'Please try again.'
                );

            }

        }

    }

}

header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');