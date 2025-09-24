<?php
class ZaloService {
    private $appId;
    private $secretKey;
    private $tokenPath;
    private $accessToken;
    private $logger;
    private $oaSecret;

    public function __construct($appId, $secretKey, $tokenPath, $logger, $oaSecret) {
        $this->appId = $appId;
        $this->secretKey = $secretKey;
        $this->tokenPath = $tokenPath;
        $this->logger = $logger;
        $this->oaSecret = $oaSecret;
    }
    
    // Thêm một getter để các handler có thể truy cập logger nếu cần
    public function getLogger(): SimpleLogger {
        return $this->logger;
    }

    // --- Các hàm startAuthentication, handleAuthCallback, refreshToken, sendConsultingText giữ nguyên ---
    public function startAuthentication($callbackUrl) {
        $codeVerifier = bin2hex(random_bytes(32));
        $_SESSION['code_verifier'] = $codeVerifier;
        $hash = hash('sha256', $codeVerifier, true);
        $codeChallenge = rtrim(strtr(base64_encode($hash), '+/', '-_'), '='); 
        $authUrl = ZALO_OAUTH_URL . '/permission' . 
            '?app_id=' . urlencode($this->appId) . 
            '&redirect_uri=' . urlencode($callbackUrl) . 
            '&code_challenge=' . urlencode($codeChallenge) . 
            '&state=' . bin2hex(random_bytes(8)); 
        header('Location: ' . $authUrl); exit; 
    }

    public function handleAuthCallback($authCode) { 
        if (empty($_SESSION['code_verifier'])) return ['error' => 'missing_code_verifier']; 
        $codeVerifier = $_SESSION['code_verifier']; 
        unset($_SESSION['code_verifier']); 
        $res = $this->request(ZALO_OAUTH_URL . '/access_token', 'POST', 
            ['secret_key: ' . $this->secretKey], 
            [
                'app_id' => $this->appId, 
                'code' => $authCode, 
                'code_verifier' => $codeVerifier, 
                'grant_type' => 'authorization_code' 
            ], true); 
        if (!empty($res['access_token'])) $this->saveTokens($res); 
        return $res; 
    }

    public function refreshToken() { 
        $t = $this->readTokens(); if(empty($t['refresh_token'])) return null; 
        $res = $this->request(ZALO_OAUTH_URL . '/access_token', 'POST', 
            ['secret_key: ' . $this->secretKey], 
            [
                'app_id' => $this->appId, 
                'refresh_token' => $t['refresh_token'], 
                'grant_type' => 'refresh_token' 
            ], true); 
        if (!empty($res['access_token'])) { $this->saveTokens($res); return $res['access_token']; } 
        return null; 
    }

    public function sendConsultingText($userId, $text) { 
        $token = $this->ensureAccessToken(); if(!$token) return false;         
        $payload = [ 
            'recipient' => ['user_id' => strval($userId)], 
            'message' => ['text' => strval($text)] 
        ];
        $res = $this->request(ZALO_API_URL . '/message/cs', 'POST', 
            ['access_token: ' . $token, 'Content-Type: application/json'], 
            json_encode($payload), false); 
        return $res; 
    }
    // ... Thêm các hàm gửi ảnh, file, etc. vào đây trong tương lai.

    /**
     * Xác thực chữ ký webhook và trả về dữ liệu nếu hợp lệ.
     * @param string $rawInput Dữ liệu thô từ body request.
     * @param string $signatureHeader Giá trị của header X-ZEvent-Signature.
     * @return array|null Dữ liệu webhook dưới dạng mảng nếu hợp lệ, ngược lại trả về null.
     */
    public function verifyWebhookSignature(string $rawInput, string $signatureHeader): ?array {
        $parts = explode('=', $signatureHeader, 2);
        if (count($parts) !== 2 || $parts[0] !== 'mac') {
            $this->logger->warn('Invalid X-ZEvent-Signature header format.');
            http_response_code(401);
            return null;
        }
        $receivedMac = $parts[1];

        $data = json_decode($rawInput, true);
        if ($data === null) {
            $this->logger->warn('Failed to decode webhook JSON.');
            http_response_code(400);
            return null;
        }

        $timestamp = $data['timestamp'] ?? '';
        if (empty($timestamp)) {
            $this->logger->warn('Timestamp is missing in webhook payload.');
            http_response_code(400);
            return null;
        }

        $calculatedMac = hash('sha256', $this->appId . $rawInput . $timestamp . $this->oaSecret);

        if (!hash_equals($calculatedMac, $receivedMac)) {
            $this->logger->error('Webhook signature verification failed!');
            http_response_code(401);
            return null;
        }

        // Chữ ký hợp lệ, trả về dữ liệu đã được parse
        return $data;
    }
    
    // --- Các hàm private ensureAccessToken, saveTokens, readTokens, request giữ nguyên ---
    private function ensureAccessToken() { 
        if ($this->accessToken) return $this->accessToken; 
        $t = $this->readTokens(); if(!$t) { $this->logger->warn('No tokens yet'); return null; } 
        if (!empty($t['expires_at']) && time() > $t['expires_at']) return $this->accessToken = $this->refreshToken(); 
        return $this->accessToken = ($t['access_token'] ?? null); 
    }

    private function saveTokens($t) { 
        $t['expires_at'] = time() + (int)($t['expires_in'] ?? 0) - 300; 
        @file_put_contents($this->tokenPath, json_encode($t), LOCK_EX); 
    }

    private function readTokens() { 
        if (!is_file($this->tokenPath)) return null; 
        return json_decode(@file_get_contents($this->tokenPath), true) ?: null; 
    }

    private function request($url, $method, $headers, $data, $formEncoded) { 
        $ch = curl_init($url); 
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true); 
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method); 
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers); 
        if ($method === 'POST') { 
            if ($formEncoded === true && is_array($data)) { 
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data)); 
            } else { 
                curl_setopt($ch, CURLOPT_POSTFIELDS, $data); 
            }
        }
        $resp = curl_exec($ch); 
        if ($resp === false) { $this->logger->error('cURL error: ' . curl_error($ch)); } 
        curl_close($ch); 
        $json = json_decode($resp, true); 
        return $json !== null ? $json : ['raw' => $resp]; 
    }
}