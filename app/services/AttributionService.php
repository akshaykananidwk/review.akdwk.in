<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/session_helper.php';

/**
 * Remembers which advertisement or campaign link brought a visitor, and
 * saves it on the account they create and on the payments they make.
 *
 * For the current visit it lives in the PHP session. It is kept longer, in
 * a cookie written by the cookie banner, only after the visitor accepts.
 *
 * Nothing here ever throws: knowing the source must not cost a sign-up or
 * a payment. The columns arrive with the 2026_12_24 migration.
 */
final class AttributionService
{
    /** Column, which is also the link parameter => longest value stored. */
    public const FIELDS = [
        'utm_source' => 100,
        'utm_medium' => 100,
        'utm_campaign' => 150,
        'gclid' => 512,
        'fbclid' => 512,
    ];
    public const COOKIE = 'krs_ad';
    /** Must match the value cookie_banner.php writes for "Accept all". */
    public const CONSENT_COOKIE = 'ak_cookie_consent';
    public const CONSENT_GIVEN = 'all-v2';
    private const SESSION_KEY = 'ad_source';

    public function __construct(private PDO $pdo)
    {
    }

    /** Call before any output on pages an advertisement can link to. */
    public static function remember(): void
    {
        $source = self::clean($_GET);
        if ($source === []) {
            return;
        }
        // A new click replaces the old one completely, so two campaigns
        // are never mixed into one.
        secureSessionStart();
        $_SESSION[self::SESSION_KEY] = $source;
    }

    /** Has this visitor pressed "Accept all"? */
    public static function consentGiven(): bool
    {
        return ($_COOKIE[self::CONSENT_COOKIE] ?? '') === self::CONSENT_GIVEN;
    }

    /** @return array<string, string> only the fields that are known */
    public static function current(): array
    {
        $source = session_status() === PHP_SESSION_ACTIVE ? self::clean($_SESSION[self::SESSION_KEY] ?? []) : [];
        if ($source !== [] || !self::consentGiven()) {
            return $source;
        }
        $saved = $_COOKIE[self::COOKIE] ?? '';
        if (!is_string($saved) || $saved === '') {
            return [];
        }
        parse_str($saved, $fields);
        return self::clean($fields);
    }

    /** Once saved on an account, so a shared phone does not repeat it. */
    public static function forget(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        if (isset($_COOKIE[self::COOKIE]) && !headers_sent()) {
            setcookie(self::COOKIE, '', ['expires' => time() - 86400, 'path' => '/']);
        }
    }

    public function saveForClient(int $clientId): void
    {
        $this->save('clients', $clientId, self::current());
    }

    /** The visitor's latest click, or else the source of their account. */
    public function saveForPayment(int $paymentId, int $clientId): void
    {
        $source = self::current();
        if ($source === []) {
            try {
                $stmt = $this->pdo->prepare(
                    'SELECT ' . implode(', ', array_keys(self::FIELDS)) . ' FROM clients WHERE id = :id LIMIT 1'
                );
                $stmt->execute([':id' => $clientId]);
                $source = self::clean($stmt->fetch(PDO::FETCH_ASSOC) ?: []);
            } catch (Throwable) {
                return;
            }
        }
        $this->save('payment_transactions', $paymentId, $source);
    }

    /** @return array<int, array<string, string>> client id => known fields */
    public function forAllClients(): array
    {
        try {
            $rows = $this->pdo->query(
                'SELECT id, ' . implode(', ', array_keys(self::FIELDS)) . ' FROM clients
                 WHERE COALESCE(' . implode(', ', array_keys(self::FIELDS)) . ') IS NOT NULL'
            )->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
        $sources = [];
        foreach ($rows as $row) {
            $sources[(int)$row['id']] = self::clean($row);
        }
        return $sources;
    }

    /**
     * Keep only usable values: text, no control characters, not too long.
     *
     * @return array<string, string>
     */
    public static function clean(mixed $values): array
    {
        $source = [];
        foreach (self::FIELDS as $field => $maxLength) {
            $value = is_array($values) ? ($values[$field] ?? null) : null;
            if (!is_string($value) || !mb_check_encoding($value, 'UTF-8')) {
                continue;
            }
            $value = trim(preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value) ?? '');
            if ($value === '') {
                continue;
            }
            if ($field === 'gclid' || $field === 'fbclid') {
                // A shortened click ID is useless, so drop it instead.
                if (!preg_match('/^[A-Za-z0-9._~\-]{1,' . $maxLength . '}$/', $value)) {
                    continue;
                }
            }
            $source[$field] = mb_substr($value, 0, $maxLength);
        }
        return $source;
    }

    /** @param array<string, string> $source */
    private function save(string $table, int $id, array $source): void
    {
        if ($source === []) {
            return;
        }
        try {
            $set = implode(', ', array_map(static fn(string $f): string => "{$f} = :{$f}", array_keys(self::FIELDS)));
            $params = [':id' => $id];
            foreach (array_keys(self::FIELDS) as $field) {
                $params[':' . $field] = $source[$field] ?? null;
            }
            $this->pdo->prepare("UPDATE {$table} SET {$set} WHERE id = :id")->execute($params);
        } catch (Throwable) {
            // See the class comment.
        }
    }
}
