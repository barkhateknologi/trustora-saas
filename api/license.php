<?php
/**
 * Trustora SaaS — License Validation API v2
 *
 * Called by the WordPress plugin on every heartbeat.
 * All requests are verified with HMAC-SHA256 signature.
 *
 * POST /api/v2/license/activate
 * POST /api/v2/license/validate
 * POST /api/v2/license/deactivate
 * GET  /api/v2/license/remote-commands   ← plugin polls this
 * POST /api/v2/license/usage             ← plugin pushes stats
 */

declare(strict_types=1);

require_once dirname(__DIR__).'/payment/api.php'; // reuse db(), json_ok(), json_err()

$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(str_replace('/api/v2/license', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/') ?: '/';

header('Content-Type: application/json');
header('X-Powered-By: Trustora/2.0');

match ([$method, $path]) {
    ['POST', '/activate']         => api_activate(),
    ['POST', '/validate']         => api_validate(),
    ['POST', '/deactivate']       => api_deactivate(),
    ['GET',  '/remote-commands']  => api_remote_commands(),
    ['POST', '/usage']            => api_usage_push(),
    default                       => json_err("Unknown endpoint", 404),
};

// ── Signature verification ────────────────────────────────────────────────────
function verify_plugin_request(): array {
    $timestamp = $_SERVER['HTTP_X_TIMESTAMP']       ?? '';
    $signature = $_SERVER['HTTP_X_SIGNATURE']       ?? '';
    $domain    = $_SERVER['HTTP_X_DOMAIN']          ?? '';
    $plugin_ver= $_SERVER['HTTP_X_PLUGIN_VERSION']  ?? '';

    if (!$timestamp || !$signature || !$domain) {
        json_err('Missing authentication headers', 401);
    }

    // Reject requests older than 5 minutes (replay protection)
    if (abs(time() - (int)$timestamp) > 300) {
        json_err('Request timestamp expired', 401);
    }

    // Lookup API secret for this domain
    $stmt = db()->prepare('SELECT l.*, c.name, c.email, c.phone FROM ts_licenses l JOIN ts_customers c ON c.id=l.customer_id WHERE l.status IN ("active","expired","pending") ORDER BY l.created_at DESC LIMIT 1');
    // For activation we don't have domain yet — look up by license_key from body
    $body = json_decode(file_get_contents('php://input'), true) ?? [];

    if (!empty($body['license_key'])) {
        $stmt = db()->prepare('SELECT l.*, c.name, c.email, c.phone FROM ts_licenses l JOIN ts_customers c ON c.id=l.customer_id WHERE l.license_key=?');
        $stmt->execute([$body['license_key']]);
    } else {
        $stmt = db()->prepare('SELECT l.*, c.name, c.email, c.phone FROM ts_licenses l JOIN ts_customers c ON c.id=l.customer_id WHERE l.domain_lock=? AND l.status="active"');
        $stmt->execute([$domain]);
    }

    $license = $stmt->fetch();

    if ($license) {
        $expected = hash_hmac('sha256', $timestamp . json_encode($body), $license['api_secret']);
        if (!hash_equals($expected, $signature)) {
            json_err('Invalid request signature', 401);
        }
    }

    return ['body' => $body, 'domain' => $domain, 'license' => $license, 'plugin_ver' => $plugin_ver];
}

// =============================================================================
// ACTIVATE
// =============================================================================
function api_activate(): never {
    $req     = verify_plugin_request();
    $body    = $req['body'];
    $domain  = $req['domain'];
    $license = $req['license'];

    if (!$license) {
        json_err('License key tidak ditemukan atau tidak valid.', 404);
    }

    // Check status
    if ($license['status'] === 'suspended') json_err('Lisensi ini telah disuspend. Hubungi support.', 403);
    if ($license['status'] === 'expired') {
        json_err('Lisensi telah kedaluwarsa. Silahkan perpanjang di portal.trustora.io', 403);
    }

    // Domain lock check
    if ($license['domain_lock'] && $license['domain_lock'] !== $domain) {
        json_err("Lisensi ini terkunci ke domain {$license['domain_lock']}. Tidak bisa digunakan di $domain.", 403);
    }

    // Set domain lock if first activation
    if (!$license['domain_lock']) {
        db()->prepare('UPDATE ts_licenses SET domain_lock=?, status="active", last_heartbeat=NOW() WHERE id=?')
            ->execute([$domain, $license['id']]);
    } else {
        db()->prepare('UPDATE ts_licenses SET last_heartbeat=NOW() WHERE id=?')
            ->execute([$license['id']]);
    }

    // Log activation
    log_license_event($license['id'], 'activate', $domain, $req['plugin_ver']);

    // Push WA notification on first activation
    if (!$license['domain_lock']) {
        $msg = "🔑 *Aktivasi Plugin Berhasil!*\n\nHai {$license['name']},\n\nPlugin Trustora WA News Booster berhasil diaktifkan di:\n🌐 *{$domain}*\n\nPlan: *".strtoupper($license['plan'])."*\nExpire: *".date('d M Y', strtotime($license['expires_at']))."*\n\n_Trustora.io_";
        send_wa_direct($license['phone'], $msg);
    }

    json_ok([
        'status'     => 'active',
        'plan'       => $license['plan'],
        'expires_at' => $license['expires_at'],
        'days_left'  => max(0, (int)ceil((strtotime($license['expires_at']) - time()) / 86400)),
        'limits'     => build_limits($license),
        'message'    => 'License activated successfully.',
    ]);
}

// =============================================================================
// VALIDATE (heartbeat)
// =============================================================================
function api_validate(): never {
    $req     = verify_plugin_request();
    $domain  = $req['domain'];
    $license = $req['license'];

    if (!$license) {
        json_ok(['status' => 'invalid', 'message' => 'License not found.']);
    }

    // Check expiry
    $expired = $license['expires_at'] && strtotime($license['expires_at']) < time();
    if ($expired && $license['status'] === 'active') {
        db()->prepare('UPDATE ts_licenses SET status="expired" WHERE id=?')->execute([$license['id']]);
        $license['status'] = 'expired';
    }

    // Update heartbeat
    db()->prepare('UPDATE ts_licenses SET last_heartbeat=NOW() WHERE id=?')->execute([$license['id']]);
    log_license_event($license['id'], 'heartbeat', $domain, $req['plugin_ver']);

    // Fetch any pending remote commands
    $commands = fetch_remote_commands($license['id']);

    json_ok([
        'status'     => $license['status'],
        'plan'       => $license['plan'],
        'expires_at' => $license['expires_at'],
        'days_left'  => max(0, (int)ceil((strtotime($license['expires_at']) - time()) / 86400)),
        'limits'     => build_limits($license),
        'commands'   => $commands,
    ]);
}

// =============================================================================
// DEACTIVATE
// =============================================================================
function api_deactivate(): never {
    $req     = verify_plugin_request();
    $domain  = $req['domain'];
    $license = $req['license'];

    if (!$license) json_err('License not found.', 404);

    db()->prepare('UPDATE ts_licenses SET domain_lock=NULL WHERE id=?')->execute([$license['id']]);
    log_license_event($license['id'], 'deactivate', $domain, '');

    json_ok(['message' => 'License deactivated from this domain.']);
}

// =============================================================================
// REMOTE COMMANDS (plugin polls every heartbeat)
// =============================================================================
function api_remote_commands(): never {
    $domain  = $_SERVER['HTTP_X_DOMAIN'] ?? '';
    $stmt    = db()->prepare('SELECT l.id FROM ts_licenses l WHERE l.domain_lock=? AND l.status="active"');
    $stmt->execute([$domain]);
    $license = $stmt->fetch();

    if (!$license) json_ok(['commands' => []]);

    $commands = fetch_remote_commands($license['id']);
    // Mark as fetched
    if (!empty($commands)) {
        $ids = array_column($commands, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        db()->prepare("UPDATE ts_remote_commands SET fetched_at=NOW() WHERE id IN ($placeholders)")->execute($ids);
    }

    json_ok(['commands' => $commands]);
}

// =============================================================================
// USAGE PUSH (plugin sends stats hourly)
// =============================================================================
function api_usage_push(): never {
    $req     = verify_plugin_request();
    $body    = $req['body'];
    $domain  = $req['domain'];
    $license = $req['license'];

    if (!$license) json_err('License not found.', 404);

    $subscribers = (int)($body['subscribers']  ?? 0);
    $sent_today  = (int)($body['sent']         ?? 0);
    $failed      = (int)($body['failed']       ?? 0);
    $clicks      = (int)($body['clicks']       ?? 0);
    $plugin_ver  = sanitize_str($body['plugin_ver'] ?? '');
    $wp_ver      = sanitize_str($body['wp_ver']     ?? '');
    $php_ver     = sanitize_str($body['php_ver']    ?? '');

    db()->prepare('
        INSERT INTO ts_usage_logs (license_id, domain, subscribers, sent_today, failed, clicks, plugin_ver, wp_ver, php_ver)
        VALUES (?,?,?,?,?,?,?,?,?)
    ')->execute([$license['id'], $domain, $subscribers, $sent_today, $failed, $clicks, $plugin_ver, $wp_ver, $php_ver]);

    // Update license subscriber count
    db()->prepare('UPDATE ts_licenses SET total_subscribers=?, total_sent=total_sent+? WHERE id=?')
        ->execute([$subscribers, $sent_today, $license['id']]);

    json_ok(['message' => 'Usage logged.']);
}

// =============================================================================
// Utilities
// =============================================================================
function build_limits(array $lic): array {
    return [
        'subscribers'  => (int)$lic['max_subscribers'],
        'blast_month'  => (int)$lic['max_blast'],
        'domains'      => (int)$lic['max_domains'],
        'has_ai'       => (bool)$lic['has_ai'],
        'has_analytics'=> (bool)$lic['has_analytics'],
        'has_whitelabel'=> (bool)($lic['has_whitelabel'] ?? false),
    ];
}

function fetch_remote_commands(int $license_id): array {
    // Check ts_remote_commands table exists
    try {
        $stmt = db()->prepare('SELECT * FROM ts_remote_commands WHERE license_id=? AND fetched_at IS NULL ORDER BY created_at ASC LIMIT 10');
        $stmt->execute([$license_id]);
        return $stmt->fetchAll();
    } catch (\Throwable) {
        return [];
    }
}

function log_license_event(int $license_id, string $action, string $domain, string $plugin_ver): void {
    try {
        db()->prepare('INSERT INTO ts_usage_logs (license_id, domain, plugin_ver) VALUES (?,?,?)')
            ->execute([$license_id, "$action:$domain", $plugin_ver]);
    } catch (\Throwable) {}
}

function sanitize_str(string $s, int $max = 30): string {
    return substr(preg_replace('/[^a-zA-Z0-9._\-]/', '', $s), 0, $max);
}
