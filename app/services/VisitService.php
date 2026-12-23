<?php
declare(strict_types=1);

/**
 * Counts who opens the public website and where they came from.
 * -------------------------------------------------------------------
 * The browser reports a page after it has loaded (see analytics_head.php
 * and public/seen.php), so robots that only fetch the page do not count
 * and nobody waits for it.
 *
 * No cookie is set and no IP address is stored. Pages opened by the same
 * phone on the same day belong together through a code made from the
 * address, the browser and a secret that is replaced every day. Once the
 * secret is gone, nobody can work back to a person, and the same phone
 * counts as somebody new tomorrow.
 */
final class VisitService
{
    public const DIRECT = 'Direct / unknown';
    public const PARTNER = 'AK Earn partner';

    /** Programs, not people. Also used to leave them out of the QR scans. */
    public const ROBOTS = 'bot|crawl|spider|slurp|facebookexternalhit|whatsapp/|preview|headless|lighthouse|curl/|wget|python|okhttp|go-http|uptime|pingdom';

    /** Names used in our own links: ?utm_source=... */
    private const LINK_NAMES = [
        'whatsapp' => 'WhatsApp',
        'instagram' => 'Instagram',
        'ig' => 'Instagram',
        'facebook' => 'Facebook',
        'fb' => 'Facebook',
        'youtube' => 'YouTube',
        'telegram' => 'Telegram',
        'linkedin' => 'LinkedIn',
        'gbp' => 'Google Business Profile',
        'card' => 'Visiting card / poster',
        'email' => 'Email',
        'sms' => 'SMS',
        'chatgpt.com' => 'AI assistants',
    ];

    /** Checked in this order against the name of the site they came from. */
    private const SITES = [
        'AI assistants' => '~(^|\.)(chatgpt\.com|openai\.com|perplexity\.ai|claude\.ai|gemini\.google\.com|copilot\.microsoft\.com)$~',
        'Email' => '~^(mail\.|outlook\.)|^com\.google\.android\.gm$~',
        'Google Maps' => '~^maps\.google\.|^com\.google\.android\.apps\.maps$~',
        'Google search' => '~(^|\.)google(\.com?)?\.[a-z]{2,3}$|^com\.google\.android\.googlequicksearchbox$~',
        'Other search' => '~(^|\.)(bing\.com|yahoo\.com|duckduckgo\.com|ecosia\.org|yandex\.[a-z]+|search\.brave\.com)$~',
        'Facebook' => '~(^|\.)(facebook\.com|fb\.com|fb\.me)$|^com\.facebook\.~',
        'Instagram' => '~(^|\.)instagram\.com$|^com\.instagram\.~',
        'WhatsApp' => '~(^|\.)(whatsapp\.com|wa\.me)$|^com\.whatsapp~',
        'YouTube' => '~(^|\.)(youtube\.com|youtu\.be)$~',
        'Telegram' => '~(^|\.)(t\.me|telegram\.org)$|^org\.telegram\.~',
        'LinkedIn' => '~(^|\.)(linkedin\.com|lnkd\.in)$~',
        'X (Twitter)' => '~(^|\.)(twitter\.com|x\.com|t\.co)$~',
    ];

    public function __construct(private PDO $pdo)
    {
    }

    /** Store one opened page. False when it is not one we count. */
    public function record(string $url, string $referrer, string $ip, string $userAgent): bool
    {
        $path = self::page($url);
        if ($path === null || $userAgent === '' || preg_match('~' . self::ROBOTS . '~i', $userAgent)) {
            return false;
        }

        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $from = self::classify($referrer, $query, (string)parse_url(APP_URL, PHP_URL_HOST));
        $key = $this->visitorKey($ip, $userAgent);

        $s = $this->pdo->prepare('
            SELECT source, detail, created_at > NOW() - INTERVAL 30 MINUTE AS recent
            FROM site_visits WHERE visitor_key = ? ORDER BY id DESC LIMIT 1
        ');
        $s->execute([$key]);
        $last = $s->fetch() ?: null;

        // The next page of the same visit keeps the source it began with.
        $sameVisit = $last !== null && (int)$last['recent'] === 1
            && ($from === null || $from['source'] === self::DIRECT || $from['source'] === $last['source']);
        if ($sameVisit || ($from === null && $last !== null)) {
            $from = ['source' => (string)$last['source'], 'detail' => $last['detail']];
        }
        $from ??= ['source' => self::DIRECT, 'detail' => null];

        $this->pdo->prepare('
            INSERT INTO site_visits (created_at, visitor_key, path, source, detail, is_entry, device)
            VALUES (NOW(), ?, ?, ?, ?, ?, ?)
        ')->execute([$key, $path, $from['source'], $from['detail'], $sameVisit ? 0 : 1, self::device($userAgent)]);

        return true;
    }

    /**
     * Where the person who is registering now came from, as far as today's
     * visits show. A partner's link wins, because the partner is paid.
     */
    public function sourceOfThisPerson(string $ip, string $userAgent): ?string
    {
        if (trim((string)($_COOKIE['ak_ref'] ?? '')) !== '') {
            return self::PARTNER;
        }
        $s = $this->pdo->prepare('
            SELECT source FROM site_visits
            WHERE visitor_key = ? AND is_entry = 1
            ORDER BY source = ?, id DESC LIMIT 1
        ');
        $s->execute([$this->visitorKey($ip, $userAgent), self::DIRECT]);
        $source = $s->fetchColumn();
        return $source === false ? null : (string)$source;
    }

    /**
     * Name the source of a visit. Null means the click came from another
     * page of this website.
     *
     * @param array<mixed> $query the parameters in the address
     * @return array{source:string,detail:?string}|null
     */
    public static function classify(string $referrer, array $query, string $ownHost): ?array
    {
        $param = static fn(string $k): string => is_string($query[$k] ?? null) ? strtolower(trim($query[$k])) : '';
        $link = $param('utm_source');
        $campaign = self::clean($param('utm_campaign'));

        if ($param('ref') !== '') {
            return ['source' => self::PARTNER, 'detail' => null];
        }
        $paid = (bool)preg_match('~^(cpc|ppc|ads?|paid.*)$~', $param('utm_medium'));
        if ($param('gclid') . $param('gbraid') . $param('wbraid') !== '' || ($paid && $link === 'google')) {
            return ['source' => 'Google Ads', 'detail' => $campaign];
        }
        if ($paid) {
            $meta = in_array($link, ['facebook', 'fb', 'instagram', 'ig', 'meta'], true);
            return ['source' => $meta ? 'Facebook / Instagram ads' : 'Other ads', 'detail' => $campaign ?? self::clean($link)];
        }
        if ($link !== '') {
            $name = self::LINK_NAMES[$link] ?? null;
            return ['source' => $name ?? 'Other link', 'detail' => $campaign ?? ($name === null ? self::clean($link) : null)];
        }

        $host = strtolower((string)parse_url($referrer, PHP_URL_HOST));
        $host = (string)preg_replace('~^www\.~', '', $host);
        $ownHost = (string)preg_replace('~^www\.~', '', strtolower($ownHost));
        if ($host !== '') {
            if ($host === $ownHost) {
                return null;
            }
            foreach (self::SITES as $name => $pattern) {
                if (preg_match($pattern, $host)) {
                    return ['source' => $name, 'detail' => null];
                }
            }
            $family = substr_count($ownHost, '.') >= 2 ? substr($ownHost, strpos($ownHost, '.') + 1) : $ownHost;
            $ours = $host === $family || str_ends_with($host, '.' . $family);
            return ['source' => $ours ? 'Our other websites' : 'Other website', 'detail' => self::clean($host)];
        }
        if ($param('fbclid') !== '') {
            return ['source' => 'Facebook', 'detail' => null];
        }
        return ['source' => self::DIRECT, 'detail' => null];
    }

    /** "/" or "/register.php". Null when this website has no such page. */
    private static function page(string $url): ?string
    {
        $path = (string)parse_url($url, PHP_URL_PATH);
        $base = rtrim((string)parse_url(APP_URL, PHP_URL_PATH), '/');
        if ($base !== '' && str_starts_with($path, $base)) {
            $path = substr($path, strlen($base));
        }
        if ($path === '/' || $path === '/index.php') {
            return '/';
        }
        return preg_match('~^/[a-z0-9_]{1,60}\.php$~', $path) && is_file(__DIR__ . '/../../public' . $path) ? $path : null;
    }

    /** Campaign and site names only: never an address, a number or a name with @. */
    private static function clean(string $value): ?string
    {
        if (str_contains($value, '@') || preg_match('~\d{8,}~', $value)) {
            return null;
        }
        $value = trim((string)preg_replace('~[^\p{L}\p{M}\p{N} ._-]+~u', ' ', $value));
        return $value === '' ? null : mb_substr($value, 0, 100);
    }

    private static function device(string $userAgent): string
    {
        return match (true) {
            (bool)preg_match('~ipad|tablet~i', $userAgent) => 'tablet',
            (bool)preg_match('~mobile|iphone|android~i', $userAgent) => 'mobile',
            default => 'desktop',
        };
    }

    private function visitorKey(string $ip, string $userAgent): string
    {
        return substr(hash_hmac('sha256', $ip . '|' . $userAgent, $this->secretOfToday()), 0, 16);
    }

    /** Yesterday's secret is overwritten, so yesterday's codes are final. */
    private function secretOfToday(): string
    {
        $today = date('Y-m-d') . ':';
        $read = $this->pdo->prepare("SELECT setting_value FROM system_settings WHERE setting_key = 'visit_secret'");
        $read->execute();
        $secret = (string)$read->fetchColumn();
        if (str_starts_with($secret, $today)) {
            return $secret;
        }

        // Two people right after midnight must end up with the same one, so
        // only the first replaces it and both read what is stored.
        $new = $today . bin2hex(random_bytes(16));
        $this->pdo->prepare("
            INSERT INTO system_settings (setting_key, setting_value, value_type, created_at, updated_at)
            VALUES ('visit_secret', ?, 'string', NOW(), NOW())
            ON DUPLICATE KEY UPDATE setting_value = IF(setting_value LIKE ?, setting_value, VALUES(setting_value)), updated_at = NOW()
        ")->execute([$new, $today . '%']);
        $read->execute();
        return (string)$read->fetchColumn();
    }
}
