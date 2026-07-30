<?php
/**
 * setup_ytdlp.php
 * این فایل رو یه بار روی هاست آپلود کن و توی مرورگر بازش کن (مثلاً houne.ir/setup_ytdlp.php).
 * کارش:
 *  1) چک می‌کنه shell_exec/exec باز هست یا نه
 *  2) اگه باز بود، باینری standalone یوتیوب‌دی‌ال‌پی (yt-dlp) رو از گیت‌هاب دانلود می‌کنه
 *  3) قابل‌اجرا (chmod +x) می‌کنه و یه تست --version می‌گیره
 *
 * بعد از موفقیت، این فایل رو حتماً از روی هاست پاک کن (یا حداقل rename/محدودش کن)
 * چون اجرای دلخواه فرمان روی سرور خطرناکه اگه در دسترس عموم بمونه.
 */

header('Content-Type: text/html; charset=utf-8');
echo '<!DOCTYPE html><html lang="fa" dir="rtl"><head><meta charset="UTF-8"><title>تنظیم yt-dlp</title>';
echo '<style>body{font-family:Tahoma,sans-serif;background:#0f172a;color:#e2e8f0;padding:30px;line-height:2}
.ok{color:#4ade80}.bad{color:#f87171}.box{background:#1e293b;border-radius:12px;padding:20px;margin-bottom:16px;max-width:900px}
code{background:#334155;padding:2px 8px;border-radius:6px;direction:ltr;display:inline-block}</style></head><body>';
echo '<h2>بررسی و راه‌اندازی yt-dlp</h2>';

function box($title, $bodyHtml) {
    echo '<div class="box"><h3>' . $title . '</h3>' . $bodyHtml . '</div>';
}

// ---------- مرحله ۱: چک shell_exec ----------
$disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
$shellExecAvailable = function_exists('shell_exec') && !in_array('shell_exec', $disabled, true);
$execAvailable = function_exists('exec') && !in_array('exec', $disabled, true);

$statusHtml = '';
$statusHtml .= '<p>shell_exec: ' . ($shellExecAvailable ? '<span class="ok">باز و در دسترسه ✅</span>' : '<span class="bad">بسته/غیرفعاله ❌</span>') . '</p>';
$statusHtml .= '<p>exec: ' . ($execAvailable ? '<span class="ok">باز و در دسترسه ✅</span>' : '<span class="bad">بسته/غیرفعاله ❌</span>') . '</p>';
$statusHtml .= '<p>disable_functions هاست: <code>' . htmlspecialchars((string)ini_get('disable_functions') ?: '(خالی)') . '</code></p>';
$statusHtml .= '<p>PHP version: <code>' . PHP_VERSION . '</code> | OS: <code>' . PHP_OS . '</code></p>';
box('۱) وضعیت shell_exec', $statusHtml);

if (!$shellExecAvailable && !$execAvailable) {
    box('نتیجه', '<p class="bad">متأسفانه هیچ‌کدوم از shell_exec و exec روی این هاست باز نیستن. یعنی این روش (نصب yt-dlp) روی این هاست ممکن نیست و باید یکی از راه‌های جایگزین (API واسط یا مهاجرت هاست) رو انتخاب کنیم.</p>');
    echo '</body></html>';
    exit;
}

// ---------- مرحله ۲: دانلود باینری yt-dlp ----------
$binDir = __DIR__ . '/bin';
if (!is_dir($binDir)) {
    mkdir($binDir, 0755, true);
}
$binPath = $binDir . '/yt-dlp';

$downloadUrl = 'https://github.com/yt-dlp/yt-dlp/releases/latest/download/yt-dlp';

$downloadHtml = '<p>در حال دانلود از: <code>' . $downloadUrl . '</code></p>';

$ch = curl_init($downloadUrl);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_MAXREDIRS, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 120);
curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (compatible; SetupScript/1.0)');
$binaryData = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr = curl_error($ch);
curl_close($ch);

if ($binaryData === false || $httpCode !== 200 || strlen($binaryData) < 1000000) {
    $downloadHtml .= '<p class="bad">دانلود ناموفق بود. HTTP: ' . htmlspecialchars((string)$httpCode) . ' | curl error: ' . htmlspecialchars($curlErr) . ' | bytes: ' . strlen((string)$binaryData) . '</p>';
    $downloadHtml .= '<p>ممکنه هاست شما به github.com یا github release assets دسترسی نداشته باشه. اگه اینطوره، باید باینری رو دستی از <code>https://github.com/yt-dlp/yt-dlp/releases</code> دانلود کنی و با FTP/File Manager توی مسیر <code>' . htmlspecialchars($binDir) . '/yt-dlp</code> آپلود کنی، بعد این اسکریپت رو دوباره اجرا کن تا فقط مرحله‌ی chmod و تست انجام بشه.</p>';
    box('۲) دانلود باینری', $downloadHtml);
    echo '</body></html>';
    exit;
}

file_put_contents($binPath, $binaryData);
$downloadHtml .= '<p class="ok">دانلود موفق ✅ حجم فایل: ' . number_format(strlen($binaryData) / 1024 / 1024, 1) . ' مگابایت</p>';
box('۲) دانلود باینری', $downloadHtml);

// ---------- مرحله ۳: chmod +x ----------
$chmodOk = chmod($binPath, 0755);
$chmodHtml = '<p>chmod 755: ' . ($chmodOk ? '<span class="ok">موفق ✅</span>' : '<span class="bad">ناموفق ❌</span>') . '</p>';
$chmodHtml .= '<p>مسیر فایل: <code>' . htmlspecialchars($binPath) . '</code></p>';
box('۳) قابل‌اجرا کردن فایل', $chmodHtml);

// ---------- مرحله ۴: تست اجرا ----------
$testCmd = escapeshellarg($binPath) . ' --version 2>&1';
$testOutput = $shellExecAvailable ? shell_exec($testCmd) : null;
if ($testOutput === null && $execAvailable) {
    exec($testCmd, $execLines, $execReturnCode);
    $testOutput = implode("\n", $execLines);
}

$testHtml = '<pre style="white-space:pre-wrap">' . htmlspecialchars((string)$testOutput) . '</pre>';
if ($testOutput && preg_match('/^\d{4}\.\d{2}\.\d{2}/', trim((string)$testOutput))) {
    $testHtml .= '<p class="ok">yt-dlp با موفقیت اجرا شد ✅ همه چیز آماده‌ست!</p>';
    $testHtml .= '<p>حالا توی فایل <code>download.php</code>، مقدار <code>YTDLP_BIN</code> رو به این مسیر تغییر بده:</p>';
    $testHtml .= '<code>' . htmlspecialchars($binPath) . '</code>';
} else {
    $testHtml .= '<p class="bad">اجرای باینری موفق نبود. ممکنه معماری سرور (x86_64 در مقابل ARM) یا دسترسی فایل مشکل داشته باشه. با هاستینگ خودت چک کن که آیا امکان اجرای فایل باینری از داخل PHP وجود داره یا نه (بعضی هاست‌ها این رو هم با mod_security یا suhosin محدود می‌کنن).</p>';
}
box('۴) تست اجرای yt-dlp', $testHtml);

echo '<div class="box"><p class="bad">⚠️ یادت نره بعد از اتمام کار، این فایل (setup_ytdlp.php) رو از روی هاست پاک کنی یا دسترسیش رو ببندی، چون اجازه‌ی اجرای باینری دلخواه از راه دور خطرناکه.</p></div>';
echo '</body></html>';
