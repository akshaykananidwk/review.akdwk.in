<?php
declare(strict_types=1);

require_once __DIR__ . '/../helpers/settings_helper.php';

/** A reason the owner can act on; the message is shown as it is. */
final class SearchConsoleException extends RuntimeException
{
}

/**
 * What people typed on Google before they saw or opened this website.
 * -------------------------------------------------------------------
 * Only Google knows this, and it tells the owner of the site through
 * Search Console. The owner makes a key file once ("service account"),
 * uploads it in Admin > Reports, and adds the address inside it as a
 * user in Search Console. From then on this reads the figures by itself.
 *
 * The right asked for is read-only. The key is never shown again.
 */
final class SearchConsoleService
{
    private const SETTING = 'search_console_key';
    private const CACHE_SECONDS = 6 * 3600;
    private const TIMEOUT_SECONDS = 15;

    public function __construct(
        private PDO $pdo,
        private string $tokenUrl = 'https://oauth2.googleapis.com/token',
        private string $apiUrl = 'https://www.googleapis.com/webmasters/v3',
        private ?string $cacheDir = null
    ) {
        $this->cacheDir ??= dirname(__DIR__, 2) . '/storage/cache';
    }

    /** The address to add in Search Console, or null when no key is saved. */
    public function email(): ?string
    {
        return $this->key()['client_email'] ?? null;
    }

    /** Check and keep the key file the owner downloaded from Google. */
    public function saveKey(string $json, int $adminId): void
    {
        $key = json_decode($json, true);
        if (!is_array($key) || ($key['type'] ?? '') !== 'service_account') {
            throw new SearchConsoleException('આ ફાઈલ બરાબર નથી. Google Cloud માંથી "JSON" પ્રકારની key ડાઉનલોડ કરીને એ જ ફાઈલ અપલોડ કરો.');
        }
        $email = (string)($key['client_email'] ?? '');
        $private = (string)($key['private_key'] ?? '');
        if (!preg_match('~^[a-z0-9.-]+@[a-z0-9.-]+\.gserviceaccount\.com$~i', $email) || openssl_pkey_get_private($private) === false) {
            throw new SearchConsoleException('ફાઈલમાં key અધૂરી છે. Google Cloud માંથી નવી JSON key બનાવીને ફરી અપલોડ કરો.');
        }
        upsertSystemSetting($this->pdo, self::SETTING, (string)json_encode(['client_email' => $email, 'private_key' => $private]), 'json', $adminId);
        $this->forgetCache();
    }

    public function removeKey(): void
    {
        $this->pdo->prepare('DELETE FROM system_settings WHERE setting_key = ?')->execute([self::SETTING]);
        $this->forgetCache();
    }

    /**
     * Google publishes its figures two to three days late. When it has
     * nothing yet for a short period, the last 28 days are given instead;
     * "from" and "to" say what the figures are really about.
     *
     * @param string $from first day, Y-m-d
     * @param string $to   last day, Y-m-d
     * @return array{from:string,to:string,is_other_period:bool,totals:array,before:array,days:array,queries:array,pages:array}
     */
    public function report(string $from, string $to): array
    {
        $file = $this->cacheDir . '/search_' . hash('sha256', $this->email() . '|' . $from . '|' . $to) . '.json';
        if (is_file($file) && filemtime($file) > time() - self::CACHE_SECONDS) {
            $cached = json_decode((string)file_get_contents($file), true);
            if (is_array($cached)) {
                return $cached;
            }
        }

        $token = $this->token();
        $site = $this->site($token);
        $report = $this->fetch($token, $site, $from, $to);
        if ($report['totals']['impressions'] === 0 && strtotime($to) - strtotime($from) < 7 * 86400) {
            $report = $this->fetch($token, $site, date('Y-m-d', strtotime($to . ' -27 days')), $to);
            $report['is_other_period'] = true;
        }
        @file_put_contents($file, json_encode($report), LOCK_EX);
        return $report;
    }

    /**
     * Searches where a little work brings visitors: Google already shows
     * the site, but not high enough or not attractively enough.
     *
     * @param array<int,array{name:string,clicks:int,impressions:int,position:float}> $queries
     * @return array<int,array{name:string,clicks:int,impressions:int,position:float}>
     */
    public static function chances(array $queries): array
    {
        $chances = array_filter($queries, static fn(array $q): bool =>
            $q['impressions'] >= 10 && $q['position'] <= 30
            && ($q['position'] > 3 || $q['clicks'] / $q['impressions'] < 0.05));
        usort($chances, static fn(array $a, array $b): int => $b['impressions'] <=> $a['impressions']);
        return array_slice($chances, 0, 10);
    }

    /** @return array<string,mixed> */
    private function fetch(string $token, array $site, string $from, string $to): array
    {
        $length = (int)round((strtotime($to) - strtotime($from)) / 86400) + 1;
        $ask = static function (string $from, string $to, ?string $by, int $limit) use ($site): array {
            $body = ['startDate' => $from, 'endDate' => $to, 'dataState' => 'all', 'rowLimit' => $limit];
            if ($by !== null) {
                $body['dimensions'] = [$by];
            }
            if ($site['only_pages'] !== null) {
                $body['dimensionFilterGroups'] = [['filters' => [['dimension' => 'page', 'operator' => 'contains', 'expression' => $site['only_pages']]]]];
            }
            return $body;
        };
        [$totals, $before, $days, $queries, $pages] = $this->requests($token, '/sites/' . rawurlencode($site['name']) . '/searchAnalytics/query', [
            $ask($from, $to, null, 1),
            $ask(date('Y-m-d', strtotime($from . " -{$length} days")), date('Y-m-d', strtotime($from . ' -1 day')), null, 1),
            $ask($from, $to, 'date', 1000),
            $ask($from, $to, 'query', 250),
            $ask($from, $to, 'page', 25),
        ]);

        $none = ['name' => '', 'clicks' => 0, 'impressions' => 0, 'position' => 0.0];
        return [
            'from' => $from,
            'to' => $to,
            'is_other_period' => false,
            'totals' => $totals[0] ?? $none,
            'before' => $before[0] ?? $none,
            'days' => $days,
            'queries' => $queries,
            'pages' => $pages,
        ];
    }

    /**
     * The entry in Search Console that covers this website: the site
     * itself, or the whole domain it belongs to.
     *
     * @return array{name:string,only_pages:?string}
     */
    private function site(string $token): array
    {
        $found = [];
        foreach ($this->call($this->apiUrl . '/sites', $token)['siteEntry'] ?? [] as $entry) {
            if (($entry['permissionLevel'] ?? '') !== 'siteUnverifiedUser') {
                $found[] = (string)($entry['siteUrl'] ?? '');
            }
        }
        $host = (string)parse_url(APP_URL, PHP_URL_HOST);
        foreach (["https://{$host}/", "sc-domain:{$host}"] as $name) {
            if (in_array($name, $found, true)) {
                return ['name' => $name, 'only_pages' => null];
            }
        }
        for ($parent = $host; substr_count($parent, '.') > 1;) {
            $parent = substr($parent, strpos($parent, '.') + 1);
            if (in_array("sc-domain:{$parent}", $found, true)) {
                return ['name' => "sc-domain:{$parent}", 'only_pages' => "https://{$host}/"];
            }
        }
        throw new SearchConsoleException("Key બરાબર છે, પણ Google એ હજી આ સાઈટ જોવાની પરવાનગી આપી નથી. Search Console માં {$host} ખોલીને Settings > Users and permissions > Add user માં આ email ઉમેરો: " . $this->email());
    }

    private function token(): string
    {
        $key = $this->key() ?? throw new SearchConsoleException('Google હજી જોડાયેલું નથી.');
        $part = static fn(string $s): string => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
        $claim = $part((string)json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $part((string)json_encode([
            'iss' => $key['client_email'],
            'scope' => 'https://www.googleapis.com/auth/webmasters.readonly',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => time(),
            'exp' => time() + 3600,
        ]));
        if (!openssl_sign($claim, $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
            throw new SearchConsoleException('Key વાંચી શકાતી નથી. નવી JSON key અપલોડ કરો.');
        }
        $answer = $this->call($this->tokenUrl, null, http_build_query([
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $claim . '.' . $part($signature),
        ]));
        return (string)($answer['access_token'] ?? throw new SearchConsoleException('Google એ key સ્વીકારી નહીં. નવી JSON key અપલોડ કરો.'));
    }

    /** @return array{client_email:string,private_key:string}|null */
    private function key(): ?array
    {
        $key = json_decode(getSystemSetting($this->pdo, self::SETTING, ''), true);
        return is_array($key) && isset($key['client_email'], $key['private_key']) ? $key : null;
    }

    /**
     * Several questions at once, so the owner waits for the slowest one
     * only.
     *
     * @param array<int,array<string,mixed>> $bodies
     * @return array<int,array<int,array{name:string,clicks:int,impressions:int,position:float}>>
     */
    private function requests(string $token, string $path, array $bodies): array
    {
        $multi = curl_multi_init();
        $handles = [];
        foreach ($bodies as $body) {
            $handles[] = $h = $this->handle($this->apiUrl . $path, $token, (string)json_encode($body));
            curl_multi_add_handle($multi, $h);
        }
        do {
            $status = curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 1.0);
            }
        } while ($running && $status === CURLM_OK);

        $out = [];
        foreach ($handles as $h) {
            $out[] = array_map(static fn(array $r): array => [
                'name' => (string)($r['keys'][0] ?? ''),
                'clicks' => (int)$r['clicks'],
                'impressions' => (int)$r['impressions'],
                'position' => round((float)$r['position'], 1),
            ], $this->read($h, (string)curl_multi_getcontent($h))['rows'] ?? []);
            curl_multi_remove_handle($multi, $h);
        }
        curl_multi_close($multi);
        return $out;
    }

    /** @return array<string,mixed> */
    private function call(string $url, ?string $token, ?string $body = null): array
    {
        $h = $this->handle($url, $token, $body);
        return $this->read($h, (string)curl_exec($h));
    }

    private function handle(string $url, ?string $token, ?string $body): CurlHandle
    {
        $h = curl_init($url);
        $headers = $token === null ? [] : ['Authorization: Bearer ' . $token, 'Content-Type: application/json'];
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        if ($body !== null) {
            curl_setopt_array($h, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body]);
        }
        return $h;
    }

    /** @return array<string,mixed> */
    private function read(CurlHandle $h, string $answer): array
    {
        $status = (int)curl_getinfo($h, CURLINFO_RESPONSE_CODE);
        $data = json_decode($answer, true);
        if ($status === 200 && is_array($data)) {
            return $data;
        }
        $why = is_array($data) ? (is_array($data['error'] ?? null) ? (string)($data['error']['message'] ?? '') : (string)($data['error_description'] ?? $data['error'] ?? '')) : curl_error($h);
        throw new SearchConsoleException(match (true) {
            $status === 0 => 'Google સુધી પહોંચાયું નહીં. થોડી વાર પછી ફરી ખોલો.',
            str_contains($why, 'has not been used') || str_contains($why, 'is disabled') => 'Google Cloud માં "Google Search Console API" ચાલુ નથી. નીચેનું પગલું 2 કરીને 5 મિનિટ પછી ફરી ખોલો.',
            $status === 400 || $status === 401 => 'Google એ key સ્વીકારી નહીં. Google Cloud માં key કાઢી નાખી હોય તો નવી JSON key અપલોડ કરો.',
            $status === 403 => 'Google એ પરવાનગી આપી નથી. Search Console માં આ email ઉમેરેલો છે કે નહીં તે જુઓ: ' . $this->email(),
            default => 'Google એ અત્યારે જવાબ આપ્યો નહીં (' . $status . '). થોડી વાર પછી ફરી ખોલો.',
        } . ($why !== '' ? ' [Google: ' . mb_substr($why, 0, 200) . ']' : ''));
    }

    private function forgetCache(): void
    {
        foreach (glob($this->cacheDir . '/search_*.json') ?: [] as $file) {
            @unlink($file);
        }
    }
}
