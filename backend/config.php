<?php
// Enforce production security: Never expose PHP errors, file paths, or DB traces to public visitors
ini_set('display_errors', '0');
ini_set('display_startup_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);

// Load environment variables from the .env file (checks backend/ first, then the root directory)
(static function () {
    $envPath = file_exists(__DIR__ . '/.env') ? __DIR__ . '/.env' : __DIR__ . '/../.env';
    if (!file_exists($envPath)) {
        return;
    }

    $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if (empty($line) || strpos($line, '#') === 0) {
            continue;
        }

        $parts = explode('=', $line, 2);
        if (count($parts) === 2) {
            $key = trim($parts[0]);
            $val = trim($parts[1]);

            // Remove outer quotes if present
            if (
                strlen($val) >= 2 &&
                (($val[0] === '"' && $val[strlen($val) - 1] === '"') ||
                    ($val[0] === "'" && $val[strlen($val) - 1] === "'"))
            ) {
                $val = substr($val, 1, -1);
            }

            putenv("$key=$val");
            $_ENV[$key] = $val;
            $_SERVER[$key] = $val;
        }
    }
})();

/**
 * omgGetEnv()
 * Robust environment variable resolver for Hostinger, LiteSpeed, Apache, and CLI.
 * Hostinger hPanel injects variables configured under "Environment variables" into
 * the web server request environment, primarily accessible via $_SERVER or $_ENV.
 */
if (!function_exists('omgGetEnv')) {
    function omgGetEnv(string $key, string $default = ''): string
    {
        // 1. Direct $_SERVER lookup (primary on Hostinger / LiteSpeed / FastCGI)
        if (isset($_SERVER[$key]) && (string)$_SERVER[$key] !== '') {
            return (string)$_SERVER[$key];
        }

        // 2. Direct $_ENV lookup
        if (isset($_ENV[$key]) && (string)$_ENV[$key] !== '') {
            return (string)$_ENV[$key];
        }

        // 3. getenv()
        $val = getenv($key);
        if ($val !== false && (string)$val !== '') {
            return (string)$val;
        }

        // 4. apache_getenv() if module loaded
        if (function_exists('apache_getenv')) {
            $aVal = @apache_getenv($key);
            if ($aVal !== false && (string)$aVal !== '') {
                return (string)$aVal;
            }
        }

        // 5. Case-insensitive lookup (e.g. cashfree_app_id vs CASHFREE_APP_ID)
        $upper = strtoupper($key);
        if (isset($_SERVER[$upper]) && (string)$_SERVER[$upper] !== '') {
            return (string)$_SERVER[$upper];
        }
        if (isset($_ENV[$upper]) && (string)$_ENV[$upper] !== '') {
            return (string)$_ENV[$upper];
        }

        $lower = strtolower($key);
        if (isset($_SERVER[$lower]) && (string)$_SERVER[$lower] !== '') {
            return (string)$_SERVER[$lower];
        }
        if (isset($_ENV[$lower]) && (string)$_ENV[$lower] !== '') {
            return (string)$_ENV[$lower];
        }

        return $default;
    }
}

date_default_timezone_set('Asia/Kolkata');

if (session_status() === PHP_SESSION_NONE) {
    $isHttps = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ||
        (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && $_SERVER['HTTP_X_FORWARDED_PROTO'] === 'https');
    @session_set_cookie_params([
        'lifetime' => 3600, // 1 hour
        'path' => '/',
        'domain' => '',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => $isHttps ? 'None' : 'Lax'
    ]);
    session_start();
}

// ═══════════════════════════════════════════════════════════════════════════
// DUAL IMAGE STORAGE SETUP
// ═══════════════════════════════════════════════════════════════════════════
//
//  PERMANENT STORAGE  →  domains/omgproductsimages/
//    Sits 3 directory levels above backend/ on Hostinger:
//    backend/ → public_html/ → domain-folder/ → domains/omgproductsimages/
//    Never wiped by GitHub redeployments — acts as the authoritative backup.
//
//  WEB-ACCESSIBLE COPY  →  public_html/backend/uploads/
//    Served directly at  https://<host>/backend/uploads/<filename>
//    Automatically restored from permanent storage after every fresh deploy.
//
// ═══════════════════════════════════════════════════════════════════════════

// Resolve absolute disk paths
define('OMG_PRIMARY_DIR', dirname(dirname(dirname(__DIR__))) . '/omgproductsimages/');
define('OMG_SECONDARY_DIR', __DIR__ . '/uploads/');
define('OMG_IMG_URL_PATH', '/backend/uploads/');   // web path prefix for image URLs

// Ensure both directories exist
if (!is_dir(OMG_PRIMARY_DIR)) {
    @mkdir(OMG_PRIMARY_DIR, 0755, true);
}
if (!is_dir(OMG_SECONDARY_DIR)) {
    @mkdir(OMG_SECONDARY_DIR, 0755, true);
}

/**
 * syncImagesToBackendUploads()
 *
 * Restores backend/uploads/ from the permanent store (domains/omgproductsimages/)
 * when the uploads folder is found empty — which happens after a GitHub redeploy
 * wipes public_html.
 *
 * Logic:
 *  1. Verify permanent storage exists.
 *  2. Create backend/uploads/ if missing.
 *  3. Read both directories with scandir().
 *  4. If uploads/ already has image files → no-op (fast return).
 *  5. Otherwise copy every image from permanent store that is not yet in uploads/.
 *  6. Never delete anything from the permanent store.
 *
 * @return void
 */
function syncImagesToBackendUploads(): void
{
    $primaryDir = OMG_PRIMARY_DIR;
    $secondaryDir = OMG_SECONDARY_DIR;

    // ── 1. Permanent store must exist ────────────────────────────────────
    if (!is_dir($primaryDir))
        return;

    // ── 2. Create uploads/ if absent ─────────────────────────────────────
    if (!is_dir($secondaryDir)) {
        if (!mkdir($secondaryDir, 0755, true)) {
            error_log('[OMG Sync] Cannot create backend/uploads/. Check server permissions.');
            return;
        }
    }

    $allowedExts = ['jpg', 'jpeg', 'png', 'webp'];

    // ── 3. Scan secondary with scandir() ─────────────────────────────────
    $secondaryEntries = scandir($secondaryDir);
    $secondaryImages = [];
    foreach ($secondaryEntries as $entry) {
        $ext = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
        if (in_array($ext, $allowedExts, true)) {
            $secondaryImages[$entry] = true;   // keyed for O(1) existence check
        }
    }

    // ── 4. No-op if uploads/ already has image files ──────────────────────
    if (!empty($secondaryImages))
        return;

    // ── 5. Scan permanent store and copy every missing image ──────────────
    $primaryEntries = scandir($primaryDir);
    $copied = 0;
    $failed = 0;

    foreach ($primaryEntries as $filename) {
        if ($filename === '.' || $filename === '..')
            continue;

        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        if (!in_array($ext, $allowedExts, true))
            continue;

        // ── 6. Skip if already exists in secondary ────────────────────────
        if (isset($secondaryImages[$filename]))
            continue;

        $src = $primaryDir . $filename;
        $dst = $secondaryDir . $filename;

        if (!is_file($src))
            continue;

        if (copy($src, $dst)) {
            $copied++;
        } else {
            $failed++;
            error_log('[OMG Sync] Failed to copy "' . $filename . '" to backend/uploads/');
        }
    }

    if ($copied > 0 || $failed > 0) {
        error_log('[OMG Sync] Sync complete — copied: ' . $copied . ', failed: ' . $failed);
    }
}

// Run on every PHP startup — no-op when uploads/ already has images (< 1 ms)
syncImagesToBackendUploads();


// NOTE: Session expiry is enforced authoritatively by authenticate() via user_sessions.expires_at.
// The PHP-session-based inactivity check has been removed to prevent it from destroying the
// PHP session before authenticate() runs, which caused race conditions on every request.


// Handle CORS dynamically
$allowedOriginsStr = getenv('ALLOWED_ORIGINS') !== false ? getenv('ALLOWED_ORIGINS') : (isset($_ENV['ALLOWED_ORIGINS']) ? $_ENV['ALLOWED_ORIGINS'] : '');
if (!empty($allowedOriginsStr)) {
    $allowedOrigins = array_map('trim', explode(',', $allowedOriginsStr));
} else {
    $allowedOrigins = [
        'http://localhost:5173',
        'http://localhost:5174',
        'http://localhost:3000',
        'http://localhost:8000'
    ];
}

// Automatically include configured BASE_URL / SITE_URL in allowed origins if set
$configuredBaseUrl = getenv('BASE_URL') ?: (getenv('VITE_SITE_URL') ?: getenv('VITE_BACKEND_URL'));
if ($configuredBaseUrl && !in_array($configuredBaseUrl, $allowedOrigins)) {
    $allowedOrigins[] = rtrim($configuredBaseUrl, '/');
}

$origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';

if (in_array($origin, $allowedOrigins)) {
    header("Access-Control-Allow-Origin: " . $origin);
    header("Access-Control-Allow-Credentials: true");
}

header("Access-Control-Allow-Methods: GET, POST, OPTIONS, PUT, DELETE");
header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");

if ($_SERVER['REQUEST_METHOD'] == 'OPTIONS') {
    http_response_code(200);
    exit();
}

class Database
{
    private $host;
    private $db_name;
    private $username;
    private $password;
    private $conn;

    public function __construct()
    {
        $this->host = omgGetEnv('DB_HOST', 'localhost');
        $this->db_name = omgGetEnv('DB_NAME', 'omg_db');
        $this->username = omgGetEnv('DB_USER', 'root');
        $this->password = omgGetEnv('DB_PASS', '');
    }

    public function getConnection()
    {
        $this->conn = null;
        try {
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            ];
            if (defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
                $options[PDO::MYSQL_ATTR_INIT_COMMAND] = "SET time_zone = '+05:30'";
            }

            $this->conn = new PDO(
                "mysql:host=" . $this->host . ";dbname=" . $this->db_name . ";charset=utf8mb4",
                $this->username,
                $this->password,
                $options
            );

            if (!defined('PDO::MYSQL_ATTR_INIT_COMMAND')) {
                $this->conn->exec("SET time_zone = '+05:30'");
            }
        } catch (PDOException $exception) {
            error_log("Connection error: " . $exception->getMessage());
            return null;
        }
        return $this->conn;
    }
}

// Ensure Surprise Experience Builder & Pincode Tables Exist with Default Seed Data
function ensureSurpriseTablesExist($db)
{
    $lockFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'omg_surprise_tables_v1.lock';
    if (file_exists($lockFile)) {
        return;
    }

    try {
        // 1. Base Experiences Table
        $db->exec("CREATE TABLE IF NOT EXISTS `surprise_experiences` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `title` VARCHAR(255) NOT NULL,
            `subtitle` VARCHAR(255),
            `description` TEXT,
            `badge` VARCHAR(100),
            `base_price` DECIMAL(10,2) NOT NULL,
            `image` VARCHAR(255) NOT NULL,
            `features` TEXT,
            `display_order` INT DEFAULT 0,
            `is_active` TINYINT(1) DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Seed base experiences if empty
        $stmt = $db->query("SELECT COUNT(*) as cnt FROM `surprise_experiences`");
        if ($stmt->fetch(PDO::FETCH_ASSOC)['cnt'] == 0) {
            $db->exec("INSERT INTO `surprise_experiences` (`title`, `subtitle`, `description`, `badge`, `base_price`, `image`, `features`, `display_order`, `is_active`) VALUES
            ('Romantic Rooftop Candlelight Surprise', 'Intimate 2-person candlelight dining under the stars', 'Transform any private terrace or rooftop into a fairytale setting with hundreds of flickering candles, plush cushions, live acoustic music, and gourmet dining.', 'Most Popular', 14999.00, 'https://miaoda-site-img.s3cdn.medo.dev/images/KLing_0d1f5bf9-c3e6-4678-b943-f496a294145d.jpg', '[\"2-Hour Private Setup\", \"Custom Candle Pathway\", \"Fresh Rose Petal Carpet\", \"Luxury Velvet Seating\", \"Personal Experience Coordinator\"]', 1, 1),
            ('Luxury Private Yacht & Lake Escape', 'Exclusive floating celebration on serene waters', 'Sail into luxury with a private decorated yacht or boat setup featuring premium floral garlands, chilled mocktails/beverages, and panoramic sunset views.', 'Bestseller', 24999.00, 'https://miaoda-site-img.s3cdn.medo.dev/images/KLing_71ed4da9-9ce1-4430-b4a5-15e4fbfc8ba3.jpg', '[\"Private Deck Access\", \"Gourmet Refreshments\", \"Sunset Floral Decor\", \"Dedicated Photographer Onboard\", \"Custom Message Canopy\"]', 2, 1),
            ('Bespoke Garden Fairy Canopy', 'Enchanted botanical setup with golden lights', 'A magical outdoor or backyard transformation featuring a glowing fairy-light canopy, exotic orchid arrangements, and a personalized milestone photo gallery.', 'Top Rated', 18499.00, 'https://miaoda-site-img.s3cdn.medo.dev/images/KLing_14558096-74be-4c1a-a8a2-e0334e6050d9.jpg', '[\"Fairy-Light Archway\", \"Exotic Floral Installations\", \"Milestone Photo Gallery\", \"Ambient Background Music\", \"Personalized Gift Box Included\"]', 3, 1),
            ('Private Cinema & Midnight Serenade', 'Exclusive theater setup for intimate screenings', 'Book a private screening room complete with popcorn bar, custom video tribute on the big screen, and a surprise midnight acoustic guitarist.', 'Most Romantic', 21999.00, 'https://miaoda-site-img.s3cdn.medo.dev/images/KLing_66ade087-5eac-4fb3-83db-431e8df6b554.jpg', '[\"Private Screen Room\", \"Custom Video Tribute Playback\", \"Gourmet Snack & Beverage Bar\", \"Live Guitarist Serenade\", \"Red Carpet Entrance\"]', 4, 1);");
        }

        // 2. Upgrades Table
        $db->exec("CREATE TABLE IF NOT EXISTS `surprise_upgrades` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `name` VARCHAR(255) NOT NULL,
            `description` TEXT,
            `icon` VARCHAR(100) DEFAULT 'Sparkles',
            `image` VARCHAR(255),
            `price` DECIMAL(10,2) NOT NULL,
            `display_order` INT DEFAULT 0,
            `is_active` TINYINT(1) DEFAULT 1,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Seed upgrades if empty
        $stmt = $db->query("SELECT COUNT(*) as cnt FROM `surprise_upgrades`");
        if ($stmt->fetch(PDO::FETCH_ASSOC)['cnt'] == 0) {
            $db->exec("INSERT INTO `surprise_upgrades` (`name`, `description`, `icon`, `price`, `display_order`, `is_active`) VALUES
            ('Live Acoustic Guitarist', '30 minutes of personalized live serenades of favorite romantic tunes.', 'Music', 3500.00, 1, 1),
            ('Professional Photographer', '1 hour dedicated shoot with 20 edited high-res digital photographs.', 'Camera', 4500.00, 2, 1),
            ('Luxury Hampers & Keepsake Box', 'Handcrafted wooden memory chest filled with chocolates, floral scents & greeting scroll.', 'Gift', 5000.00, 3, 1),
            ('Cold Fire Sparklers & Pyro Entry', '4 cold-fire sparkler fountains triggered upon grand entry.', 'Sparkles', 2500.00, 4, 1),
            ('Heart Balloon Canopy', '100 helium heart balloons with hanging memory cards.', 'Heart', 3000.00, 5, 1);");
        }

        // Safely add missing columns to surprise_experiences table
        try {
            $expCols = $db->query("SHOW COLUMNS FROM `surprise_experiences`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('images', $expCols)) {
                @$db->exec("ALTER TABLE `surprise_experiences` ADD COLUMN `images` LONGTEXT NULL AFTER `image`");
            }
        } catch (Exception $alterEx) {
            error_log("Notice in ALTER TABLE surprise_experiences: " . $alterEx->getMessage());
        }
        @file_put_contents($lockFile, date('c'));
    } catch (Exception $e) {
        error_log("Error in ensureSurpriseTablesExist: " . $e->getMessage());
    }
}

function ensureAuthTablesExist($db)
{
    try {
        // 1. Users Table
        $db->exec("CREATE TABLE IF NOT EXISTS `users` (
            `id` CHAR(36) PRIMARY KEY,
            `email` VARCHAR(191) UNIQUE NOT NULL,
            `password_hash` VARCHAR(255) NOT NULL,
            `is_verified` TINYINT(1) DEFAULT 0,
            `is_guest` TINYINT(1) NOT NULL DEFAULT 0,
            `otp_code` VARCHAR(6),
            `otp_expiry` DATETIME,
            `current_session_id` VARCHAR(255) NULL,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // 1b. User Sessions Table (tracks per-account active sessions with 1-hour expiry)
        $db->exec("CREATE TABLE IF NOT EXISTS `user_sessions` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `user_id` CHAR(36) NOT NULL,
            `session_token` VARCHAR(255) NOT NULL UNIQUE,
            `status` ENUM('active','invalidated','expired') NOT NULL DEFAULT 'active',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            `expires_at` DATETIME NOT NULL,
            INDEX `idx_user_sessions_token` (`session_token`),
            INDEX `idx_user_sessions_user_status` (`user_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Safely add missing columns to users table
        try {
            $userCols = $db->query("SHOW COLUMNS FROM `users`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('current_session_id', $userCols)) {
                @$db->exec("ALTER TABLE `users` ADD COLUMN `current_session_id` VARCHAR(255) NULL");
            }
            if (!in_array('is_guest', $userCols)) {
                @$db->exec("ALTER TABLE `users` ADD COLUMN `is_guest` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_verified`");
            }
        } catch (Exception $alterEx) {
            error_log("Notice in ALTER TABLE users: " . $alterEx->getMessage());
        }

        // 2. Admin Users Table
        $db->exec("CREATE TABLE IF NOT EXISTS `admin_users` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `username` VARCHAR(100) UNIQUE NOT NULL,
            `password` VARCHAR(255) NOT NULL,
            `email` VARCHAR(191) UNIQUE,
            `is_main_admin` TINYINT(1) DEFAULT 0,
            `otp_code` VARCHAR(6),
            `otp_expiry` DATETIME,
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");

        // Safely add missing columns if table already exists
        try {
            $cols = $db->query("SHOW COLUMNS FROM `admin_users`")->fetchAll(PDO::FETCH_COLUMN);
            if (!in_array('name', $cols)) {
                @$db->exec("ALTER TABLE `admin_users` ADD COLUMN `name` VARCHAR(255) AFTER `username`");
            }
            if (!in_array('email', $cols)) {
                @$db->exec("ALTER TABLE `admin_users` ADD COLUMN `email` VARCHAR(191) UNIQUE AFTER `password`");
            }
            if (!in_array('otp_code', $cols)) {
                @$db->exec("ALTER TABLE `admin_users` ADD COLUMN `otp_code` VARCHAR(6) AFTER `is_main_admin`");
            }
            if (!in_array('otp_expiry', $cols)) {
                @$db->exec("ALTER TABLE `admin_users` ADD COLUMN `otp_expiry` DATETIME AFTER `otp_code`");
            }
        } catch (Exception $alterEx) {
            error_log("Notice in ALTER TABLE admin_users: " . $alterEx->getMessage());
        }

        // Seed main_admin if empty
        $stmt = $db->query("SELECT COUNT(*) as cnt FROM `admin_users`");
        if ($stmt && $stmt->fetch(PDO::FETCH_ASSOC)['cnt'] == 0) {
            $hash = password_hash('admin123', PASSWORD_DEFAULT);
            @$db->exec("INSERT INTO `admin_users` (`username`, `password`, `email`, `is_main_admin`) VALUES ('main_admin', '$hash', 'admin@ohmygudness.in', 1)");
        }

        // 3. Auth Rate Limits Table (protects OTP and registration from bot floods)
        $db->exec("CREATE TABLE IF NOT EXISTS `auth_rate_limits` (
            `id` BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            `ip_address` VARCHAR(45) NOT NULL,
            `action` VARCHAR(50) NOT NULL,
            `hits` INT DEFAULT 1,
            `first_attempt` DATETIME NOT NULL,
            `last_attempt` DATETIME NOT NULL,
            INDEX `idx_ip_action` (`ip_address`, `action`, `last_attempt`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;");
    } catch (Exception $e) {
        error_log("Error in ensureAuthTablesExist: " . $e->getMessage());
    }
}

// Extract Bearer token from headers
function getBearerToken()
{
    $headers = null;
    if (isset($_SERVER['Authorization'])) {
        $headers = trim($_SERVER['Authorization']);
    } else if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $headers = trim($_SERVER['HTTP_AUTHORIZATION']);
    } else if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $headers = trim($_SERVER['REDIRECT_HTTP_AUTHORIZATION']);
    } else if (function_exists('apache_request_headers')) {
        $requestHeaders = apache_request_headers();
        $requestHeaders = array_combine(array_map('ucwords', array_keys($requestHeaders)), array_values($requestHeaders));
        if (isset($requestHeaders['Authorization'])) {
            $headers = trim($requestHeaders['Authorization']);
        }
    }
    if (!empty($headers)) {
        if (preg_match('/Bearer\s(\S+)/i', $headers, $matches)) {
            return $matches[1];
        }
    }
    return null;
}

/**
 * authenticate()
 *
 * Validates the Bearer token / session token against the user_sessions table.
 *
 * Returns:  $userId (string) on success
 * Exits with 401 JSON on failure:
 *   - reason "expired"          → normal 1-hour session expiry
 *   - reason "concurrent_login" → same account logged in on another device
 *   - reason "unauthorized"     → no token / no session provided
 */
function authenticate()
{
    $token = getBearerToken();
    $userId = $_SESSION['user_id'] ?? null;
    $sessionToken = $_SESSION['session_token'] ?? null;

    $activeToken = $token ?: $sessionToken;

    // If no token or session ID provided at all -> simple unauthenticated response
    if (empty($activeToken) && empty($userId)) {
        http_response_code(401);
        echo json_encode([
            "message" => "Unauthorized - Please log in.",
            "reason" => "unauthorized",
            "single_session_logged_out" => false
        ]);
        exit();
    }

    $database = new Database();
    $db = $database->getConnection();

    if ($db && !empty($activeToken)) {
        // Query user_sessions table for the session token.
        // Wrapped in try-catch: if the table doesn't exist yet (fresh deployment,
        // first request hitting orders/wishlist/profile before auth.php runs
        // ensureAuthTablesExist), the PDOException is caught and we fall through
        // to the legacy current_session_id check rather than returning a 500.
        $session = false;
        try {
            $stmt = $db->prepare(
                "SELECT us.user_id, us.status, us.expires_at, u.is_verified
                 FROM user_sessions us
                 JOIN users u ON u.id = us.user_id
                 WHERE us.session_token = :token
                 LIMIT 1"
            );
            $stmt->execute([':token' => $activeToken]);
            $session = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $sessionEx) {
            // Table might not exist yet — ensureAuthTablesExist() will create it
            // on the next auth.php call. Fall through to legacy check.
            error_log('[OMG Auth] user_sessions query failed: ' . $sessionEx->getMessage());
            $session = false;
        }

        if ($session) {
            if ((int)$session['is_verified'] !== 1) {
                // Account not verified
                http_response_code(401);
                echo json_encode([
                    "message" => "Unauthorized - Please log in.",
                    "reason" => "unauthorized",
                    "single_session_logged_out" => false
                ]);
                exit();
            }

            // Check if session has expired (1-hour TTL)
            if ($session['status'] === 'expired' || (new DateTime() > new DateTime($session['expires_at']))) {
                // Mark as expired in DB if not already
                if ($session['status'] !== 'expired') {
                    $up = $db->prepare("UPDATE user_sessions SET status = 'expired' WHERE session_token = :token");
                    $up->execute([':token' => $activeToken]);
                }
                // Clear PHP session
                $_SESSION = array();
                @session_unset();
                @session_destroy();

                http_response_code(401);
                echo json_encode([
                    "message" => "Your session has expired. Please log in again.",
                    "reason" => "expired",
                    "single_session_logged_out" => false
                ]);
                exit();
            }

            // Check if session was invalidated (same account logged in elsewhere)
            if ($session['status'] === 'invalidated') {
                $_SESSION = array();
                @session_unset();
                @session_destroy();

                http_response_code(401);
                echo json_encode([
                    "message" => "Your account has been logged in on another device. Please log in again.",
                    "reason" => "concurrent_login",
                    "single_session_logged_out" => true
                ]);
                exit();
            }

            // Session is active and valid
            if ($session['status'] === 'active') {
                $foundUserId = $session['user_id'];
                // Sync PHP session
                $_SESSION['user_id'] = $foundUserId;
                $_SESSION['session_token'] = $activeToken;
                $_SESSION['user_last_activity'] = time();
                return $foundUserId;
            }
        }

        // Token not found in user_sessions — fall back to legacy current_session_id check
        // (for backward compatibility during transition)
        if (!empty($activeToken)) {
            $legacyStmt = $db->prepare(
                "SELECT id, current_session_id FROM users WHERE current_session_id = :token AND is_verified = 1"
            );
            $legacyStmt->execute([':token' => $activeToken]);
            $legacyUser = $legacyStmt->fetch(PDO::FETCH_ASSOC);
            if ($legacyUser && $legacyUser['current_session_id'] === $activeToken) {
                // Migrate session to user_sessions table
                $expiresAt = date('Y-m-d H:i:s', time() + 3600);
                $migrateStmt = $db->prepare(
                    "INSERT IGNORE INTO user_sessions (user_id, session_token, status, expires_at)
                     VALUES (:uid, :tok, 'active', :exp)"
                );
                $migrateStmt->execute([
                    ':uid' => $legacyUser['id'],
                    ':tok' => $activeToken,
                    ':exp' => $expiresAt
                ]);
                $_SESSION['user_id'] = $legacyUser['id'];
                $_SESSION['session_token'] = $activeToken;
                $_SESSION['user_last_activity'] = time();
                return $legacyUser['id'];
            }
        }
    }

    // Token or session provided but failed all validation —
    // treat as unauthorized (unknown/missing token), NOT as concurrent login.
    // Sending concurrent_login here would incorrectly fire the
    // "logged in on another device" event for genuine unknown tokens.
    http_response_code(401);
    echo json_encode([
        "message" => "Unauthorized - Please log in.",
        "reason" => "unauthorized",
        "single_session_logged_out" => false
    ]);
    exit();
}

/**
 * Get Cashfree Configuration
 */
/**
 * Get Cashfree Configuration
 * Seamlessly resolves CASHFREE_APP_ID, CASHFREE_SECRET_KEY, and CASHFREE_ENV
 * from Hostinger's Environment Variables panel, $_SERVER, $_ENV, or getenv().
 */
function getCashfreeConfig()
{
    $appId = trim(omgGetEnv('CASHFREE_APP_ID'));
    $secretKey = trim(omgGetEnv('CASHFREE_SECRET_KEY'));
    $envSetting = strtolower(trim(omgGetEnv('CASHFREE_ENV')));

    // Determine environment (production vs sandbox):
    if ($envSetting === 'production' || $envSetting === 'prod') {
        $isProd = true;
    } elseif ($envSetting === 'sandbox' || $envSetting === 'test') {
        $isProd = false;
    } else {
        // Auto-detect based on App ID prefix:
        // Cashfree sandbox App IDs start with 'TEST' (e.g. TEST1029384...)
        $isProd = !empty($appId) && strpos(strtoupper($appId), 'TEST') !== 0;
    }

    return [
        'app_id' => $appId,
        'secret_key' => $secretKey,
        'env' => $isProd ? 'production' : 'sandbox',
        'api_version' => '2023-08-01',
        'base_url' => $isProd ? 'https://api.cashfree.com/pg' : 'https://sandbox.cashfree.com/pg'
    ];
}
?>