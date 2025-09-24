<?php
class GoldPriceHandler implements EventHandlerInterface {
    public function canHandle(array $data): bool {
        return ($data['event_name'] ?? '') === 'user_send_text' &&
               isset($data['message']['text']) &&
               preg_match('/#giavang\b/i', $data['message']['text']);
    }

    public function handle(array $data, ZaloService $zaloService): void {
        $userId = $data['sender']['id'] ?? null;
        if (!$userId) {
            return;
        }

        $sjc = $this->fetchSjcGoldPrice($zaloService->getLogger());
        
        if (!$sjc) {
            $reply = "Xin lỗi, chưa lấy được giá vàng nhẫn 99,99% tại TP.HCM. Bạn thử lại sau nhé.";
        } else {
            $fmtBuy  = number_format($sjc['buy'], 0, ',', '.');
            $fmtSell = number_format($sjc['sell'], 0, ',', '.');

            $lines = [
                "Vàng nhẫn SJC 99,99% (TP.HCM)",
                "Cập nhật: " . ($sjc['latest'] ?: 'N/A'),
                "Mua: {$fmtBuy} ₫",
                "Bán: {$fmtSell} ₫"
            ];
            $reply = implode("\n", $lines);
        }

        $zaloService->sendConsultingText($userId, $reply);
    }

    /**
     * Chuyển hàm lấy giá vàng vào đây để logic được gói gọn.
     * Ta truyền logger vào để vẫn có thể ghi log khi cần.
     */
    private function fetchSjcGoldPrice(SimpleLogger $logger): ?array {
        $url = 'https://sjc.com.vn/GoldPrice/Services/PriceService.ashx';

        $ch = curl_init();
        curl_setopt_array($ch, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 8,
            CURLOPT_HTTPHEADER => ['Accept: application/json, text/javascript, */*; q=0.1']
        ]);
        $resp = curl_exec($ch);
        $err  = curl_error($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err || $http >= 400 || !$resp) {
            $logger->warn("SJC price fetch failed", ['http' => $http, 'err' => $err]);
            return null;
        }

        $json = $resp;
        if (preg_match('/^\s*[a-zA-Z_]\w*\s*\((.*)\)\s*;?\s*$/s', $resp, $m)) {
            $json = $m[1];
        }
        $root = json_decode($json, true);
        if (!is_array($root) || empty($root['success']) || empty($root['data'])) {
            $logger->warn("SJC price parse failed");
            return null;
        }

        $latest = trim((string)($root['latestDate'] ?? ''));
        $target = null;

        foreach ($root['data'] as $row) {
            if (
                isset($row['Id'], $row['BranchName']) &&
                (int)$row['Id'] === 49 &&
                stripos($row['BranchName'], 'Hồ Chí Minh') !== false
            ) {
                $target = $row;
                break;
            }
        }

        if (!$target) {
            return null;
        }
        
        return [
            'latest' => $latest,
            'type'   => (string)($target['TypeName'] ?? 'Vàng nhẫn SJC 99,99%'),
            'buy'    => (float)($target['BuyValue'] ?? 0),
            'sell'   => (float)($target['SellValue'] ?? 0),
        ];
    }
}