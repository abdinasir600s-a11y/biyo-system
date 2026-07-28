<?php

return [
    'endpoint' => getenv('WAAFIPAY_ENDPOINT') ?: 'https://api.waafipay.net/asm',
    'merchant_uid' => getenv('WAAFIPAY_MERCHANT_UID') ?: 'M0910291',
    'api_user_id' => getenv('WAAFIPAY_API_USER_ID') ?: '1000416',
    'api_key' => getenv('WAAFIPAY_API_KEY') ?: 'API-675418888AHX',
    'channel_name' => getenv('WAAFIPAY_CHANNEL_NAME') ?: 'WEB',
    'payment_method' => getenv('WAAFIPAY_PAYMENT_METHOD') ?: 'MWALLET_ACCOUNT',
    'system_phone' => getenv('WAAFIPAY_SYSTEM_PHONE') ?: '',
    'currency' => getenv('WAAFIPAY_CURRENCY') ?: 'USD',
    'timeout_seconds' => (int)(getenv('WAAFIPAY_TIMEOUT_SECONDS') ?: 60),
];
