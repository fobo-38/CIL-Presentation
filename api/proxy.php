<?php
// proxy.php - Fetches image from Google Drive and serves it directly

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
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true); // Follow redirects
curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
// Google often blocks requests without a real browser User-Agent
curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36');

$imageData = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
$curlError = curl_error($ch);
// curl_close() removed - deprecated as of PHP 8.0/8.5 and has no effect

if ($httpCode !== 200 || !$imageData) {
    http_response_code(500);
    header("Content-Type: text/plain");
    echo "Failed to fetch image\n";
    echo "HTTP Code from Google: " . $httpCode . "\n";
    echo "cURL Error: " . ($curlError ?: 'none') . "\n";
    echo "Content-Type returned: " . $contentType . "\n";
    echo "First 500 chars of response:\n";
    echo substr($imageData, 0, 500);
    exit;
}

// Serve the image directly with proper headers
header("Content-Type: " . $contentType);
header("Cache-Control: max-age=3600"); // Cache for 1 hour
echo $imageData;
?>
