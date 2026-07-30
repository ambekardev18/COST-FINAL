<?php
declare(strict_types=1);

// ══════════════════════════════════════════════════════════════
//  NUV Cost Management — Security Layer
//  Covers: HTTPS, Security Headers, WAF, XSS, Password Policy,
//          RBAC, Session Hardening
// ══════════════════════════════════════════════════════════════


// ── 1. HTTPS Enforcement ──────────────────────────────────────
// Set to true in production once SSL certificate is installed.
defined('FORCE_HTTPS') || define('FORCE_HTTPS', false);

if (FORCE_HTTPS && (empty($_SERVER['HTTPS']) || $_SERVER['HTTPS'] !== 'on')) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
    exit;
}


// ── 2. Session Hardening ──────────────────────────────────────
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.cookie_httponly',  '1');   // JS cannot access cookie
    ini_set('session.cookie_samesite',  'Strict');
    ini_set('session.use_strict_mode',  '1');   // reject unrecognised session IDs
    ini_set('session.use_only_cookies', '1');   // no session ID in URL
    ini_set('session.gc_maxlifetime',   '3600'); // 1-hour idle timeout
    if (FORCE_HTTPS) {
        ini_set('session.cookie_secure', '1');  // HTTPS-only cookie
    }
}


// ── 3. Security Headers ───────────────────────────────────────
if (!headers_sent()) {

    // Prevent clickjacking
    header('X-Frame-Options: SAMEORIGIN');

    // Prevent MIME-type sniffing
    header('X-Content-Type-Options: nosniff');

    // Legacy XSS filter (IE/old Chrome)
    header('X-XSS-Protection: 1; mode=block');

    // Limit referrer information
    header('Referrer-Policy: strict-origin-when-cross-origin');

    // Disable sensitive browser APIs
    header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=(), usb=()');

    // Remove server fingerprinting headers
    header_remove('X-Powered-By');
    header_remove('Server');

    // HSTS — only sent over real HTTPS
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
    }

    // Content Security Policy
    // Allows all CDNs used by the app (Bootstrap, FA, DataTables, Chart.js, SweetAlert2, jQuery)
    $cspDirectives = [
        "default-src 'self'",
        "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://code.jquery.com https://cdn.datatables.net https://cdnjs.cloudflare.com",
        "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdn.datatables.net https://cdnjs.cloudflare.com",
        "img-src 'self' data: https://ui-avatars.com",
        "font-src 'self' https://cdnjs.cloudflare.com https://cdn.jsdelivr.net",
        "connect-src 'self'",
        "frame-ancestors 'self'",
        "base-uri 'self'",
        "form-action 'self'",
        "object-src 'none'",
    ];
    header('Content-Security-Policy: ' . implode('; ', $cspDirectives));
}


// ── 4. Web Application Firewall (WAF) ─────────────────────────
final class WAF
{
    // Patterns that indicate SQL injection attempts
    private static array $sqlPatterns = [
        '/\bunion\b.{0,50}\bselect\b/i',
        '/\bselect\b.{0,50}\bfrom\b/i',
        '/\bdrop\b.{0,20}\b(table|database)\b/i',
        '/\binsert\b.{0,20}\binto\b/i',
        '/\bdelete\b.{0,20}\bfrom\b/i',
        '/\bupdate\b.{0,30}\bset\b/i',
        '/\bexec(\s|\()+/i',
        '/\b(xp_|sp_)\w+/i',
        '/;.{0,20}(drop|truncate|delete|insert|update)\b/i',
        "/'.*(or|and).+('|=)/i",
        '/\bsleep\s*\(\s*\d+\s*\)/i',
        '/\bbenchmark\s*\(/i',
    ];

    // Patterns that indicate XSS attempts
    private static array $xssPatterns = [
        '/<script\b[^>]*>/i',
        '/javascript\s*:/i',
        '/on(load|error|click|mouse\w+|key\w+|focus|blur|submit)\s*=/i',
        '/<\s*(iframe|object|embed|applet|form)\b/i',
        '/eval\s*\(/i',
        '/document\.(cookie|write|location)/i',
        '/window\.(location|open)\s*[=(]/i',
        '/\bvbscript\s*:/i',
        '/data\s*:\s*text\s*\/\s*(html|javascript)/i',
    ];

    private static function getIp(): string
    {
        foreach (['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                return trim(explode(',', $_SERVER[$key])[0]);
            }
        }
        return '0.0.0.0';
    }

    private static function block(string $type, string $key, string $value): never
    {
        $ip = self::getIp();
        error_log("[WAF] $type blocked | IP: $ip | Key: $key | Value: " . substr($value, 0, 100));

        // Log to event_logs if DB + EventLogger are available
        if (class_exists('EventLogger') && class_exists('Database')) {
            try {
                EventLogger::log(
                    'security',
                    "WAF $type Blocked",
                    'waf',
                    "Blocked $type attempt. Key: $key | IP: $ip",
                    'blocked',
                    'high',
                    90
                );
            } catch (Throwable) {}
        }

        http_response_code(400);
        exit('<h3 style="font-family:sans-serif;color:#c00;padding:2rem">400 — Bad Request</h3>');
    }

    public static function scanValue(string $key, mixed $value): void
    {
        if (!is_string($value) || $value === '') return;

        foreach (self::$sqlPatterns as $pattern) {
            if (preg_match($pattern, $value)) {
                self::block('SQL Injection', $key, $value);
            }
        }
        foreach (self::$xssPatterns as $pattern) {
            if (preg_match($pattern, $value)) {
                self::block('XSS', $key, $value);
            }
        }
    }

    public static function scanRequest(): void
    {
        // Scan GET and POST (skip file uploads)
        $inputs = array_merge($_GET, $_POST);
        array_walk_recursive($inputs, function (mixed $value, string $key) {
            self::scanValue($key, $value);
        });
    }
}

WAF::scanRequest();


// ── 5. Strong Password Policy ─────────────────────────────────
final class PasswordPolicy
{
    public const MIN_LENGTH     = 8;
    public const REQUIRE_UPPER  = true;
    public const REQUIRE_LOWER  = true;
    public const REQUIRE_DIGIT  = true;
    public const REQUIRE_SPECIAL = true;

    /**
     * Returns array of error messages; empty array = password is strong.
     */
    public static function validate(string $password): array
    {
        $errors = [];
        if (strlen($password) < self::MIN_LENGTH) {
            $errors[] = 'Minimum ' . self::MIN_LENGTH . ' characters required.';
        }
        if (self::REQUIRE_UPPER && !preg_match('/[A-Z]/', $password)) {
            $errors[] = 'At least one uppercase letter (A–Z) required.';
        }
        if (self::REQUIRE_LOWER && !preg_match('/[a-z]/', $password)) {
            $errors[] = 'At least one lowercase letter (a–z) required.';
        }
        if (self::REQUIRE_DIGIT && !preg_match('/[0-9]/', $password)) {
            $errors[] = 'At least one digit (0–9) required.';
        }
        if (self::REQUIRE_SPECIAL && !preg_match('/[\W_]/', $password)) {
            $errors[] = 'At least one special character (!@#$%^&* etc.) required.';
        }
        return $errors;
    }

    public static function isStrong(string $password): bool
    {
        return empty(self::validate($password));
    }

    /** Hash a new password with bcrypt (use when creating/changing passwords). */
    public static function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    }

    /** Verify a plain password against a bcrypt hash. */
    public static function verify(string $password, string $hash): bool
    {
        return password_verify($password, $hash);
    }
}


// ── 6. Role-Based Access Control (RBAC) ──────────────────────
final class RBAC
{
    /**
     * Define which modules each role can access.
     * '*' means all modules.
     */
    private static array $permissions = [
        'admin' => ['*'],
        'manager' => [
            'dashboard',
            'school', 'program', 'program_batch',
            'admission_year', 'finance_year',
            'expense_group', 'expense_head', 'expenses',
            'expense_university', 'expense_school', 'expense_program',
            'area_bifurcation',
            'report_per_student',
        ],
        'viewer' => [
            'dashboard',
            'report_per_student',
        ],
    ];

    public static function getRole(): string
    {
        return $_SESSION['user_role'] ?? 'viewer';
    }

    public static function hasPermission(string $module): bool
    {
        $allowed = self::$permissions[self::getRole()] ?? [];
        return in_array('*', $allowed, true) || in_array($module, $allowed, true);
    }

    /**
     * Abort with 403 if the current user lacks permission for $module.
     * Usage: RBAC::requirePermission('expense_university');
     */
    public static function requirePermission(string $module): void
    {
        if (!self::hasPermission($module)) {
            http_response_code(403);
            exit(
                '<div style="font-family:sans-serif;padding:2rem;">' .
                '<h3 style="color:#c00">403 — Forbidden</h3>' .
                '<p>You do not have permission to access this page.</p>' .
                '<a href="' . (defined('APP_BASE') ? APP_BASE : '') . '/dashboard.php">← Back to Dashboard</a>' .
                '</div>'
            );
        }
    }

    /**
     * Abort with 403 unless the current user has one of the given roles.
     * Usage: RBAC::requireRole('admin', 'manager');
     */
    public static function requireRole(string ...$roles): void
    {
        if (!in_array(self::getRole(), $roles, true)) {
            self::requirePermission('__forbidden__'); // triggers 403 exit
        }
    }
}


// ── 7. MFA Foundation ────────────────────────────────────────
// Full TOTP-based MFA requires a TOTP library (e.g. sonata-project/google-authenticator).
// The session flag below is ready to be checked after TOTP verification is added.
//
// Workflow (to complete with a TOTP library):
//   1. After password login, generate a TOTP secret and store in mst_users.mfa_secret
//   2. Show QR code to user (using library's getQRCodeUrl())
//   3. On each login: set $_SESSION['mfa_verified'] = false, redirect to /mfa-verify.php
//   4. After valid TOTP: set $_SESSION['mfa_verified'] = true
//   5. requireMFA() below enforces it on protected pages.

final class MFA
{
    public static function isEnabled(): bool
    {
        return !empty($_SESSION['mfa_enabled']);
    }

    public static function isVerified(): bool
    {
        return !empty($_SESSION['mfa_verified']);
    }

    /**
     * Call on every protected page when MFA is globally enforced.
     * Redirect user to MFA verification page if not yet verified.
     */
    public static function requireMFA(): void
    {
        if (self::isEnabled() && !self::isVerified()) {
            $base = defined('APP_BASE') ? APP_BASE : '';
            header('Location: ' . $base . '/mfa-verify.php');
            exit;
        }
    }
}
