<?php
declare(strict_types=1);

/**
 * Terms & Conditions.
 *
 * Written against how this system actually behaves — wallet credits,
 * per-review charging, plan validity, the private feedback and Google
 * choices — so the terms and the product agree.
 */

require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/settings_helper.php';

// A policy page has to be readable even when the database is not:
// these pages are often the first thing a regulator or a customer
// opens, and a fatal error there looks far worse than a default.
$systemName = defined('APP_NAME') ? APP_NAME : 'Krishna Review System';
$company = $email = $address = $supportMobile = '';
$jurisdiction = 'Gujarat, India';
try {
    $pdo = getPDO();
    $systemName = getSystemSetting($pdo, 'system_name', defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
    $company = trim((string)getSystemSetting($pdo, 'legal_company_name', ''));
    $email = trim((string)getSystemSetting($pdo, 'legal_contact_email', ''));
    $address = trim((string)getSystemSetting($pdo, 'legal_address', ''));
    $jurisdiction = trim((string)getSystemSetting($pdo, 'legal_jurisdiction', 'Gujarat, India'));
    $supportMobile = trim((string)getSystemSetting($pdo, 'helpline_number', getSystemSetting($pdo, 'support_mobile', '')));
} catch (Throwable) {
    // Fall through with the defaults above.
}

$operator = $company !== '' ? $company : $systemName;
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
$incomplete = ($company === '' || $email === '' || $address === '');

$legalTitle = 'Terms & Conditions';
$legalSubtitle = 'The agreement between ' . $operator . ' and the businesses that use this service.';
$legalUpdated = date('j F Y', filemtime(__FILE__) ?: time());
$metaDescription = 'Terms and Conditions for ' . $systemName . ' — wallet credits, plan validity, acceptable use, refunds and liability.';
$metaCanonical = APP_URL . '/terms.php';

ob_start();
?>
<?php if ($incomplete): ?>
  <div class="note">
    <strong>Action needed before launch:</strong> the legal entity name, contact email and
    registered address are not yet filled in. Set them in
    <em>Admin &rarr; Global Settings &rarr; Legal &amp; Company Details</em>.
  </div>
<?php endif; ?>

<div class="toc">
  <strong>On this page</strong>
  <ul>
    <li><a href="#accept">Accepting these terms</a></li>
    <li><a href="#service">What the service does</a></li>
    <li><a href="#account">Your account</a></li>
    <li><a href="#pricing">Credits, payment and validity</a></li>
    <li><a href="#refund">Refunds</a></li>
    <li><a href="#use">Acceptable use</a></li>
    <li><a href="#google">Google's rules</a></li>
    <li><a href="#ai">AI-generated review text</a></li>
    <li><a href="#uptime">Availability</a></li>
    <li><a href="#liability">Liability</a></li>
    <li><a href="#law">Governing law</a></li>
  </ul>
</div>

<h2 id="accept">1. Accepting these terms</h2>
<p>
  By registering a business on <?= $e($systemName) ?>, you agree to these terms. If you are
  agreeing on behalf of a company, you confirm you are authorised to do so. If you do not agree,
  do not use the service.
</p>

<h2 id="service">2. What the service does</h2>
<p>We give your business a QR standee. When a customer scans it:</p>
<ul>
  <li>They are asked to rate their experience from 1 to 5 stars.</li>
  <li><strong>4–5 stars:</strong> they write a review in their own words, with optional help from a spelling check or a sample text they can change, and are sent to your Google review page, where they choose whether to post it.</li>
  <li><strong>1–3 stars:</strong> they choose between writing to you privately and writing on your Google review page. A private message reaches you only; we never post it to Google.</li>
</ul>
<p>
  Google does not allow a business to ask only its happy customers for a review, so we do not hide
  the Google page from anyone because of the rating they gave.
</p>

<h2 id="account">3. Your account</h2>
<ul>
  <li>Give accurate details, and keep them up to date.</li>
  <li>Keep your password to yourself. Everything done through your account is your responsibility.</li>
  <li>Tell us promptly if you think someone else has got in.</li>
  <li>One account is for one business. A second outlet needs its own account and its own standee.</li>
  <li>We may suspend or close an account that breaks these terms, and will explain why.</li>
</ul>

<h2 id="pricing">4. Credits, payment and validity</h2>
<p>The service is paid, and works like a mobile recharge:</p>
<ul>
  <li>You top up your wallet with <strong>credits</strong>.</li>
  <li><strong>One credit is used each time a customer gives 4–5 stars and the review step opens.</strong> A 1–3 star visit costs nothing, whether the customer writes to you or on Google.</li>
  <li>Each recharge also carries <strong>validity days</strong>. While your plan is valid your QR works; when it lapses, scanning stops until you recharge. Recharging while still valid adds to the remaining days rather than replacing them.</li>
  <li>Prices are shown in Indian Rupees on the recharge page and may change; a change never affects credits you have already bought.</li>
  <li>Credits have no cash value, cannot be transferred between accounts, and cannot be exchanged for money.</li>
</ul>
<p>
  If a customer reaches the review step and then abandons the page, the credit is still used — the
  service was delivered. If a customer drops their rating to 1–3 stars after that, the credit is
  returned to your wallet automatically.
</p>

<h2 id="refund">5. Refunds</h2>
<ul>
  <li>Recharges are generally non-refundable once credits reach your wallet.</li>
  <li>If a payment is taken but credits are not delivered because of a fault on our side, we will credit the wallet or refund in full. Tell us within 7 days.</li>
  <li>Approved refunds go back by the same payment method, normally within 7–10 working days.</li>
  <li>We do not refund unused credits or unexpired validity if you simply stop using the service.</li>
</ul>

<h2 id="use">6. Acceptable use</h2>
<p>You must not:</p>
<ul>
  <li>Post, or ask anyone to post, a review from someone who was not genuinely a customer</li>
  <li>Offer money, discounts or gifts in exchange for a positive review</li>
  <li>Use the service for a business you do not own or represent</li>
  <li>Scan your own QR code, or have staff scan it, to manufacture reviews</li>
  <li>Try to break, overload, scrape or reverse-engineer the service, or get round its security</li>
  <li>Use it for anything unlawful, or for a business whose trade is unlawful</li>
</ul>
<p>Breaking these rules can get your account suspended without refund.</p>

<h2 id="google">7. Google's rules come first</h2>
<p>
  We are not affiliated with, endorsed by, or connected to Google. Reviews are posted on Google by
  your customers, through Google's own page, and are subject to Google's policies. Google may
  remove a review, or act against a business profile, for reasons entirely outside our control.
  <strong>We cannot guarantee that any review will appear, stay up, or improve your rating.</strong>
  You are responsible for following Google's review policies.
</p>

<h2 id="ai">8. AI-generated review text</h2>
<p>
  Suggested review text is produced by an AI model from your business name, category and the
  facilities you list. It is a suggestion shown to a customer, who is free to edit it, replace it
  or not post it at all. You are responsible for making sure the facilities you enter are true: if
  you claim something you do not offer, the suggested text will say so, and that is on you.
</p>

<h2 id="uptime">9. Availability</h2>
<p>
  We work to keep the service running, but we do not promise uninterrupted availability. We may
  pause the service for maintenance, updates or circumstances beyond our control. We will give
  notice of planned downtime where we reasonably can.
</p>

<h2 id="data">10. Data and privacy</h2>
<p>
  How we handle personal information is set out in our
  <a href="<?= APP_URL ?>/privacy.php">Privacy Policy</a>, which forms part of these terms. For
  feedback left by your customers, you are the controller and we process it on your behalf; you
  must handle that feedback lawfully and must not use it to harass anyone.
</p>

<h2 id="liability">11. Liability</h2>
<p>
  The service is provided as it is. To the fullest extent the law allows, we are not liable for
  lost profit, lost business, lost reviews, or any indirect or consequential loss.
  <strong>Our total liability for any claim is limited to the amount you paid us in the three
  months before the claim arose.</strong>
</p>
<p>Nothing here limits liability for fraud, or for anything that cannot lawfully be limited.</p>

<h2 id="changes">12. Changes</h2>
<p>
  We may update these terms. The date at the top shows when. For a material change we will give
  notice in your dashboard or by WhatsApp before it takes effect. Continuing to use the service
  after that means you accept the new terms.
</p>

<h2 id="law">13. Governing law</h2>
<p>
  These terms are governed by the laws of India. The courts of <?= $e($jurisdiction) ?> have
  exclusive jurisdiction over any dispute.
</p>

<h2 id="contact">14. Contact</h2>
<p>
  <strong><?= $e($operator) ?></strong><br>
  <?= $address !== '' ? nl2br($e($address)) . '<br>' : '' ?>
  <?= $email !== '' ? 'Email: <a href="mailto:' . $e($email) . '">' . $e($email) . '</a><br>' : '' ?>
  <?= $supportMobile !== '' ? 'Phone: ' . $e($supportMobile) : '' ?>
</p>
<?php
$legalBody = ob_get_clean();

require __DIR__ . '/../app/views/public/legal_page.php';
