<?php
require_once __DIR__ . '/bootstrap.php';

$baseDir = basename(__DIR__); // Lấy tên thư mục hiện tại
$requestUri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '/';

$path = preg_replace('/^\/' . preg_quote($baseDir, '/') . '/', '', $requestUri);
$path = rtrim($path, '/');
if ($path === '') $path = '/'; // Nếu là trang chủ

if ($path === '' || $path === '/index.php') { echo 'OK'; exit; }
if ($path === '/auth') { require __DIR__ . '/auth.php'; exit; }
if ($path === '/callback') { require __DIR__ . '/callback.php'; exit; }
if ($path === '/webhook') { require __DIR__ . '/webhook.php'; exit; }

http_response_code(404);
echo '404';