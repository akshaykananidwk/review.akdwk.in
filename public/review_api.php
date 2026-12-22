<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/helpers/csrf_helper.php';
require_once __DIR__ . '/../app/controllers/PublicReviewController.php';

header('Content-Type: application/json');

$csrfToken = $_POST['csrf_token'] ?? '';
if (!csrfValidateToken($csrfToken)) {
    echo json_encode(['ok' => false, 'message' => 'CSRF validation failed.']);
    exit;
}

try {
    $controller = new PublicReviewController();
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'rate':
            $controller->handleRatingAjax();
            break;
        case 'submit_feedback':
            $controller->submitFeedbackAjax();
            break;
        case 'polish_review':
            $controller->polishReviewAjax();
            break;
        case 'post_on_google':
            $controller->postOnGoogleAjax();
            break;
        default:
            // Also reached by a page that was open while the site was updated.
            echo json_encode(['ok' => false, 'message' => 'Please scan the QR code again.']);
            break;
    }
} catch (Throwable) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Server error while preparing review response.']);
}
