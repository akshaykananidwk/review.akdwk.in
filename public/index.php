<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/settings_helper.php';

$pdo = getPDO();

// AK Earn: count this landing-page view for the daily totals push. One
// tiny upsert, wrapped so a missing table or a busy database can never
// cost us the page.
require_once __DIR__ . '/../app/services/AkEarnService.php';
AkEarnService::countVisit($pdo);

// ---------------------------------------------------------------------------
// CMS values (with safe fallbacks).
// ---------------------------------------------------------------------------
$systemName     = getSystemSetting($pdo, 'system_name', defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
$supportMobile  = getSystemSetting($pdo, 'support_mobile', '');
$helplineNumber = getSystemSetting($pdo, 'helpline_number', $supportMobile);
$globalLogoPath = getSystemSetting($pdo, 'global_logo_path', '');

$heroHeadline    = getSystemSetting($pdo, 'landing_hero_headline', 'Get More 5-Star Google Reviews — Automatically.');
$heroSubheadline = getSystemSetting($pdo, 'landing_hero_subheadline', 'AI-powered review collection for local businesses. Customers scan a QR code, share their experience, and your Google profile shines.');
$heroVideoUrl    = trim(getSystemSetting($pdo, 'landing_hero_video_url', ''));
$counterOffset   = (int)getSystemSetting($pdo, 'landing_live_counter_offset', '0');
$demoToken       = trim(getSystemSetting($pdo, 'landing_demo_qr_token', ''));
$showPricing     = (int)getSystemSetting($pdo, 'landing_show_pricing', '1') === 1;
$testimonialsRaw = getSystemSetting($pdo, 'landing_testimonials', '[]');
$testimonials    = json_decode($testimonialsRaw, true);
// Shown only after the owner has confirmed that a real customer said it.
$testimonials = array_values(array_filter(
    is_array($testimonials) ? $testimonials : [],
    static fn(mixed $t): bool => is_array($t) && ($t['confirmed'] ?? false) === true
));

$howItWorksRaw = getSystemSetting($pdo, 'homepage_how_it_works', '[]');
$howItWorks = json_decode($howItWorksRaw, true);
if (!is_array($howItWorks) || empty($howItWorks)) {
    $howItWorks = [
        'Customer scans your QR code',
        'They tap a star rating (1-5)',
        '5-stars go to Google, low ratings stay private',
    ];
}

// ---------------------------------------------------------------------------
// Live counters from real data.
// ---------------------------------------------------------------------------
// Counters come from a 10-minute cache: these are COUNT(*) over a table
// that grows with every QR scan, and running them in front of the
// visitor made time-to-first-byte climb as the product succeeded.
require_once __DIR__ . '/../app/helpers/landing_cache_helper.php';
$counters = landingCounters($pdo);
$todayCount = $counters['today'];
$totalCount = $counters['total'] + max(0, $counterOffset);
$activeBusinesses = $counters['businesses'];

// ---------------------------------------------------------------------------
// Every function of the system, counted from the list itself.
// ---------------------------------------------------------------------------
require_once __DIR__ . '/../app/helpers/asset_helper.php';
require_once __DIR__ . '/../app/helpers/site_features.php';
$featureGroups = siteFeatureGroups(siteFeatureCounts($pdo));
$featureCount = array_sum(array_map(static fn(array $g): int => count($g['items']), $featureGroups));

// ---------------------------------------------------------------------------
// Pricing plans (active only) — used for landing pricing section.
// ---------------------------------------------------------------------------
$plans = [];
try {
    $plans = $pdo->query("
        SELECT id, name, description, price_inr, credits, bonus_credits, is_popular
        FROM payment_plans
        WHERE is_active = 1
        ORDER BY sort_order ASC, price_inr ASC
    ")->fetchAll();
} catch (Throwable) {
    $plans = [];
}

// ---------------------------------------------------------------------------
// Determine demo target — real QR if admin pasted one, else a simulated page.
// ---------------------------------------------------------------------------
$demoUrl = APP_URL . '/demo.php';
if ($demoToken !== '') {
    $demoUrl = APP_URL . '/review.php?t=' . rawurlencode($demoToken);
}

// ---------------------------------------------------------------------------
// Helper: convert a YouTube URL into a clean embed URL.
// ---------------------------------------------------------------------------
function landing_embed_url(string $url): string
{
    if ($url === '') { return ''; }
    if (preg_match('#youtu\.be/([A-Za-z0-9_-]+)#', $url, $m)) {
        return 'https://www.youtube.com/embed/' . $m[1];
    }
    if (preg_match('#youtube\.com/watch\?v=([A-Za-z0-9_-]+)#', $url, $m)) {
        return 'https://www.youtube.com/embed/' . $m[1];
    }
    return $url;
}
$videoEmbed = landing_embed_url($heroVideoUrl);
$videoIsMp4 = (bool)preg_match('#\.mp4($|\?)#i', $heroVideoUrl);

$helplineTel = preg_replace('/[^0-9+]/', '', $helplineNumber) ?? '';

// ---------------------------------------------------------------------------
// SEO (all overridable from Global Settings; strong keyword-rich defaults).
// ---------------------------------------------------------------------------
$seoTitle = getSystemSetting(
    $pdo,
    'seo_title',
    $systemName . ' — Google Review QR Code Stand & AI Review Software for Local Business India'
);
$seoDescription = getSystemSetting(
    $pdo,
    'seo_description',
    'Get more 5-star Google reviews automatically with a smart QR code standee, AI review generator, '
    . 'star-rating gating and daily WhatsApp reports. Simple wallet pricing for shops, hotels '
    . 'and services across Gujarat — pay only for the reviews you collect.'
);
$seoKeywords = getSystemSetting(
    $pdo,
    'seo_keywords',
    'google review qr code, google review stand, google review software india, increase google reviews, '
    . 'review qr code standee, ai review generator, google review system gujarat, google review dwarka, '
    . 'review management software, 5 star review qr code, whatsapp review report, review qr stand price'
);
// This is a paid platform. Nothing on this page may advertise a free
// period unless one is actually configured, so any wording about a trial
// is built from signup_subscription_trial_days — which is 0 by default.
require_once __DIR__ . '/../app/helpers/subscription_helper.php';
$trialDays = max(0, (int)getSystemSetting($pdo, 'signup_subscription_trial_days', '0'));
$trialPeriod = $trialDays > 0 ? humanValidityPeriod($trialDays) : null;
$signupBonusCredits = max(0, (int)getSystemSetting($pdo, 'signup_bonus_amount', '0'));

$offerEnabled = (int)getSystemSetting($pdo, 'landing_offer_enabled', '0') === 1;
$offerText = getSystemSetting(
    $pdo,
    'landing_offer_text',
    $trialPeriod !== null
        ? '🎉 નવા વેપારીઓ માટે ' . $trialPeriod['gu'] . ' ની ટ્રાયલ — પછી વાપરો એટલું જ ચૂકવો.'
        : '📈 વાપરો એટલું જ ચૂકવો — કોઈ માસિક કરાર નહીં, કોઈ છૂપો ચાર્જ નહીં.'
);

// FAQ (visible section + FAQPage schema) — editable via `landing_faqs` JSON.
$faqsRaw = getSystemSetting($pdo, 'landing_faqs', '');
$faqs = json_decode($faqsRaw, true);
if (!is_array($faqs) || $faqs === []) {
    $faqs = [
        ['q' => 'What is a Google review QR code stand?', 'a' => 'It is a printed standee with a unique QR code for your business. Customers scan it, tap a star rating, and 4–5 star customers are guided straight to your Google review page — so your Google profile grows automatically.'],
        ['q' => 'How does the AI review generator work?', 'a' => 'The system keeps a ready buffer of natural, category-aware review texts for your business. A happy customer just taps once — no typing needed — and posts the review on Google in seconds.'],
        ['q' => 'What happens when a customer gives 1–3 stars?', 'a' => 'The customer can write you a private message. You get it on WhatsApp and in your dashboard at once, so you can put things right.'],
        ['q' => 'How does the pricing work?', 'a' => 'It is a wallet, like a mobile recharge. You top up credits and one credit is used only when a customer presses the button that opens Google. There is no monthly contract and no setup fee, so a quiet month simply costs you less.'],
        ['q' => 'Do I need any technical knowledge?', 'a' => 'No. Register your business, download your print-ready QR standee, and place it on your counter. Everything else — review flow, WhatsApp reports, analytics — runs automatically.'],
        ['q' => 'Do I have to pay before I can start?', 'a' => ($trialPeriod !== null
            ? 'New businesses get ' . $trialPeriod['en'] . ' to try the system, and recharge when it ends.'
            : 'Yes. Register your business, recharge your wallet, and your QR standee goes live straight away. You only pay for the reviews you actually collect.')],
    ];
}

$canonicalUrl = APP_URL . '/';
// A logo is square and crops badly in a link preview, so the purpose-
// built 1200x630 card is the default. An uploaded logo is only used if
// someone deliberately sets it as the social image.
$ogImage = APP_URL . '/assets/og-default.png';
$socialOverride = trim((string)getSystemSetting($pdo, 'seo_social_image', ''));
if ($socialOverride !== '') {
    $ogImage = preg_match('#^https?://#i', $socialOverride)
        ? $socialOverride
        : APP_URL . '/' . ltrim($socialOverride, '/');
}

$jsonLd = [
    [
        '@context' => 'https://schema.org',
        '@type' => 'SoftwareApplication',
        'name' => $systemName,
        'applicationCategory' => 'BusinessApplication',
        'operatingSystem' => 'Web',
        'url' => $canonicalUrl,
        'description' => $seoDescription,
        'featureList' => array_merge(...array_map(
            static fn(array $g): array => array_column($g['items'], 0),
            $featureGroups
        )),
        // Declaring price 0 told Google this was free software. It is a
        // paid wallet product, so the offer quotes the real per-review
        // price from settings.
        'offers' => [
            '@type' => 'Offer',
            'price' => (string)max(1, (int)getSystemSetting($pdo, 'price_per_review', '1')),
            'priceCurrency' => 'INR',
            'description' => 'Wallet-based pricing — pay per review collected, no monthly contract',
        ],
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'Organization',
        'name' => $systemName,
        'url' => $canonicalUrl,
        'logo' => $ogImage !== '' ? $ogImage : $canonicalUrl,
        'areaServed' => ['Devbhumi Dwarka', 'Gujarat', 'India'],
        'contactPoint' => array_filter([
            '@type' => 'ContactPoint',
            'contactType' => 'customer support',
            'telephone' => $helplineTel !== '' ? $helplineTel : null,
            'availableLanguage' => ['Gujarati', 'Hindi', 'English'],
        ]),
    ],
    [
        '@context' => 'https://schema.org',
        '@type' => 'FAQPage',
        'mainEntity' => array_map(static fn(array $f): array => [
            '@type' => 'Question',
            'name' => (string)($f['q'] ?? ''),
            'acceptedAnswer' => ['@type' => 'Answer', 'text' => (string)($f['a'] ?? '')],
        ], $faqs),
    ],
];
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title><?= htmlspecialchars($seoTitle) ?></title>
  <meta name="description" content="<?= htmlspecialchars($seoDescription) ?>">
  <meta name="keywords" content="<?= htmlspecialchars($seoKeywords) ?>">
  <meta name="robots" content="index, follow, max-image-preview:large">
  <link rel="canonical" href="<?= htmlspecialchars($canonicalUrl) ?>">
  <meta name="theme-color" content="#005f8f">
  <?php require __DIR__ . '/../app/views/partials/icons_head.php'; ?>
  <?php require __DIR__ . '/../app/views/partials/analytics_head.php'; ?>
  <meta name="geo.region" content="IN-GJ">
  <meta name="geo.placename" content="Devbhumi Dwarka, Gujarat, India">
  <!-- Open Graph / social sharing -->
  <meta property="og:type" content="website">
  <meta property="og:site_name" content="<?= htmlspecialchars($systemName) ?>">
  <meta property="og:title" content="<?= htmlspecialchars($seoTitle) ?>">
  <meta property="og:description" content="<?= htmlspecialchars($seoDescription) ?>">
  <meta property="og:url" content="<?= htmlspecialchars($canonicalUrl) ?>">
  <meta property="og:locale" content="en_IN">
  <meta property="og:locale:alternate" content="gu_IN">
  <?php if ($ogImage !== ''): ?><meta property="og:image" content="<?= htmlspecialchars($ogImage) ?>"><?php endif; ?>
  <meta name="twitter:card" content="summary_large_image">
  <meta name="twitter:title" content="<?= htmlspecialchars($seoTitle) ?>">
  <meta name="twitter:description" content="<?= htmlspecialchars($seoDescription) ?>">
  <?php if ($ogImage !== ''): ?><meta name="twitter:image" content="<?= htmlspecialchars($ogImage) ?>"><?php endif; ?>
  <script type="application/ld+json"><?= json_encode($jsonLd, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?></script>
  <?php require __DIR__ . '/../app/views/partials/public_base_css.php'; ?>
  <style>
    .offer{background:var(--gold);color:#2b1c00;text-align:center;padding:9px 20px;font-weight:600}
    .offer a{color:inherit;margin-left:6px}

    /* Top bar and first screen */
    .top{position:sticky;top:0;z-index:20;background:var(--sea);color:#fff}
    .top .wide{display:flex;align-items:center;justify-content:space-between;gap:16px;min-height:66px}
    .top nav{display:flex;align-items:center;gap:26px}
    .top nav a:not(.btn){color:#fff;text-decoration:none;font-weight:600}
    .top nav a:not(.btn):hover{text-decoration:underline;text-underline-offset:5px;text-decoration-color:var(--gold);text-decoration-thickness:2px}
    .top .btn{min-height:42px;padding:6px 18px;font-size:1.02rem}
    .hero{position:relative;background:radial-gradient(60% 70% at 74% 42%,#1287bd 0,rgba(18,135,189,0) 70%),linear-gradient(var(--sea),#00507a);color:#fff}
    .hero .wide{display:grid;align-items:center}
    .hero h1{font-size:clamp(2.3rem,1.5rem + 3.3vw,4.1rem);letter-spacing:-.01em}
    .hero .lead{margin-top:16px;max-width:33em;font-size:1.15rem;color:#dcedf5}
    .hero .gu{margin-top:10px;color:#ffd98a;font-weight:600}
    .go{display:flex;flex-wrap:wrap;gap:14px;margin-top:26px}
    .numbers{display:flex;flex-wrap:wrap;gap:10px 34px;margin:34px 0 0;padding:0;list-style:none}
    .numbers b{display:block;font:700 2.1rem/1 var(--display);color:#fff}
    .numbers span{color:#c4dfec;font-size:.98rem}
    .film{position:relative;aspect-ratio:16/9;border-radius:14px;overflow:hidden;background:var(--deep)}
    .film iframe,.film video{position:absolute;inset:0;width:100%;height:100%;border:0;object-fit:cover}
    @media (min-width:900px){
      .hero .wide{grid-template-columns:1.02fr 1fr;gap:28px;min-height:min(680px,100vh - 66px)}
      .hero .text{padding:44px 0 60px}
      .hero .scene{width:min(100%,540px);margin:14px auto -70px}
    }
    @media (max-width:899px){
      .top nav a:not(.btn):not(.keep){display:none}
      .top nav{gap:16px}
      .hero .text{display:contents}
      .hero h1{margin-top:24px}
      .hero .scene{order:1;width:min(100%,380px);margin:14px auto 0}
      .hero .numbers{order:2;margin:14px 0 26px;flex-wrap:nowrap;gap:18px}
      .hero .numbers li{flex:1 1 0}
      .hero .film{order:1;margin:26px 0 8px}
      .hero .numbers b{font-size:1.7rem}
      .hero .numbers span{font-size:.9rem}
      .go .btn{flex:1 1 140px}
    }

    /* Three steps, with the customer's phone to try */
    section{padding:72px 0}
    h2{font-size:clamp(1.85rem,1.4rem + 1.8vw,2.75rem)}
    .under{margin-top:8px;color:var(--soft)}
    .how .wide{display:grid;gap:44px}
    .how{padding-top:120px}
    .steps{margin:30px 0 0;padding:0;list-style:none;counter-reset:s}
    .steps li{counter-increment:s;display:flex;align-items:center;gap:18px;padding:15px 0;font:700 1.35rem/1.25 var(--display)}
    .steps li:before{content:counter(s);display:grid;place-items:center;flex:none;width:50px;height:50px;border-radius:50%;background:var(--sea);color:#fff;font-size:1.5rem;box-shadow:0 5px 0 var(--deep)}
    .steps li:nth-child(2):before{background:var(--gold);color:#2b1c00;box-shadow:0 5px 0 #c97f00}
    .steps li:nth-child(3):before{background:var(--leaf);box-shadow:0 5px 0 #0f4f2a}
    .try{perspective:1300px}
    .phone{width:min(330px,100%);margin:0 auto;padding:12px;border-radius:38px;background:#0c2230;box-shadow:-16px 26px 50px -18px rgba(0,61,92,.55);transform:rotateY(-13deg) rotateX(4deg);transition:transform .5s}
    .try:hover .phone,.try:focus-within .phone{transform:none}
    .screen{overflow:hidden;border-radius:27px;background:var(--mist)}
    .screen header{padding:26px 22px 18px;background:var(--sea);color:#fff}
    .screen header b{display:block;font:700 1.35rem/1.2 var(--display)}
    .rate{display:flex;justify-content:space-between;margin:16px 16px 0;padding:10px;border-radius:14px;background:#fff}
    .rate button{flex:1;padding:6px 0;border:0;background:none;cursor:pointer;color:#c3d3dc}
    .rate button.on{color:#ffa000}
    .rate svg{display:block;width:36px;height:36px;margin:auto;transition:transform .15s}
    .rate button:hover svg{transform:scale(1.14)}
    .answer{min-height:206px;margin:12px 16px 18px;padding:18px;border-radius:14px;background:#fff}
    .answer b{display:block;font:700 1.2rem/1.25 var(--display)}
    .answer p{margin-top:6px;color:var(--soft)}
    .answer em{display:block;margin-top:14px;padding:11px;border-radius:10px;background:var(--gold);color:#2b1c00;font:700 1.05rem/1.2 var(--display);text-align:center}
    .answer.private em{background:var(--sea);color:#fff}
    @media (min-width:900px){.how .wide{grid-template-columns:1.1fr 1fr;align-items:center}}
    @media (max-width:899px){section{padding:52px 0}.phone{transform:none}}

    /* All functions */
    .all{background:var(--mist)}
    .group{display:grid;gap:14px 44px;padding:34px 0;border-top:1px solid var(--line)}
    .group:first-of-type{margin-top:28px}
    .group:last-child{padding-bottom:0}
    .group .name{display:flex;align-items:center;gap:16px}
    .group img{flex:none;width:104px;height:104px}
    .group h3{font-size:1.55rem}
    .group .name span{color:var(--soft)}
    .group ul{display:grid;padding:0;list-style:none}
    .group li b{display:block;font-weight:600}
    .group li span{color:var(--soft)}
    @media (min-width:900px){
      .group{grid-template-columns:236px 1fr}
      .group .name{flex-direction:column;align-items:flex-start;gap:6px}
      .group img{width:132px;height:132px;margin:-10px 0 0 -12px}
      .group ul{grid-template-columns:repeat(3,1fr);gap:22px 34px;align-content:center}
    }
    @media (max-width:899px){
      .group{padding:24px 0}
      .group img{width:84px;height:84px;margin-left:-8px}
      .group ul{grid-template-columns:1fr 1fr;gap:14px 18px}
      .group li{font-size:.97rem;line-height:1.4}
    }
    @supports (animation-timeline:view()){
      @media (prefers-reduced-motion:no-preference){
        .group img{animation:rise linear both;animation-timeline:view();animation-range:entry 0% cover 30%}
        @keyframes rise{from{transform:rotate(-24deg) scale(.6)}to{transform:none}}
      }
    }

    /* Prices */
    .plans{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(230px,100%),1fr));gap:20px;margin-top:38px;align-items:stretch}
    .plan{display:flex;flex-direction:column;padding:26px 24px;border:2px solid var(--line);border-radius:16px;background:#fff}
    .plan h3{font-size:1.35rem;color:var(--sea)}
    .plan .price{margin:8px 0 14px;font:700 2.7rem/1 var(--display)}
    .plan ul{padding:0;list-style:none;flex:1}
    .plan li{padding:7px 0;border-top:1px solid var(--line)}
    .plan .btn{margin-top:18px}
    .plan.best{background:var(--sea);border-color:var(--sea);color:#fff;box-shadow:0 22px 40px -20px rgba(0,61,92,.8)}
    .plan.best h3{color:#fff}
    .plan.best li{border-color:rgba(255,255,255,.28)}
    @media (max-width:899px){
      .plans{grid-template-columns:repeat(2,minmax(0,1fr));gap:26px 12px;margin-top:34px}
      .plan{padding:20px clamp(10px,4vw,16px) 18px}
      .plan .price{font-size:clamp(1.6rem,8vw,2rem)}
      .plan .btn{padding:8px}
    }
    .plan .tag{align-self:flex-start;margin:-40px 0 8px;white-space:nowrap;padding:4px 13px;border-radius:8px;background:var(--gold);color:#2b1c00;font-weight:600}

    /* Words of customers, questions, end */
    .said{background:var(--mist)}
    .said .wide>div{display:grid;grid-template-columns:repeat(auto-fit,minmax(min(300px,100%),1fr));gap:34px;margin-top:30px}
    .said blockquote{margin:0;font-size:1.15rem}
    .said figure{margin:0}
    .said figcaption{margin-top:10px;color:var(--soft)}
    .said svg{display:inline-block;width:20px;height:20px;color:#e08e00}
    .faq .wide{max-width:820px}
    .faq details{border-bottom:1px solid var(--line)}
    .faq details:first-of-type{margin-top:22px}
    .faq summary{display:flex;justify-content:space-between;gap:20px;padding:18px 0;cursor:pointer;font:700 1.2rem/1.3 var(--display);list-style:none}
    .faq summary::-webkit-details-marker{display:none}
    .faq summary:after{content:"+";flex:none;width:28px;color:var(--sea);font-size:1.7rem;line-height:1;text-align:center;transition:transform .2s}
    .faq [open] summary:after{transform:rotate(45deg)}
    .faq details p{padding:0 40px 20px 0;color:var(--soft)}
    .end{padding:0;background:var(--sea);color:#fff}
    .end .wide{display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:26px;padding:52px 0}
    .end p{margin-top:8px;color:#dcedf5}
    .end .go{margin:0}
    footer{background:var(--deep);color:#bcd6e3;padding:34px 0}
    footer .wide{display:flex;flex-wrap:wrap;justify-content:space-between;gap:16px 40px}
    footer .links{display:flex;flex-wrap:wrap;gap:8px 24px}
    footer .links a{color:#e6f2f8;text-decoration:none;padding:5px 0}
    footer .links a:hover{text-decoration:underline}
    @media (max-width:560px){.end .go{width:100%}}
  </style>
  <script type="speculationrules">{"prefetch":[{"where":{"selector_matches":"a[data-next]"},"eagerness":"moderate"}]}</script>
</head>
<body>
<?php
$star = '<svg viewBox="0 0 24 24" aria-hidden="true"><path fill="currentColor" d="M12 1.8l3.1 6.4 7 1-5.1 4.9 1.2 7L12 17.8l-6.2 3.3 1.2-7L1.9 9.2l7-1z"/></svg>';
$hasPrices = $showPricing && !empty($plans);
$hasVideo = $heroVideoUrl !== '';
?>

<?php if ($offerEnabled && trim($offerText) !== ''): ?>
<div class="offer"><?= htmlspecialchars($offerText) ?> <a href="<?= APP_URL ?>/register.php" data-next>હમણાં જ જોડાઓ</a></div>
<?php endif; ?>

<header class="top">
  <div class="wide">
    <a class="brand" href="<?= APP_URL ?>/">
      <?php if ($globalLogoPath !== ''): ?>
        <img src="<?= APP_URL . '/' . htmlspecialchars($globalLogoPath) ?>" alt="">
      <?php else: ?>
        <i aria-hidden="true">K</i>
      <?php endif; ?>
      <span><?= htmlspecialchars($systemName) ?></span>
    </a>
    <nav aria-label="Main">
      <a href="#features">Functions</a>
      <a href="#how">How it works</a>
      <?php if ($hasPrices): ?><a href="#pricing">Prices</a><?php endif; ?>
      <a href="#faq">Questions</a>
      <a class="keep" href="<?= APP_URL ?>/login.php" data-next>Login</a>
      <a class="btn" href="<?= APP_URL ?>/register.php" data-next>Register</a>
    </nav>
  </div>
</header>

<main>
<div class="hero">
  <div class="wide">
    <div class="text">
      <h1><?= str_replace(' — ', "\u{00A0}— ", htmlspecialchars($heroHeadline)) ?></h1>
      <p class="lead"><?= htmlspecialchars($heroSubheadline) ?></p>
      <p class="gu" lang="gu">કાઉન્ટર પર એક QR મૂકો. ગ્રાહક સ્કેન કરે અને Google પર રિવ્યૂ લખે.</p>
      <div class="go">
        <a class="btn" href="<?= APP_URL ?>/register.php" data-next>Register now</a>
        <a class="btn plain" href="<?= htmlspecialchars($demoUrl) ?>" target="_blank" rel="noopener">Try the demo</a>
      </div>
      <ul class="numbers">
        <?php if ($totalCount > 0): ?><li><b><?= indianNumber($totalCount) ?></b><span>customers sent to Google</span></li><?php endif; ?>
        <?php if ($activeBusinesses > 1): ?><li><b><?= indianNumber($activeBusinesses) ?></b><span>local businesses</span></li><?php endif; ?>
        <li><b><?= $featureCount ?></b><span>functions included</span></li>
      </ul>
    </div>
    <?php if ($hasVideo): ?>
      <div class="film">
        <?php if ($videoIsMp4): ?>
          <video src="<?= htmlspecialchars($heroVideoUrl) ?>" autoplay muted loop playsinline preload="metadata"></video>
        <?php else: ?>
          <iframe src="<?= htmlspecialchars($videoEmbed) ?>?rel=0&amp;modestbranding=1" title="<?= htmlspecialchars($systemName) ?> video" loading="lazy" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
        <?php endif; ?>
      </div>
    <?php else: ?>
      <?php $sceneFirst = true; require __DIR__ . '/../app/views/partials/scene3d.php'; ?>
    <?php endif; ?>
  </div>
</div>

<section class="how" id="how">
  <div class="wide">
    <div>
      <h2>How it works</h2>
      <p class="under" lang="gu">ગ્રાહકે કોઈ એપ ડાઉનલોડ કરવાની નથી.</p>
      <ol class="steps">
        <?php foreach ($howItWorks as $step): ?>
          <li><?= htmlspecialchars((string)$step) ?></li>
        <?php endforeach; ?>
      </ol>
    </div>
    <div class="try">
      <div class="phone">
        <div class="screen">
          <header><b>Your Shop</b>How was your visit?</header>
          <div class="rate" role="group" aria-label="Try it: choose a rating">
            <?php for ($i = 1; $i <= 5; $i++): ?>
              <button type="button" class="on" data-star="<?= $i ?>" aria-label="<?= $i ?> star<?= $i > 1 ? 's' : '' ?>"><?= $star ?></button>
            <?php endfor; ?>
          </div>
          <div class="answer" aria-live="polite">
            <b>Thank you!</b>
            <p>A ready text appears. The customer can change it, copy it and post it.</p>
            <em>Open Google</em>
          </div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="all" id="features">
  <div class="wide">
    <h2><?= $featureCount ?> functions in one system</h2>
    <p class="under" lang="gu">નાની દુકાન હોય કે મોટી હોટેલ, બધું એક જ જગ્યાએ.</p>
    <?php foreach ($featureGroups as $group): ?>
      <div class="group">
        <div class="name">
          <img src="<?= assetUrl('3d/' . $group['image'] . '.webp') ?>" width="240" height="240" loading="lazy" alt="">
          <div>
            <h3><?= htmlspecialchars($group['title']) ?></h3>
            <span lang="gu"><?= htmlspecialchars($group['gu']) ?></span>
          </div>
        </div>
        <ul>
          <?php foreach ($group['items'] as [$name, $text]): ?>
            <li><b><?= htmlspecialchars($name) ?></b><span><?= htmlspecialchars($text) ?></span></li>
          <?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
</section>

<?php if ($hasPrices): ?>
<section id="pricing">
  <div class="wide">
    <h2>Pay only for what you use</h2>
    <p class="under">Recharge once, use it until it is finished. <span lang="gu">મોબાઇલ રિચાર્જ જેવું જ.</span></p>
    <div class="plans">
      <?php foreach ($plans as $plan):
        $credits = (int)$plan['credits'];
        $bonus = (int)$plan['bonus_credits'];
        // Nobody sends ten million customers to Google: that is how an
        // unlimited pack is stored.
        $unlimited = $credits >= 10000000;
        $best = (int)$plan['is_popular'] === 1;
      ?>
        <div class="plan<?= $best ? ' best' : '' ?>">
          <?php if ($best): ?><span class="tag">Most popular</span><?php endif; ?>
          <h3><?= htmlspecialchars((string)$plan['name']) ?></h3>
          <div class="price">&#8377;<?= indianNumber((int)$plan['price_inr']) ?></div>
          <ul>
            <?php if (trim((string)($plan['description'] ?? '')) !== ''): ?><li><?= htmlspecialchars((string)$plan['description']) ?></li><?php endif; ?>
            <?php if ($unlimited): ?>
              <li><strong>Unlimited</strong> credits</li>
            <?php else: ?>
              <li><strong><?= indianNumber($credits + $bonus) ?></strong> credits</li>
              <?php if ($bonus > 0): ?><li><?= indianNumber($bonus) ?> of them as a bonus</li><?php endif; ?>
            <?php endif; ?>
            <li>All functions for your business</li>
          </ul>
          <a class="btn<?= $best ? '' : ' plain' ?>" href="<?= APP_URL ?>/register.php" data-next aria-label="Choose <?= htmlspecialchars((string)$plan['name']) ?>">Choose</a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($testimonials !== []): ?>
<section class="said">
  <div class="wide">
    <h2>What shop owners say</h2>
    <div>
      <?php foreach ($testimonials as $t):
        $rating = max(1, min(5, (int)($t['rating'] ?? 5)));
        $who = array_filter([(string)($t['name'] ?? ''), (string)($t['business'] ?? '')], static fn(string $s): bool => trim($s) !== '');
      ?>
        <figure>
          <span role="img" aria-label="<?= $rating ?> out of 5 stars"><?= str_repeat($star, $rating) ?></span>
          <blockquote><?= htmlspecialchars((string)($t['quote'] ?? '')) ?></blockquote>
          <figcaption><?= htmlspecialchars(implode(', ', $who)) ?></figcaption>
        </figure>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="faq" id="faq">
  <div class="wide">
    <h2>Questions</h2>
    <?php foreach ($faqs as $faq): ?>
      <details>
        <summary><?= htmlspecialchars((string)($faq['q'] ?? '')) ?></summary>
        <p><?= htmlspecialchars((string)($faq['a'] ?? '')) ?></p>
      </details>
    <?php endforeach; ?>
  </div>
</section>

<section class="end">
  <div class="wide">
    <div>
      <h2>Your QR code is ready as soon as you register</h2>
      <p>
        <?php if ($signupBonusCredits > 0): ?>
          Register now. <?= indianNumber($signupBonusCredits) ?> sign-up credits are added to your wallet.
        <?php elseif ($trialPeriod !== null): ?>
          Register now and try it for <?= htmlspecialchars($trialPeriod['en']) ?>.
        <?php else: ?>
          Register, recharge your wallet and print your standee.
        <?php endif; ?>
      </p>
    </div>
    <div class="go">
      <a class="btn" href="<?= APP_URL ?>/register.php" data-next>Register now</a>
      <?php if ($helplineTel !== ''): ?><a class="btn plain" href="tel:<?= htmlspecialchars($helplineTel) ?>">Call <?= htmlspecialchars($helplineNumber) ?></a><?php endif; ?>
    </div>
  </div>
</section>
</main>

<footer>
  <div class="wide">
    <div>&copy; <?= date('Y') ?> <?= htmlspecialchars($systemName) ?></div>
    <div class="links">
      <a href="<?= APP_URL ?>/login.php" data-next>Login</a>
      <a href="<?= APP_URL ?>/register.php" data-next>Register</a>
      <a href="<?= APP_URL ?>/forgot_password.php">Forgot password</a>
      <a href="<?= htmlspecialchars($demoUrl) ?>" target="_blank" rel="noopener">Demo</a>
      <a href="<?= APP_URL ?>/privacy.php">Privacy Policy</a>
      <a href="<?= APP_URL ?>/terms.php">Terms &amp; Conditions</a>
    </div>
  </div>
</footer>

<script>
// The small phone: tap a star and see what the customer sees.
(function(){
  var stars=[].slice.call(document.querySelectorAll('[data-star]')),box=document.querySelector('.answer');
  var says={
    good:['Thank you!','A ready text appears. The customer can change it, copy it and post it.','Open Google'],
    bad:['Sorry about that','The customer can write to you privately. You get it on WhatsApp at once.','Send to the owner']
  };
  stars.forEach(function(s){s.addEventListener('click',function(){
    var n=+s.getAttribute('data-star'),t=n>3?says.good:says.bad;
    stars.forEach(function(x){x.classList.toggle('on',+x.getAttribute('data-star')<=n);});
    box.classList.toggle('private',n<4);
    box.children[0].textContent=t[0];box.children[1].textContent=t[1];box.children[2].textContent=t[2];
  });});
})();
</script>
<?php require __DIR__ . '/../app/views/partials/cookie_banner.php'; ?>
<?php require __DIR__ . '/../app/views/partials/ak_connect_tag.php'; ?>
</body>
</html>
