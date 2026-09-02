<?php
// proxy.php - Fetches image from Google Drive, fixes rotation, resizes, and serves it

// Suppress error/warning/deprecation output so it never gets mixed into the response body
error_reporting(0);
ini_set('display_errors', '0');

if (!isset($_GET['id'])) {
    http_response_code(400);
    echo 'Missing file ID';
    exit;
}

$fileId = $_GET['id'];
$url = "https://drive.google.com/uc?id=" . urlencode($fileId) . "&export=download";

// Use cURL to fetch the image from Drive
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

$imageData = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$curlError = curl_error($ch);

if ($httpCode !== 200 || !$imageData) {
    http_response_code(500);
    header("Content-Type: text/plain");
    echo "Failed to fetch image\n";
    echo "HTTP Code from Google: " . $httpCode . "\n";
    echo "cURL Error: " . ($curlError ?: 'none') . "\n";
    echo "Content-Type returned: " . $contentType . "\n";
    exit;
}

$srcImage = @imagecreatefromstring($imageData);

if ($srcImage === false) {
    // GD couldn't decode it (unsupported format) - just pass through original
    header("Content-Type: " . $contentType);
    header("Cache-Control: max-age=3600");
    echo $imageData;
    exit;
}

// ===== DEBUG MODE - add &debug=1 to the URL to see EXIF diagnostic info =====
if (isset($_GET['debug'])) {
    header("Content-Type: text/plain");
    echo "exif_read_data exists: " . (function_exists('exif_read_data') ? 'YES' : 'NO') . "\n";
    echo "exif extension loaded: " . (extension_loaded('exif') ? 'YES' : 'NO') . "\n";
    echo "gd extension loaded: " . (extension_loaded('gd') ? 'YES' : 'NO') . "\n";

    if (function_exists('exif_read_data')) {
        $tmpFile = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($tmpFile, $imageData);
        $exif = @exif_read_data($tmpFile);
        @unlink($tmpFile);
        echo "EXIF read result: " . ($exif ? 'SUCCESS' : 'FAILED/NULL') . "\n";
        if ($exif) {
            echo "Orientation value: " . (isset($exif['Orientation']) ? $exif['Orientation'] : 'NOT SET') . "\n";
            echo "Full EXIF keys: " . implode(', ', array_keys($exif)) . "\n";
        }
    }
    exit;
}

// ===== Fix rotation based on EXIF orientation (phone photos store this separately) =====
if (function_exists('exif_read_data')) {
    $tmpFile = tempnam(sys_get_temp_dir(), 'img');
    file_put_contents($tmpFile, $imageData);

    $exif = @exif_read_data($tmpFile);
    @unlink($tmpFile);

    if ($exif && isset($exif['Orientation'])) {
        switch ($exif['Orientation']) {
            case 3: // 180 degrees
                $srcImage = imagerotate($srcImage, 180, 0);
                break;
            case 6: // 90 degrees clockwise (rotate left to fix)
                $srcImage = imagerotate($srcImage, -90, 0);
                break;
            case 8: // 90 degrees counter-clockwise (rotate right to fix)
                $srcImage = imagerotate($srcImage, 90, 0);
                break;
            // case 1 = normal, no rotation needed
        }
    }
}

// ===== RESIZE / COMPRESS so the response stays under Vercel's payload limit =====
$MAX_DIMENSION = 1600; // max width or height in pixels
$JPEG_QUALITY = 75;    // 0-100, lower = smaller file

$origWidth = imagesx($srcImage);
$origHeight = imagesy($srcImage);

// Calculate new dimensions, keeping aspect ratio
if ($origWidth > $MAX_DIMENSION || $origHeight > $MAX_DIMENSION) {
    if ($origWidth >= $origHeight) {
        $newWidth = $MAX_DIMENSION;
        $newHeight = intval($origHeight * ($MAX_DIMENSION / $origWidth));
    } else {
        $newHeight = $MAX_DIMENSION;
        $newWidth = intval($origWidth * ($MAX_DIMENSION / $origHeight));
    }
} else {
    $newWidth = $origWidth;
    $newHeight = $origHeight;
}

$resized = imagecreatetruecolor($newWidth, $newHeight);

// Preserve transparency for PNGs
imagealphablending($resized, false);
imagesavealpha($resized, true);

imagecopyresampled($resized, $srcImage, 0, 0, 0, 0, $newWidth, $newHeight, $origWidth, $origHeight);

// Output as JPEG (smaller than PNG for photos) directly to the response
header("Content-Type: image/jpeg");
header("Cache-Control: max-age=3600");
imagejpeg($resized, null, $JPEG_QUALITY);

imagedestroy($srcImage);
imagedestroy($resized);
?>