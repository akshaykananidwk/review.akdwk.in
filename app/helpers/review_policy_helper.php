<?php
declare(strict_types=1);

/**
 * Google does not allow a business to discourage bad reviews, to ask only
 * happy customers, or to hand out ready-written ones. The homepage must not
 * promise any of that either.
 *
 * Homepage text can be edited in Global Settings, so old text with such a
 * promise may still be stored. It is left untouched there, but the public
 * page skips it, and Global Settings tells the owner which text to rewrite.
 */
const REVIEW_CLAIM_PATTERNS = [
    // Sorting customers by rating.
    '/\bgating\b/iu',
    '/\b(star|rating|review)s?[\s-]+filter/iu',
    '/\b(5|five)[\s-]*stars?\s+(go|goes|are sent)\b/iu',
    '/\b(low|bad|poor|negative)\s+(ratings?|reviews?|feedback)\b[^.!?]{0,40}\b(private|never|stay|stop|block|hidden|hide)/iu',
    // Promised ratings.
    '/\bonly\s+go(es)?\s+up\b/iu',
    '/\b(more|get|gets|getting|collect\w*|guarantee\w*|earn\w*|automatic\w*|daily)\b[^.!?]{0,30}\b(5|five)[\s-]*stars?\b/iu',
    '/\b(5|five)[\s-]*stars?\b[^.!?]{0,60}\b(automatic\w*|guarantee\w*|daily)\b/iu',
    '/\bpositive\s+(google\s+)?(reviews?|ratings?)\b/iu',
    // Reviews the customer did not write.
    '/\bAI[\s-]+(powered\s+|generated\s+|written\s+)?reviews?\s+(generator|text|writer)/iu',
    '/\b(ready|pre)[\s-]*(made|built|written)\b[^.!?]{0,30}\breviews?\b/iu',
];

function reviewClaimFound(string $text): bool
{
    foreach (REVIEW_CLAIM_PATTERNS as $pattern) {
        if (preg_match($pattern, $text) === 1) {
            return true;
        }
    }
    return false;
}

/** A stored homepage text, or the default when it makes such a claim. */
function homepageText(PDO $pdo, string $key, string $default): string
{
    $text = getSystemSetting($pdo, $key, $default);
    return reviewClaimFound($text) ? $default : $text;
}

/**
 * Keep only the entries (FAQs, testimonials) that make no such claim.
 *
 * @param array<int|string, mixed> $entries
 * @return array<int, mixed>
 */
function withoutReviewClaims(array $entries): array
{
    return array_values(array_filter($entries, static function (mixed $entry): bool {
        $text = is_array($entry)
            ? implode(' . ', array_filter($entry, 'is_scalar'))
            : (is_scalar($entry) ? (string)$entry : '');
        return !reviewClaimFound($text);
    }));
}
