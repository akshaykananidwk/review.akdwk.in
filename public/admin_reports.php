<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/controllers/AdminReportsController.php';

$controller = new AdminReportsController();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $controller->saveGoogle();
} elseif (($_GET['part'] ?? '') === 'google') {
    $controller->google();
} else {
    $controller->index();
}
