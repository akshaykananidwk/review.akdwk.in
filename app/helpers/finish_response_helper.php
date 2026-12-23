<?php
declare(strict_types=1);

/**
 * Send the answer now, keep working afterwards.
 *
 * Some requests have slow work that the visitor does not need to wait
 * for: a WhatsApp message, a print file, review text from the AI. Call
 * this once the important part is saved; everything after it runs while
 * the visitor is already on the next page.
 *
 * The session is closed first. PHP keeps the session file locked until
 * the script ends, so without that the next page of the same visitor
 * would wait for the slow work after all.
 */
function finishResponse(string $body): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    ignore_user_abort(true);

    if (function_exists('fastcgi_finish_request')) {
        echo $body;
        fastcgi_finish_request();
        return;
    }

    // No PHP-FPM: an exact length tells the browser that the answer is
    // complete. Compression would change the length, so it is off here.
    if (function_exists('apache_setenv')) {
        @apache_setenv('no-gzip', '1');
    }
    if (!headers_sent()) {
        header('Content-Length: ' . strlen($body));
        header('Connection: close');
    }
    echo $body;
    while (ob_get_level() > 0) {
        if (!@ob_end_flush()) {
            break;
        }
    }
    flush();
}
