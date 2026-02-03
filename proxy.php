<?php
// proxy.php - Fetches image from Google Drive and serves it directly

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

$imageData = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$contentType = curl_getinfo($ch, CURLINFO_CONTENT_TYPE);
curl_close($ch);

if ($httpCode !== 200 || !$imageData) {
    http_response_code(500);
    echo 'Failed to fetch image';
    exit;
}

// Serve the image directly with proper headers
header("Content-Type: " . $contentType);
header("Cache-Control: max-age=3600"); // Cache for 1 hour
echo $imageData;
?>