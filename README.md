Chắc chắn rồi. Việc đặt ra các quy tắc và hướng dẫn (guidelines) là rất quan trọng để dự án của bạn phát triển một cách nhất quán và dễ bảo trì.

Dưới đây là bộ hướng dẫn chi tiết cho việc thêm hàm Zalo mới và viết các handlers mới, dựa trên cấu trúc code đã được tối ưu.

-----

## Hướng dẫn mở rộng Zalo Bot

### 1\. Khi viết các hàm Zalo API mới (trong `ZaloService.php`)

Mục tiêu chính của `ZaloService.php` là đóng vai trò một "thư viện" giao tiếp thuần túy với Zalo API. Nó **chỉ nên** chịu trách nhiệm gửi request và nhận response, không chứa logic nghiệp vụ (như "nếu người dùng nói A thì trả lời B").

#### Quy tắc tuân thủ:

  * **Vị trí:** Mọi hàm tương tác với Zalo OA API đều phải được đặt trong class `ZaloService`.
  * **Trách nhiệm đơn nhất:** Mỗi hàm chỉ nên làm một việc duy nhất, tương ứng với một endpoint của Zalo API (ví dụ: `sendImage`, `uploadFile`, `getProfile`).
  * **Sử dụng hàm `request()` chung:** Tất cả các hàm mới phải sử dụng lại phương thức `private function request()` đã có để thực hiện gọi cURL, đảm bảo tính nhất quán và dễ dàng sửa lỗi.
  * **Xử lý Access Token:** Luôn gọi `$token = $this->ensureAccessToken();` ở đầu mỗi hàm cần xác thực để đảm bảo token luôn hợp lệ.

#### Các bước thực hiện (Ví dụ: Thêm hàm `sendImage`)

Giả sử bạn muốn thêm tính năng gửi ảnh qua API "Gửi tin nhắn media".

**Bước 1: Đọc tài liệu Zalo API**

Trước tiên, bạn cần xem tài liệu của Zalo để biết endpoint, phương thức (POST/GET), và cấu trúc payload cần thiết.

**Bước 2: Viết hàm mới trong `ZaloService.php`**

Bạn sẽ thêm một phương thức `public` mới vào `ZaloService.php`.

```php
// public_html/services/ZaloService.php

class ZaloService {
    // ... (các hàm đã có)

    /**
     * Gửi tin nhắn hình ảnh tới người dùng.
     * @param string $userId ID của người nhận.
     * @param string $imageUrl URL của hình ảnh.
     * @param string|null $text Chú thích đi kèm (tùy chọn).
     * @return array|null Phản hồi từ Zalo API.
     */
    public function sendImage(string $userId, string $imageUrl, ?string $text = null) {
        // 1. Luôn lấy token trước
        $token = $this->ensureAccessToken();
        if (!$token) {
            $this->logger->warn('Cannot send image due to missing access token.');
            return null;
        }

        // 2. Chuẩn bị payload theo đúng tài liệu của Zalo
        $payload = [
            'recipient' => ['user_id' => $userId],
            'message' => [
                'attachment' => [
                    'type' => 'template',
                    'payload' => [
                        'template_type' => 'media',
                        'elements' => [
                            [
                                'media_type' => 'image',
                                'url' => $imageUrl,
                            ]
                        ]
                    ]
                ]
            ]
        ];
        
        // Thêm text nếu có
        if ($text) {
            $payload['message']['text'] = $text;
        }

        // 3. Gọi hàm request() có sẵn
        return $this->request(
            ZALO_API_URL . '/message', // Endpoint theo tài liệu Zalo
            'POST',
            ['access_token: ' . $token, 'Content-Type: application/json'],
            json_encode($payload),
            false
        );
    }

    // ... (các hàm private)
}
```

-----

### 2\. Khi viết các `Handler` mới (trong thư mục `handlers/`)

Mục tiêu của `Handler` là xử lý một logic nghiệp vụ cụ thể dựa trên sự kiện nhận được từ webhook.

#### Quy tắc tuân thủ:

  * **Vị trí:** Mỗi handler phải là một class riêng và được đặt trong thư mục `public_html/handlers/`.
  * **Tuân thủ Interface:** Mọi handler **bắt buộc** phải `implements EventHandlerInterface`. Điều này đảm bảo chúng luôn có hai phương thức `canHandle()` và `handle()`.
  * **`canHandle()` phải rõ ràng:** Phương thức `canHandle()` chỉ nên làm một nhiệm vụ: kiểm tra dữ liệu webhook (`$data`) và trả về `true` nếu handler này có thể xử lý, `false` nếu không. **Không** thực hiện bất kỳ hành động nào khác ở đây.
  * **`handle()` xử lý logic:** Mọi logic nghiệp vụ (gọi API ngoài, tính toán, truy vấn database,...) và việc gửi tin nhắn trả lời (thông qua `$zaloService`) phải được thực hiện trong phương thức `handle()`.
  * **Đăng ký Handler:** Sau khi tạo xong, bạn **phải** đăng ký handler mới trong mảng `$eventHandlers` ở file `bootstrap.php` để nó được kích hoạt.

#### Các bước thực hiện (Ví dụ: Thêm `StickerHandler` để xử lý khi người dùng gửi sticker)

**Bước 1: Tạo file Handler mới**

Tạo file `public_html/handlers/StickerHandler.php`.

```php
<?php

class StickerHandler implements EventHandlerInterface
{
    /**
     * Kiểm tra xem đây có phải là sự kiện người dùng gửi sticker không.
     */
    public function canHandle(array $data): bool
    {
        return ($data['event_name'] ?? '') === 'user_send_sticker';
    }

    /**
     * Xử lý sự kiện: gửi lại một tin nhắn văn bản.
     */
    public function handle(array $data, ZaloService $zaloService): void
    {
        $userId = $data['sender']['id'] ?? null;
        if (!$userId) {
            return;
        }
        
        // Lấy thông tin user (ví dụ)
        $userName = $data['sender']['display_name'] ?? 'bạn';

        $replyMessage = "Cảm ơn {$userName} đã gửi một sticker vui nhộn!";

        // Dùng ZaloService để gửi tin nhắn trả lời
        $zaloService->sendConsultingText($userId, $replyMessage);
        
        // Hoặc bạn có thể dùng hàm gửi ảnh vừa tạo
        // $zaloService->sendImage($userId, 'https://example.com/thank-you.jpg', 'Cảm ơn nhé!');
    }
}
```

**Bước 2: Đăng ký Handler mới**

Mở file `public_html/bootstrap.php` và thêm handler mới của bạn vào mảng `$eventHandlers`.

```php
// public_html/bootstrap.php

// ...

// Khởi tạo các handlers
$eventHandlers = [
    new StickerHandler(),   // <--- Thêm handler mới vào đây
    new GoldPriceHandler(),
    new EchoTextHandler(),
    // ... các handler khác
];
```

Bằng cách tuân thủ các quy tắc này, bạn có thể dễ dàng thêm các tính năng mới cho Zalo bot một cách có tổ chức, tách biệt rõ ràng giữa phần giao tiếp API và phần xử lý logic nghiệp vụ.