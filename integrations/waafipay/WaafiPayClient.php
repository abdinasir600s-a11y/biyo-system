<?php

final class WaafiPayClient
{
    private array $config;

    public function __construct(?array $config = null)
    {
        $this->config = $config ?: require __DIR__ . '/config.php';
    }

    public static function normalizePhone(string $phone): string
    {
        $phone = preg_replace('/\D+/', '', $phone) ?? '';
        if (str_starts_with($phone, '00')) {
            $phone = substr($phone, 2);
        }
        if (str_starts_with($phone, '0')) {
            $phone = '252' . substr($phone, 1);
        } elseif (!str_starts_with($phone, '252')) {
            $phone = '252' . $phone;
        }
        if (!preg_match('/^252[0-9]{7,12}$/', $phone)) {
            throw new InvalidArgumentException('Mobile-Money phone must be a valid Somali number, e.g. 061xxxxxxx or 25261xxxxxxx.');
        }
        return $phone;
    }

    public function purchase(string $phone, float $amount, string $referenceId, string $invoiceId, string $description): array
    {
        $payload = [
            'schemaVersion' => '1.0',
            'requestId' => self::uuidV4(),
            'timestamp' => (new DateTimeImmutable())->format('Y-m-d H:i:s.v'),
            'channelName' => $this->config['channel_name'],
            'serviceName' => 'API_PURCHASE',
            'serviceParams' => [
                'merchantUid' => $this->config['merchant_uid'],
                'apiUserId' => $this->config['api_user_id'],
                'apiKey' => $this->config['api_key'],
                'paymentMethod' => $this->config['payment_method'],
                'payerInfo' => [
                    'accountNo' => self::normalizePhone($phone),
                ],
                'transactionInfo' => [
                    'referenceId' => self::cleanReference($referenceId),
                    'invoiceId' => self::cleanReference($invoiceId),
                    'amount' => round($amount, 2),
                    'currency' => $this->config['currency'],
                    'description' => substr($description, 0, 255),
                ],
            ],
        ];

        $response = $this->postJson((string)$this->config['endpoint'], $payload);
        $state = strtoupper((string)($response['params']['state'] ?? ''));
        $code = (string)($response['responseCode'] ?? '');
        if ($code !== '2001' || $state !== 'APPROVED') {
            $message = (string)($response['responseMsg'] ?? $response['errorMessage'] ?? 'Mobile-Money payment failed.');
            throw new RuntimeException($message);
        }

        return [
            'payload' => $payload,
            'response' => $response,
            'phone' => $payload['serviceParams']['payerInfo']['accountNo'],
            'transaction_id' => (string)($response['params']['transactionId'] ?? ''),
            'issuer_transaction_id' => (string)($response['params']['issuerTransactionId'] ?? ''),
            'reference_id' => (string)($response['params']['referenceId'] ?? $payload['serviceParams']['transactionInfo']['referenceId']),
            'message' => (string)($response['responseMsg'] ?? 'APPROVED'),
        ];
    }

    private function postJson(string $url, array $payload): array
    {
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES);
        if ($body === false) {
            throw new RuntimeException('Could not encode WaafiPay request.');
        }

        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => max(5, (int)$this->config['timeout_seconds']),
            ]);
            $raw = curl_exec($ch);
            $error = curl_error($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw === false || $raw === '') {
                throw new RuntimeException('WaafiPay connection failed: ' . ($error ?: 'empty response'));
            }
            if ($status >= 400) {
                throw new RuntimeException('WaafiPay HTTP error: ' . $status);
            }
        } else {
            $context = stream_context_create([
                'http' => [
                    'method' => 'POST',
                    'header' => "Content-Type: application/json\r\nAccept: application/json\r\n",
                    'content' => $body,
                    'timeout' => max(5, (int)$this->config['timeout_seconds']),
                ],
            ]);
            $raw = file_get_contents($url, false, $context);
            if ($raw === false || $raw === '') {
                throw new RuntimeException('WaafiPay connection failed.');
            }
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('WaafiPay returned invalid JSON.');
        }
        return $decoded;
    }

    private static function cleanReference(string $value): string
    {
        $value = preg_replace('/[^A-Za-z0-9._-]+/', '-', $value) ?? '';
        return trim($value, '-_.') ?: self::uuidV4();
    }

    private static function uuidV4(): string
    {
        $data = random_bytes(16);
        $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
        $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
    }
}
