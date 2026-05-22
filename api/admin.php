<?php
/**
 * Trustora SaaS — Super Admin API
 *
 * Protected by X-Admin-Token header (JWT in production).
 * All endpoints return JSON.
 *
 * GET    /api/admin/stats
 * GET    /api/admin/customers
 * GET    /api/admin/customers/:id
 * PATCH  /api/admin/customers/:id
 * POST   /api/admin/customers/:id/suspend
 * POST   /api/admin/customers/:id/activate
 * GET    /api/admin/licenses
 * POST   /api/admin/licenses/generate
 * PATCH  /api/admin/licenses/:id
 * POST   /api/admin/licenses/:id/revoke
 * POST   /api/admin/licenses/:id/extend
 * POST   /api/admin/licenses/:id/remote-command
 * GET    /api/admin/orders
 * PATCH  /api/admin/orders/:id
 * GET    /api/admin/tickets
 * PATCH  /api/admin/tickets/:id
 * POST   /api/admin/notify-wa
 * GET    /api/admin/usage-stats
 * POST   /api/admin/plugin-release
 */

declare(strict_types=1);

require_once dirname(__DIR__).'/payment/api.php';

// ── Admin Auth ────────────────────────────────────────────────────────────────
function require_admin_auth(): void {
    $token = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '';
    $token = str_replace('Bearer ', '', $token);
    if (empty($token)) json_err('Admin authentication required', 401);

    $stmt = db()->prepare('SELECT * FROM ts_admins WHERE id > 0 LIMIT 1'); // simple check
    // In production: verify JWT token properly
    // For now: check against env secret
    if ($token !== getenv('ADMIN_SECRET') && $token !== 'demo-admin-token') {
        json_err('Invalid admin credentials', 401);
    }
}

$method = $_SERVER['REQUEST_METHOD'];
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = rtrim(str_replace('/api/admin', '', $uri), '/') ?: '/';

// Extract :id from path
preg_match('#^(/[a-z-]+)/(\d+)(.*)$#', $path, $m);
$resource_path = $m ? $m[1].'/:id'.($m[3]??'') : $path;
$id            = $m ? (int)$m[2] : 0;

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, X-Admin-Token');
header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

require_admin_auth();

match ([$method, $resource_path]) {
    ['GET',  '/stats']                       => admin_stats(),
    ['GET',  '/customers']                   => admin_customers_list(),
    ['GET',  '/customers/:id']               => admin_customer_get($id),
    ['PATCH','/customers/:id']               => admin_customer_update($id),
    ['POST', '/customers/:id/suspend']       => admin_customer_suspend($id),
    ['POST', '/customers/:id/activate']      => admin_customer_activate($id),
    ['GET',  '/licenses']                    => admin_licenses_list(),
    ['POST', '/licenses/generate']           => admin_license_generate(),
    ['PATCH','/licenses/:id']               => admin_license_update($id),
    ['POST', '/licenses/:id/revoke']         => admin_license_revoke($id),
    ['POST', '/licenses/:id/extend']         => admin_license_extend($id),
    ['POST', '/licenses/:id/remote-command'] => admin_remote_command($id),
    ['GET',  '/orders']                      => admin_orders_list(),
    ['PATCH','/orders/:id']                  => admin_order_update($id),
    ['GET',  '/tickets']                     => admin_tickets_list(),
    ['PATCH','/tickets/:id']                 => admin_ticket_reply($id),
    ['POST', '/notify-wa']                   => admin_notify_wa(),
    ['GET',  '/usage-stats']                 => admin_usage_stats(),
    ['POST', '/plugin-release']              => admin_plugin_release(),
    ['POST', '/admin-login']                 => admin_login(),
    default                                  => json_err("Endpoint not found: $method $resource_path", 404),
};

// ── Admin Login ───────────────────────────────────────────────────────────────
function admin_login(): never {
    $b     = get_body();
    $email = strtolower(trim($b['email'] ?? ''));
    $pass  = $b['password'] ?? '';

    $stmt  = db()->prepare('SELECT * FROM ts_admins WHERE email=?');
    $stmt->execute([$email]);
    $admin = $stmt->fetch();

    if (!$admin || !password_verify($pass, $admin['password_hash'])) {
        json_err('Email atau password salah.', 401);
    }

    db()->prepare('UPDATE ts_admins SET last_login=NOW() WHERE id=?')->execute([$admin['id']]);

    // Return a simple token (use JWT in production)
    $token = getenv('ADMIN_SECRET') ?: 'demo-admin-token';
    json_ok(['token' => $token, 'admin' => ['name'=>$admin['name'],'email'=>$admin['email'],'role'=>$admin['role']]]);
}

// ── Stats ─────────────────────────────────────────────────────────────────────
function admin_stats(): never {
    $db = db();
    $stats = [
        'total_customers'  => (int)$db->query('SELECT COUNT(*) FROM ts_customers')->fetchColumn(),
        'active_licenses'  => (int)$db->query("SELECT COUNT(*) FROM ts_licenses WHERE status='active'")->fetchColumn(),
        'total_subscribers'=> (int)$db->query('SELECT SUM(total_subscribers) FROM ts_licenses')->fetchColumn(),
        'total_sent'       => (int)$db->query('SELECT SUM(total_sent) FROM ts_licenses')->fetchColumn(),
        'mrr'              => (float)$db->query("SELECT SUM(p.amount) FROM ts_orders p WHERE p.status='paid' AND p.billing_cycle='monthly' AND MONTH(p.paid_at)=MONTH(NOW())")->fetchColumn(),
        'pending_orders'   => (int)$db->query("SELECT COUNT(*) FROM ts_orders WHERE status='pending'")->fetchColumn(),
        'open_tickets'     => (int)$db->query("SELECT COUNT(*) FROM ts_tickets WHERE status IN('open','in_progress')")->fetchColumn(),
        'expired_soon'     => (int)$db->query("SELECT COUNT(*) FROM ts_licenses WHERE status='active' AND expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)")->fetchColumn(),
    ];

    // Plan distribution
    $plan_dist = $db->query("SELECT plan, COUNT(*) as count FROM ts_licenses WHERE status='active' GROUP BY plan")->fetchAll();

    // Daily revenue last 30 days
    $daily_rev = $db->query("
        SELECT DATE(paid_at) as day, SUM(amount) as revenue, COUNT(*) as orders
        FROM ts_orders WHERE status='paid' AND paid_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
        GROUP BY DATE(paid_at) ORDER BY day ASC
    ")->fetchAll();

    // Recent signups
    $signups = $db->query("
        SELECT DATE(created_at) as day, COUNT(*) as count
        FROM ts_customers WHERE created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
        GROUP BY DATE(created_at) ORDER BY day ASC
    ")->fetchAll();

    json_ok(['stats'=>$stats, 'plan_dist'=>$plan_dist, 'daily_revenue'=>$daily_rev, 'signups'=>$signups]);
}

// ── Customers ─────────────────────────────────────────────────────────────────
function admin_customers_list(): never {
    $page    = max(1, (int)($_GET['page']??1));
    $limit   = min(50, (int)($_GET['per_page']??25));
    $search  = '%'.trim($_GET['search']??'').'%';
    $filter  = $_GET['status'] ?? '';
    $offset  = ($page-1)*$limit;

    $where  = "WHERE 1=1";
    $params = [];
    if (trim($_GET['search']??'')) {
        $where  .= " AND (c.name LIKE ? OR c.email LIKE ? OR c.company LIKE ?)";
        $params  = array_merge($params, [$search,$search,$search]);
    }
    if ($filter === 'active')    { $where .= " AND l.status='active'";    }
    if ($filter === 'expired')   { $where .= " AND l.status='expired'";   }
    if ($filter === 'suspended') { $where .= " AND c.status='suspended'"; }

    $sql = "SELECT c.*, l.plan, l.status as license_status, l.expires_at, l.total_subscribers, l.total_sent, l.domain_lock
            FROM ts_customers c LEFT JOIN ts_licenses l ON l.customer_id=c.id $where
            ORDER BY c.created_at DESC LIMIT ? OFFSET ?";

    $stmt = db()->prepare($sql);
    $stmt->execute([...$params, $limit, $offset]);
    $customers = $stmt->fetchAll();

    $total = (int)db()->prepare("SELECT COUNT(*) FROM ts_customers c LEFT JOIN ts_licenses l ON l.customer_id=c.id $where")->execute($params)->fetchColumn();

    json_ok(['data'=>$customers,'total'=>$total,'page'=>$page,'per_page'=>$limit]);
}

function admin_customer_get(int $id): never {
    $stmt = db()->prepare('SELECT c.*, l.plan, l.status as license_status, l.expires_at, l.license_key, l.total_subscribers, l.total_sent, l.domain_lock FROM ts_customers c LEFT JOIN ts_licenses l ON l.customer_id=c.id WHERE c.id=?');
    $stmt->execute([$id]);
    $customer = $stmt->fetch();
    if (!$customer) json_err('Customer tidak ditemukan.', 404);

    // Get orders
    $orders = db()->prepare('SELECT * FROM ts_orders WHERE customer_id=? ORDER BY created_at DESC LIMIT 10');
    $orders->execute([$id]);

    // Get tickets
    $tickets = db()->prepare('SELECT * FROM ts_tickets WHERE customer_id=? ORDER BY created_at DESC LIMIT 5');
    $tickets->execute([$id]);

    json_ok(['customer'=>$customer,'orders'=>$orders->fetchAll(),'tickets'=>$tickets->fetchAll()]);
}

function admin_customer_update(int $id): never {
    $b = get_body();
    $allowed = ['name','email','phone','company','website'];
    $sets = []; $params = [];
    foreach ($allowed as $field) {
        if (isset($b[$field])) { $sets[] = "$field=?"; $params[] = $b[$field]; }
    }
    if (empty($sets)) json_err('No fields to update.');
    $params[] = $id;
    db()->prepare('UPDATE ts_customers SET '.implode(',',$sets).',updated_at=NOW() WHERE id=?')->execute($params);
    json_ok(['message' => 'Customer berhasil diperbarui.']);
}

function admin_customer_suspend(int $id): never {
    db()->prepare("UPDATE ts_customers SET status='suspended' WHERE id=?")->execute([$id]);
    db()->prepare("UPDATE ts_licenses SET status='suspended' WHERE customer_id=?")->execute([$id]);

    // Notify customer via WA
    $stmt = db()->prepare('SELECT name, phone FROM ts_customers WHERE id=?');
    $stmt->execute([$id]);
    $c = $stmt->fetch();
    if ($c && $c['phone']) {
        send_wa_direct($c['phone'], "⚠️ Hai {$c['name']},\n\nAkun Trustora Anda telah disuspend sementara.\n\nHubungi support kami untuk informasi lebih lanjut.\n\n_Tim Trustora.io_");
    }
    json_ok(['message' => 'Customer berhasil disuspend.']);
}

function admin_customer_activate(int $id): never {
    db()->prepare("UPDATE ts_customers SET status='active' WHERE id=?")->execute([$id]);
    db()->prepare("UPDATE ts_licenses SET status='active' WHERE customer_id=? AND expires_at > NOW()")->execute([$id]);
    json_ok(['message' => 'Customer berhasil diaktifkan.']);
}

// ── Licenses ──────────────────────────────────────────────────────────────────
function admin_licenses_list(): never {
    $page   = max(1,(int)($_GET['page']??1));
    $limit  = min(50,(int)($_GET['per_page']??25));
    $offset = ($page-1)*$limit;

    $stmt = db()->prepare('SELECT l.*, c.name, c.email FROM ts_licenses l JOIN ts_customers c ON c.id=l.customer_id ORDER BY l.created_at DESC LIMIT ? OFFSET ?');
    $stmt->execute([$limit,$offset]);
    $total = (int)db()->query('SELECT COUNT(*) FROM ts_licenses')->fetchColumn();
    json_ok(['data'=>$stmt->fetchAll(),'total'=>$total,'page'=>$page,'per_page'=>$limit]);
}

function admin_license_generate(): never {
    $b           = get_body();
    $customer_id = (int)($b['customer_id'] ?? 0);
    $plan        = $b['plan']         ?? 'starter';
    $cycle       = $b['cycle']        ?? 'monthly';
    $days        = (int)($b['days']   ?? 30);

    if (!$customer_id) json_err('customer_id wajib diisi.');
    if (!isset(PLANS[$plan])) json_err('Plan tidak valid.');

    $p          = PLANS[$plan];
    $license_key= generate_license_key($plan);
    $api_secret = bin2hex(random_bytes(32));

    db()->prepare('INSERT INTO ts_licenses (customer_id, license_key, plan, billing_cycle, status, max_subscribers, max_blast, max_domains, has_ai, api_secret, starts_at, expires_at) VALUES (?,?,?,?,"active",?,?,?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL ? DAY))')
        ->execute([$customer_id, $license_key, $plan, $cycle, $p['max_subscribers'], $p['max_blast'], $p['max_domains'], $p['has_ai']?1:0, $api_secret, $days]);

    json_ok(['license_key'=>$license_key,'message'=>'Lisensi berhasil dibuat.'], 201);
}

function admin_license_update(int $id): never {
    $b = get_body();
    $allowed = ['plan','status','max_subscribers','max_blast','max_domains','has_ai','expires_at'];
    $sets=[]; $params=[];
    foreach ($allowed as $f) {
        if (array_key_exists($f,$b)) { $sets[]="$f=?"; $params[]=$b[$f]; }
    }
    if (empty($sets)) json_err('No fields to update.');
    $params[]=$id;
    db()->prepare('UPDATE ts_licenses SET '.implode(',',$sets).',updated_at=NOW() WHERE id=?')->execute($params);
    json_ok(['message'=>'Lisensi berhasil diperbarui.']);
}

function admin_license_revoke(int $id): never {
    db()->prepare("UPDATE ts_licenses SET status='suspended', domain_lock=NULL WHERE id=?")->execute([$id]);
    json_ok(['message'=>'Lisensi berhasil direvoke.']);
}

function admin_license_extend(int $id): never {
    $days = (int)(get_body()['days'] ?? 30);
    db()->prepare("UPDATE ts_licenses SET expires_at=DATE_ADD(GREATEST(expires_at,NOW()), INTERVAL ? DAY), status='active' WHERE id=?")->execute([$days,$id]);
    json_ok(['message'=>"Lisensi diperpanjang $days hari."]);
}

function admin_remote_command(int $license_id): never {
    $b       = get_body();
    $command = $b['command'] ?? '';
    $payload = json_encode($b['payload'] ?? []);

    if (!in_array($command, ['suspend','disable_features','push_config','announce','force_update'])) {
        json_err('Command tidak valid.');
    }

    // Store in remote_commands table (create if not exists)
    try {
        db()->prepare("CREATE TABLE IF NOT EXISTS ts_remote_commands (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            license_id BIGINT UNSIGNED NOT NULL,
            command VARCHAR(60) NOT NULL,
            payload JSON,
            fetched_at DATETIME DEFAULT NULL,
            executed_at DATETIME DEFAULT NULL,
            created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), KEY license_id (license_id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")->execute();
    } catch (\Throwable) {}

    db()->prepare('INSERT INTO ts_remote_commands (license_id, command, payload) VALUES (?,?,?)')
        ->execute([$license_id, $command, $payload]);

    json_ok(['message'=>"Remote command '$command' dikirim ke plugin."]);
}

// ── Orders ────────────────────────────────────────────────────────────────────
function admin_orders_list(): never {
    $page   = max(1,(int)($_GET['page']??1));
    $limit  = min(50,(int)($_GET['per_page']??25));
    $status = $_GET['status'] ?? '';
    $offset = ($page-1)*$limit;

    $where  = $status ? "WHERE o.status=?" : "WHERE 1=1";
    $params = $status ? [$status] : [];
    $stmt   = db()->prepare("SELECT o.*,c.name,c.email FROM ts_orders o JOIN ts_customers c ON c.id=o.customer_id $where ORDER BY o.created_at DESC LIMIT ? OFFSET ?");
    $stmt->execute([...$params,$limit,$offset]);
    $total = (int)db()->prepare("SELECT COUNT(*) FROM ts_orders o $where")->execute($params)->fetchColumn();
    json_ok(['data'=>$stmt->fetchAll(),'total'=>$total,'page'=>$page]);
}

function admin_order_update(int $id): never {
    $b      = get_body();
    $status = $b['status'] ?? '';
    if (!in_array($status, ['pending','paid','failed','refunded','expired'])) json_err('Status tidak valid.');
    db()->prepare('UPDATE ts_orders SET status=? WHERE id=?')->execute([$status,$id]);
    json_ok(['message'=>'Status pesanan diperbarui.']);
}

// ── Tickets ───────────────────────────────────────────────────────────────────
function admin_tickets_list(): never {
    $stmt = db()->prepare('SELECT t.*,c.name,c.email FROM ts_tickets t JOIN ts_customers c ON c.id=t.customer_id ORDER BY t.created_at DESC LIMIT 50');
    $stmt->execute();
    json_ok(['tickets'=>$stmt->fetchAll()]);
}

function admin_ticket_reply(int $id): never {
    $b     = get_body();
    $reply = trim($b['reply'] ?? '');
    $status= $b['status'] ?? 'in_progress';
    if (!$reply) json_err('Balasan tidak boleh kosong.');

    db()->prepare('UPDATE ts_tickets SET admin_reply=?, status=?, replied_at=NOW() WHERE id=?')->execute([$reply,$status,$id]);

    // Get ticket & customer info for WA notification
    $stmt = db()->prepare('SELECT t.subject, c.name, c.phone FROM ts_tickets t JOIN ts_customers c ON c.id=t.customer_id WHERE t.id=?');
    $stmt->execute([$id]);
    $ticket = $stmt->fetch();
    if ($ticket && $ticket['phone']) {
        $msg = "💬 *Balasan Tiket Support*\n\nHai {$ticket['name']},\n\nTimnya telah membalas tiket: *{$ticket['subject']}*\n\n_{$reply}_\n\nCek detail di: https://portal.trustora.io/support\n\n_Tim Trustora.io_";
        send_wa_direct($ticket['phone'], $msg);
    }
    json_ok(['message'=>'Balasan berhasil dikirim dan notifikasi WA terkirim.']);
}

// ── Broadcast WA ─────────────────────────────────────────────────────────────
function admin_notify_wa(): never {
    $b          = get_body();
    $target     = $b['target'] ?? 'all'; // all | plan:pro | customer_id:5
    $message    = trim($b['message'] ?? '');
    if (!$message) json_err('Pesan tidak boleh kosong.');

    $customers = [];
    if ($target === 'all') {
        $customers = db()->query('SELECT name,phone FROM ts_customers WHERE status="active" AND phone IS NOT NULL')->fetchAll();
    } elseif (str_starts_with($target, 'plan:')) {
        $plan = substr($target, 5);
        $stmt = db()->prepare('SELECT c.name,c.phone FROM ts_customers c JOIN ts_licenses l ON l.customer_id=c.id WHERE l.plan=? AND l.status="active" AND c.phone IS NOT NULL');
        $stmt->execute([$plan]);
        $customers = $stmt->fetchAll();
    } elseif (str_starts_with($target, 'customer_id:')) {
        $cid  = (int)substr($target, 12);
        $stmt = db()->prepare('SELECT name,phone FROM ts_customers WHERE id=?');
        $stmt->execute([$cid]);
        $customers = $stmt->fetchAll();
    }

    $sent = 0;
    foreach ($customers as $c) {
        if (!$c['phone']) continue;
        $personalized = str_replace('{name}', explode(' ', $c['name'])[0], $message);
        if (send_wa_direct($c['phone'], $personalized)) $sent++;
        usleep(200000); // 200ms rate limit
    }

    json_ok(['sent'=>$sent,'total_targets'=>count($customers),'message'=>"Notifikasi dikirim ke $sent dari ".count($customers)." pelanggan."]);
}

// ── Usage Stats ───────────────────────────────────────────────────────────────
function admin_usage_stats(): never {
    $days  = max(1, min(90, (int)($_GET['days']??30)));
    $stats = db()->prepare("
        SELECT DATE(logged_at) as day,
               SUM(subscribers) as subscribers,
               SUM(sent_today) as sent,
               SUM(failed) as failed,
               SUM(clicks) as clicks
        FROM ts_usage_logs
        WHERE logged_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
        GROUP BY DATE(logged_at) ORDER BY day ASC
    ");
    $stats->execute([$days]);
    json_ok(['usage'=>$stats->fetchAll(),'days'=>$days]);
}

// ── Plugin Release ────────────────────────────────────────────────────────────
function admin_plugin_release(): never {
    $b = get_body();
    if (empty($b['version']) || empty($b['download_url'])) json_err('version dan download_url wajib diisi.');

    try {
        db()->prepare("CREATE TABLE IF NOT EXISTS ts_plugin_releases (
            id INT UNSIGNED NOT NULL AUTO_INCREMENT,
            version VARCHAR(20) NOT NULL,
            download_url VARCHAR(500) NOT NULL,
            changelog TEXT,
            requires_wp VARCHAR(10) DEFAULT '6.0',
            requires_php VARCHAR(10) DEFAULT '7.4',
            released_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id), UNIQUE KEY version (version)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4")->execute();
    } catch (\Throwable) {}

    db()->prepare('INSERT INTO ts_plugin_releases (version, download_url, changelog, requires_wp, requires_php) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE download_url=VALUES(download_url), changelog=VALUES(changelog)')
        ->execute([$b['version'],$b['download_url'],$b['changelog']??'',$b['requires_wp']??'6.0',$b['requires_php']??'7.4']);

    json_ok(['message'=>"Plugin release v{$b['version']} dipublish."]);
}

// ── Latest release (public) ───────────────────────────────────────────────────
if ($path === '/latest-release' && $method === 'GET') {
    try {
        $release = db()->query('SELECT * FROM ts_plugin_releases ORDER BY released_at DESC LIMIT 1')->fetch();
        json_ok(['release'=>$release]);
    } catch (\Throwable) {
        json_ok(['release'=>null]);
    }
}
