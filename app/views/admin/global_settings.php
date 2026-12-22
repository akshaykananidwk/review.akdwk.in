<?php
$pageTitle = 'Global Settings & CMS';
$activeMenu = 'global';
require __DIR__ . '/partials/layout_head.php';
?>
<style>
  .grid{display:grid;gap:10px;grid-template-columns:1fr}
  @media(min-width:760px){.grid{grid-template-columns:1fr 1fr}}
  .grid-3{display:grid;gap:10px;grid-template-columns:1fr}
  @media(min-width:760px){.grid-3{grid-template-columns:1fr 1fr 1fr}}
  textarea{min-height:80px}
  .section-title{margin:0 0 10px;color:var(--peacock)}
  .hint{font-size:.85rem;color:#475569;margin-top:4px}
  .test-box{margin-top:10px;background:#f8fafc;border:1px dashed #cbd5e1;border-radius:10px;padding:10px}
  .badge{display:inline-block;padding:3px 8px;border-radius:999px;font-size:.78rem;font-weight:700;background:#dbeafe;color:#1e40af}
</style>

<?php if (!empty($flash)): ?><div class="msg"><?= htmlspecialchars($flash) ?></div><?php endif; ?>
<?php if ($error !== ''): ?><div class="err"><?= htmlspecialchars($error) ?></div><?php endif; ?>
<?php if (!empty($whatsappTestResult)): ?>
  <div class="<?= $whatsappTestResult['ok'] ? 'msg' : 'err' ?>">
    <strong>WhatsApp test:</strong> <?= htmlspecialchars($whatsappTestResult['message']) ?>
  </div>
<?php endif; ?>

<div class="card">
  <h3 class="section-title">Master Configuration</h3>
  <form method="post" enctype="multipart/form-data">
      <?= csrfField() ?>
    <input type="hidden" name="action" value="save_global_settings">
    <div class="grid">
      <div><label>System Name</label><input name="system_name" value="<?= htmlspecialchars($systemName) ?>" required></div>
      <div><label>Support Mobile</label><input name="support_mobile" value="<?= htmlspecialchars($supportMobile) ?>" placeholder="+91xxxxxxxxxx"></div>
      <div><label>Helpline / Lead Generation Number</label><input name="helpline_number" value="<?= htmlspecialchars($helplineNumber) ?>" placeholder="+91xxxxxxxxxx"><div class="hint">Shown on the homepage and demo page. Review pages show a sign-up link instead.</div></div>
      <div><label>WhatsApp Button Number</label><input name="public_whatsapp_number" inputmode="tel" value="<?= htmlspecialchars($publicWhatsappNumber) ?>" placeholder="<?= htmlspecialchars($helplineNumber !== '' ? $helplineNumber : '+91xxxxxxxxxx') ?>"><div class="hint">Opens from the WhatsApp button on the homepage, demo and registration pages. Blank uses the helpline number.</div></div>
      <div><label>Master API Key (Admin Only)</label><input name="master_api_key" value="<?= htmlspecialchars($masterApiKey) ?>" required></div>
      <div><label>Price per Review (credits)</label><input type="number" min="1" step="1" name="price_per_review" value="<?= (int)$pricePerReview ?>" required></div>
      <div><label>Sign-up Bonus Amount (credits)</label><input type="number" min="0" step="1" name="signup_bonus_amount" value="<?= (int)$signupBonusAmount ?>"><div style="font-size:.78rem;color:#475569;margin-top:4px">New businesses are auto-credited this amount on registration. Set to 0 to disable.</div></div>
            <div style="grid-column:1/-1;border-top:1px solid #e2e8f0;padding-top:12px;margin-top:4px">
        <label style="font-size:1rem">⚖️ Legal &amp; Company Details</label>
        <div class="hint" style="margin-bottom:8px">Shown on the <a href="<?= APP_URL ?>/privacy.php" target="_blank">Privacy Policy</a> and <a href="<?= APP_URL ?>/terms.php" target="_blank">Terms</a> pages. A policy with no legal entity or contact address is not valid.</div>
        <?php if (trim((string)($legalCompanyName ?? '')) === '' || trim((string)($legalContactEmail ?? '')) === '' || trim((string)($legalAddress ?? '')) === ''): ?>
          <div class="err"><strong>Action needed:</strong> fill in the legal entity name, contact email and registered address below. Until then the Privacy Policy and Terms leave them out.</div>
        <?php endif; ?>
      </div>
      <div><label>Legal entity name</label><input name="legal_company_name" value="<?= htmlspecialchars($legalCompanyName ?? '') ?>" placeholder="e.g. Varni Enterprise"><div class="hint">The registered business or proprietor name that operates this service.</div></div>
      <div><label>Contact email for privacy requests</label><input type="email" name="legal_contact_email" value="<?= htmlspecialchars($legalContactEmail ?? '') ?>" placeholder="support@yourdomain.in"><div class="hint">Where data-deletion and privacy requests arrive. Must be a working inbox.</div></div>
      <div style="grid-column:1/-1"><label>Registered address</label><textarea name="legal_address" rows="2" placeholder="Street, City, District, State, PIN"><?= htmlspecialchars($legalAddress ?? '') ?></textarea></div>
      <div><label>Jurisdiction for disputes</label><input name="legal_jurisdiction" value="<?= htmlspecialchars($legalJurisdiction ?? 'Gujarat, India') ?>"><div class="hint">Named in the Terms, e.g. "Jamnagar, Gujarat, India".</div></div>

      <div style="grid-column:1/-1;border-top:1px solid #e2e8f0;padding-top:12px;margin-top:4px">
        <label style="font-size:1rem">📈 Analytics &amp; Social Preview</label>
        <div class="hint" style="margin-bottom:8px">Google Analytics and Meta Pixel are loaded only after a visitor presses <strong>Accept all</strong> on the cookie banner. Leave an ID blank and that service is never loaded.</div>
      </div>
      <div><label>Google Analytics 4 Measurement ID</label><input name="ga4_measurement_id" value="<?= htmlspecialchars($ga4MeasurementId ?? '') ?>" placeholder="G-XXXXXXXXXX"><div class="hint">From Google Analytics → Admin → Data Streams. Must look like <code>G-XXXXXXXXXX</code>.</div></div>
      <div><label>Google Analytics API secret</label><input type="password" name="ga4_api_secret" autocomplete="new-password" placeholder="<?= $ga4SecretSet ? 'Saved. Leave blank to keep it' : 'Not set' ?>"><div class="hint">From Google Analytics → Admin → Data Streams → your site → Measurement Protocol API secrets. Used by this server to report a payment once Razorpay has confirmed it.</div>
        <?php if (($ga4MeasurementId ?? '') !== '' && !$ga4SecretSet): ?><div class="err" style="margin-top:6px">Payments are not reported to Google Analytics until this is filled in.</div><?php endif; ?></div>
      <div><label>Meta Pixel ID (optional)</label><input name="meta_pixel_id" inputmode="numeric" value="<?= htmlspecialchars($metaPixelId ?? '') ?>" placeholder="digits only"><div class="hint">From Meta Events Manager → Data Sources. Reports <code>CompleteRegistration</code> and <code>Contact</code> (call or WhatsApp tapped). Keep <strong>Automatic advanced matching</strong> off there, so no name, phone or email is ever sent.</div></div>
      <div><label>Meta Conversions API access token</label><input type="password" name="meta_capi_token" autocomplete="new-password" placeholder="<?= $metaTokenSet ? 'Saved. Leave blank to keep it' : 'Not set' ?>"><div class="hint">From Meta Events Manager → your Pixel → Settings → Conversions API → Generate access token. Used by this server to report <code>Purchase</code> once Razorpay has confirmed the payment.</div>
        <?php if (($metaPixelId ?? '') !== '' && !$metaTokenSet): ?><div class="err" style="margin-top:6px">Payments are not reported to Meta until this is filled in.</div><?php endif; ?></div>
      <div><label>Google Search Console verification code</label><input name="google_site_verification" value="<?= htmlspecialchars($googleSiteVerification ?? '') ?>" placeholder="paste only the content value"><div class="hint">Choose the <strong>HTML tag</strong> method in Search Console and paste only the <code>content="..."</code> value here — not the whole tag.</div></div>
      <div style="grid-column:1/-1"><label>Social preview image (optional)</label><input name="seo_social_image" value="<?= htmlspecialchars($seoSocialImage ?? '') ?>" placeholder="leave blank to use the built-in card"><div class="hint">Shown when the site is shared on WhatsApp, Facebook or LinkedIn. Blank uses <a href="<?= APP_URL ?>/assets/og-default.png" target="_blank">the built-in 1200×630 card</a>. Use a full URL or a path like <code>uploads/social.png</code>.</div></div>

      <div style="grid-column:1/-1;border-top:1px solid #e2e8f0;padding-top:12px;margin-top:4px">
        <label style="font-size:1rem">🤖 Bot &amp; Spam Protection</label>
        <div class="hint" style="margin-bottom:8px">Two invisible checks (a hidden honeypot field and a minimum form-fill time) always run on login, registration and password reset — they cost a real visitor nothing. The settings below control only the <strong>visible</strong> security code.</div>
      </div>
      <div><label><input type="checkbox" name="captcha_enabled" value="1" <?= !empty($captchaEnabled) ? 'checked' : '' ?>> Show a security code (captcha)</label><div class="hint">Always shown on <strong>registration</strong>, <strong>forgot password</strong> and <strong>OTP / reset password</strong>. Unticking this leaves the two invisible checks running.</div></div>
      <div>
        <label>Security code on login</label>
        <select name="captcha_login_mode">
          <option value="after_failures" <?= ($captchaLoginMode ?? 'after_failures') === 'after_failures' ? 'selected' : '' ?>>Only after failed attempts (recommended)</option>
          <option value="always" <?= ($captchaLoginMode ?? '') === 'always' ? 'selected' : '' ?>>Every time</option>
          <option value="off" <?= ($captchaLoginMode ?? '') === 'off' ? 'selected' : '' ?>>Never on login</option>
        </select>
        <div class="hint">Staff and clients share one login page, so <em>Every time</em> would show the code to staff as well. <em>Only after failed attempts</em> keeps normal sign-ins clean while a password-guessing script meets the code immediately and cannot get past it.</div>
      </div>
      <div><label>Show it after how many failures</label><input type="number" min="1" max="10" step="1" name="captcha_login_failures_before" value="<?= (int)($captchaFailuresBefore ?? 2) ?>"><div class="hint">Counted per IP address and per email over 15 minutes. Only used by the <em>after failed attempts</em> mode.</div></div>
      <div><label>Sign-up free validity (days)</label><input type="number" min="0" step="1" name="signup_subscription_trial_days" value="<?= (int)$signupSubscriptionTrialDays ?>"><div class="hint"><strong>0 = paid from day one</strong> — a new business must recharge before its customers see &ldquo;Post on Google&rdquo;. This is the default. Set a number only if you deliberately want to run a trial; the homepage then says so automatically.</div></div>
      <div>
        <label>Default Welcome Standee Template</label>
        <select name="default_welcome_standee_template_id">
          <option value="0">— First active template (fallback) —</option>
          <?php foreach ($standeeTemplatesForSelect as $tpl): ?>
            <option value="<?= (int)$tpl['id'] ?>" <?= (int)$defaultStandeeTemplateId === (int)$tpl['id'] ? 'selected' : '' ?>>
              #<?= (int)$tpl['id'] ?> <?= htmlspecialchars((string)($tpl['title'] ?? 'Untitled')) ?><?= (int)($tpl['is_active'] ?? 0) === 1 ? '' : ' (inactive)' ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="hint">Used for WhatsApp welcome standee on new registrations.</div>
      </div>
      <div style="grid-column:1/-1">
        <label>WhatsApp review invite template</label>
        <textarea name="review_invite_message_template" rows="2"><?= htmlspecialchars($reviewInviteMessageTemplate) ?></textarea>
        <div class="hint">Placeholders: <code>{name}</code> and <code>{link}</code> (client “Send Invite” + POS API).</div>
      </div>
      <div>
        <label>Global Logo Upload</label>
        <input type="file" name="global_logo" accept=".png,.jpg,.jpeg,.webp">
        <?php if ($globalLogoPath !== ''): ?><div style="margin-top:8px"><img src="<?= APP_URL . '/' . htmlspecialchars($globalLogoPath) ?>" alt="Current site logo" style="max-height:60px"></div><?php endif; ?>
      </div>
    </div>
    <div class="grid" style="margin-top:8px">
      <div><label>How It Works - Step 1</label><textarea name="step1"><?= htmlspecialchars((string)($howItWorks[0] ?? '')) ?></textarea></div>
      <div><label>How It Works - Step 2</label><textarea name="step2"><?= htmlspecialchars((string)($howItWorks[1] ?? '')) ?></textarea></div>
    </div>
    <div style="margin-top:8px"><label>How It Works - Step 3</label><textarea name="step3"><?= htmlspecialchars((string)($howItWorks[2] ?? '')) ?></textarea></div>
    <button class="btn" type="submit">Save Global Settings</button>
  </form>
</div>

<div class="card">
  <h3 class="section-title">WhatsApp API Gateway <span class="badge"><?= $whatsappConfigured ? 'Configured' : 'Not Configured' ?></span></h3>
  <p class="hint">Used to deliver Forgot Password OTP, password reset links and customer notifications via WhatsApp.</p>
  <form method="post">
      <?= csrfField() ?>
    <input type="hidden" name="action" value="save_whatsapp_settings">
    <div class="grid">
      <div>
        <label>API Endpoint</label>
        <input name="whatsapp_endpoint" value="<?= htmlspecialchars($whatsappEndpoint) ?>" placeholder="https://bulk.akdwk.in/api.php" required>
      </div>
      <div>
        <label>API Key</label>
        <input name="whatsapp_api_key" value="<?= htmlspecialchars($whatsappApiKey) ?>" placeholder="c9f5b590100fc385c31b" required>
      </div>
      <div>
        <label>Session ID</label>
        <input name="whatsapp_session_id" value="<?= htmlspecialchars($whatsappSessionId) ?>" placeholder="user_4835_1774094200_1776318138" required>
      </div>
      <div>
        <label>Instance ID (optional)</label>
        <input name="whatsapp_instance_id" value="<?= htmlspecialchars($whatsappInstanceId) ?>">
      </div>
      <div>
        <label>Token (optional)</label>
        <input name="whatsapp_token" value="<?= htmlspecialchars($whatsappToken) ?>">
      </div>
      <div>
        <label>Sender Display Name</label>
        <input name="whatsapp_sender_name" value="<?= htmlspecialchars($whatsappSenderName) ?>">
      </div>
      <div>
        <label>Default Country Code</label>
        <input name="whatsapp_country_code" value="<?= htmlspecialchars($whatsappCountryCode) ?>" placeholder="91">
        <div class="hint">Prepended automatically to 10-digit local mobile numbers.</div>
      </div>
    </div>
    <button class="btn" type="submit">Save WhatsApp Settings</button>
  </form>

  <div class="test-box">
    <h4 style="margin:0 0 8px;color:var(--peacock)">Send Test Message</h4>
    <form method="post">
      <?= csrfField() ?>
      <input type="hidden" name="action" value="send_whatsapp_test">
      <div class="grid">
        <div><label>Recipient Mobile</label><input name="test_mobile" placeholder="9876543210" required></div>
        <div><label>Test Message</label><input name="test_message" value="Hello from <?= htmlspecialchars($systemName) ?>! WhatsApp gateway test." required></div>
      </div>
      <button class="btn" type="submit" style="margin-top:8px">Send Test WhatsApp</button>
    </form>
  </div>
</div>

<div class="card">
  <h3 class="section-title">Razorpay Payment Gateway <span class="badge"><?= !empty($razorpayEnabled) && !empty($razorpayKeyId) && !empty($razorpayKeySecretSet) ? 'Configured' : 'Not Configured' ?></span></h3>
  <p class="hint">Used for client wallet self-recharge (UPI, Cards, NetBanking, Wallets). Get your keys from <a href="https://dashboard.razorpay.com/app/keys" target="_blank" rel="noopener">Razorpay Dashboard → API Keys</a>.</p>
  <form method="post">
      <?= csrfField() ?>
    <input type="hidden" name="action" value="save_razorpay_settings">
    <div class="grid">
      <div>
        <label>Enable Razorpay</label>
        <select name="razorpay_enabled">
          <option value="1" <?= !empty($razorpayEnabled) ? 'selected' : '' ?>>Enabled (clients can recharge)</option>
          <option value="0" <?= empty($razorpayEnabled) ? 'selected' : '' ?>>Disabled</option>
        </select>
      </div>
      <div>
        <label>Mode</label>
        <select name="razorpay_mode">
          <option value="test" <?= ($razorpayMode ?? 'test') === 'test' ? 'selected' : '' ?>>Test (sandbox)</option>
          <option value="live" <?= ($razorpayMode ?? '') === 'live' ? 'selected' : '' ?>>Live (production)</option>
        </select>
      </div>
      <div>
        <label>Key ID</label>
        <input name="razorpay_key_id" value="<?= htmlspecialchars((string)($razorpayKeyId ?? '')) ?>" placeholder="rzp_test_xxxxxxxxxxxx">
      </div>
      <div>
        <label>Key Secret <?= !empty($razorpayKeySecretSet) ? '<span class="badge">SAVED</span>' : '' ?></label>
        <input name="razorpay_key_secret" type="password" autocomplete="new-password" placeholder="<?= !empty($razorpayKeySecretSet) ? 'Leave blank to keep existing' : 'Paste secret from Razorpay dashboard' ?>">
        <div class="hint">Stored server-side only. Never exposed to clients.</div>
      </div>
      <div style="grid-column:1/-1">
        <label>Webhook Secret <?= !empty($razorpayWebhookSet) ? '<span class="badge">SAVED</span>' : '' ?></label>
        <input name="razorpay_webhook_secret" type="password" autocomplete="new-password" placeholder="<?= !empty($razorpayWebhookSet) ? 'Leave blank to keep existing' : 'Paste webhook secret from Razorpay dashboard' ?>">
        <div class="hint">
          Webhook URL: <code><?= htmlspecialchars(APP_URL . '/razorpay_webhook.php') ?></code><br>
          Subscribe to events <code>payment.captured</code> and <code>payment.failed</code> in your Razorpay dashboard.
        </div>
      </div>
    </div>
    <button class="btn" type="submit">Save Razorpay Settings</button>
  </form>
</div>

<div class="card">
  <h3 class="section-title">Public Landing Page (CMS)</h3>
  <p class="hint">Controls everything on your homepage at <code><?= htmlspecialchars(APP_URL) ?>/</code> — the page that loads when someone opens your domain.</p>
  <form method="post">
      <?= csrfField() ?>
    <input type="hidden" name="action" value="save_landing_cms">
    <?php if (!empty($landingClaims)): ?>
      <div class="err" id="landingClaims"><strong>Not shown on your homepage:</strong> <?= htmlspecialchars(implode(', ', $landingClaims)) ?>.
        This text promises 5-star or positive reviews, or speaks of filtering ratings, which Google does not allow. Please rewrite and save. Until then the homepage uses the standard text and leaves out those testimonials.</div>
    <?php endif; ?>
    <div class="grid">
      <div style="grid-column:1/-1">
        <label>Hero Headline</label>
        <input name="landing_hero_headline" value="<?= htmlspecialchars((string)($landingHeadline ?? '')) ?>" placeholder="Make It Easy for Every Customer to Review You on Google.">
      </div>
      <div style="grid-column:1/-1">
        <label>Hero Sub-headline</label>
        <textarea name="landing_hero_subheadline" rows="2"><?= htmlspecialchars((string)($landingSubheadline ?? '')) ?></textarea>
      </div>
      <div>
        <label>Hero Video URL (YouTube embed or .mp4)</label>
        <input name="landing_hero_video_url" value="<?= htmlspecialchars((string)($landingVideoUrl ?? '')) ?>" placeholder="https://www.youtube.com/embed/xxxxxxxxxxx">
        <div class="hint">Leave empty to hide the video box. Use a YouTube <em>embed</em> URL (https://www.youtube.com/embed/VIDEO_ID) or a direct .mp4 link.</div>
      </div>
      <div>
        <label>Hide a homepage counter below</label>
        <div style="display:grid;grid-template-columns:repeat(3,1fr);gap:8px">
          <?php foreach (['today' => 'Sent to Google today', 'total' => 'Sent to Google, total', 'businesses' => 'Businesses'] as $key => $label): ?>
            <div>
              <input name="<?= LANDING_COUNTERS[$key]['setting'] ?>" aria-label="<?= $label ?>" type="number" min="1" value="<?= (int)$landingCounterMinimums[$key] ?>">
              <div class="hint"><?= $label ?>: now <?= htmlspecialchars(indianNumber((int)$landingCounterValues[$key])) ?></div>
            </div>
          <?php endforeach; ?>
        </div>
        <div class="hint">Counters show the real numbers. One that is below its limit is left off the page; 1 hides it only at zero.</div>
      </div>
      <div>
        <label>Demo QR Token</label>
        <input name="landing_demo_qr_token" value="<?= htmlspecialchars((string)($landingDemoToken ?? '')) ?>" placeholder="paste any active QR token from a demo client">
        <div class="hint">If empty, the "Try Demo" button shows a simulated experience instead of a real QR flow.</div>
      </div>
      <div>
        <label>Show Pricing Section</label>
        <select name="landing_show_pricing">
          <option value="1" <?= !empty($landingShowPricing) ? 'selected' : '' ?>>Yes</option>
          <option value="0" <?= empty($landingShowPricing) ? 'selected' : '' ?>>No</option>
        </select>
      </div>
      <div style="grid-column:1/-1">
        <label>Customer Testimonials (JSON)</label>
        <textarea name="landing_testimonials" rows="8" style="font-family:monospace;font-size:.85rem"><?= htmlspecialchars(json_encode($landingTestimonials ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)) ?></textarea>
        <div class="hint">
          Use only real customers, with their permission. Each one stays hidden until you confirm it in the list below this form. JSON array. Each object: <code>{"name":"...", "business":"...", "quote":"...", "rating":5}</code>.
          <br>Example:
          <pre style="background:#0f172a;color:#f1f5f9;padding:8px;border-radius:8px;font-size:.78rem;overflow:auto">[
  {"name":"Customer's name", "business":"Their business", "quote":"What they told you, in their own words.", "rating":5}
]</pre>
        </div>
      </div>
    </div>
    <button class="btn" type="submit">Save Landing Page</button>
  </form>
</div>

<div class="card" id="testimonials">
  <h3 class="section-title">Testimonials on the Homepage</h3>
  <p class="hint">A testimonial is shown only after you confirm in writing that it is from a real customer. Changing its text hides it again.</p>
  <?php if ($landingTestimonials === []): ?><p>No testimonials saved.</p><?php endif; ?>
  <?php foreach ($landingTestimonials as $testimonial):
    $fields = testimonialFields($testimonial);
    $testimonialKey = testimonialKey($testimonial);
    $confirmation = $testimonialConfirmations[$testimonialKey] ?? null;
    $claimFree = withoutReviewClaims([$testimonial]) !== [];
  ?>
    <div style="border-top:1px solid #e2e8f0;padding:12px 0">
      <strong><?= htmlspecialchars($fields['name'] !== '' ? $fields['name'] : 'No name') ?></strong><?= $fields['business'] !== '' ? ', ' . htmlspecialchars($fields['business']) : '' ?>
      &middot; <?= $fields['rating'] ?> of 5 stars
      &middot; <strong style="color:<?= $confirmation !== null && $claimFree ? '#166534' : '#b91c1c' ?>"><?= $confirmation === null ? 'Hidden' : ($claimFree ? 'Shown on the homepage' : 'Confirmed, but hidden because of its text') ?></strong>
      <p style="margin:6px 0">&ldquo;<?= htmlspecialchars($fields['quote']) ?>&rdquo;</p>
      <?php if (!$claimFree): ?><p class="hint">This text makes a promise Google does not allow, so it is not shown even when confirmed. Please rewrite it above.</p><?php endif; ?>
      <form method="post">
        <?= csrfField() ?>
        <input type="hidden" name="testimonial_key" value="<?= htmlspecialchars($testimonialKey) ?>">
        <?php if ($confirmation === null): ?>
          <input type="hidden" name="action" value="confirm_testimonial">
          <label>How do you know this is a real customer, and that they agreed to be shown?
            <input name="confirmation" required minlength="10" maxlength="500" placeholder="e.g. Registered client, sent this to me on WhatsApp on 12 Dec and said yes"></label>
          <button class="btn" type="submit">Confirm and show</button>
        <?php else: ?>
          <input type="hidden" name="action" value="hide_testimonial">
          <p class="hint">Confirmed on <?= htmlspecialchars((string)($confirmation['at'] ?? '')) ?>: <?= htmlspecialchars((string)($confirmation['note'] ?? '')) ?></p>
          <button class="btn btn-ghost" type="submit">Hide it</button>
        <?php endif; ?>
      </form>
    </div>
  <?php endforeach; ?>
</div>

<div class="card">
  <h3 class="section-title">Homepage Slider Images</h3>
  <form method="post" enctype="multipart/form-data" class="grid">
      <?= csrfField() ?>
    <input type="hidden" name="action" value="add_slider">
    <div><label>Slider Image</label><input type="file" name="slider_image" accept=".png,.jpg,.jpeg,.webp" required></div>
    <div><label>Sort Order</label><input type="number" name="sort_order" value="0"></div>
    <div style="display:flex;align-items:end"><button class="btn" type="submit">Add Slider</button></div>
  </form>
  <div style="overflow:auto;margin-top:10px">
    <table>
      <thead><tr><th>Preview</th><th>Sort</th><th>Created</th><th>Action</th></tr></thead>
      <tbody>
        <?php if (empty($sliders)): ?>
          <tr><td colspan="4">No sliders uploaded yet.</td></tr>
        <?php else: foreach ($sliders as $s): ?>
          <tr>
            <td><img src="<?= APP_URL . '/' . htmlspecialchars($s['image_path']) ?>" alt="Homepage slider image preview" style="max-height:80px"></td>
            <td><?= (int)$s['sort_order'] ?></td>
            <td><?= htmlspecialchars((string)$s['created_at']) ?></td>
            <td>
              <form method="post" onsubmit="return confirm('Delete this slider image?')">
      <?= csrfField() ?>
                <input type="hidden" name="action" value="delete_slider">
                <input type="hidden" name="slider_id" value="<?= (int)$s['id'] ?>">
                <button class="btn btn-delete" type="submit">Delete</button>
              </form>
            </td>
          </tr>
        <?php endforeach; endif; ?>
      </tbody>
    </table>
  </div>
</div>

<?php require __DIR__ . '/partials/layout_foot.php'; ?>
