<?php
declare(strict_types=1);

$settingsFile = '/run/secrets/cellphones.env';
if (in_array(PHP_SAPI, ['cli', 'cli-server'], true) && !is_file($settingsFile)) {
    $settingsFile = dirname(__DIR__) . '/.env';
}
if (!is_readable($settingsFile)) {
    throw new RuntimeException('Không đọc được file cấu hình .env.');
}
$settings = parse_ini_file($settingsFile, false, INI_SCANNER_RAW);
if ($settings === false) {
    throw new RuntimeException('Sai định dạng file cấu hình .env.');
}

$clean = static fn(mixed $value): string => trim((string) $value, " \t\n\r\0\x0B\"'");

$get = static function (string $name) use ($settings, $clean): string {
    if (!array_key_exists($name, $settings)) {
        throw new RuntimeException("Thiếu biến {$name} trong file .env.");
    }

    return $clean($settings[$name]);
};

$mockMode = filter_var(
    $get('MOCK_MODE'),
    FILTER_VALIDATE_BOOLEAN,
    FILTER_NULL_ON_FAILURE
);
if ($mockMode === null) {
    throw new RuntimeException('MOCK_MODE phải là true hoặc false.');
}

$cacheTtl = filter_var($get('CACHE_TTL_SECONDS'), FILTER_VALIDATE_INT);
if (!is_int($cacheTtl) || $cacheTtl < 0) {
    throw new RuntimeException('CACHE_TTL_SECONDS phải là số nguyên không âm.');
}
// Bật true để phát triển và kiểm thử giao diện mà không cần khóa API.
define('MOCK_MODE', $mockMode);
define('ODOO_BASE_URL', $get('ODOO_BASE_URL'));
define('ODOO_DB', $get('ODOO_DB'));
define('ODOO_USER_API_KEY', $get('ODOO_USER_API_KEY'));

// Cấu hình AI chuẩn OpenAI-compatible (mặc định nền tảng Deploy + DeepSeek)
$aiBaseUrl = $clean($settings['AI_BASE_URL'] ?? '');
define('AI_BASE_URL', $aiBaseUrl !== '' ? rtrim($aiBaseUrl, '/') : 'https://api.deploy.com/api/v1');

$aiApiKey = '';
foreach (['AI_API_KEY', 'DEEPSEEK_API_KEY', 'GEMINI_API_KEY', 'CPS_IMEI_GEMINI_KEY'] as $keyName) {
    $candidate = $clean($settings[$keyName] ?? '');
    if ($candidate !== '') {
        $aiApiKey = $candidate;
        break;
    }
}
define('AI_API_KEY', $aiApiKey);

$aiModel = $clean($settings['AI_MODEL'] ?? '');
if ($aiModel === '') {
    $aiModel = $clean($settings['CPS_IMEI_GEMINI_MODEL'] ?? '');
}
define('AI_MODEL', $aiModel !== '' ? $aiModel : 'deepseek-ai/deepseek-v4.1-flash-1017');

// Giữ các hằng số cũ làm alias tương thích ngược
define('GEMINI_API_KEY', AI_API_KEY);
define('GEMINI_MODEL', AI_MODEL);
define('CPS_IMEI_GEMINI_KEY', AI_API_KEY);
define('CPS_IMEI_GEMINI_MODEL', AI_MODEL);

if (!defined('CELLPHONES_WEBHOOK_SECRET')) {
    $webhookSecret = getenv('CELLPHONES_WEBHOOK_SECRET');
    define('CELLPHONES_WEBHOOK_SECRET', is_string($webhookSecret) && $webhookSecret !== '' ? $clean($webhookSecret) : $clean($settings['CELLPHONES_WEBHOOK_SECRET'] ?? ''));
}

define('CACHE_TTL_SECONDS', $cacheTtl);
define('DEMO_PREFIX', '[WP-DEMO]');
