<?php
declare(strict_types=1);

/**
 * Captcha image endpoint.
 *
 * Issues a fresh challenge for the named form and streams it as a PNG.
 * Nothing is echoed before the headers, and no authentication is needed
 * — this is a public form control. The answer never leaves the server.
 */

require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/helpers/session_helper.php';
require_once __DIR__ . '/../app/services/CaptchaService.php';

secureSessionStart();

$form = isset($_GET['f']) ? (string)$_GET['f'] : CaptchaService::FORM_LOGIN;

if (!CaptchaService::imagesAvailable()) {
    // No GD on this server: the form falls back to an arithmetic
    // question, so nothing should be requesting this image. Answer with
    // a 1x1 rather than a broken-image icon.
    header('Content-Type: image/gif');
    header('Cache-Control: no-store');
    echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
    exit;
}

CaptchaService::streamImage($form);
