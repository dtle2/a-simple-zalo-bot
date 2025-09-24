<?php
// Khởi tạo chung cho toàn dự án (no-composer) 
if (session_status() === PHP_SESSION_NONE) session_start();

define('PROJECT_PUBLIC_PATH', __DIR__);
define('ZALO_STORAGE_PATH', dirname(__DIR__,2) . '/zalo_storage'); // Lưu ý khi di chuyển thư mục dự án cần cập nhật lại độ sâu của thư mục 2=n tương ứng so với public_html và cập nhật lại đường dẫn webhook trên giao diện zalo developers

// Nạp secrets an toàn (đặt ngoài web root)
require_once ZALO_STORAGE_PATH . '/secrets.php';

// Endpoint hằng số
define('ZALO_OAUTH_URL', 'https://oauth.zaloapp.com/v4/oa');
define('ZALO_API_URL', 'https://openapi.zalo.me/v3.0/oa');

// Base URL tự tính (hỗ trợ shared host)
$protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$basePath = rtrim(str_replace($_SERVER['DOCUMENT_ROOT'] ?? '', '', PROJECT_PUBLIC_PATH), '/');
define('BASE_URL', rtrim($protocol . '://' . $host . $basePath, '/'));

// Autoload đơn giản
spl_autoload_register(function($class){
    $paths = [
        PROJECT_PUBLIC_PATH . '/services/' . $class . '.php',
		PROJECT_PUBLIC_PATH . '/handlers/' . $class . '.php',
    ];
    foreach ($paths as $p) {
        if (is_file($p)) {
            require_once $p;
            return;
        }
    }
});

// Dịch vụ
$logger = new SimpleLogger(ZALO_STORAGE_PATH . '/app.log');
$zaloService = new ZaloService(ZALO_APP_ID, ZALO_SECRET_KEY, ZALO_TOKEN_PATH, $logger, OA_SECRET_KEY);

// Khởi tạo các handlers
$eventHandlers = [
    new GoldPriceHandler(),
    new EchoTextHandler(),
    // Thêm các handler mới vào đây trong tương lai
];