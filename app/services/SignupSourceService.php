<?php
declare(strict_types=1);

/**
 * Tells the platform owner which business's review page brought a new
 * sign-up.
 *
 * The footer of every review page links to register.php?from=<client id>.
 * The id is kept in a cookie so the source survives a visitor who looks
 * around, or comes back days later, before registering.
 *
 * Separate from AK Earn: its partner code travels as ?ref= / ak_ref and is
 * not touched here. No money depends on this value, so the id is not
 * signed; do not attach a reward to it without changing that.
 */
final class SignupSourceService
{
    public const PARAM = 'from';
    public const COOKIE = 'krs_from';
    private const COOKIE_DAYS = 30;

    public function __construct(private PDO $pdo)
    {
    }

    public static function linkFor(int $clientId): string
    {
        return APP_URL . '/register.php?' . self::PARAM . '=' . $clientId;
    }

    /** Remember the source when the visitor arrives. Call before any output. */
    public function remember(): void
    {
        $clientId = $this->existingClientId($_GET[self::PARAM] ?? null);
        if ($clientId !== null) {
            $this->writeCookie((string)$clientId, time() + self::COOKIE_DAYS * 86400);
        }
    }

    /** The introducing business: the link just used, else the remembered one. */
    public function current(): ?int
    {
        return $this->existingClientId($_GET[self::PARAM] ?? null)
            ?? $this->existingClientId($_COOKIE[self::COOKIE] ?? null);
    }

    /** Never throws: knowing the source must not cost a registration. */
    public function record(int $newClientId): void
    {
        try {
            $source = $this->current();
            if ($source === null || $source === $newClientId) {
                return;
            }
            $this->pdo->prepare('UPDATE clients SET referred_by_client_id = :s WHERE id = :id')
                ->execute([':s' => $source, ':id' => $newClientId]);
        } catch (Throwable) {
            // The column arrives with the 2026_12_22 migration.
        }
    }

    /** Forget the source once used, so a shared phone does not repeat it. */
    public function forget(): void
    {
        if (isset($_COOKIE[self::COOKIE])) {
            $this->writeCookie('', time() - 86400);
        }
    }

    /**
     * @return array<int, int> new client id => introducing client id
     */
    public function all(): array
    {
        try {
            $rows = $this->pdo->query(
                'SELECT id, referred_by_client_id FROM clients WHERE referred_by_client_id IS NOT NULL'
            )->fetchAll(PDO::FETCH_KEY_PAIR);
        } catch (Throwable) {
            return [];
        }
        return array_map('intval', $rows);
    }

    private function existingClientId(mixed $value): ?int
    {
        if (!is_string($value) || !preg_match('/^[1-9][0-9]{0,17}$/', $value)) {
            return null;
        }
        try {
            $stmt = $this->pdo->prepare('SELECT id FROM clients WHERE id = :id LIMIT 1');
            $stmt->execute([':id' => (int)$value]);
            $id = $stmt->fetchColumn();
        } catch (Throwable) {
            return null;
        }
        return $id === false ? null : (int)$id;
    }

    private function writeCookie(string $value, int $expires): void
    {
        if (headers_sent()) {
            return;
        }
        setcookie(self::COOKIE, $value, [
            'expires' => $expires,
            'path' => '/',
            'secure' => str_starts_with(APP_URL, 'https://'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
}
