<?php

/*
 * GitHub push → deployment. The secret is NOT in the code (the code was readable by anyone on GitHub, 2026-12-07):
 * it is DEPLOY_WEBHOOK_SECRET in the server's .env, and the same value is set in GitHub → Settings → Webhooks.
 * Without it, nothing is deployed from here.
 */

$secret = '';
foreach (@file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    if (preg_match('/^\s*DEPLOY_WEBHOOK_SECRET\s*=\s*["\']?([^"\'\s#]+)/', $line, $match)) {
        $secret = $match[1];
    }
}

if (strlen($secret) < 20) {
    http_response_code(403);
    die('Forbidden');
}

$signature = $_SERVER['HTTP_X_HUB_SIGNATURE_256'] ?? '';

if ($signature === '') {
    // Started by hand: ?token=<the same secret>
    if (!isset($_GET['token']) || !is_string($_GET['token']) || !hash_equals($secret, $_GET['token'])) {
        http_response_code(403);
        die('Forbidden');
    }
} else {
    // GitHub's signature over the payload
    $payload = file_get_contents('php://input');
    $hash = 'sha256=' . hash_hmac('sha256', $payload, $secret, false);
    if (!hash_equals($hash, $signature)) {
        http_response_code(403);
        die('Invalid signature');
    }
}

// Execute the deployment script in the background to prevent GitHub timeout
shell_exec('cd .. && nohup bash deploy.sh > deploy.log 2>&1 &');

echo "Deployment started in the background.";
