<?php
// Per-page SEO. Defined before the head partial reads them.
$metaTitle = "Sign in";
$metaDescription = "Sign in to your Krishna Review System account to manage your QR standee, wallet and reviews.";
$metaCanonical = APP_URL . "/login.php";
$metaNoindex = true;

// Kept after a wrong password, and handed over by the sign-up and the
// new-password page, so it is typed only once.
$email = (string)($email ?? ($_GET['email'] ?? ''));
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $email = '';
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width,initial-scale=1.0">
  <title>Login - <?= htmlspecialchars(APP_NAME) ?></title>
  <?php require __DIR__ . '/../partials/public_head.php'; ?>
  <?php require __DIR__ . '/../partials/public_base_css.php'; ?>
  <?php require __DIR__ . '/../partials/auth_css.php'; ?>
</head>
<body>
<?php
$sideText = 'આજે કેટલા ગ્રાહકોએ રિવ્યૂ આપ્યા? લોગિન કરો અને જુઓ.';
$barLink = [APP_URL . '/register.php', 'Register'];
require __DIR__ . '/../partials/auth_side.php';
?>
<main class="form">
  <div class="title">
    <div><h1>Welcome back</h1><p lang="gu">તમારા ખાતામાં લોગિન કરો</p></div>
    <img src="<?= assetUrl('3d/lock.webp') ?>" width="240" height="240" alt="">
  </div>
  <?php if (!empty($error)): ?><div class="note" role="alert"><?= htmlspecialchars($error) ?></div><?php endif; ?>
  <form method="post" id="loginForm">
    <div class="field">
      <label for="email">Email</label>
      <input type="email" id="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES) ?>" required maxlength="190" autocomplete="username" inputmode="email" autocapitalize="none" spellcheck="false">
    </div>
    <div class="field">
      <label for="password">Password</label>
      <div class="secret">
        <input type="password" id="password" name="password" required autocomplete="current-password"<?= $email !== '' && !empty($error) ? ' autofocus' : '' ?>>
        <button type="button" data-show="password">Show</button>
      </div>
    </div>
    <?php if (!empty($showCaptcha)): ?>
      <?= captchaWidget(CaptchaService::FORM_LOGIN, 'Security check: type the code shown') ?>
    <?php endif; ?>
    <?= captchaHiddenFields(CaptchaService::FORM_LOGIN) ?>
    <button class="btn" type="submit">Login</button>
  </form>
  <p class="links"><a id="forgot" href="<?= APP_URL ?>/forgot_password.php<?= $email !== '' ? '?email=' . rawurlencode($email) : '' ?>">Forgot password? Get an OTP on WhatsApp</a></p>
  <p class="links">New here? <a href="<?= APP_URL ?>/register.php">Register your business</a></p>
</main>
</div>
<?php require __DIR__ . '/../partials/auth_js.php'; ?>
<script>
// Take the address along, so it does not have to be typed again.
document.getElementById('forgot').addEventListener('click',function(){
  var e=document.getElementById('email').value.trim();
  if(e)this.href='<?= APP_URL ?>/forgot_password.php?email='+encodeURIComponent(e);
});
</script>
<?php require __DIR__ . '/../partials/ak_connect_tag.php'; ?>
<?php require __DIR__ . '/../partials/cookie_banner.php'; ?>
</body>
</html>
