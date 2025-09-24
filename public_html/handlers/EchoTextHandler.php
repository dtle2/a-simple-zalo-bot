<?php
class EchoTextHandler implements EventHandlerInterface {
    public function canHandle(array $data): bool {
        // Chỉ xử lý sự kiện 'user_send_text' và không phải lệnh đặc biệt
        return ($data['event_name'] ?? '') === 'user_send_text' && 
               isset($data['message']['text']) &&
               !preg_match('/^\s*#giavang\b/i', $data['message']['text']);
    }

    public function handle(array $data, ZaloService $zaloService): void {
        $userId = $data['sender']['id'] ?? null;
        $text = $data['message']['text'] ?? '';

        if ($userId && $text) {
            $zaloService->sendConsultingText($userId, 'Echo: ' . $text);
        }
    }
}