<?php
declare(strict_types=1);

/**
 * Privacy Policy.
 *
 * Written against what this codebase actually does — the data it stores,
 * the third parties it sends data to, how long rows survive — rather
 * than generic template text. If the system changes, this page has to
 * change with it.
 */

require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/settings_helper.php';

// A policy page has to be readable even when the database is not:
// these pages are often the first thing a regulator or a customer
// opens, and a fatal error there looks far worse than a default.
$systemName = defined('APP_NAME') ? APP_NAME : 'Krishna Review System';
$company = $email = $address = $supportMobile = '';
try {
    $pdo = getPDO();
    $systemName = getSystemSetting($pdo, 'system_name', defined('APP_NAME') ? APP_NAME : 'Krishna Review System');
    $company = trim((string)getSystemSetting($pdo, 'legal_company_name', ''));
    $email = trim((string)getSystemSetting($pdo, 'legal_contact_email', ''));
    $address = trim((string)getSystemSetting($pdo, 'legal_address', ''));
    $supportMobile = trim((string)getSystemSetting($pdo, 'helpline_number', getSystemSetting($pdo, 'support_mobile', '')));
} catch (Throwable) {
    // Fall through with the defaults above.
}

$operator = $company !== '' ? $company : $systemName;
$e = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES);
// Only the ways to reach us that exist. What is still missing is shown to
// the owner in Global Settings, never to visitors.
$contact = implode(' or ', array_filter([
    $email !== '' ? 'write to <a href="mailto:' . $e($email) . '">' . $e($email) . '</a>' : '',
    $supportMobile !== '' ? 'call ' . $e($supportMobile) : '',
]));


$legalTitle = 'Privacy Policy';
$legalSubtitle = 'How ' . $operator . ' collects, uses and protects personal information.';
$legalUpdated = date('j F Y', filemtime(__FILE__) ?: time());
$metaDescription = 'Privacy Policy for ' . $systemName . ' — what data we collect from businesses and their customers, who we share it with, and how long we keep it.';
$metaCanonical = APP_URL . '/privacy.php';

ob_start();
?>
<div class="toc">
  <strong>On this page</strong>
  <ul>
    <li><a href="#who">Who we are</a></li>
    <li><a href="#what">What we collect</a></li>
    <li><a href="#why">Why we use it</a></li>
    <li><a href="#share">Who we share it with</a></li>
    <li><a href="#keep">How long we keep it</a></li>
    <li><a href="#cookies">Cookies</a></li>
    <li><a href="#rights">Your rights</a></li>
    <li><a href="#security">How we protect it</a></li>
    <li><a href="#contact">Contact</a></li>
  </ul>
</div>

<h2 id="who">1. Who we are</h2>
<p>
  <?= $e($systemName) ?> is a review-collection service for local businesses. A business places a
  QR standee on its counter; a customer scans it, rates their experience, writes about it in
  their own words and can post it on Google.
</p>
<p>
  This service is operated by <strong><?= $e($operator) ?></strong><?= $address !== '' ? ', ' . $e($address) : '' ?>.
  <?= $contact !== '' ? 'For anything in this policy, ' . $contact . '.' : '' ?>
</p>
<p>
  There are two kinds of people in this policy, and we treat them differently:
</p>
<ul>
  <li><strong>Business owners</strong> who register an account with us. We are the data controller for their account data.</li>
  <li><strong>Customers of those businesses</strong> who scan a QR code. We process their feedback on the business's behalf — the business is the controller, we are the processor.</li>
</ul>

<h2 id="what">2. What we collect</h2>

<h3>From business owners, at sign-up</h3>
<ul>
  <li>Business name, owner name, email address, mobile number and business address</li>
  <li>Business category and the facilities the business offers</li>
  <li>The Google Place ID / Google review link of the business</li>
  <li>A password, stored only as a bcrypt hash — we never store or see the password itself</li>
  <li>City and district, used for reporting</li>
  <li>If you came from an advertisement or a campaign link: its source, medium and campaign name, and the click ID that Google or Meta added to the link. We keep these with your account and with payments you make, to learn which advertisements work</li>
</ul>

<h3>From customers who scan a QR standee</h3>
<ul>
  <li>The star rating given</li>
  <li>The review text the customer writes and takes to Google. If they ask for a spelling check, that text is sent to Google's Gemini service to be corrected.</li>
  <li>If the customer chooses to send the business a private message: the message, and optionally a name and mobile number. This goes <strong>only</strong> to the business, in its panel and by WhatsApp, and we never post it publicly.</li>
  <li>Technical details of the visit: the time, the QR code scanned, whether the customer went on to Google, and a random number that tells us it is the same browser, so the business is not charged twice</li>
</ul>
<p>
  A customer does not need an account, and we do not ask for an email address or any payment detail
  from them.
</p>

<h3>Automatically, from everyone</h3>
<ul>
  <li>IP address and browser user-agent, recorded with sign-in attempts and security events</li>
  <li>Session cookies needed to keep a logged-in user signed in</li>
  <li>Only if you accept optional cookies: usage statistics that do not name you, sent to Google Analytics, Meta and our partner programme AK Earn (see <a href="#cookies">Cookies</a>)</li>
</ul>

<h3>Payments</h3>
<p>
  Payments are taken by Razorpay. <strong>We never receive or store card numbers, UPI PINs, CVVs or
  bank credentials</strong> — those go directly to Razorpay. We keep only the order reference,
  payment reference, amount and status, so we can credit the right wallet and issue a receipt.
</p>

<h2 id="why">3. Why we use it</h2>
<div class="tw"><table>
  <thead><tr><th>What</th><th>Why</th><th>Lawful basis</th></tr></thead>
  <tbody>
    <tr><td>Account details</td><td>To create and run the business's account, QR codes and standees</td><td>Performance of a contract</td></tr>
    <tr><td>Mobile number</td><td>To send WhatsApp alerts: daily review summaries, payment receipts, expiry reminders</td><td>Performance of a contract</td></tr>
    <tr><td>Customer feedback</td><td>To show the business what a customer told it privately, so it can act on it</td><td>Legitimate interest of the business</td></tr>
    <tr><td>Review text a customer writes</td><td>To correct its spelling if they ask, and to show the business what was written on its review page</td><td>Legitimate interest of the business</td></tr>
    <tr><td>IP address, sign-in attempts</td><td>To stop password guessing, bots and fraud</td><td>Legitimate interest in security</td></tr>
    <tr><td>Payment records</td><td>To take payment, give credits and meet tax and accounting rules</td><td>Contract and legal obligation</td></tr>
    <tr><td>Analytics and ad measurement</td><td>To see which pages and advertisements bring businesses to us</td><td>Consent. Without it, nothing is sent to Google Analytics or Meta</td></tr>
    <tr><td>Partner code</td><td>To pay the partner whose link brought a business to us</td><td>Legitimate interest. Kept beyond your visit in a cookie only with your consent</td></tr>
    <tr><td>Advertisement source and click ID</td><td>To know which advertisement led to a sign-up or a payment</td><td>Legitimate interest. Kept beyond your visit in a cookie only with your consent</td></tr>
  </tbody>
</table></div>
<p>
  We do <strong>not</strong> sell personal information, and we do not use customer feedback to
  train any AI model.
</p>

<h2 id="share">4. Who we share it with</h2>
<p>We share only what each service needs to do its job:</p>
<div class="tw"><table>
  <thead><tr><th>Service</th><th>What reaches them</th><th>What for</th></tr></thead>
  <tbody>
    <tr><td>Razorpay</td><td>Name, email, mobile, amount</td><td>Taking the payment</td></tr>
    <tr><td>Google (Gemini AI)</td><td>Only when a customer taps the spelling check: the review text they typed. Their name and mobile number are not sent</td><td>Correcting spelling</td></tr>
    <tr><td>WhatsApp message gateway</td><td>Mobile number and the message</td><td>Sending alerts and receipts</td></tr>
    <tr><td>Google Analytics and Meta (Facebook) Pixel</td><td>Only if you accept optional cookies: page views, taps on our call and WhatsApp buttons, and that a business registered or paid for a credit pack (which pack and the amount). We never send a name, email or mobile number. Like any website you open, they also see your IP address and browser type. A payment is reported by our server, not by your browser, with the same kind of details</td><td>Seeing which pages and advertisements work. Meta may also use this to choose which advertisements you see</td></tr>
    <tr><td>AK Earn, our partner programme (earn.akdwk.in)</td><td>For a business that signs up or pays: its name, mobile and email, the pack and the amount, and the code of the partner who introduced it. Only if you accept optional cookies: the pages you open, and a mobile number you type after coming through a partner's link</td><td>Paying the partner who introduced the business</td></tr>
    <tr><td>Our hosting provider</td><td>Everything stored, as part of hosting</td><td>Running the service</td></tr>
  </tbody>
</table></div>
<p>
  We may also disclose information where the law requires it, or to establish or defend a legal
  claim. Some of these providers process data outside India; where that happens we rely on the
  provider's own contractual safeguards.
</p>

<h2 id="keep">5. How long we keep it</h2>
<ul>
  <li><strong>Account data</strong> — for as long as the account exists, and up to 90 days after closure</li>
  <li><strong>Customer feedback and review sessions</strong> — kept for the business to act on; a business may ask us to delete its feedback at any time</li>
  <li><strong>Payment records</strong> — 8 years, as Indian tax and accounting rules require</li>
  <li><strong>Security and sign-in logs</strong> — 30 days</li>
  <li><strong>Sent WhatsApp / message records</strong> — 30 days</li>
  <li><strong>Details kept to report a payment to Google Analytics and Meta</strong> — only if you accepted optional cookies: deleted once the report is sent, or after 7 days if you did not pay</li>
  <li><strong>Password reset links and codes</strong> — deleted within 2 days, and invalid once used</li>
</ul>

<h2 id="cookies">6. Cookies</h2>
<p>We keep this short, because we use few:</p>
<div class="tw"><table>
  <thead><tr><th>Cookie</th><th>What it does</th><th>Consent needed?</th></tr></thead>
  <tbody>
    <tr><td><code>PHPSESSID</code></td><td>Keeps you signed in and protects forms against cross-site request forgery. Until you close the browser it also remembers the partner code or advertisement in the link you opened</td><td>No — the site cannot work without it</td></tr>
    <tr><td><code>krs_visitor</code></td><td>Set on a business's review page. A random number, kept for 30 days, so that pressing &ldquo;Post on Google&rdquo; again does not charge the business twice</td><td>No — needed to bill the business correctly, and never used for anything else</td></tr>
    <tr><td><code>ak_cookie_consent</code></td><td>Remembers the choice you made on the cookie banner</td><td>No — it exists to honour your choice</td></tr>
    <tr><td><code>ak_ref</code>, <code>ak_vid</code></td><td>Set by our partner programme AK Earn. Remembers for 30 days which partner referred you, so they are credited</td><td><strong>Yes.</strong> Not written unless you accept</td></tr>
    <tr><td><code>krs_from</code></td><td>Set only if you open the sign-up link on a business's review page. Remembers for 30 days which business that was, so we know who introduced you</td><td>No — set only when you follow that link, and never used for advertising</td></tr>
    <tr><td><code>krs_ad</code></td><td>Set only if you came from an advertisement or campaign link. Remembers for 90 days which one</td><td><strong>Yes.</strong> Not written unless you accept</td></tr>
    <tr><td><code>_ga</code>, <code>_ga_*</code>, <code>_gcl_*</code></td><td>Google Analytics — how pages are used and which advertisement brought you</td><td><strong>Yes.</strong> Not written unless you accept</td></tr>
    <tr><td><code>_fbp</code>, <code>_fbc</code></td><td>Meta Pixel — which advertisement brought you</td><td><strong>Yes.</strong> Not written unless you accept</td></tr>
  </tbody>
</table></div>
<p>
  If you reject optional cookies, or make no choice, Google Analytics, Meta Pixel and the AK Earn tag
  are not loaded at all. You can change your mind at any time:
  <button type="button" id="akCookieReopen" style="border:1px solid #005f8f;background:#fff;color:#005f8f;border-radius:8px;padding:6px 12px;font-weight:700;cursor:pointer">Change my cookie choice</button>
</p>

<h2 id="rights">7. Your rights</h2>
<p>You can ask us to:</p>
<ul>
  <li>Give you a copy of the personal information we hold about you</li>
  <li>Correct anything that is wrong</li>
  <li>Delete your information, where we are not required to keep it</li>
  <li>Stop sending you WhatsApp messages that are not essential to your account</li>
  <li>Withdraw your consent to analytics at any time</li>
</ul>
<p>
  <?= $contact !== '' ? ucfirst($contact) : 'Contact us' ?>
  and we will reply within 30 days. If you are a customer of a business that uses our standee and
  you want your feedback removed, you may ask us or the business directly — either works.
</p>

<h2 id="security">8. How we protect it</h2>
<ul>
  <li>Passwords are stored as bcrypt hashes and are never readable by us</li>
  <li>The whole site is served over HTTPS</li>
  <li>Sign-in attempts are rate-limited, and failures are logged, to stop password guessing</li>
  <li>Public forms are protected against bots and automated submissions</li>
  <li>Card and UPI details never touch our servers — Razorpay handles them</li>
  <li>Databases and code are backed up automatically before every update</li>
</ul>
<p>
  No system is perfectly secure. If we discover a breach that puts your rights at risk, we will
  tell the people affected and the relevant authority without undue delay.
</p>

<h2 id="children">9. Children</h2>
<p>
  This service is for businesses. It is not intended for anyone under 18, and we do not knowingly
  collect information from children.
</p>

<h2 id="changes">10. Changes to this policy</h2>
<p>
  If we change how we handle personal information we will update this page and the date at the top.
  Where a change materially affects registered businesses, we will also tell them directly.
</p>

<h2 id="contact">11. Contact</h2>
<p>
  <strong><?= $e($operator) ?></strong><br>
  <?= $address !== '' ? nl2br($e($address)) . '<br>' : '' ?>
  <?= $email !== '' ? 'Email: <a href="mailto:' . $e($email) . '">' . $e($email) . '</a><br>' : '' ?>
  <?= $supportMobile !== '' ? 'Phone: ' . $e($supportMobile) : '' ?>
</p>
<?php
$legalBody = ob_get_clean();

require __DIR__ . '/../app/views/public/legal_page.php';
