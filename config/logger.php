<?php
declare(strict_types=1);

/**
 * EventLogger — write to event_logs table.
 *
 * Usage:
 *   EventLogger::log('activity', 'Created School', 'school', 'Added SET');
 *   EventLogger::log('login',    'Login Success',  null,     'Logged in');
 */
final class EventLogger
{
    public static function log(
        string  $logType,
        string  $action,
        ?string $module      = null,
        ?string $description = null,
        string  $status      = 'success',
        ?string $severity    = null,
        int     $score       = 0
    ): void {
        try {
            $db = Database::getConnection();

            $userId    = $_SESSION['user_id']    ?? null;
            $userName  = $_SESSION['user_name']  ?? 'System';
            $userEmail = $_SESSION['user_email'] ?? null;
            $ip        = self::getIp();
            $ua        = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

            $stmt = $db->prepare(
                "INSERT INTO event_logs
                    (user_id, user_name, user_email, log_type, action, module,
                     description, ip_address, user_agent, status, severity, score)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
            );
            $stmt->execute([
                $userId, $userName, $userEmail,
                $logType, $action, $module,
                $description, $ip, $ua, $status, $severity, $score,
            ]);
        } catch (Throwable) {
            // Never crash the app over a logging failure
        }
    }

    private static function getIp(): string
    {
        foreach (['HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR'] as $key) {
            if (!empty($_SERVER[$key])) {
                return explode(',', $_SERVER[$key])[0];
            }
        }
        return '0.0.0.0';
    }
}
