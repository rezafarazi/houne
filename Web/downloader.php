<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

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
    if ($host !== 'www.instagram.com' && $host !== 'instagram.com') {
        return null;
    }

    $content = @file_get_contents($url);
    if ($content === false) {
        return null;
    }

    $patterns = [
        '/"video_url":"([^"]+)"/',
        '/"display_url":"([^"]+)"/',
        '/https:\\/\\/[^\"\s]+\.mp4/',
        '/https?:\/\/[^\"\s]+\.mp4/'
    ];

    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $content, $m)) {
            $videoUrl = str_replace('\\u0026', '&', $m[1]);
            return $videoUrl;
        }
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
    curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0');
    $data = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
    curl_close($ch);

    if ($data === false || $httpCode !== 200) {
        return false;
    }

    $path = __DIR__ . '/downloads/' . $filename;
    if (!is_dir(__DIR__ . '/downloads')) {
        mkdir(__DIR__ . '/downloads', 0777, true);
    }

    file_put_contents($path, $data);
    return $path;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $url = $_POST['url'] ?? '';
    $mediaUrl = getInstagramMediaUrl($url);

    if (!$mediaUrl) {
        echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>خطا</title><style>body{font-family:Tahoma;padding:40px;line-height:1.8} .box{max-width:700px;margin:auto;border:1px solid #eee;border-radius:16px;padding:24px}</style></head><body><div class="box"><h2>خطا در دریافت لینک ویدیو</h2><p>لینک وارد شده معتبر نیست یا اینستاگرام در حال محدودکردن دسترسی است. لطفاً لینک را بررسی کنید و دوباره امتحان کنید.</p><p><a href="index.html">بازگشت به صفحه اصلی</a></p></div></body></html>';
        exit;
    }

    $filename = 'instagram_' . time() . '.mp4';
    $savedPath = downloadFile($mediaUrl, $filename);

    if (!$savedPath) {
        echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>خطا</title><style>body{font-family:Tahoma;padding:40px;line-height:1.8} .box{max-width:700px;margin:auto;border:1px solid #eee;border-radius:16px;padding:24px}</style></head><body><div class="box"><h2>خطا در دانلود فایل</h2><p>فایل از سمت منبع قابل دریافت نبود. لطفاً دوباره تلاش کنید.</p><p><a href="index.html">بازگشت به صفحه اصلی</a></p></div></body></html>';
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
