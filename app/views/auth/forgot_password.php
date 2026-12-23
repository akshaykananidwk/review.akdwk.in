<?php
/**
 * New password by WhatsApp OTP, in three steps on one address.
 *
 * From PasswordResetController::render():
 * @var string $stage        request | verify | done
 * @var string $csrfToken
 * @var string $error
 * @var string $email
 * @var string $resetToken
 * @var string $maskedMobile
 * @var bool   $showCaptcha  only after several OTP requests, or for an
 *                           address that looks automated
 * @var bool   $justSent
 */
// Per-page SEO. Defined before the head partial reads them.
$metaTitle = "Reset your password";
$metaDescription = "Reset your Krishna Review System password securely using a one-time code sent to your registered WhatsApp number.";
$metaCanonical = APP_URL . "/forgot_password.php";
$metaNoindex = true;
$helpline = getSystemSetting(getPDO(), 'helpline_number', getSystemSetting(getPDO(), 'support_mobile', ''));
$helplineTel = preg_replace('/[^0-9+]/', '', $helpline) ?? '';
$loginUrl = APP_URL . '/login.php' . ($email !== '' ? '?email=' . rawurlencode($email) : '');
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>New password - <?= htmlspecialchars(APP_NAME) ?></title>
  <?php require __DIR__ . '/../partials/public_head.php'; ?>
  <?php require __DIR__ . '/../partials/public_base_css.php'; ?>
  <?php require __DIR__ . '/../partials/auth_css.php'; ?>
</head>
<body>
<?php
$sideText = 'પાસવર્ડ ભૂલી ગયા? WhatsApp પર OTP આવશે અને નવો પાસવર્ડ તરત બની જશે.';
$barLink = [$loginUrl, 'Login'];
require __DIR__ . '/../partials/auth_side.php';
?>
<main class="form">
<?php if ($stage === 'request'): ?>
  <div class="title">
    <div><h1>Forgot password?</h1><p lang="gu">તમારા WhatsApp પર OTP મોકલીશું</p></div>
    <img src="<?= assetUrl('3d/chat.webp') ?>" width="240" height="240" alt="">
  </div>
  <?php if ($error !== ''): ?><div class="note" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="post" action="<?= APP_URL ?>/forgot_password.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <div class="field">
      <label for="email">Email of your account</label>
      <input type="email" id="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>" required maxlength="190" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false" autofocus>
    </div>
    <?php if ($showCaptcha): ?><?= captchaWidget(CaptchaService::FORM_FORGOT) ?><?php endif; ?>
    <?= captchaHiddenFields(CaptchaService::FORM_FORGOT) ?>
    <button class="btn" type="submit">Send OTP on WhatsApp</button>
  </form>
  <p class="links"><a href="<?= htmlspecialchars($loginUrl, ENT_QUOTES) ?>">Back to login</a></p>

<?php elseif ($stage === 'verify'): ?>
  <div class="title">
    <div><h1>Enter the OTP</h1><p lang="gu">WhatsApp પર આવેલા 6 આંકડા લખો</p></div>
    <img src="<?= assetUrl('3d/chat.webp') ?>" width="240" height="240" alt="">
  </div>
  <?php if ($error !== ''): ?>
    <div class="note" role="alert"><?= htmlspecialchars($error) ?></div>
  <?php elseif ($justSent): ?>
    <div class="note fine" role="status">If <?= htmlspecialchars($email) ?> has an account, the OTP is on its way to the WhatsApp number of that account.</div>
  <?php elseif ($maskedMobile !== ''): ?>
    <div class="note fine">The OTP was sent to <?= htmlspecialchars($maskedMobile) ?>.</div>
  <?php endif; ?>
  <form method="post" action="<?= APP_URL ?>/reset_password.php">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken) ?>">
    <input type="hidden" name="reset_token" value="<?= htmlspecialchars($resetToken) ?>">
    <?php // For the browser's password manager, and to fill in the next step. ?>
    <input type="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>" autocomplete="username" readonly hidden>
    <div class="field">
      <label for="otp">OTP <small>(6 digits)</small></label>
      <input type="text" id="otp" name="otp" inputmode="numeric" pattern="[0-9 ]{6,7}" maxlength="7" required autofocus autocomplete="one-time-code" title="The 6 digits from WhatsApp" style="font-size:1.5rem;letter-spacing:.28em">
    </div>
    <div class="field">
      <label for="new_password">New password <small>(at least 8 characters)</small></label>
      <div class="secret">
        <input type="password" id="new_password" name="new_password" minlength="8" maxlength="200" required autocomplete="new-password">
        <button type="button" data-show="new_password">Show</button>
      </div>
    </div>
    <?= captchaHiddenFields(CaptchaService::FORM_RESET) ?>
    <button class="btn" type="submit">Save new password</button>
  </form>
  <p class="links">No OTP after a minute? <a href="<?= APP_URL ?>/forgot_password.php<?= $email !== '' ? '?email=' . rawurlencode($email) : '' ?>">Send it again</a><?php if ($helplineTel !== ''): ?> or <a href="tel:<?= htmlspecialchars($helplineTel) ?>">call <?= htmlspecialchars($helpline) ?></a><?php endif; ?></p>

<?php else: ?>
  <div class="title">
    <div><h1>Password changed</h1><p lang="gu">હવે નવા પાસવર્ડથી લોગિન કરો</p></div>
    <img src="<?= assetUrl('3d/lock.webp') ?>" width="240" height="240" alt="">
  </div>
  <a class="btn" href="<?= htmlspecialchars($loginUrl, ENT_QUOTES) ?>">Login</a>
<?php endif; ?>
</main>
</div>
<?php require __DIR__ . '/../partials/auth_js.php'; ?>
<?php require __DIR__ . '/../partials/ak_connect_tag.php'; ?>
<?php require __DIR__ . '/../partials/cookie_banner.php'; ?>
</body>
</html>
