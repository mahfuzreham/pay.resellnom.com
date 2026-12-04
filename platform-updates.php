<?php
declare(strict_types=1);

require_once __DIR__ . '/version.php';

$hmUpdateInfo = null;
$hmUpdateError = null;
$hmForceRefresh = isset($_GET['refresh']) && $_GET['refresh'] === '1';
$hmCacheKey = 'hm_github_release_cache';
$hmCache = $_SESSION[$hmCacheKey] ?? null;

if (!$hmForceRefresh && is_array($hmCache)
    && isset($hmCache['checked_at'], $hmCache['payload'])
    && (time() - (int)$hmCache['checked_at']) < 600) {
    $hmUpdateInfo = $hmCache['payload'];
} else {
    if (!function_exists('curl_init')) {
        $hmUpdateError = 'The PHP cURL extension is required to check GitHub releases.';
    } else {
        $hmCurl = curl_init('https://api.github.com/repos/mahfuzreham/pay.resellnom.com/releases/latest');
        curl_setopt_array($hmCurl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_HTTPHEADER => [
                'Accept: application/vnd.github+json',
                'X-GitHub-Api-Version: 2022-11-28',
                'User-Agent: HostMarketer-Update-Checker'
            ]
        ]);
        $hmResponse = curl_exec($hmCurl);
        $hmStatus = (int)curl_getinfo($hmCurl, CURLINFO_HTTP_CODE);
        $hmCurlError = curl_error($hmCurl);
        curl_close($hmCurl);

        if ($hmResponse === false) {
            $hmUpdateError = 'GitHub could not be reached: ' . $hmCurlError;
        } elseif ($hmStatus === 404) {
            $hmUpdateError = 'No GitHub release has been published yet. The release workflow will publish v1.0.0 after it is merged to main.';
        } elseif ($hmStatus !== 200) {
            $hmUpdateError = 'GitHub release check returned HTTP ' . $hmStatus . '. Try again later.';
        } else {
            $hmDecoded = json_decode($hmResponse, true);
            if (!is_array($hmDecoded) || empty($hmDecoded['tag_name']) || empty($hmDecoded['html_url'])) {
                $hmUpdateError = 'GitHub returned an invalid release response.';
            } else {
                $hmTag = (string)$hmDecoded['tag_name'];
                $hmRemoteVersion = ltrim($hmTag, 'vV');
                if (!preg_match('/^\d+\.\d+\.\d+(?:-[0-9A-Za-z.-]+)?$/', $hmRemoteVersion)) {
                    $hmUpdateError = 'The latest GitHub release tag is not a valid semantic version.';
                } else {
                    $hmUpdateInfo = [
                        'tag' => $hmTag,
                        'version' => $hmRemoteVersion,
                        'name' => (string)($hmDecoded['name'] ?? $hmTag),
                        'body' => (string)($hmDecoded['body'] ?? ''),
                        'url' => (string)$hmDecoded['html_url'],
                        'published_at' => (string)($hmDecoded['published_at'] ?? ''),
                        'is_update' => version_compare($hmRemoteVersion, HM_APP_VERSION, '>'),
                    ];
                    $_SESSION[$hmCacheKey] = ['checked_at' => time(), 'payload' => $hmUpdateInfo];
                }
            }
        }
    }
}

echo '<h1>Software Updates</h1>';
echo '<p>Installed version: <strong>v' . e(HM_APP_VERSION) . '</strong></p>';
echo '<p><a href="platform-admin.php?tab=updates&amp;refresh=1">Check for updates now</a></p>';

if ($hmUpdateError !== null) {
    echo '<section class="card"><h2>Update check unavailable</h2><p>' . e($hmUpdateError) . '</p></section>';
} elseif (is_array($hmUpdateInfo)) {
    if (!empty($hmUpdateInfo['is_update'])) {
        echo '<section class="card"><h2>Update available: ' . e($hmUpdateInfo['tag']) . '</h2>';
        echo '<p>A newer HostMarketer release is available. Review the release notes and back up your files and database before updating.</p>';
    } else {
        echo '<section class="card"><h2>You are up to date</h2><p>Latest published release: ' . e($hmUpdateInfo['tag']) . '</p>';
    }
    if (!empty($hmUpdateInfo['published_at'])) {
        $hmPublished = strtotime($hmUpdateInfo['published_at']);
        if ($hmPublished !== false) echo '<p>Published: ' . e(date('Y-m-d H:i', $hmPublished)) . ' UTC</p>';
    }
    echo '<h3>' . e($hmUpdateInfo['name']) . '</h3>';
    if ($hmUpdateInfo['body'] !== '') {
        echo '<pre style="white-space:pre-wrap;overflow-wrap:anywhere">' . e($hmUpdateInfo['body']) . '</pre>';
    } else {
        echo '<p>No release notes were provided.</p>';
    }
    echo '<p><a href="' . e($hmUpdateInfo['url']) . '" target="_blank" rel="noopener noreferrer">View GitHub release and download source</a></p>';
    echo '</section>';
}

echo '<p><small>This page only checks and reports releases. It does not automatically overwrite application files or run database migrations. Apply updates manually after taking backups and reviewing the release instructions.</small></p>';
