<?php
declare(strict_types=1);

/**
 * Every function of the system, for the home page.
 *
 * The number shown on the page is counted from this list, so it can
 * never say more than what is written here. Add a line when a function
 * is added and remove it when one is removed. Only list what a business
 * can really use today.
 *
 * @param array{categories:int, services:int, designs:int} $counts
 * @return list<array{image:string, title:string, gu:string, items:list<array{0:string,1:string}>}>
 */
function siteFeatureGroups(array $counts): array
{
    $categories = $counts['categories'];
    $services = $counts['services'];
    $designs = $counts['designs'];

    return [
        [
            'image' => 'review',
            'title' => 'For your customer',
            'gu' => 'ગ્રાહક માટે સહેલું',
            'items' => [
                ['Review page on any phone', 'Opens from the QR code. No app, no login.'],
                ['One-tap star rating', 'From 1 to 5 stars, with your business name on top.'],
                ['Straight to Google', 'After 4 or 5 stars your own Google review form opens.'],
                ['Ready review text', 'The customer can change it or write their own.'],
                ['Spelling help', 'Corrects what the customer typed, in the same language.'],
                ['Private message', 'After 1 to 3 stars the customer can tell you what went wrong.'],
            ],
        ],
        [
            'image' => 'qr',
            'title' => 'QR code and standee',
            'gu' => 'QR કોડ અને સ્ટેન્ડી',
            'items' => [
                ['Your own QR code', 'Made the moment you register.'],
                ['One permanent link', 'A printed standee keeps working when you change your details.'],
                ['Print-ready A4 standee', 'With your business name and QR code already on it.'],
                $designs > 1
                    ? ['Design gallery', $designs . ' standee designs. Change yours at any time.']
                    : ['Standee gallery', 'Pick a design and create it again at any time.'],
                ['QR code download', 'For bills, visiting cards, menus and posters.'],
            ],
        ],
        [
            'image' => 'spark',
            'title' => 'AI writer',
            'gu' => 'AI રિવ્યૂ લખાણ',
            'items' => [
                ['Knows your trade', $categories > 1
                    ? $categories . ' types of business, each with its own wording.'
                    : 'The wording fits your type of business.'],
                ['Knows your services', $services > 1
                    ? 'Choose what you offer from ' . $services . ' services and facilities.'
                    : 'Choose the services and facilities you offer.'],
                ['Four tones', 'Professional, funny, enthusiastic or casual.'],
                ['Your keywords', 'Add up to 3 words people search for.'],
                ['Preview', 'Read sample texts before your customers see them.'],
                ['Automatic refill', 'New texts are written before the old ones run out.'],
            ],
        ],
        [
            'image' => 'chat',
            'title' => 'WhatsApp',
            'gu' => 'બધું WhatsApp પર',
            'items' => [
                ['Review invitation', 'Send your review link with a name and mobile number.'],
                ['Low-rating alert', 'A private message from a customer reaches you at once.'],
                ['Daily report at 10 PM', 'Today’s reviews next to yesterday’s.'],
                ['More numbers', 'Copies for your partner or manager.'],
                ['Balance reminder', 'Before your credits run out.'],
                ['Expiry reminder', 'Before your plan ends.'],
                ['Recharge invoice', 'Arrives right after the payment.'],
            ],
        ],
        [
            'image' => 'chart',
            'title' => 'Reports',
            'gu' => 'હિસાબ એક નજરમાં',
            'items' => [
                ['Live dashboard', 'Today, this week and this month.'],
                ['Scan count', 'How many people opened your review page.'],
                ['Completed and left', 'Who finished, who stopped, and the bounce rate.'],
                ['Activity history', 'Every rating with its date and time.'],
                ['Feedback inbox', 'All private messages in one place, new ones marked.'],
            ],
        ],
        [
            'image' => 'wallet',
            'title' => 'Wallet',
            'gu' => 'રિચાર્જ જેવું સહેલું',
            'items' => [
                ['Prepaid credits', 'Recharge like a mobile. No monthly contract.'],
                ['UPI and card', 'Pay online through Razorpay.'],
                ['Credits at once', 'They are in your wallet as soon as the payment is confirmed.'],
                ['Wallet history', 'Every recharge and every credit used.'],
            ],
        ],
        [
            'image' => 'lock',
            'title' => 'Connections and safety',
            'gu' => 'જોડાણ અને સલામતી',
            'items' => [
                ['Billing software link', 'Your POS can send the review invitation by itself.'],
                ['Partner panel', 'Resellers add and manage their own businesses.'],
                ['New password by OTP', 'Comes to your registered WhatsApp number.'],
                ['Login protection', 'Stops anyone who keeps guessing passwords.'],
                ['Robot protection', 'Works quietly in the background.'],
                ['Safe data', 'Encrypted connection and automatic backups.'],
            ],
        ],
    ];
}

/**
 * The numbers used in the list, straight from the database.
 *
 * @return array{categories:int, services:int, designs:int}
 */
function siteFeatureCounts(PDO $pdo): array
{
    $counts = ['categories' => 0, 'services' => 0, 'designs' => 0];
    foreach ([
        'categories' => 'SELECT COUNT(*) FROM business_categories WHERE is_active = 1',
        'services' => 'SELECT COUNT(*) FROM facilities WHERE is_active = 1',
        'designs' => 'SELECT COUNT(*) FROM standee_templates WHERE is_active = 1',
    ] as $key => $sql) {
        try {
            $counts[$key] = (int)$pdo->query($sql)->fetchColumn();
        } catch (Throwable) {
            // The text without a number is used.
        }
    }

    return $counts;
}
