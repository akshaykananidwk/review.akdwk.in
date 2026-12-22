<?php
declare(strict_types=1);

require_once __DIR__ . '/../app/controllers/FeedbackController.php';
(new FeedbackController())->clientInbox();
