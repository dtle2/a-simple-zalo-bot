<?php
require_once __DIR__ . '/bootstrap.php';

$rawInput = file_get_contents('php://input');
$signatureHeader = $_SERVER['HTTP_X_ZEVENT_SIGNATURE'] ?? '';

// 1. Xác thực chữ ký và lấy dữ liệu đã parse
$data = $zaloService->verifyWebhookSignature($rawInput, $signatureHeader);

// 2. Nếu chữ ký hợp lệ, duyệt qua các handlers
if ($data !== null) {
    foreach ($eventHandlers as $handler) {
        /** @var EventHandlerInterface $handler */
        if ($handler->canHandle($data)) {
            // Giao cho handler đầu tiên phù hợp để xử lý
            $handler->handle($data, $zaloService);
            
            // Dừng lại sau khi đã có handler xử lý
            break; 
        }
    }
}

// Luôn trả về 'OK' để Zalo biết đã nhận được webhook
// Các mã lỗi HTTP (400, 401) đã được xử lý bên trong verifyWebhookSignature
echo 'OK';