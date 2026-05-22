<?php
/**
 * Trustora SaaS — Reseller / Agency Sub-License System
 *
 * Agency & Enterprise customers can:
 *   - Create sub-licenses for their clients
 *   - Set custom limits per sub-license
 *   - White-label the plugin (custom brand name)
 *   - Monitor all client usage from one dashboard
 *
 * POST /api/reseller/sub-licenses          — Create sub-license
 * GET  /api/reseller/sub-licenses          — List my sub-licenses
 * PATCH /api/reseller/sub-licenses/:id     — Update sub-license
 * DELETE /api/reseller/sub-licenses/:id    — Revoke sub-license
 * GET  /api/reseller/stats                 — Aggregated stats
 * POST /api/reseller/white-label           — Update white-label config
 * GET  /api/reseller/white-label           — Get white-label config
 *
 * @package Trustora\SaaS
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/payment/api.php';

$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(str_replace('/api/reseller', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/') ?: '/';

preg_match('#^(/[a-z-]+)/(\d+)(.*)$#', $path, $m);
$resource = $m ? $m[1] . '/:id' . ($m[3] ?? '') : $path;
$id       = $m ? (int) $m[2] : 0;

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

// Ensure reseller tables exist
ensure_reseller_tables();

match ([$method, $resource]) {
    ['POST',   '/sub-licenses']       => create_sub_license(),
    ['GET',    '/sub-licenses']       => list_sub_licenses(),
    ['PATCH',  '/sub-licenses/:id']   => update_sub_license($id),
    ['DELETE', '/sub-licenses/:id']   => revoke_sub_license($id),
    ['GET',    '/stats']              => reseller_stats(),
    ['POST',   '/white-label']        => update_white_label(),
    ['GET',    '/white-label']        => get_white_label(),
    ['GET',    '/clients']            => list_clients(),
    default                           => json_err("Endpoint not found", 404),
};

// =============================================================================
// Reseller auth — must be Agency or Enterprise plan
// =============================================================================
function require_reseller(): array {
    $session = require_auth();

    $stmt = db()->prepare('SELECT * FROM ts_licenses WHERE customer_id=? AND status="active" AND plan IN("agency","enterprise") ORDER BY created_at DESC LIMIT 1');
    $stmt->execute([$session['customer_id']]);
    $license = $stmt->fetch();

    if (!$license) {
        json_err('Fitur Reseller hanya tersedia untuk paket Agency dan Enterprise.', 403);
    }

    // Check white-label permission for agency+
    $session['license'] = $license;
    return $session;
}

// =============================================================================
// Create Sub-License
// =============================================================================
function create_sub_license(): never {
    $reseller = require_reseller();
    $b        = get_body();
    $lic      = $reseller['license'];

    // Validate inputs
    $client_name  = trim($b['client_name']  ?? '');
    $client_email = strtolower(trim($b['client_email'] ?? ''));
    $client_domain= trim($b['client_domain'] ?? '');
    $sub_plan     = sanitize_key($b['sub_plan'] ?? 'starter');
    $max_subs     = min((int)($b['max_subscribers'] ?? 5000), (int)$lic['max_subscribers']);
    $max_blast    = min((int)($b['max_blast']       ?? 50000), (int)$lic['max_blast']);
    $expires_days = min((int)($b['expires_days']    ?? 30), 365);
    $has_ai       = !empty($b['has_ai']) && $lic['has_ai'];
    $notes        = substr(trim($b['notes'] ?? ''), 0, 500);

    if (!$client_name || !$client_email || !$client_domain) {
        json_err('client_name, client_email, dan client_domain wajib diisi.');
    }
    if (!filter_var($client_email, FILTER_VALIDATE_EMAIL)) {
        json_err('Format email client tidak valid.');
    }

    // Count existing sub-licenses
    $count = (int) db()->prepare('SELECT COUNT(*) FROM ts_sub_licenses WHERE reseller_license_id=? AND status="active"')
                       ->execute([$lic['id']])->fetchColumn();
    $max_clients = $lic['plan'] === 'enterprise' ? 999 : 25; // Agency: 25, Enterprise: 999
    if ($count >= $max_clients) {
        json_err("Batas maksimal {$max_clients} sub-lisensi aktif untuk paket " . strtoupper($lic['plan']) . ".");
    }

    $sub_key    = generate_sub_license_key($lic['plan'], $client_domain);
    $api_secret = bin2hex(random_bytes(32));

    db()->prepare('INSERT INTO ts_sub_licenses
        (reseller_license_id, reseller_customer_id, sub_license_key, client_name, client_email, client_domain, sub_plan, max_subscribers, max_blast, has_ai, api_secret, expires_at, notes)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,DATE_ADD(NOW(), INTERVAL ? DAY),?)')
        ->execute([
            $lic['id'], $reseller['customer_id'],
            $sub_key, $client_name, $client_email, $client_domain,
            $sub_plan, $max_subs, $max_blast, $has_ai ? 1 : 0,
            $api_secret, $expires_days, $notes,
        ]);

    $sub_id = (int) db()->lastInsertId();

    // Send WA to client with their license info
    $client_phone = trim($b['client_phone'] ?? '');
    if ($client_phone) {
        $wl_name = get_white_label_name($reseller['customer_id']);
        send_wa_direct($client_phone, build_sublicense_wa($client_name, $sub_key, $client_domain, $wl_name));
    }

    json_ok([
        'sub_license_id'  => $sub_id,
        'sub_license_key' => $sub_key,
        'client_name'     => $client_name,
        'client_domain'   => $client_domain,
        'expires_in_days' => $expires_days,
        'message'         => "Sub-lisensi berhasil dibuat untuk {$client_name}.",
    ], 201);
}

// =============================================================================
// List Sub-Licenses
// =============================================================================
function list_sub_licenses(): never {
    $reseller = require_reseller();
    $page     = max(1, (int)($_GET['page'] ?? 1));
    $limit    = min(50, (int)($_GET['per_page'] ?? 20));
    $offset   = ($page - 1) * $limit;

    $stmt = db()->prepare('SELECT * FROM ts_sub_licenses WHERE reseller_customer_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?');
    $stmt->execute([$reseller['customer_id'], $limit, $offset]);
    $sub_lics = $stmt->fetchAll();

    $total = (int) db()->prepare('SELECT COUNT(*) FROM ts_sub_licenses WHERE reseller_customer_id=?')
                       ->execute([$reseller['customer_id']])->fetchColumn();

    // Check for expired sub-licenses and auto-expire them
    db()->prepare('UPDATE ts_sub_licenses SET status="expired" WHERE reseller_customer_id=? AND status="active" AND expires_at < NOW()')
        ->execute([$reseller['customer_id']]);

    json_ok(['data' => $sub_lics, 'total' => $total, 'page' => $page]);
}

// =============================================================================
// Update Sub-License
// =============================================================================
function update_sub_license(int $id): never {
    $reseller = require_reseller();
    $b        = get_body();

    $stmt = db()->prepare('SELECT * FROM ts_sub_licenses WHERE id=? AND reseller_customer_id=?');
    $stmt->execute([$id, $reseller['customer_id']]);
    $sub = $stmt->fetch();
    if (!$sub) json_err('Sub-lisensi tidak ditemukan.', 404);

    $allowed = ['max_subscribers', 'max_blast', 'has_ai', 'status', 'notes', 'expires_at'];
    $sets = []; $params = [];
    foreach ($allowed as $f) {
        if (array_key_exists($f, $b)) {
            $sets[]   = "$f=?";
            $params[] = $b[$f];
        }
    }
    if (empty($sets)) json_err('Tidak ada field untuk diupdate.');
    $params[] = $id;
    db()->prepare('UPDATE ts_sub_licenses SET ' . implode(',', $sets) . ',updated_at=NOW() WHERE id=?')->execute($params);

    json_ok(['message' => 'Sub-lisensi berhasil diperbarui.']);
}

// =============================================================================
// Revoke Sub-License
// =============================================================================
function revoke_sub_license(int $id): never {
    $reseller = require_reseller();
    $stmt     = db()->prepare('SELECT * FROM ts_sub_licenses WHERE id=? AND reseller_customer_id=?');
    $stmt->execute([$id, $reseller['customer_id']]);
    $sub = $stmt->fetch();
    if (!$sub) json_err('Sub-lisensi tidak ditemukan.', 404);

    db()->prepare("UPDATE ts_sub_licenses SET status='revoked', updated_at=NOW() WHERE id=?")->execute([$id]);
    json_ok(['message' => "Sub-lisensi {$sub['client_domain']} berhasil direvoke."]);
}

// =============================================================================
// Reseller Stats
// =============================================================================
function reseller_stats(): never {
    $reseller = require_reseller();
    $cid      = $reseller['customer_id'];
    $db       = db();

    $total_subs  = (int) $db->prepare('SELECT COUNT(*) FROM ts_sub_licenses WHERE reseller_customer_id=?')->execute([$cid])->fetchColumn();
    $active_subs = (int) $db->prepare('SELECT COUNT(*) FROM ts_sub_licenses WHERE reseller_customer_id=? AND status="active"')->execute([$cid])->fetchColumn();
    $exp_soon    = (int) $db->prepare('SELECT COUNT(*) FROM ts_sub_licenses WHERE reseller_customer_id=? AND status="active" AND expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)')->execute([$cid])->fetchColumn();

    // Usage stats from sub-licenses
    $usage = $db->prepare('SELECT SUM(u.sent_today) as total_sent, SUM(u.subscribers) as total_subs, SUM(u.clicks) as total_clicks FROM ts_usage_logs u JOIN ts_sub_licenses s ON s.sub_license_key=u.domain WHERE s.reseller_customer_id=? AND u.logged_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)');
    $usage->execute([$cid]);
    $u = $usage->fetch();

    json_ok([
        'total_sub_licenses'  => $total_subs,
        'active_sub_licenses' => $active_subs,
        'expiring_soon'       => $exp_soon,
        'total_sent_month'    => (int) ($u['total_sent']  ?? 0),
        'total_subscribers'   => (int) ($u['total_subs']  ?? 0),
        'total_clicks_month'  => (int) ($u['total_clicks']?? 0),
    ]);
}

// =============================================================================
// White-Label
// =============================================================================
function update_white_label(): never {
    $reseller = require_reseller();
    $lic      = $reseller['license'];

    if (!$lic['has_whitelabel']) {
        json_err('White-label hanya tersedia untuk paket Agency dan Enterprise.', 403);
    }

    $b = get_body();
    $brand_name   = substr(trim($b['brand_name']   ?? ''), 0, 100);
    $brand_logo   = substr(trim($b['brand_logo']   ?? ''), 0, 500);
    $support_url  = substr(trim($b['support_url']  ?? ''), 0, 300);
    $support_wa   = preg_replace('/\D/', '', $b['support_wa'] ?? '');
    $custom_domain= trim($b['custom_domain'] ?? '');

    $existing = db()->prepare('SELECT id FROM ts_white_labels WHERE customer_id=?')->execute([$reseller['customer_id']])->fetch();

    if ($existing) {
        db()->prepare('UPDATE ts_white_labels SET brand_name=?, brand_logo=?, support_url=?, support_wa=?, custom_domain=?, updated_at=NOW() WHERE customer_id=?')
            ->execute([$brand_name, $brand_logo, $support_url, $support_wa, $custom_domain, $reseller['customer_id']]);
    } else {
        db()->prepare('INSERT INTO ts_white_labels (customer_id, brand_name, brand_logo, support_url, support_wa, custom_domain) VALUES (?,?,?,?,?,?)')
            ->execute([$reseller['customer_id'], $brand_name, $brand_logo, $support_url, $support_wa, $custom_domain]);
    }

    json_ok(['message' => 'Konfigurasi white-label berhasil disimpan.']);
}

function get_white_label(): never {
    $reseller = require_reseller();
    $stmt     = db()->prepare('SELECT * FROM ts_white_labels WHERE customer_id=?');
    $stmt->execute([$reseller['customer_id']]);
    $wl = $stmt->fetch();
    json_ok(['white_label' => $wl ?: null]);
}

function list_clients(): never {
    $reseller = require_reseller();
    $stmt     = db()->prepare('SELECT sl.*, u.sent_today, u.subscribers FROM ts_sub_licenses sl LEFT JOIN ts_usage_logs u ON u.domain=sl.client_domain WHERE sl.reseller_customer_id=? ORDER BY sl.created_at DESC');
    $stmt->execute([$reseller['customer_id']]);
    json_ok(['clients' => $stmt->fetchAll()]);
}

// =============================================================================
// Helpers
// =============================================================================
function generate_sub_license_key(string $parent_plan, string $domain): string {
    $prefix  = 'TWS-' . strtoupper(substr($parent_plan, 0, 3)) . '-';
    $hash    = strtoupper(substr(md5($domain . random_bytes(4)), 0, 4));
    $hash2   = strtoupper(substr(md5(random_bytes(8)), 0, 4));
    return $prefix . $hash . '-' . $hash2;
}

function get_white_label_name(int $customer_id): string {
    $stmt = db()->prepare('SELECT brand_name FROM ts_white_labels WHERE customer_id=?');
    $stmt->execute([$customer_id]);
    $wl   = $stmt->fetch();
    return $wl['brand_name'] ?? 'Trustora WA News Booster';
}

function build_sublicense_wa(string $name, string $key, string $domain, string $brand_name): string {
    $first = explode(' ', $name)[0];
    return <<<MSG
🔑 *License Plugin WhatsApp*

Hai *{$first}*,

Plugin *{$brand_name}* Anda telah diaktifkan!

🌐 Domain: *{$domain}*
🔑 License Key:
`{$key}`

📥 *Cara Aktivasi:*
1. Download plugin dari reseller Anda
2. Upload ke WordPress: Plugin → Add New
3. Buka Settings → License
4. Paste license key di atas → Aktifkan

Selamat menggunakan! 🚀
MSG;
}

function ensure_reseller_tables(): void {
    $db = db();
    try {
        $db->exec("CREATE TABLE IF NOT EXISTS `ts_sub_licenses` (
            `id`                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `reseller_license_id`   BIGINT UNSIGNED NOT NULL,
            `reseller_customer_id`  BIGINT UNSIGNED NOT NULL,
            `sub_license_key`       VARCHAR(60)     NOT NULL,
            `client_name`           VARCHAR(150)    NOT NULL,
            `client_email`          VARCHAR(191)    NOT NULL,
            `client_domain`         VARCHAR(253)    NOT NULL,
            `sub_plan`              VARCHAR(30)     NOT NULL DEFAULT 'starter',
            `max_subscribers`       INT UNSIGNED    NOT NULL DEFAULT 5000,
            `max_blast`             INT UNSIGNED    NOT NULL DEFAULT 50000,
            `has_ai`                TINYINT(1)      NOT NULL DEFAULT 0,
            `api_secret`            VARCHAR(128)    NOT NULL,
            `status`                VARCHAR(20)     NOT NULL DEFAULT 'active',
            `notes`                 TEXT            DEFAULT NULL,
            `expires_at`            DATETIME        NOT NULL,
            `last_heartbeat`        DATETIME        DEFAULT NULL,
            `created_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`            DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `sub_license_key` (`sub_license_key`),
            KEY `reseller_customer_id` (`reseller_customer_id`),
            KEY `status` (`status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $db->exec("CREATE TABLE IF NOT EXISTS `ts_white_labels` (
            `id`            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `customer_id`   BIGINT UNSIGNED NOT NULL,
            `brand_name`    VARCHAR(100)    NOT NULL DEFAULT 'WA News Booster',
            `brand_logo`    VARCHAR(500)    DEFAULT NULL,
            `support_url`   VARCHAR(300)    DEFAULT NULL,
            `support_wa`    VARCHAR(20)     DEFAULT NULL,
            `custom_domain` VARCHAR(253)    DEFAULT NULL,
            `created_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
            `updated_at`    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `customer_id` (`customer_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    } catch (\Throwable) {}
}
