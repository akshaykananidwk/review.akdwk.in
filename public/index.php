<?php
declare(strict_types=1);
require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/settings_helper.php';

$pdo = getPDO();

require_once __DIR__ . '/../app/services/AttributionService.php';
AttributionService::remember();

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

require_once __DIR__ . '/../app/helpers/review_policy_helper.php';
$heroHeadline    = homepageText($pdo, 'landing_hero_headline', 'Make It Easy for Every Customer to Review You on Google.');
$heroSubheadline = homepageText($pdo, 'landing_hero_subheadline', 'Put a QR standee on your counter. Customers scan it, write about their visit in their own words, and post it on Google.');
$heroVideoUrl    = trim(getSystemSetting($pdo, 'landing_hero_video_url', ''));
$demoToken       = trim(getSystemSetting($pdo, 'landing_demo_qr_token', ''));
$showPricing     = (int)getSystemSetting($pdo, 'landing_show_pricing', '1') === 1;
$testimonialsRaw = getSystemSetting($pdo, 'landing_testimonials', '[]');
$testimonials    = json_decode($testimonialsRaw, true);
$testimonials = is_array($testimonials) ? withoutReviewClaims($testimonials) : [];

$howItWorksRaw = getSystemSetting($pdo, 'homepage_how_it_works', '[]');
$howItWorks = json_decode($howItWorksRaw, true);
if (!is_array($howItWorks) || empty($howItWorks) || withoutReviewClaims($howItWorks) !== array_values($howItWorks)) {
    $howItWorks = [
        'Customer scans your QR code',
        'They choose a star rating and write in their own words',
        'They post it on Google with one button, whatever the rating',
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
$activeBusinesses = $counters['businesses'];
// Real numbers only, and only those the owner has not set a higher bar for.
$visibleCounters = landingVisibleCounters($pdo, $counters);

// ---------------------------------------------------------------------------
// Pricing plans (active only) — used for landing pricing section.
// ---------------------------------------------------------------------------
$plans = [];
try {
    require_once __DIR__ . '/../app/helpers/subscription_helper.php';
    $onWebsite = paymentPlansHaveWebsiteSwitch($pdo) ? 'AND show_on_website = 1' : '';
    $plans = $pdo->query("
        SELECT id, name, description, price_inr, credits, bonus_credits, is_popular
        FROM payment_plans
        WHERE is_active = 1 {$onWebsite}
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
$hasHeroVideo = $heroVideoUrl !== '';
$videoIsMp4 = (bool)preg_match('#\.mp4($|\?)#i', $heroVideoUrl);

$helplineTel = preg_replace('/[^0-9+]/', '', $helplineNumber) ?? '';

// ---------------------------------------------------------------------------
// SEO (all overridable from Global Settings; strong keyword-rich defaults).
// ---------------------------------------------------------------------------
$seoTitle = homepageText(
    $pdo,
    'seo_title',
    $systemName . ' — Google Review QR Code Stand & Software for Local Business India'
);
$seoDescription = homepageText(
    $pdo,
    'seo_description',
    'A QR code standee that takes your customers to your Google review page, where they write in '
    . 'their own words. Private messages and daily WhatsApp reports for shops, hotels and services '
    . 'across Gujarat, with simple wallet pricing.'
);
$seoKeywords = homepageText(
    $pdo,
    'seo_keywords',
    'google review qr code, google review stand, google review software india, increase google reviews, '
    . 'review qr code standee, google review system gujarat, google review dwarka, '
    . 'review management software, whatsapp review report, review qr stand price'
);
// This is a paid platform. Nothing on this page may advertise a free
// period unless one is actually configured, so any wording about a trial
// is built from signup_subscription_trial_days — which is 0 by default.
require_once __DIR__ . '/../app/helpers/subscription_helper.php';
$trialDays = max(0, (int)getSystemSetting($pdo, 'signup_subscription_trial_days', '0'));
$trialPeriod = $trialDays > 0 ? humanValidityPeriod($trialDays) : null;
$signupBonusCredits = max(0, (int)getSystemSetting($pdo, 'signup_bonus_amount', '0'));

$offerEnabled = (int)getSystemSetting($pdo, 'landing_offer_enabled', '0') === 1;
$offerText = homepageText(
    $pdo,
    'landing_offer_text',
    $trialPeriod !== null
        ? '🎉 નવા વેપારીઓ માટે ' . $trialPeriod['gu'] . ' ની ટ્રાયલ — પછી વાપરો એટલું જ ચૂકવો.'
        : '📈 વાપરો એટલું જ ચૂકવો — કોઈ માસિક કરાર નહીં, કોઈ છૂપો ચાર્જ નહીં.'
);

// FAQ (visible section + FAQPage schema) — editable via `landing_faqs` JSON.
$faqsRaw = getSystemSetting($pdo, 'landing_faqs', '');
$faqs = json_decode($faqsRaw, true);
$faqs = is_array($faqs) ? withoutReviewClaims($faqs) : [];
if ($faqs === []) {
    $faqs = [
        ['q' => 'What is a Google review QR code stand?', 'a' => 'It is a printed standee with a unique QR code for your business. A customer scans it, chooses a star rating, writes about the visit in their own words and posts it on your Google review page.'],
        ['q' => 'Who writes the review?', 'a' => 'The customer does. The page asks a few simple questions, such as what they bought and how the service was, to help them think of what to say. Nothing is written for them. If they like, they can have the spelling of their own text checked.'],
        ['q' => 'What happens when a customer gives a low rating?', 'a' => 'The same as for any other rating: every customer gets the same Post on Google button. Anyone can also send you a private message from the page, and you can read those in your dashboard.'],
        ['q' => 'How does the pricing work?', 'a' => 'It is a wallet, like a mobile recharge. You top up credits and credits are used once for each customer who goes on to Google to post a review. There is no monthly contract and no setup fee, so a quiet month simply costs you less.'],
        ['q' => 'Do I need any technical knowledge?', 'a' => 'No. Register your business, download your print-ready QR standee, and place it on your counter. The review page, WhatsApp reports and dashboard are already set up for you.'],
        ['q' => 'Do I have to pay before I can start?', 'a' => ($trialPeriod !== null
            ? 'New businesses get ' . $trialPeriod['en'] . ' to try the system, and recharge when it ends.'
            : 'Yes. Register your business, recharge your wallet, and your QR standee goes live straight away. Credits are used only when a customer goes on to Google.')],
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
        // Declaring price 0 told Google this was free software. It is a
        // paid wallet product, so the offer quotes the real price per
        // customer sent to Google, from settings.
        'offers' => [
            '@type' => 'Offer',
            'price' => (string)max(1, (int)getSystemSetting($pdo, 'price_per_review', '1')),
            'priceCurrency' => 'INR',
            'description' => 'Wallet-based pricing: credits are used once for each customer who goes to Google to post a review, no monthly contract',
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
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
  <style>
    :root{
      --peacock:#005f8f; --peacock-dark:#004367;
      --deepyellow:#f4b400; --gold:#d4af37;
      --ink:#0f172a; --muted:#475569; --bg:#f7f8fc;
    }
    *{box-sizing:border-box}
    html,body{margin:0;padding:0;scroll-behavior:smooth}
    body{font-family:'Plus Jakarta Sans',Segoe UI,Arial,sans-serif;color:var(--ink);background:#fff;line-height:1.55}
    img{max-width:100%;display:block}
    a{color:var(--peacock)}
    .container{max-width:1180px;margin:0 auto;padding:0 20px}

    /* ---------- Header ---------- */
    .site-header{position:sticky;top:0;z-index:50;background:rgba(255,255,255,.92);backdrop-filter:saturate(180%) blur(14px);border-bottom:1px solid #e2e8f0}
    .site-header .row{display:flex;align-items:center;justify-content:space-between;padding:14px 0;gap:14px}
    .brand{display:flex;align-items:center;gap:10px;text-decoration:none;color:var(--peacock);font-weight:800;font-size:1.05rem}
    .brand .b-logo{width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,var(--deepyellow),var(--gold));display:grid;place-items:center;color:#1e293b;font-weight:800}
    .brand img{max-height:32px}
    .nav-links{display:flex;gap:18px;align-items:center}
    .nav-links a{color:var(--ink);text-decoration:none;font-weight:600;font-size:.95rem}
    .nav-links a:hover{color:var(--peacock)}
    .btn{display:inline-flex;align-items:center;justify-content:center;gap:8px;padding:11px 18px;border-radius:12px;text-decoration:none;font-weight:700;border:0;cursor:pointer;font-size:.95rem;font-family:inherit;line-height:1}
    .btn-primary{background:linear-gradient(90deg,var(--deepyellow),var(--gold));color:#1e293b;box-shadow:0 8px 22px rgba(244,180,0,.3)}
    .btn-primary:hover{transform:translateY(-1px)}
    .btn-ghost{background:transparent;color:var(--peacock);border:2px solid var(--peacock)}
    .btn-dark{background:var(--peacock);color:#fff}
    .btn-lg{padding:14px 24px;font-size:1.02rem}
    @media (max-width:760px){.nav-links a:not(.btn){display:none}}

    /* ---------- Hero ---------- */
    .hero{padding:60px 0 40px;background:radial-gradient(1100px 500px at 20% -10%, rgba(0,95,143,.12), transparent 60%), radial-gradient(900px 400px at 100% 10%, rgba(244,180,0,.18), transparent 60%)}
    .hero-grid{display:grid;gap:40px;grid-template-columns:1fr;align-items:center}
    @media(min-width:900px){.hero-grid{grid-template-columns:1.05fr .95fr}}
    /* No video set: one centred column instead of a gap beside the text. */
    .hero-solo{grid-template-columns:1fr;text-align:center}
    .hero .hero-solo h1{max-width:860px;margin-left:auto;margin-right:auto}
    .hero .hero-solo p.lead{margin-left:auto;margin-right:auto}
    .hero-solo .hero-cta,.hero-solo .hero-trust{justify-content:center}
    .eyebrow{display:inline-block;background:#fff;border:1px solid #e2e8f0;padding:6px 12px;border-radius:999px;font-size:.78rem;font-weight:700;color:var(--peacock);letter-spacing:.6px}
    .hero h1{font-size:clamp(1.95rem,3.6vw,3.1rem);line-height:1.1;margin:14px 0 14px;color:var(--ink);font-weight:800}
    .hero h1 .accent{background:linear-gradient(90deg,var(--peacock),#0284c7);-webkit-background-clip:text;-webkit-text-fill-color:transparent;background-clip:text}
    .hero p.lead{font-size:1.08rem;color:var(--muted);margin:0 0 22px;max-width:560px}
    .hero-cta{display:flex;gap:10px;flex-wrap:wrap}
    .hero-trust{display:flex;gap:18px;align-items:center;margin-top:24px;flex-wrap:wrap;color:#475569;font-size:.88rem}
    .hero-trust strong{color:var(--ink)}
    .hero-media{position:relative;border-radius:24px;overflow:hidden;box-shadow:0 30px 60px -20px rgba(0,95,143,.25);background:#0f172a;aspect-ratio:16/9}
    .hero-media iframe,.hero-media video{position:absolute;inset:0;width:100%;height:100%;border:0}

    /* ---------- Live counter strip ---------- */
    .counters{padding:10px 0 30px}
    .counter-grid{display:grid;gap:14px;grid-template-columns:1fr}
    /* Any number of counters fills the row, since each can be hidden. */
    @media(min-width:760px){.counter-grid{grid-template-columns:repeat(auto-fit,minmax(220px,1fr))}}
    .counter{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:22px;text-align:center;position:relative;overflow:hidden}
    .counter::before{content:"";position:absolute;top:0;left:0;right:0;height:4px;background:linear-gradient(90deg,var(--deepyellow),var(--gold))}
    .counter .num{font-size:2.4rem;font-weight:800;color:var(--peacock);line-height:1}
    .counter .lbl{color:#64748b;margin-top:6px;font-weight:600;font-size:.92rem}
    .counter .live-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:#10b981;margin-right:6px;animation:pulseDot 1.4s infinite}
    @keyframes pulseDot{0%,100%{opacity:1}50%{opacity:.35}}

    /* ---------- Sections ---------- */
    section{padding:60px 0}
    .section-eyebrow{text-align:center;color:var(--peacock);font-weight:800;font-size:.85rem;letter-spacing:1px;text-transform:uppercase;margin-bottom:8px}
    .section-title{text-align:center;font-size:clamp(1.6rem,2.6vw,2.2rem);font-weight:800;margin:0 0 14px;color:var(--ink)}
    .section-sub{text-align:center;color:var(--muted);max-width:640px;margin:0 auto 36px}

    /* Features */
    .features-grid{display:grid;gap:18px;grid-template-columns:1fr}
    @media(min-width:760px){.features-grid{grid-template-columns:repeat(3,1fr)}}
    .feature{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;transition:all .2s}
    .feature:hover{border-color:var(--deepyellow);transform:translateY(-3px);box-shadow:0 18px 40px -16px rgba(0,95,143,.18)}
    .feature .ico{width:48px;height:48px;border-radius:12px;background:linear-gradient(135deg,var(--peacock),var(--peacock-dark));color:#fff;display:grid;place-items:center;font-size:1.3rem;font-weight:800;margin-bottom:14px}
    .feature h3{margin:0 0 8px;font-size:1.1rem;color:var(--ink)}
    .feature p{margin:0;color:var(--muted);font-size:.95rem}

    /* How it works */
    .how-bg{background:linear-gradient(180deg,#f8fafc,#fff)}
    .steps{display:grid;gap:18px;grid-template-columns:1fr;counter-reset:step}
    @media(min-width:760px){.steps{grid-template-columns:repeat(3,1fr)}}
    .step{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;position:relative}
    .step::before{counter-increment:step;content:counter(step);position:absolute;top:-18px;left:24px;width:36px;height:36px;border-radius:50%;background:var(--deepyellow);color:#1e293b;display:grid;place-items:center;font-weight:800;font-size:1.05rem;box-shadow:0 6px 14px rgba(244,180,0,.4)}
    .step h3{margin:14px 0 6px;font-size:1.05rem;color:var(--ink)}
    .step p{margin:0;color:var(--muted);font-size:.93rem}

    /* Pricing */
    .pricing-grid{display:grid;gap:18px;grid-template-columns:1fr}
    @media(min-width:760px){.pricing-grid{grid-template-columns:repeat(3,1fr)}}
    .price-card{position:relative;background:#fff;border:2px solid #e2e8f0;border-radius:20px;padding:28px;text-align:center;transition:all .2s}
    .price-card:hover{transform:translateY(-3px);box-shadow:0 20px 40px -18px rgba(0,95,143,.2)}
    .price-card.popular{border-color:var(--deepyellow);box-shadow:0 18px 36px -14px rgba(244,180,0,.3)}
    .price-card .badge{position:absolute;top:-14px;left:50%;transform:translateX(-50%);background:var(--deepyellow);color:#1e293b;padding:5px 16px;border-radius:999px;font-weight:800;font-size:.74rem;letter-spacing:.5px}
    .price-card h3{margin:6px 0 4px;font-size:1.15rem;color:var(--peacock)}
    .price-card .desc{color:#64748b;font-size:.85rem;min-height:34px}
    .price-card .price{font-size:2.6rem;font-weight:800;color:var(--ink);line-height:1;margin:14px 0 4px}
    .price-card .price small{font-size:.85rem;color:#64748b;font-weight:600}
    .price-card ul{list-style:none;padding:0;margin:18px 0;text-align:left}
    .price-card ul li{padding:6px 0;color:var(--ink);font-size:.93rem;display:flex;align-items:start;gap:8px}
    .price-card ul li::before{content:"✔";color:#16a34a;font-weight:800}

    /* Testimonials */
    .testimonials-grid{display:grid;gap:18px;grid-template-columns:1fr}
    @media(min-width:760px){.testimonials-grid{grid-template-columns:repeat(3,1fr)}}
    .quote-card{background:#fff;border:1px solid #e2e8f0;border-radius:18px;padding:24px;position:relative}
    .quote-card .stars{color:#d97706;font-size:1.05rem;letter-spacing:2px;margin-bottom:10px}
    .quote-card p{margin:0 0 16px;color:var(--ink);font-size:.97rem;line-height:1.6}
    .quote-card .who{display:flex;align-items:center;gap:12px;border-top:1px solid #f1f5f9;padding-top:14px}
    .quote-card .avatar{width:40px;height:40px;border-radius:50%;background:linear-gradient(135deg,var(--peacock),var(--peacock-dark));color:#fff;display:grid;place-items:center;font-weight:800}
    .quote-card .name{font-weight:700;color:var(--ink);font-size:.92rem;line-height:1.2}
    .quote-card .biz{color:#64748b;font-size:.82rem}

    /* Final CTA */
    .cta-band{background:linear-gradient(135deg,var(--peacock),var(--peacock-dark));color:#fff;border-radius:24px;padding:44px 28px;text-align:center;position:relative;overflow:hidden}
    .cta-band::before{content:"";position:absolute;inset:0;background:radial-gradient(600px 200px at 0% 0%, rgba(244,180,0,.25), transparent 60%)}
    .cta-band > *{position:relative;z-index:1}
    .cta-band h2{margin:0 0 10px;font-size:clamp(1.5rem,2.4vw,2.1rem);font-weight:800}
    .cta-band p{margin:0 0 22px;color:#cbd5e1;max-width:520px;margin-left:auto;margin-right:auto}

    /* Offer strip */
    .offer-strip{background:linear-gradient(90deg,#b45309,#d97706,#b45309);color:#fff;text-align:center;padding:10px 16px;font-weight:700;font-size:.95rem}
    .offer-strip a{color:#fff;text-decoration:underline;margin-left:8px}

    /* FAQ */
    .faq-list{max-width:820px;margin:0 auto}
    .faq-item{background:#fff;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:12px;overflow:hidden}
    .faq-item summary{cursor:pointer;padding:16px 20px;font-weight:700;color:var(--ink);list-style:none;display:flex;justify-content:space-between;align-items:center;gap:12px}
    .faq-item summary::-webkit-details-marker{display:none}
    .faq-item summary::after{content:"+";color:var(--peacock);font-size:1.3rem;font-weight:800;flex:0 0 auto}
    .faq-item[open] summary::after{content:"−"}
    .faq-item .faq-a{padding:0 20px 16px;color:var(--muted);font-size:.95rem;line-height:1.6}

    /* Footer */
    footer{background:#0f172a;color:#cbd5e1;padding:40px 0 20px;margin-top:50px}
    footer .row{display:grid;gap:24px;grid-template-columns:1fr;margin-bottom:24px}
    @media(min-width:760px){footer .row{grid-template-columns:2fr 1fr 1fr}}
    footer h4{color:#fff;margin:0 0 10px;font-size:1rem}
    footer a{color:#cbd5e1;text-decoration:none;display:block;padding:4px 0;font-size:.92rem}
    footer a:hover{color:var(--deepyellow)}
    .copy{border-top:1px solid #1e293b;padding-top:18px;text-align:center;color:#94a3b8;font-size:.85rem}
  </style>
</head>
<body>

<!-- ============================================================ HEADER -->
<header class="site-header">
  <div class="container row">
    <a class="brand" href="<?= APP_URL ?>/">
      <?php if ($globalLogoPath !== ''): ?>
        <img src="<?= APP_URL . '/' . htmlspecialchars($globalLogoPath) ?>" alt="<?= htmlspecialchars($systemName) ?>">
      <?php else: ?>
        <span class="b-logo">K</span>
      <?php endif; ?>
      <span><?= htmlspecialchars($systemName) ?></span>
    </a>
    <nav class="nav-links">
      <a href="#features">Features</a>
      <a href="#how">How It Works</a>
      <?php if ($showPricing && !empty($plans)): ?><a href="#pricing">Pricing</a><?php endif; ?>
      <a href="#faq">FAQ</a>
      <a href="<?= APP_URL ?>/login.php" class="btn btn-ghost">Login</a>
      <a href="<?= APP_URL ?>/register.php" class="btn btn-primary">Register Business</a>
    </nav>
  </div>
</header>

<?php if ($offerEnabled && trim($offerText) !== ''): ?>
<!-- ============================================================ OFFER STRIP -->
<div class="offer-strip">
  <?= htmlspecialchars($offerText) ?>
  <a href="<?= APP_URL ?>/register.php">હમણાં જ Register કરો →</a>
</div>
<?php endif; ?>

<!-- ============================================================ HERO -->
<section class="hero">
  <div class="container hero-grid<?= $hasHeroVideo ? '' : ' hero-solo' ?>">
    <div>
      <?php if (isset($visibleCounters['businesses'])): ?>
        <span class="eyebrow">★ TRUSTED BY <?= htmlspecialchars(indianNumber($activeBusinesses)) ?>+ LOCAL BUSINESSES</span>
      <?php endif; ?>
      <h1><?= htmlspecialchars($heroHeadline) ?></h1>
      <p class="lead"><?= htmlspecialchars($heroSubheadline) ?></p>
      <div class="hero-cta">
        <a href="<?= APP_URL ?>/register.php" class="btn btn-primary btn-lg">Get Started →</a>
        <a href="<?= htmlspecialchars($demoUrl) ?>" class="btn btn-ghost btn-lg" target="_blank" rel="noopener">▶ Try Demo</a>
      </div>
      <div class="hero-trust">
        <?php if ($signupBonusCredits > 0): ?>
          <span>✅ <strong><?= (int)$signupBonusCredits ?> sign-up credits</strong></span>
        <?php elseif ($trialPeriod !== null): ?>
          <span>✅ <strong><?= htmlspecialchars($trialPeriod['en']) ?> to try it</strong></span>
        <?php else: ?>
          <span>✅ <strong>Pay only for what you use</strong></span>
        <?php endif; ?>
        <span>✅ <strong>No setup fee</strong></span>
        <span>✅ <strong>Cancel anytime</strong></span>
      </div>
    </div>
    <?php if ($hasHeroVideo): ?>
    <div class="hero-media">
      <?php if (!$videoIsMp4): ?>
        <iframe src="<?= htmlspecialchars($videoEmbed) ?>?rel=0&modestbranding=1" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen></iframe>
      <?php else: ?>
        <video src="<?= htmlspecialchars($heroVideoUrl) ?>" autoplay muted loop playsinline></video>
      <?php endif; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<?php if ($visibleCounters !== []): ?>
<!-- ============================================================ LIVE COUNTERS -->
<section class="counters">
  <div class="container counter-grid">
    <?php foreach ($visibleCounters as $key => $counter): ?>
      <div class="counter">
        <div class="num"><?php if ($key === 'today'): ?><span class="live-dot"></span><?php endif; ?><?= htmlspecialchars(indianNumber($counter['value'])) ?>+</div>
        <div class="lbl"><?= htmlspecialchars($counter['label']) ?></div>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ FEATURES -->
<section id="features">
  <div class="container">
    <div class="section-eyebrow">Why Choose Us</div>
    <h2 class="section-title">Built specifically for local businesses</h2>
    <p class="section-sub">From a chai stall to a luxury hotel — one simple path: customer → QR code → their own words → your Google profile.</p>
    <div class="features-grid">
      <div class="feature">
        <div class="ico">QR</div>
        <h3>Custom QR & Standee</h3>
        <p>Pick from 50+ Canva-style designs and download a print-ready standee in seconds. Each business gets a dynamic, unique QR.</p>
      </div>
      <div class="feature">
        <div class="ico">✍️</div>
        <h3>In the Customer's Own Words</h3>
        <p>Simple questions help customers think of what to say. They write the review themselves, and can have the spelling checked.</p>
      </div>
      <div class="feature">
        <div class="ico">★</div>
        <h3>Same Button for Every Rating</h3>
        <p>Every customer gets the same Post on Google button, as Google's review policy requires. A private message to you is an extra choice, open to everyone.</p>
      </div>
      <div class="feature">
        <div class="ico">₹</div>
        <h3>Wallet-Based Pricing</h3>
        <p>Pay only for what you use. Recharge via UPI/Card.<?= $signupBonusCredits > 0 ? ' Sign-up bonus credits get you started immediately.' : '' ?></p>
      </div>
      <div class="feature">
        <div class="ico">📊</div>
        <h3>Real-Time Analytics</h3>
        <p>Track customers sent to Google, private messages and wallet activity from a single dashboard.</p>
      </div>
      <div class="feature">
        <div class="ico">💬</div>
        <h3>Daily WhatsApp Reports</h3>
        <p>10 PM IST report straight to your WhatsApp: how many customers went to Google to post a review, today and yesterday.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================ HOW IT WORKS -->
<section id="how" class="how-bg">
  <div class="container">
    <div class="section-eyebrow">In 3 simple steps</div>
    <h2 class="section-title">How it works</h2>
    <p class="section-sub">No tech skills needed. Print one QR standee and place it where customers can see it.</p>
    <div class="steps">
      <?php foreach ($howItWorks as $step): ?>
        <div class="step">
          <h3><?= htmlspecialchars((string)$step) ?></h3>
          <p style="color:#64748b;font-size:.9rem;margin-top:8px">&nbsp;</p>
        </div>
      <?php endforeach; ?>
    </div>
    <div style="text-align:center;margin-top:30px">
      <a href="<?= htmlspecialchars($demoUrl) ?>" class="btn btn-dark btn-lg" target="_blank" rel="noopener">▶ Try the Customer Experience</a>
    </div>
  </div>
</section>

<!-- ============================================================ PRICING -->
<?php if ($showPricing && !empty($plans)): ?>
<section id="pricing">
  <div class="container">
    <div class="section-eyebrow">Simple, transparent pricing</div>
    <h2 class="section-title">Pay only for what you use</h2>
    <p class="section-sub">One recharge = wallet credits + validity days (like mobile recharge). No hidden fees.</p>
    <div class="pricing-grid">
      <?php foreach ($plans as $plan): ?>
        <?php $tot = (int)$plan['credits'] + (int)$plan['bonus_credits']; ?>
        <div class="price-card <?= (int)$plan['is_popular'] === 1 ? 'popular' : '' ?>">
          <?php if ((int)$plan['is_popular'] === 1): ?><span class="badge">MOST POPULAR</span><?php endif; ?>
          <h3><?= htmlspecialchars((string)$plan['name']) ?></h3>
          <div class="desc"><?= htmlspecialchars((string)($plan['description'] ?? '')) ?></div>
          <div class="price">&#8377;<?= (int)$plan['price_inr'] ?><br><small>one-time</small></div>
          <ul>
            <li><strong><?= (int)$plan['credits'] ?></strong> credits</li>
            <?php if ((int)$plan['bonus_credits'] > 0): ?>
              <li><strong>+ <?= (int)$plan['bonus_credits'] ?></strong> bonus credits</li>
            <?php endif; ?>
            <li>Total <strong><?= $tot ?></strong> credits</li>
            <li>Instant credit on payment</li>
            <li>WhatsApp invoice</li>
          </ul>
          <a href="<?= APP_URL ?>/register.php" class="btn btn-primary" style="width:100%">Get <?= htmlspecialchars((string)$plan['name']) ?></a>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ TESTIMONIALS -->
<?php if (!empty($testimonials)): ?>
<section style="background:linear-gradient(180deg,#fff,#f8fafc)">
  <div class="container">
    <div class="section-eyebrow">Real businesses, real results</div>
    <h2 class="section-title">Loved by local owners</h2>
    <div class="testimonials-grid">
      <?php foreach ($testimonials as $t):
        $name   = (string)($t['name'] ?? '');
        $biz    = (string)($t['business'] ?? '');
        $quote  = (string)($t['quote'] ?? '');
        $rating = max(1, min(5, (int)($t['rating'] ?? 5)));
        $initial = strtoupper(substr(trim($name) !== '' ? $name : ($biz !== '' ? $biz : 'C'), 0, 1));
      ?>
        <div class="quote-card">
          <div class="stars" role="img" aria-label="<?= (int)$rating ?> out of 5 stars"><span aria-hidden="true"><?= str_repeat('★', $rating) ?><?= str_repeat('☆', 5 - $rating) ?></span></div>
          <p>"<?= htmlspecialchars($quote) ?>"</p>
          <div class="who">
            <div class="avatar"><?= htmlspecialchars($initial) ?></div>
            <div>
              <div class="name"><?= htmlspecialchars($name) ?></div>
              <?php if ($biz !== ''): ?><div class="biz"><?= htmlspecialchars($biz) ?></div><?php endif; ?>
            </div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- ============================================================ FAQ -->
<section id="faq" style="background:linear-gradient(180deg,#f8fafc,#fff)">
  <div class="container">
    <div class="section-eyebrow">FAQ</div>
    <h2 class="section-title">Frequently Asked Questions</h2>
    <p class="section-sub">Everything about the Google review QR stand, how it works and what it costs.</p>
    <div class="faq-list">
      <?php foreach ($faqs as $faq): ?>
        <details class="faq-item">
          <summary><?= htmlspecialchars((string)($faq['q'] ?? '')) ?></summary>
          <div class="faq-a"><?= htmlspecialchars((string)($faq['a'] ?? '')) ?></div>
        </details>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<!-- ============================================================ FINAL CTA -->
<section>
  <div class="container">
    <div class="cta-band">
      <h2>Ready to make reviewing easy for your customers?</h2>
      <p>Register your business<?= $signupBonusCredits > 0 ? ', claim your sign-up bonus,' : '' ?> and download your QR standee in under 2 minutes.</p>
      <div style="display:flex;gap:10px;justify-content:center;flex-wrap:wrap">
        <a href="<?= APP_URL ?>/register.php" class="btn btn-primary btn-lg">Create Your Account →</a>
        <?php if ($helplineNumber !== ''): ?>
          <a href="tel:<?= htmlspecialchars($helplineTel) ?>" class="btn btn-ghost btn-lg" style="background:rgba(255,255,255,.08);color:#fff;border-color:rgba(255,255,255,.3)">📞 Call <?= htmlspecialchars($helplineNumber) ?></a>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================ FOOTER -->
<footer>
  <div class="container">
    <div class="row">
      <div>
        <a class="brand" href="<?= APP_URL ?>/" style="color:#fff">
          <span class="b-logo">K</span><span><?= htmlspecialchars($systemName) ?></span>
        </a>
        <p style="margin:12px 0 0;color:#94a3b8;max-width:340px;font-size:.9rem">Google review collection for local businesses across India.</p>
      </div>
      <div>
        <h4>Product</h4>
        <a href="#features">Features</a>
        <a href="#how">How It Works</a>
        <?php if ($showPricing && !empty($plans)): ?><a href="#pricing">Pricing</a><?php endif; ?>
        <a href="<?= htmlspecialchars($demoUrl) ?>" target="_blank" rel="noopener">Try Demo</a>
      </div>
      <div>
        <h4>Account</h4>
        <a href="<?= APP_URL ?>/login.php">Login</a>
        <a href="<?= APP_URL ?>/register.php">Register Business</a>
        <a href="<?= APP_URL ?>/forgot_password.php">Forgot Password</a>
        <?php if ($helplineNumber !== ''): ?>
          <a href="tel:<?= htmlspecialchars($helplineTel) ?>">📞 <?= htmlspecialchars($helplineNumber) ?></a>
        <?php endif; ?>
      </div>
    </div>
    <div class="copy">
      &copy; <?= date('Y') ?> <?= htmlspecialchars($systemName) ?>. All rights reserved.
      <span style="display:inline-block;margin-left:6px">
        <a href="<?= APP_URL ?>/privacy.php" style="display:inline;padding:0 8px">Privacy Policy</a>
        <a href="<?= APP_URL ?>/terms.php" style="display:inline;padding:0 8px">Terms &amp; Conditions</a>
      </span>
    </div>
  </div>
</footer>

<?php require __DIR__ . '/../app/views/partials/cookie_banner.php'; ?>
<?php require __DIR__ . '/../app/views/partials/ak_connect_tag.php'; ?>
</body>
</html>
