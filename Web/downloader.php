<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

function fetchUrl($url, $extraHeaders = []) {
    if (!function_exists('curl_init')) {
        appendDiag("cURL extension در PHP این هاست فعال نیست!");
        return false;
    }
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, ''); // handle gzip/deflate automatically
    curl_setopt($ch, CURLOPT_USERAGENT,
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
    );
    $headers = array_merge([
        'Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
        'Accept-Language: en-US,en;q=0.9',
    ], $extraHeaders);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $data = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrNo = curl_errno($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    appendDiag(sprintf(
        "URL: %s | HTTP: %s | curl_errno: %s | curl_error: %s | bytes: %s",
        $url, $httpCode, $curlErrNo, $curlErr, ($data === false ? 'false' : strlen($data))
    ));

    if ($data === false || $httpCode >= 400) {
        return false;
    }
    return $data;
}

define('IG_DEBUG', true); // در حالت تست true بذار، بعد از رفع مشکل false کن
define('IG_DEBUG_FILE', __DIR__ . '/downloads/last_fetch_debug.html');

define('IG_DIAG_FILE', __DIR__ . '/downloads/diagnostic_log.txt');

function dumpDebug($label, $content) {
    if (!IG_DEBUG) return;
    $dir = dirname(IG_DEBUG_FILE);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    file_put_contents(IG_DEBUG_FILE, "=== $label ===\n" . $content);
}

function appendDiag($line) {
    if (!IG_DEBUG) return;
    $dir = dirname(IG_DIAG_FILE);
    if (!is_dir($dir)) mkdir($dir, 0777, true);
    file_put_contents(IG_DIAG_FILE, '[' . date('H:i:s') . '] ' . $line . "\n", FILE_APPEND);
}

function scanForClues($label, $content) {
    if (!IG_DEBUG) return;
    $keywords = ['video_url', 'og:video', 'playback_url', 'contentUrl', '.mp4', 'video', 'login', 'checkpoint', 'Please wait'];
    $lines = ["--- clues for: $label (total bytes: " . strlen($content) . ") ---"];
    foreach ($keywords as $kw) {
        $pos = stripos($content, $kw);
        if ($pos === false) {
            $lines[] = "[$kw] NOT FOUND";
        } else {
            $snippet = substr($content, max(0, $pos - 40), 160);
            $snippet = str_replace(["\n", "\r"], ' ', $snippet);
            $lines[] = "[$kw] found @$pos: ...$snippet...";
        }
    }
    file_put_contents(IG_DIAG_FILE, implode("\n", $lines) . "\n\n", FILE_APPEND);
}

function extractVideoFromHtml($content) {
    // 1) og:video متا تگ
    if (preg_match('/<meta\s+property="og:video"\s+content="([^"]+)"/i', $content, $m)) {
        return html_entity_decode($m[1]);
    }
    if (preg_match('/<meta\s+content="([^"]+)"\s+property="og:video"/i', $content, $m)) {
        return html_entity_decode($m[1]);
    }
    if (preg_match('/<meta\s+property="og:video:secure_url"\s+content="([^"]+)"/i', $content, $m)) {
        return html_entity_decode($m[1]);
    }
    // 2) JSON داخل صفحه
    $patterns = [
        '/"video_url":"([^"]+)"/',
        '/"playback_url":"([^"]+)"/',
        '/video_url&quot;:&quot;([^&]+)&quot;/',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $content, $m)) {
            $raw = str_replace('\\u0026', '&', $m[1]);
            $decoded = json_decode('"' . $raw . '"');
            if ($decoded) return $decoded;
            return html_entity_decode($raw);
        }
    }
    return null;
}

// ==================== تنظیمات API خارجی ====================
define('RAPIDAPI_KEY', '975280af8dmsh539c2dec6561738p14c083jsnf33b68fc8f96'); // ⚠️ بعد از تست حتماً از پنل RapidAPI رجنریت کن
define('RAPIDAPI_HOST', 'instagram-reels-downloader-api.p.rapidapi.com');
define('RAPIDAPI_ENDPOINT', 'https://instagram-reels-downloader-api.p.rapidapi.com/download');
// ============================================================

function getInstagramMediaUrl($url) {
    $url = trim($url);
    if (empty($url)) {
        return null;
    }

    $parsed = parse_url($url);
    if (!$parsed || empty($parsed['host'])) {
        return null;
    }
    $host = strtolower($parsed['host']);
    $validHosts = ['www.instagram.com', 'instagram.com', 'm.instagram.com'];
    if (!in_array($host, $validHosts, true)) {
        return null;
    }
    if (!preg_match('#/(reel|p|tv)/([A-Za-z0-9_\-]+)#', $parsed['path'] ?? '')) {
        return null;
    }

    // فراخوانی API خارجی. پارامتر دقیق (مثلاً "url" یا "link") رو از داکیومنت خودِ API چک کن.
    $endpoint = RAPIDAPI_ENDPOINT . '?url=' . urlencode($url);

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'X-RapidAPI-Key: ' . RAPIDAPI_KEY,
        'X-RapidAPI-Host: ' . RAPIDAPI_HOST,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    appendDiag(sprintf(
        "RapidAPI call | HTTP: %s | curl_error: %s | response: %s",
        $httpCode, $curlErr, substr((string)$response, 0, 500)
    ));

    if ($response === false || $httpCode >= 400) {
        return null;
    }

    $json = json_decode($response, true);
    if (!$json) {
        return null;
    }

    // ساختار جواب هر API فرق می‌کنه؛ رایج‌ترین حالت‌ها رو اینجا چک می‌کنیم.
    // بعد از دیدن جواب واقعی در diagnostic_log.txt، این بخش رو مطابق فیلد واقعی اصلاح کن.
    if (!empty($json['medias'][0]['url'])) {
        return $json['medias'][0]['url'];
    }
    if (!empty($json['data']['medias'][0]['url'])) {
        return $json['data']['medias'][0]['url'];
    }
    if (!empty($json['video_url'])) {
        return $json['video_url'];
    }
    if (!empty($json['videoUrl'])) {
        return $json['videoUrl'];
    }
    if (!empty($json['result']['video'])) {
        return $json['result']['video'];
    }

    return null;
}

function downloadFile($remoteUrl, $filename) {
    $ch = curl_init($remoteUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 120);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36');
    $data = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    if ($data === false || $httpCode !== 200) {
        return false;
    }
    $dir = __DIR__ . '/downloads';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $path = $dir . '/' . $filename;
    file_put_contents($path, $data);
    return $path;
}

function renderError($title, $message) {
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>' . $title . '</title>'
        . '<style>body{font-family:Tahoma;padding:40px;line-height:1.8} .box{max-width:700px;margin:auto;border:1px solid #eee;border-radius:16px;padding:24px}</style></head><body>'
        . '<div class="box"><h2>' . $title . '</h2><p>' . $message . '</p><p><a href="index.html">بازگشت به صفحه اصلی</a></p></div></body></html>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $url = $_POST['url'] ?? '';
    $mediaUrl = getInstagramMediaUrl($url);

    if (!$mediaUrl) {
        renderError('خطا در دریافت لینک ویدیو', 'لینک وارد شده معتبر نیست یا اینستاگرام در حال محدودکردن دسترسی است. لطفاً لینک را بررسی کنید و دوباره امتحان کنید.');
        exit;
    }

    $filename = 'instagram_' . time() . '.mp4';
    $savedPath = downloadFile($mediaUrl, $filename);

    if (!$savedPath) {
        renderError('خطا در دانلود فایل', 'فایل از سمت منبع قابل دریافت نبود. لطفاً دوباره تلاش کنید.');
        exit;
    }

    header('Content-Description: File Transfer');
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . basename($savedPath) . '"');
    header('Expires: 0');
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    header('Content-Length: ' . filesize($savedPath));
    readfile($savedPath);
    exit;
}

header('Location: index.html');