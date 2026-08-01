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

// ==================== تنظیمات API خارجی (اینستاگرام - fallback) ====================
define('RAPIDAPI_KEY', '975280af8dmsh539c2dec6561738p14c083jsnf33b68fc8f96'); // ⚠️ بعد از تست حتماً از پنل RapidAPI رجنریت کن
define('RAPIDAPI_HOST', 'instagram-reels-downloader-api.p.rapidapi.com');
define('RAPIDAPI_ENDPOINT', 'https://instagram-reels-downloader-api.p.rapidapi.com/download');

// ==================== تنظیمات یوتیوب ====================
// روی هاست اشتراکی معمولاً shell_exec بسته‌ست، پس این مسیر فقط یک fallback اختیاریه
// (اگه یه روز روی VPS با دسترسی کامل مستقر شدید، خودکار فعال می‌شه).
// اگه با setup_ytdlp.php باینری yt-dlp رو نصب کردی، اینجا خودکار پیدا و استفاده می‌شه.
// اگه پیدا نشد، سراغ نسخه‌ی سیستمی (در صورت وجود توی PATH) می‌ره.
define('YTDLP_LOCAL_BIN', __DIR__ . '/bin/yt-dlp');
define('YTDLP_BIN', is_file(YTDLP_LOCAL_BIN) && is_executable(YTDLP_LOCAL_BIN) ? YTDLP_LOCAL_BIN : 'yt-dlp');

// روش اصلی روی هاست اشتراکی: یک API واسط از RapidAPI (سرویس YouTube Media Downloader که subscribe کردی).
define('YT_RAPIDAPI_KEY', RAPIDAPI_KEY);
define('YT_RAPIDAPI_HOST', 'youtube-media-downloader.p.rapidapi.com');
define('YT_RAPIDAPI_URL_TEMPLATE', 'https://youtube-media-downloader.p.rapidapi.com/v2/video/details?videoId=%s&lang=en-US&videos=true&audios=true');
// ============================================================

/**
 * تشخیص پلتفرم از روی لینک ورودی
 * @return string|null 'instagram' | 'youtube' | null
 */
function detectPlatform($url) {
    $parsed = parse_url(trim($url));
    if (!$parsed || empty($parsed['host'])) {
        return null;
    }
    $host = strtolower($parsed['host']);
    $host = preg_replace('/^www\./', '', $host);

    if (in_array($host, ['instagram.com', 'm.instagram.com'], true)) {
        return 'instagram';
    }
    if (in_array($host, ['youtube.com', 'm.youtube.com', 'youtu.be', 'music.youtube.com'], true)) {
        return 'youtube';
    }
    return null;
}

function extractInstagramShortcode($url) {
    $parsed = parse_url(trim($url));
    if (!$parsed || empty($parsed['path'])) {
        return null;
    }
    if (preg_match('#/(?:reel|p|tv)/([A-Za-z0-9_\-]+)#', $parsed['path'], $m)) {
        return $m[1];
    }
    return null;
}

/**
 * روش ۱ (رایگان): تلاش برای گرفتن لینک ویدیو مستقیم از طریق API عمومی وب اینستاگرام
 * با هدر X-IG-App-ID (همون اپ آیدی که خود سایت instagram.com در مرورگر استفاده می‌کنه).
 * این روش نیازی به RapidAPI و quota نداره، ولی چون اینستاگرام مدام روش‌های ضدـاسکرپ رو
 * عوض می‌کنه، ممکنه گاهی جواب نده یا با گذشت زمان از کار بیفته.
 */
function getInstagramMediaUrlFree($shortcode) {
    $endpoint = "https://www.instagram.com/api/v1/media/{$shortcode}/info/";

    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_USERAGENT, 'Instagram 275.0.0.27.98 Android');
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-IG-App-ID: 936619743392459',
        'Accept: */*',
        'Accept-Language: en-US,en;q=0.9',
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    appendDiag(sprintf(
        "IG Free API call | HTTP: %s | curl_error: %s | response(start): %s",
        $httpCode, $curlErr, substr((string)$response, 0, 500)
    ));

    if ($response === false || $httpCode >= 400) {
        return null;
    }

    $json = json_decode($response, true);
    if (!$json) {
        return null;
    }

    $item = $json['items'][0] ?? null;
    if (!$item) {
        return null;
    }

    if (!empty($item['video_versions'][0]['url'])) {
        return $item['video_versions'][0]['url'];
    }
    if (!empty($item['carousel_media'])) {
        foreach ($item['carousel_media'] as $carouselItem) {
            if (!empty($carouselItem['video_versions'][0]['url'])) {
                return $carouselItem['video_versions'][0]['url'];
            }
        }
    }

    return null;
}

/**
 * روش ۲ (رایگان، fallback دوم): اسکرپ مستقیم صفحه‌ی embed اینستاگرام
 */
function getInstagramMediaUrlFromEmbed($shortcode) {
    $embedUrl = "https://www.instagram.com/p/{$shortcode}/embed/captioned/";
    $content = fetchUrl($embedUrl);
    if ($content === false) {
        return null;
    }
    scanForClues('embed page (free scrape)', $content);
    return extractVideoFromHtml($content);
}

/**
 * روش ۳ (fallback نهایی، محدود به quota): RapidAPI
 */
function getInstagramMediaUrlViaRapidApi($url) {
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
        "RapidAPI(Instagram) call | HTTP: %s | curl_error: %s | response: %s",
        $httpCode, $curlErr, substr((string)$response, 0, 500)
    ));

    if ($httpCode === 429) {
        define('IG_QUOTA_EXCEEDED', true);
    }

    if ($response === false || $httpCode >= 400) {
        return null;
    }

    $json = json_decode($response, true);
    if (!$json) {
        return null;
    }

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

/**
 * تابع اصلی: اول روش‌های رایگان (بدون نیاز به کلید/subscription)، در نهایت اگه
 * هیچ‌کدوم جواب نداد، به‌عنوان آخرین راه‌حل سراغ RapidAPI می‌ره.
 */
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

    $shortcode = extractInstagramShortcode($url);
    if (!$shortcode) {
        return null;
    }

    // روش ۱: API عمومی وب (رایگان)
    $mediaUrl = getInstagramMediaUrlFree($shortcode);
    if ($mediaUrl) {
        appendDiag("Instagram: موفق با روش رایگان (API عمومی)");
        return $mediaUrl;
    }

    // روش ۲: اسکرپ صفحه‌ی embed (رایگان)
    $mediaUrl = getInstagramMediaUrlFromEmbed($shortcode);
    if ($mediaUrl) {
        appendDiag("Instagram: موفق با روش رایگان (embed scrape)");
        return $mediaUrl;
    }

    // روش ۳: fallback به RapidAPI (محدود به quota)
    appendDiag("Instagram: روش‌های رایگان جواب ندادن، رفتن سراغ RapidAPI");
    $mediaUrl = getInstagramMediaUrlViaRapidApi($url);
    if ($mediaUrl) {
        appendDiag("Instagram: موفق با RapidAPI");
        return $mediaUrl;
    }

    return null;
}

/**
 * جست‌وجوی بازگشتی توی یک ساختار JSON دلخواه برای پیدا کردن لینک مستقیم فایل ویدیو.
 */
function isYoutubeThumbnailHost($host) {
    $thumbnailHosts = ['ytimg.com', 'ggpht.com', 'googleusercontent.com'];
    foreach ($thumbnailHosts as $th) {
        if ($host === $th || (strlen($host) > strlen($th) && substr($host, -strlen($th) - 1) === '.' . $th)) {
            return true;
        }
    }
    return false;
}

function findVideoUrlCandidates($data, &$candidates) {
    if (!is_array($data)) {
        return;
    }

    if (isset($data['url']) && is_string($data['url']) && preg_match('#^https?://#i', $data['url'])) {
        $url = $data['url'];
        $lower = strtolower($url);
        $host = strtolower(parse_url($url, PHP_URL_HOST) ?: '');
        $isImage = preg_match('#\.(jpg|jpeg|png|webp|gif)(\?|$)#i', $lower);
        $isThumbnailHost = isYoutubeThumbnailHost($host);
        $isGoogleVideoCdn = (strpos($host, 'googlevideo.com') !== false);

        if ($isGoogleVideoCdn && !$isImage && !$isThumbnailHost) {
            $qualityNum = null;
            foreach (['quality', 'qualityLabel', 'resolution'] as $qKey) {
                if (!empty($data[$qKey]) && is_string($data[$qKey])) {
                    foreach (['2160', '1440', '1080', '720', '480', '360', '240', '144'] as $q) {
                        if (strpos($data[$qKey], $q) !== false) {
                            $qualityNum = (int)$q;
                            break 2;
                        }
                    }
                }
            }
            if ($qualityNum === null) {
                foreach (['2160', '1440', '1080', '720', '480', '360', '240', '144'] as $q) {
                    if (strpos($lower, $q) !== false) {
                        $qualityNum = (int)$q;
                        break;
                    }
                }
            }

            $hasAudio = !empty($data['hasAudio']);
            $hasVideo = !empty($data['hasVideo']);
            $progressive = ($hasAudio && $hasVideo);

            $score = 10000 + ($qualityNum ?? 0) + ($progressive ? 5000 : 0);

            $candidates[] = [
                'url' => $url,
                'score' => $score,
                'quality' => $qualityNum,
                'progressive' => $progressive,
            ];
        }
    }

    foreach ($data as $value) {
        if (is_array($value)) {
            findVideoUrlCandidates($value, $candidates);
        }
    }
}

function pickBestVideoUrl($jsonResponse, $desiredQuality = null) {
    $data = json_decode($jsonResponse, true);
    if (!$data) {
        return null;
    }
    $candidates = [];
    findVideoUrlCandidates($data, $candidates);
    if (empty($candidates)) {
        return null;
    }

    if ($desiredQuality && $desiredQuality !== 'best') {
        $desiredNum = (int)$desiredQuality;
        usort($candidates, function ($a, $b) use ($desiredNum) {
            $diffA = $a['quality'] !== null ? abs($a['quality'] - $desiredNum) : 99999;
            $diffB = $b['quality'] !== null ? abs($b['quality'] - $desiredNum) : 99999;
            if ($diffA !== $diffB) {
                return $diffA <=> $diffB;
            }
            return $b['progressive'] <=> $a['progressive'];
        });
    } else {
        usort($candidates, function ($a, $b) {
            return $b['score'] <=> $a['score'];
        });
    }

    return $candidates[0]['url'];
}

/**
 * تلاش برای گرفتن لینک مستقیم ویدیوی یوتیوب.
 */
function getYoutubeMediaUrl($url, $desiredQuality = 'best') {
    // روش ۱: yt-dlp روی خود سرور (فقط جایی که shell_exec باز باشه، مثلاً VPS)
    if (function_exists('shell_exec') && !in_array('shell_exec', array_map('trim', explode(',', (string)ini_get('disable_functions'))))) {
        $safeUrl = escapeshellarg($url);
        $bin = escapeshellcmd(YTDLP_BIN);
        $formatSelector = 'best[ext=mp4]/best';
        if ($desiredQuality && $desiredQuality !== 'best') {
            $q = (int)$desiredQuality;
            $formatSelector = "best[height<={$q}][ext=mp4]/best[height<={$q}]/best[ext=mp4]/best";
        }
        $cmd = "$bin -f \"$formatSelector\" -g $safeUrl 2>&1";
        $output = @shell_exec($cmd);
        appendDiag("yt-dlp output: " . substr((string)$output, 0, 800));

        if ($output) {
            $lines = array_filter(array_map('trim', explode("\n", $output)));
            foreach ($lines as $line) {
                if (filter_var($line, FILTER_VALIDATE_URL)) {
                    return $line;
                }
            }
        }
    } else {
        appendDiag("yt-dlp: shell_exec در دسترس نیست (طبیعیه روی هاست اشتراکی)، رفتن سراغ API واسط.");
    }

    // روش ۲: API واسط RapidAPI
    if (empty(YT_RAPIDAPI_KEY)) {
        appendDiag("YouTube: YT_RAPIDAPI_KEY خالیه؛ باید از RapidAPI یه کلید بگیری و اینجا ست کنی.");
        return null;
    }

    $videoId = extractYoutubeId($url);
    if (!$videoId) {
        appendDiag("YouTube: videoId از لینک استخراج نشد: $url");
        return null;
    }

    $endpoint = sprintf(YT_RAPIDAPI_URL_TEMPLATE, urlencode($videoId));
    $ch = curl_init($endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'X-RapidAPI-Key: ' . YT_RAPIDAPI_KEY,
        'X-RapidAPI-Host: ' . YT_RAPIDAPI_HOST,
    ]);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    appendDiag(sprintf(
        "RapidAPI(YouTube) call | HTTP: %s | curl_error: %s | response: %s",
        $httpCode, $curlErr, substr((string)$response, 0, 800)
    ));

    if ($response === false || $httpCode >= 400) {
        return null;
    }

    $mediaUrl = pickBestVideoUrl($response, $desiredQuality);
    if (!$mediaUrl) {
        appendDiag("YouTube: هیچ لینک قابل‌تشخیصی توی پاسخ API پیدا نشد.");
    }
    return $mediaUrl;
}

function extractYoutubeId($url) {
    $parsed = parse_url($url);
    $host = strtolower($parsed['host'] ?? '');
    $host = preg_replace('/^www\./', '', $host);

    if ($host === 'youtu.be') {
        return ltrim($parsed['path'] ?? '', '/');
    }
    if (in_array($host, ['youtube.com', 'm.youtube.com', 'music.youtube.com'], true)) {
        parse_str($parsed['query'] ?? '', $qs);
        if (!empty($qs['v'])) {
            return $qs['v'];
        }
        if (preg_match('#/shorts/([A-Za-z0-9_\-]+)#', $parsed['path'] ?? '', $m)) {
            return $m[1];
        }
    }
    return null;
}

function downloadFile($remoteUrl, $filename) {
    if (function_exists('set_time_limit')) {
        @set_time_limit(0);
    }

    $dir = __DIR__ . '/downloads';
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    $path = $dir . '/' . $filename;

    $fp = fopen($path, 'wb');
    if ($fp === false) {
        appendDiag("downloadFile | نتونستیم فایل مقصد رو باز کنیم: $path");
        return false;
    }

    $ch = curl_init($remoteUrl);
    curl_setopt($ch, CURLOPT_FILE, $fp);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_MAXREDIRS, 5);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 15);
    curl_setopt($ch, CURLOPT_LOW_SPEED_LIMIT, 512);
    curl_setopt($ch, CURLOPT_LOW_SPEED_TIME, 45);
    curl_setopt($ch, CURLOPT_TIMEOUT, 0);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_ENCODING, '');
    curl_setopt($ch, CURLOPT_USERAGENT,
        'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36'
    );
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Accept: */*',
        'Referer: https://www.youtube.com/',
        'Origin: https://www.youtube.com',
    ]);
    $success = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErrNo = curl_errno($ch);
    $curlErr = curl_error($ch);
    $effectiveUrl = curl_getinfo($ch, CURLINFO_EFFECTIVE_URL);
    $downloadedBytes = curl_getinfo($ch, CURLINFO_SIZE_DOWNLOAD);
    curl_close($ch);
    fclose($fp);

    appendDiag(sprintf(
        "downloadFile | HTTP: %s | curl_errno: %s | curl_error: %s | downloadedBytes: %s | remoteUrl(start): %s | effectiveUrl(start): %s",
        $httpCode,
        $curlErrNo,
        $curlErr,
        $downloadedBytes,
        substr($remoteUrl, 0, 200),
        substr((string)$effectiveUrl, 0, 200)
    ));

    if ($success === false || $httpCode !== 200) {
        @unlink($path);
        return false;
    }

    return $path;
}

function renderError($title, $message) {
    echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>' . $title . '</title>'
        . '<style>body{font-family:Tahoma;padding:40px;line-height:1.8} .box{max-width:700px;margin:auto;border:1px solid #eee;border-radius:16px;padding:24px}</style></head><body>'
        . '<div class="box"><h2>' . $title . '</h2><p>' . $message . '</p><p><a href="index.html">بازگشت به صفحه اصلی</a></p></div></body></html>';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $url = $_POST['url'] ?? '';
    $platform = detectPlatform($url);

    $allowedQualities = ['best', '2160', '1440', '1080', '720', '480', '360', '240'];
    $requestedQuality = $_POST['quality'] ?? 'best';
    if (!in_array($requestedQuality, $allowedQualities, true)) {
        $requestedQuality = 'best';
    }

    switch ($platform) {
        case 'instagram':
            $mediaUrl = getInstagramMediaUrl($url);
            $prefix = 'instagram_';
            break;
        case 'youtube':
            $mediaUrl = getYoutubeMediaUrl($url, $requestedQuality);
            $prefix = 'youtube_';
            break;
        default:
            renderError('لینک پشتیبانی نمی‌شود', 'فقط لینک‌های اینستاگرام و یوتیوب پشتیبانی می‌شوند. لطفاً لینک را بررسی کنید.');
            exit;
    }

    if (!$mediaUrl) {
        if (defined('IG_QUOTA_EXCEEDED') && IG_QUOTA_EXCEEDED) {
            renderError('سرویس موقتاً پرترافیک است', 'ظرفیت سرویس دانلود اینستاگرام برای این ماه تکمیل شده. لطفاً کمی بعد دوباره امتحان کنید.');
        } else {
            renderError('خطا در دریافت لینک ویدیو', 'لینک وارد شده معتبر نیست یا سرویس مقصد در حال محدودکردن دسترسی است. لطفاً لینک را بررسی کنید و دوباره امتحان کنید.');
        }
        exit;
    }

    appendDiag("Resolved mediaUrl (platform: $platform): " . substr($mediaUrl, 0, 300));

    $filename = $prefix . time() . '.mp4';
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