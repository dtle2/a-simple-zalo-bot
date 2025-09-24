<?php
interface EventHandlerInterface {
    /**
     * Kiểm tra xem handler này có thể xử lý sự kiện được không.
     * @param array $data Dữ liệu webhook từ Zalo.
     * @return bool
     */
    public function canHandle(array $data): bool;

    /**
     * Xử lý sự kiện.
     * @param array $data Dữ liệu webhook từ Zalo.
     * @param ZaloService $zaloService Service để gửi tin nhắn phản hồi.
     */
    public function handle(array $data, ZaloService $zaloService): void;
}