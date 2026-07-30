<?php
declare(strict_types=1);

require_once __DIR__ . '/SimpleXlsxReader.php';

/**
 * Reads an uploaded .csv or .xlsx file into a plain array of rows
 * (each row a zero-indexed array of trimmed string cells).
 * Module-specific ajax.php files map the header row + remaining
 * rows into their own validated fields.
 */
final class ImportHelper
{
    private const MAX_BYTES = 10 * 1024 * 1024; // 10 MB

    public static function readSpreadsheet(array $file): array
    {
        if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
            throw new RuntimeException('File upload failed. Please choose a file and try again.');
        }
        if ($file['size'] > self::MAX_BYTES) {
            throw new RuntimeException('File is too large (max 10 MB).');
        }

        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));

        return match ($ext) {
            'csv'   => self::readCsv($file['tmp_name']),
            'xlsx'  => SimpleXlsxReader::rows($file['tmp_name']),
            default => throw new RuntimeException('Unsupported file type. Please upload a .csv or .xlsx file.'),
        };
    }

    private static function readCsv(string $path): array
    {
        $fh = fopen($path, 'r');
        if ($fh === false) {
            throw new RuntimeException('Unable to read the uploaded file.');
        }

        // Skip UTF-8 BOM if present.
        $bom = fread($fh, 3);
        if ($bom !== "\xEF\xBB\xBF") {
            rewind($fh);
        }

        $rows = [];
        while (($row = fgetcsv($fh)) !== false) {
            if ($row === [null]) continue; // blank line
            $rows[] = array_map(static fn($v) => is_string($v) ? trim($v) : $v, $row);
        }
        fclose($fh);

        return $rows;
    }

    /**
     * Maps a header row (case-insensitive, trimmed) to column indexes.
     * Returns [normalisedHeaderName => columnIndex].
     */
    public static function indexHeader(array $headerRow): array
    {
        $map = [];
        foreach ($headerRow as $i => $h) {
            $key = strtolower(trim((string)$h));
            if ($key !== '') {
                $map[$key] = $i;
            }
        }
        return $map;
    }

    public static function cell(array $row, array $headerMap, string $key): string
    {
        $idx = $headerMap[strtolower($key)] ?? null;
        if ($idx === null || !isset($row[$idx])) return '';
        return trim((string)$row[$idx]);
    }

    /** Parses common date formats (YYYY-MM-DD, DD-MM-YYYY, DD/MM/YYYY, Excel serial) into Y-m-d, or null if invalid. */
    public static function parseDate(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') return null;

        if (is_numeric($value)) {
            // Excel serial date (days since 1899-12-30).
            $ts = (((int)$value) - 25569) * 86400;
            $d  = gmdate('Y-m-d', $ts);
            return $d ?: null;
        }

        foreach (['Y-m-d', 'd-m-Y', 'd/m/Y', 'm/d/Y'] as $fmt) {
            $d = DateTime::createFromFormat($fmt, $value);
            if ($d !== false) {
                return $d->format('Y-m-d');
            }
        }
        return null;
    }

    /**
     * Resolves a financial year id from free-typed text such as "2026-27",
     * "2026-2027" or "FY 2026-27". Tries an exact match against
     * mst_financial_year.finance_year first, then falls back to matching
     * on the leading 4-digit year (handles "2026-2027" vs stored "2026-27").
     * Results are cached per request in $cache, keyed by lower-cased input text.
     */
    public static function resolveFinancialYearId(PDO $db, string $text, array &$cache): ?int
    {
        $key = strtolower(trim($text));
        if (array_key_exists($key, $cache)) {
            return $cache[$key];
        }

        $stmt = $db->prepare("SELECT id FROM mst_financial_year WHERE finance_year = ? AND active = 1");
        $stmt->execute([$text]);
        $id = $stmt->fetchColumn();

        if ($id === false && preg_match('/(\d{4})/', $text, $m)) {
            $stmt = $db->prepare("SELECT id FROM mst_financial_year WHERE finance_year LIKE ? AND active = 1");
            $stmt->execute([$m[1] . '%']);
            $id = $stmt->fetchColumn();
        }

        return $cache[$key] = ($id !== false ? (int)$id : null);
    }

    /**
     * Finds the closest match to $needle among $haystack (case-insensitive
     * Levenshtein distance). Used to turn a plain "not found" import error
     * into an actionable "did you mean X?" suggestion. Returns null if
     * nothing in $haystack is close enough.
     */
    public static function closestMatch(string $needle, array $haystack, int $maxDistance = 4): ?string
    {
        $needle = strtolower(trim($needle));
        if ($needle === '' || empty($haystack)) return null;

        $best     = null;
        $bestDist = PHP_INT_MAX;
        foreach ($haystack as $candidate) {
            $dist = levenshtein($needle, strtolower((string)$candidate));
            if ($dist < $bestDist) {
                $bestDist = $dist;
                $best     = $candidate;
            }
        }

        return ($best !== null && $bestDist <= $maxDistance) ? $best : null;
    }

    /**
     * Resolves a financial year id, auto-creating the year if it doesn't
     * exist yet. Normalises text like "2026-2027" to the "YYYY-YY" style
     * used elsewhere ("2026-27") when creating a new row.
     * $created is appended with a human-readable label whenever a new
     * row is actually inserted, so callers can report what got auto-created.
     */
    public static function resolveOrCreateFinancialYear(PDO $db, string $text, array &$cache, array &$created): int
    {
        $key = strtolower(trim($text));
        if (array_key_exists($key, $cache)) return $cache[$key];

        $existingActive = [];
        $existingId = self::resolveFinancialYearId($db, $text, $existingActive);
        if ($existingId !== null) return $cache[$key] = $existingId;

        $label = trim($text);
        if (preg_match('/(\d{4})/', $label, $m)) {
            $label = $m[1] . '-' . substr((string)((int)$m[1] + 1), -2);
        }

        // finance_year carries a UNIQUE constraint regardless of active status,
        // so an inactive row with this exact label must be reactivated rather
        // than re-inserted (which would crash with a duplicate-key error).
        $stmt = $db->prepare("SELECT id, active FROM mst_financial_year WHERE finance_year = ?");
        $stmt->execute([$label]);
        $row = $stmt->fetch();

        if ($row !== false) {
            if (!$row['active']) {
                $db->prepare("UPDATE mst_financial_year SET active = 1 WHERE id = ?")->execute([$row['id']]);
                $created[] = "Financial Year \"{$label}\" (reactivated)";
            }
            return $cache[$key] = (int)$row['id'];
        }

        $stmt = $db->prepare("INSERT INTO mst_financial_year (finance_year, active) VALUES (?, 1)");
        $stmt->execute([$label]);
        $id = (int)$db->lastInsertId();

        $created[] = "Financial Year \"{$label}\"";
        return $cache[$key] = $id;
    }

    /** Resolves a batch year id by admission_year, auto-creating it if not found. */
    public static function resolveOrCreateBatchYear(PDO $db, string $text, array &$cache, array &$created): int
    {
        $key = strtolower(trim($text));
        if (array_key_exists($key, $cache)) return $cache[$key];

        $stmt = $db->prepare("SELECT id FROM mst_batch_year WHERE admission_year = ? AND active = 1");
        $stmt->execute([$text]);
        $id = $stmt->fetchColumn();

        if ($id === false) {
            $stmt = $db->prepare("SELECT id FROM mst_batch_year WHERE admission_year = ?");
            $stmt->execute([$text]);
            $inactiveId = $stmt->fetchColumn();

            if ($inactiveId !== false) {
                $db->prepare("UPDATE mst_batch_year SET active = 1 WHERE id = ?")->execute([$inactiveId]);
                $created[] = "Batch Year \"{$text}\" (reactivated)";
                $id = $inactiveId;
            } else {
                $stmt = $db->prepare("INSERT INTO mst_batch_year (admission_year, active) VALUES (?, 1)");
                $stmt->execute([$text]);
                $id = $db->lastInsertId();
                $created[] = "Batch Year \"{$text}\"";
            }
        }

        return $cache[$key] = (int)$id;
    }

    /** Resolves an expense head id within a financial year, auto-creating it if not found. */
    public static function resolveOrCreateExpenseHead(PDO $db, string $text, int $fyId, array &$cache, array &$created): int
    {
        $key = strtolower(trim($text)) . '|' . $fyId;
        if (array_key_exists($key, $cache)) return $cache[$key];

        $stmt = $db->prepare("SELECT id FROM mst_expense_head WHERE expense_head = ? AND financial_year_id = ? AND active = 1");
        $stmt->execute([$text, $fyId]);
        $id = $stmt->fetchColumn();

        if ($id === false) {
            $stmt = $db->prepare("SELECT id FROM mst_expense_head WHERE expense_head = ? AND financial_year_id = ?");
            $stmt->execute([$text, $fyId]);
            $inactiveId = $stmt->fetchColumn();

            if ($inactiveId !== false) {
                $db->prepare("UPDATE mst_expense_head SET active = 1 WHERE id = ?")->execute([$inactiveId]);
                $created[] = "Expense Head \"{$text}\" (reactivated)";
                $id = $inactiveId;
            } else {
                $stmt = $db->prepare("INSERT INTO mst_expense_head (financial_year_id, expense_head, active) VALUES (?, ?, 1)");
                $stmt->execute([$fyId, $text]);
                $id = $db->lastInsertId();
                $created[] = "Expense Head \"{$text}\"";
            }
        }

        return $cache[$key] = (int)$id;
    }
}
