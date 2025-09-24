<?php
require_once __DIR__ . '/bootstrap.php';
if (!isset($_GET['code'])) { http_response_code(400); echo 'Missing code'; exit; }
$res = $zaloService->handleAuthCallback($_GET['code']);
echo '<pre>' . htmlspecialchars(json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) . '</pre>';