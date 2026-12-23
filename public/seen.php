<?php
declare(strict_types=1);

/**
 * A browser reports that it has opened one of our public pages. Always
 * answers "nothing to say": a page never waits for this, and a failure
 * here is nobody's problem but the report's.
 */

require_once __DIR__ . '/../app/config/config.php';
require_once __DIR__ . '/../app/config/database.php';
require_once __DIR__ . '/../app/helpers/admin_session_helper.php';
require_once __DIR__ . '/../app/helpers/rate_limit_helper.php';
require_once __DIR__ . '/../app/services/Logger.php';
require_once __DIR__ . '/../app/services/VisitService.php';

http_response_code(204);

$origin = (string)parse_url((string)($_SERVER['HTTP_ORIGIN'] ?? ''), PHP_URL_HOST);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $origin !== parse_url(APP_URL, PHP_URL_HOST)) {
    exit;
}

// The owner looking at the site is not a visitor.
if (isset($_COOKIE[session_name()])) {
    adminSessionStart();
    $isAdmin = !empty($_SESSION['admin_id']);
    session_write_close();
    if ($isAdmin) {
        exit;
    }
}

$ip = rateLimitClientIp();
if (!rateLimitHit('seen', $ip, 200, 600)['allowed']) {
    exit;
}

try {
    (new VisitService(getPDO()))->record(
        substr((string)($_POST['page'] ?? ''), 0, 2000),
        substr((string)($_POST['from'] ?? ''), 0, 2000),
        $ip,
        substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500)
    );
} catch (Throwable $e) {
    Logger::warning(Logger::CH_APP, 'Could not count a page view', [], $e);
}
