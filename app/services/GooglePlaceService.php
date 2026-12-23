<?php
declare(strict_types=1);

/**
 * Turns whatever a shop owner can copy from Google Maps into the Place ID
 * that the review link needs.
 *
 * Asking for a "Google Place ID" stops most people: they do not know what
 * it is. Everybody can press Share -> Copy link in Google Maps, so that
 * is accepted too. A Place ID still works as before.
 *
 * Three kinds of input:
 *  - the ID itself, or a link that carries it (?placeid=...),
 *  - a Maps link that carries the place as two hexadecimal numbers
 *    (0x6b12...:0x8ead...). A Place ID is those same two numbers in
 *    another notation, so it is worked out here, without any API key,
 *  - a short share link (maps.app.goo.gl), which is followed first.
 */
final class GooglePlaceService
{
    /**
     * The only servers this class will ever contact. The address comes
     * from a visitor, so it must never lead to anything else, least of
     * all to a machine inside our own network.
     */
    private const ALLOWED_HOSTS = [
        'maps.app.goo.gl', 'goo.gl', 'g.page', 'g.co', 'share.google',
        'maps.google.com', 'maps.google.co.in', 'www.google.com', 'google.com', 'www.google.co.in', 'google.co.in',
        'search.google.com', 'business.google.com',
    ];
    private const MAX_HOPS = 5;
    private const TIMEOUT_SECONDS = 5;

    /** @var callable(string): array{location:string, body:string} */
    private $fetcher;

    public function __construct(?callable $fetcher = null)
    {
        $this->fetcher = $fetcher ?? [self::class, 'fetch'];
    }

    /**
     * Where a customer goes to write the review.
     *
     * A business may add its Google link after signing up. Until then the
     * customer lands on Google Maps with the business already searched,
     * where the review button is one tap away.
     */
    public static function reviewUrl(string $placeId, string $businessName, string $address = ''): string
    {
        $placeId = trim($placeId);
        if ($placeId !== '') {
            return 'https://search.google.com/local/writereview?placeid=' . urlencode($placeId);
        }
        $query = trim($businessName . ', ' . $address, ', ');

        return 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode($query);
    }

    /**
     * @return array{ok:bool, place_id:string, name:string, address:string, message:string}
     */
    public function resolve(string $input): array
    {
        $input = trim($input);
        $found = ['ok' => false, 'place_id' => '', 'name' => '', 'address' => '', 'message' => ''];

        if ($input === '') {
            $found['message'] = 'Paste the Google Maps link of your business.';
            return $found;
        }
        // Maps copies the name and the link together on some phones.
        if (preg_match('#https?://\S+#i', $input, $m)) {
            $url = rtrim($m[0], '.,)');
        } elseif (preg_match('#^(maps\.app\.goo\.gl|goo\.gl|g\.page|share\.google|(www\.|maps\.)?google\.)#i', $input)) {
            $url = 'https://' . $input;
        } else {
            if (preg_match('/^[A-Za-z0-9_-]{20,255}$/', $input)) {
                $found['ok'] = true;
                $found['place_id'] = $input;
                return $found;
            }
            $found['message'] = 'This is not a Google Maps link. Open your business in Google Maps, press Share, then Copy link, and paste it here.';
            return $found;
        }

        $url = preg_replace('#^http://#i', 'https://', $url) ?? $url;
        for ($hop = 0; $hop <= self::MAX_HOPS; $hop++) {
            if (!self::isAllowed($url)) {
                $found['message'] = 'This link does not lead to Google Maps. Please paste the link from Google Maps → Share → Copy link.';
                return $found;
            }
            $details = self::nameAndAddress($url);
            $found['name'] = $details['name'] !== '' ? $details['name'] : $found['name'];
            $found['address'] = $details['address'] !== '' ? $details['address'] : $found['address'];

            $placeId = self::placeIdFromText($url);
            if ($placeId !== '') {
                $found['ok'] = true;
                $found['place_id'] = $placeId;
                return $found;
            }
            if ($hop === self::MAX_HOPS) {
                break;
            }
            $answer = ($this->fetcher)($url);
            if ($answer['location'] === '') {
                $placeId = self::placeIdFromText($answer['body']);
                if ($placeId !== '') {
                    $found['ok'] = true;
                    $found['place_id'] = $placeId;
                    return $found;
                }
                break;
            }
            $url = self::absolute($answer['location'], $url);
        }

        $found['message'] = 'We could not find a business in this link. Open your own business in Google Maps (not only the area), press Share, then Copy link.';
        return $found;
    }

    /** Is the input a link that should be looked up, rather than an ID? */
    public static function looksLikeLink(string $input): bool
    {
        return (bool)preg_match('#https?://|goo\.gl|g\.page|google\.#i', $input);
    }

    /** A Place ID written in the text, or worked out from the two numbers. */
    public static function placeIdFromText(string $text): string
    {
        // Twice, because a redirect often carries the target encoded.
        $plain = rawurldecode(rawurldecode($text));
        if (preg_match('/(?:query_place_id|place_?id)["\']?\s*[=:]\s*["\']?([A-Za-z0-9_-]{20,255})/i', $plain, $m)) {
            return $m[1];
        }
        if (preg_match('/(?:!1s|ftid=|["\'\/=])0x([0-9a-f]{1,16}):0x([0-9a-f]{1,16})/i', $plain, $m)
            && trim($m[1], '0') !== '' && trim($m[2], '0') !== '') {
            return self::placeIdFromNumbers($m[1], $m[2]);
        }
        return '';
    }

    /**
     * A "ChIJ..." Place ID is base64 of a small fixed frame around the
     * two 64-bit numbers of a Maps link, lowest byte first.
     */
    public static function placeIdFromNumbers(string $cellHex, string $featureHex): string
    {
        $bytes = static fn(string $hex): string => strrev((string)hex2bin(str_pad($hex, 16, '0', STR_PAD_LEFT)));
        $frame = "\x0A\x12\x09" . $bytes($cellHex) . "\x11" . $bytes($featureHex);
        return rtrim(strtr(base64_encode($frame), '+/', '-_'), '=');
    }

    /** @return array{name:string, address:string} */
    private static function nameAndAddress(string $url): array
    {
        $text = '';
        if (preg_match('#/maps/place/([^/@?]+)#', $url, $m)) {
            $text = urldecode($m[1]);
        } else {
            parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
            if (is_string($query['q'] ?? null) && isset($query['ftid'])) {
                $text = $query['q'];
            }
        }
        $text = trim(mb_scrub($text));
        if ($text === '' || preg_match('/^place_id:/i', $text)) {
            return ['name' => '', 'address' => ''];
        }
        $parts = array_map('trim', explode(',', $text, 2));
        return ['name' => mb_substr($parts[0], 0, 180), 'address' => mb_substr($parts[1] ?? '', 0, 1000)];
    }

    private static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && !isset($parts['port']) && !isset($parts['user'])
            && in_array(strtolower((string)($parts['host'] ?? '')), self::ALLOWED_HOSTS, true);
    }

    private static function absolute(string $location, string $base): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return preg_replace('#^http://#i', 'https://', $location) ?? $location;
        }
        return 'https://' . parse_url($base, PHP_URL_HOST) . '/' . ltrim($location, '/');
    }

    /** @return array{location:string, body:string} */
    private static function fetch(string $url): array
    {
        $empty = ['location' => '', 'body' => ''];
        if (!function_exists('curl_init')) {
            return $empty;
        }
        $body = '';
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            // Redirects are followed by resolve(), which checks each one.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT => 3,
            CURLOPT_TIMEOUT => self::TIMEOUT_SECONDS,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (Linux; Android 13) AppleWebKit/537.36 Chrome/130 Mobile Safari/537.36',
            CURLOPT_HTTPHEADER => ['Accept-Language: en-IN,en'],
            CURLOPT_ENCODING => '',
            CURLOPT_WRITEFUNCTION => static function ($ch, string $chunk) use (&$body): int {
                $body .= $chunk;
                return strlen($body) > 1500000 ? 0 : strlen($chunk);
            },
        ]);
        curl_exec($ch);
        $location = (string)curl_getinfo($ch, CURLINFO_REDIRECT_URL);
        return ['location' => $location, 'body' => $body];
    }
}
