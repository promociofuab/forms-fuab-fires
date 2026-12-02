<?php
declare(strict_types=1);

/**
 * Reintenta l'enviament a Odoo dels enviaments pendents o amb error.
 * Ús (cron cada 15 minuts, per exemple):
 *   php bin/retry-failed.php [--max-attempts=5]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit;
}

require dirname(__DIR__) . '/src/bootstrap.php';
// Les URL que es desen a les notes del lead depenen d'APP_URL, que es llegeix del .env

use App\ContactService;
use App\Repo\Submissions;

$maxAttempts = 5;
foreach ($argv as $arg) {
    if (preg_match('/^--max-attempts=(\d+)$/', $arg, $m)) {
        $maxAttempts = (int) $m[1];
    }
}

$ids = Submissions::retryable($maxAttempts);
$ok = 0;
foreach ($ids as $id) {
    $result = ContactService::send($id);
    if ($result['ok']) {
        $ok++;
        echo "#$id → contacte {$result['odoo_id']} ({$result['action']})\n";
    } else {
        echo "#$id ✗ {$result['error']}\n";
    }
}
printf("%d enviaments revisats, %d enviats a Odoo.\n", count($ids), $ok);
exit(count($ids) === $ok ? 0 : 1);
