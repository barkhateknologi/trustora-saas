<?php
/**
 * Trustora SaaS — Payment API Handler
 * 
 * Endpoints:
 *   POST /api/payment/create     — Buat invoice Duitku
 *   POST /api/payment/callback   — Webhook dari Duitku (auto aktivasi lisensi)
 *   GET  /api/payment/status     — Cek status pembayaran
 *   POST /api/payment/notify-wa  — Manual kirim notif WA
 * 
 * @package Trustora\SaaS
 */

declare(strict_types=1);

// ── Config ────────────────────────────────────────────────────────────────────
define('DUITKU_MERCHANT_CODE', getenv('DUITKU_MERCHANT_CODE') ?: 'Dxxxxxxxx');
define('DUITKU_API_KEY',       getenv('DUITKU_API_KEY')       ?: 'your-api-key');
define('DUITKU_BASE_URL',      getenv('DUITKU_SANDBOX')       ? 'https://sandbox.duitku.com/webapi/api' : 'https://passport.duitku.com/webapi/api');
define('FONNTE_TOKEN',         getenv('FONNTE_TOKEN')         ?: '');
define('APP_BASE_URL',         getenv('APP_BASE_URL')         ?: 'https://trustora.io');
define('DB_HOST',              getenv('DB_HOST')              ?: 'localhost');
define('DB_NAME',              getenv('DB_NAME')              ?: 'trustora_saas');
define('DB_USER',              getenv('DB_USER')              ?: 'root');
define('DB_PASS',              getenv('DB_PASS')              ?: '');

// ── Plan definitions (IDR) ────────────────────────────────────────────────────
const PLANS = [
    'starter' => [
        'name'           => 'Starter',
        'price_monthly'  => 149000,
        'price_yearly'   => 1490000,
        'price_lifetime' => 2990000,
        'max_subscribers'=> 5000,
        'max_blast'      => 50000,
        'max_domains'    => 1,
        'has_ai'         => false,
        'duration_days'  => ['monthly'=>30,'yearly'=>365,'lifetime'=>36500],
    ],
    'pro' => [
        'name'           => 'Pro',
        'price_monthly'  => 299000,
        'price_yearly'   => 2990000,
        'price_lifetime' => 5990000,
        'max_subscribers'=> 50000,
        'max_blast'      => 9999999,
        'max_domains'    => 3,
        'has_ai'         => true,
        'duration_days'  => ['monthly'=>30,'yearly'=>365,'lifetime'=>36500],
    ],
    'agency' => [
        'name'           => 'Agency',
        'price_monthly'  => 799000,
        'price_yearly'   => 7990000,
        'price_lifetime' => 14990000,
        'max_subscribers'=> 500000,
        'max_blast'      => 9999999,
        'max_domains'    => 10,
        'has_ai'         => true,
        'duration_days'  => ['monthly'=>30,'yearly'=>365,'lifetime'=>36500],
    ],
    'enterprise' => [
        'name'           => 'Enterprise',
        'price_monthly'  => 1999000,
        'price_yearly'   => 19990000,
        'price_lifetime' => 39990000,
        'max_subscribers'=> 9999999,
        'max_blast'      => 9999999,
        'max_domains'    => 999,
        'has_ai'         => true,
        'duration_days'  => ['monthly'=>30,'yearly'=>365,'lifetime'=>36500],
    ],
];

// ── DB Connection ─────────────────────────────────────────────────────────────
function db(): PDO {
    static $pdo = null;
    if (!$pdo) {
        $pdo = new PDO(
            'mysql:host='.DB_HOST.';dbname='.DB_NAME.';charset=utf8mb4',
            DB_USER, DB_PASS,
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
    }
    return $pdo;
}

// ── JSON helpers ──────────────────────────────────────────────────────────────
function json_ok(array $data, int $code = 200): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => true, ...$data]);
    exit;
}

function json_err(string $message, int $code = 400): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => $message]);
    exit;
}

function get_body(): array {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?: [];
}

// ── Auth middleware ───────────────────────────────────────────────────────────
function require_auth(): array {
    $token = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    $token = str_replace('Bearer ', '', $token);
    if (empty($token)) json_err('Unauthorized', 401);

    $stmt = db()->prepare('SELECT s.*, c.* FROM ts_sessions s JOIN ts_customers c ON c.id=s.customer_id WHERE s.id=? AND s.expires_at > NOW()');
    $stmt->execute([$token]);
    $session = $stmt->fetch();
    if (!$session) json_err('Session expired', 401);
    return $session;
}

// ── Route dispatcher ──────────────────────────────────────────────────────────
$method = $_SERVER['REQUEST_METHOD'];
$path   = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$path   = rtrim(str_replace('/api/payment', '', $path), '/') ?: '/';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

match ([$method, $path]) {
    ['POST', '/create']       => handle_create_payment(),
    ['POST', '/callback']     => handle_duitku_callback(),
    ['GET',  '/status']       => handle_check_status(),
    ['POST', '/notify-wa']    => handle_manual_notify(),
    default                   => json_err("Route not found: $method $path", 404),
};

// =============================================================================
// HANDLER: Create Payment
// =============================================================================
function handle_create_payment(): never {
    $user = require_auth();
    $body = get_body();

    $plan_slug = $body['plan']  ?? '';
    $cycle     = $body['cycle'] ?? 'monthly';

    if (!isset(PLANS[$plan_slug]))           json_err('Plan tidak valid.');
    if (!in_array($cycle, ['monthly','yearly','lifetime'])) json_err('Siklus tidak valid.');

    $plan       = PLANS[$plan_slug];
    $price_key  = 'price_'.$cycle;
    $amount     = $plan[$price_key];
    $amount_tax = (int) round($amount * 1.11); // PPN 11%

    // Generate order number
    $order_number = 'INV-'.date('Ymd').'-'.strtoupper(substr(md5(uniqid()), 0, 6));

    // Create Duitku invoice
    $duitku_ref  = duitku_create_invoice([
        'order_number'  => $order_number,
        'amount'        => $amount_tax,
        'customer_name' => $user['name'],
        'customer_email'=> $user['email'],
        'customer_phone'=> $user['phone'] ?? '',
        'product_name'  => "Trustora {$plan['name']} Plan - ".ucfirst($cycle),
        'return_url'    => APP_BASE_URL.'/portal/billing?status=success&order='.$order_number,
        'callback_url'  => APP_BASE_URL.'/api/payment/callback',
        'expiry_period' => 1440, // 24 jam
    ]);

    if (!$duitku_ref['success']) {
        json_err('Gagal membuat invoice: '.$duitku_ref['message']);
    }

    // Save order to DB
    $stmt = db()->prepare('
        INSERT INTO ts_orders (customer_id, order_number, plan, billing_cycle, amount, currency, status, payment_gateway, gateway_ref, gateway_url, expires_at)
        VALUES (?, ?, ?, ?, ?, "IDR", "pending", "duitku", ?, ?, DATE_ADD(NOW(), INTERVAL 24 HOUR))
    ');
    $stmt->execute([
        $user['id'], $order_number, $plan_slug, $cycle,
        $amount_tax, $duitku_ref['reference'], $duitku_ref['payment_url'],
    ]);

    json_ok([
        'order_number'  => $order_number,
        'payment_url'   => $duitku_ref['payment_url'],
        'reference'     => $duitku_ref['reference'],
        'amount'        => $amount_tax,
        'expires_in'    => '24 jam',
    ]);
}

// =============================================================================
// HANDLER: Duitku Callback (Webhook)
// =============================================================================
function handle_duitku_callback(): never {
    // Duitku sends POST with these params
    $merchant_code   = $_POST['merchantCode']   ?? '';
    $amount          = $_POST['amount']         ?? '';
    $merchant_order  = $_POST['merchantOrderId']?? '';
    $product_detail  = $_POST['productDetail']  ?? '';
    $additional_param= $_POST['additionalParam'] ?? '';
    $payment_method  = $_POST['paymentMethod']  ?? '';
    $result_code     = $_POST['resultCode']     ?? '';
    $merchant_user_id= $_POST['merchantUserId'] ?? '';
    $reference       = $_POST['reference']      ?? '';
    $signature_recv  = $_POST['signature']      ?? '';

    // Verify signature: MD5(merchantCode + amount + merchantOrderId + apiKey)
    $signature_calc = md5(DUITKU_MERCHANT_CODE . $amount . $merchant_order . DUITKU_API_KEY);

    if (!hash_equals($signature_calc, $signature_recv)) {
        http_response_code(400);
        echo 'INVALID SIGNATURE';
        exit;
    }

    if ($result_code !== '00') {
        // Payment not successful, just log
        log_event('payment_failed', ['order'=>$merchant_order,'code'=>$result_code]);
        echo 'OK'; exit;
    }

    // Find order
    $stmt = db()->prepare('SELECT o.*, c.email, c.name, c.phone FROM ts_orders o JOIN ts_customers c ON c.id=o.customer_id WHERE o.order_number=? AND o.status="pending"');
    $stmt->execute([$merchant_order]);
    $order = $stmt->fetch();

    if (!$order) { echo 'ORDER NOT FOUND'; exit; }

    $db = db();
    $db->beginTransaction();
    try {
        // 1. Update order status
        $db->prepare('UPDATE ts_orders SET status="paid", payment_method=?, paid_at=NOW() WHERE order_number=?')
           ->execute([$payment_method, $merchant_order]);

        // 2. Generate or update license
        $plan       = PLANS[$order['plan']];
        $cycle      = $order['billing_cycle'];
        $days       = $plan['duration_days'][$cycle];
        $license_key= generate_license_key($order['plan']);
        $api_secret = bin2hex(random_bytes(32));

        // Check if customer already has a license
        $existing = $db->prepare('SELECT id FROM ts_licenses WHERE customer_id=?');
        $existing->execute([$order['customer_id']]);
        $existing_lic = $existing->fetch();

        if ($existing_lic) {
            // Extend existing license
            $db->prepare('
                UPDATE ts_licenses SET
                    plan=?, billing_cycle=?, status="active",
                    max_subscribers=?, max_blast=?, max_domains=?,
                    has_ai=?, starts_at=NOW(),
                    expires_at=DATE_ADD(NOW(), INTERVAL ? DAY),
                    updated_at=NOW()
                WHERE customer_id=?
            ')->execute([
                $order['plan'], $cycle,
                $plan['max_subscribers'], $plan['max_blast'], $plan['max_domains'],
                $plan['has_ai'] ? 1 : 0,
                $days, $order['customer_id'],
            ]);
            $license_id  = $existing_lic['id'];
            $license_key = $db->prepare('SELECT license_key FROM ts_licenses WHERE id=?');
            $license_key->execute([$license_id]);
            $license_key = $license_key->fetchColumn();
        } else {
            // Create new license
            $db->prepare('
                INSERT INTO ts_licenses (customer_id, license_key, plan, billing_cycle, status, max_subscribers, max_blast, max_domains, has_ai, api_secret, starts_at, expires_at)
                VALUES (?, ?, ?, ?, "active", ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL ? DAY))
            ')->execute([
                $order['customer_id'], $license_key, $order['plan'], $cycle,
                $plan['max_subscribers'], $plan['max_blast'], $plan['max_domains'],
                $plan['has_ai'] ? 1 : 0, $api_secret, $days,
            ]);
            $license_id = (int) $db->lastInsertId();
        }

        // 3. Update order with license_id
        $db->prepare('UPDATE ts_orders SET license_id=? WHERE order_number=?')
           ->execute([$license_id, $merchant_order]);

        // 4. Add notification in DB
        $db->prepare('INSERT INTO ts_notifications (customer_id, type, title, message) VALUES (?, "payment", ?, ?)')
           ->execute([
               $order['customer_id'],
               '✅ Pembayaran Berhasil - '.strtoupper($order['plan']).' Plan',
               "Pembayaran {$order['plan']} {$cycle} sebesar Rp ".number_format($order['amount'],0,',','.').' berhasil dikonfirmasi. Lisensi Anda telah aktif.',
           ]);

        $db->commit();

        // 5. Send WhatsApp notification (async, fire-and-forget)
        send_whatsapp_notification($order['phone'], $order['name'], [
            'order_number'  => $merchant_order,
            'plan'          => $plan['name'],
            'cycle'         => $cycle,
            'amount'        => $order['amount'],
            'license_key'   => $license_key,
            'expires'       => date('d M Y', strtotime("+{$days} days")),
        ]);

    } catch (\Throwable $e) {
        $db->rollBack();
        log_event('callback_error', ['order'=>$merchant_order,'error'=>$e->getMessage()]);
        http_response_code(500);
        echo 'SERVER ERROR';
        exit;
    }

    echo 'SUCCESS';
    exit;
}

// =============================================================================
// HANDLER: Check Status
// =============================================================================
function handle_check_status(): never {
    $user  = require_auth();
    $order = $_GET['order'] ?? '';

    $stmt = db()->prepare('SELECT * FROM ts_orders WHERE order_number=? AND customer_id=?');
    $stmt->execute([$order, $user['id']]);
    $result = $stmt->fetch();

    if (!$result) json_err('Order tidak ditemukan.', 404);

    json_ok([
        'order'   => $result,
        'status'  => $result['status'],
        'paid_at' => $result['paid_at'],
    ]);
}

// =============================================================================
// HANDLER: Manual WA Notify (Admin only)
// =============================================================================
function handle_manual_notify(): never {
    // Basic admin token check
    $admin_token = $_SERVER['HTTP_X_ADMIN_TOKEN'] ?? '';
    if ($admin_token !== getenv('ADMIN_SECRET')) json_err('Unauthorized', 401);

    $body       = get_body();
    $customer_id= (int) ($body['customer_id'] ?? 0);
    $type       = $body['type'] ?? 'custom';
    $message    = $body['message'] ?? '';

    $stmt = db()->prepare('SELECT name, phone FROM ts_customers WHERE id=?');
    $stmt->execute([$customer_id]);
    $customer = $stmt->fetch();
    if (!$customer || !$customer['phone']) json_err('Customer tidak ditemukan atau tidak ada nomor WA.');

    $ok = send_wa_direct($customer['phone'], $message ?: build_notification_message($type, $customer['name'], []));

    json_ok(['sent' => $ok, 'phone' => $customer['phone']]);
}

// =============================================================================
// Duitku API
// =============================================================================
function duitku_create_invoice(array $params): array {
    $timestamp = date('YmdHis');
    $signature = hash('sha256', DUITKU_MERCHANT_CODE . $params['amount'] . $params['order_number'] . DUITKU_API_KEY);

    $body = [
        'merchantCode'    => DUITKU_MERCHANT_CODE,
        'paymentAmount'   => $params['amount'],
        'paymentMethod'   => 'VC',   // all methods
        'merchantOrderId' => $params['order_number'],
        'productDetails'  => $params['product_name'],
        'additionalParam' => '',
        'merchantUserInfo'=> $params['customer_email'],
        'customerVaName'  => $params['customer_name'],
        'email'           => $params['customer_email'],
        'phoneNumber'     => $params['customer_phone'],
        'itemDetails'     => [['name'=>$params['product_name'],'quantity'=>1,'price'=>$params['amount']]],
        'customerDetail'  => [
            'firstName'   => explode(' ', $params['customer_name'])[0],
            'lastName'    => implode(' ', array_slice(explode(' ', $params['customer_name']), 1)) ?: '-',
            'email'       => $params['customer_email'],
            'phoneNumber' => $params['customer_phone'],
        ],
        'returnUrl'       => $params['return_url'],
        'callbackUrl'     => $params['callback_url'],
        'signature'       => $signature,
        'publisherOrderId'=> $params['order_number'],
        'expiryPeriod'    => $params['expiry_period'],
    ];

    $ch = curl_init(DUITKU_BASE_URL.'/merchant/v2/inquiry');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode($body),
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
    ]);
    $response = curl_exec($ch);
    $error    = curl_error($ch);
    curl_close($ch);

    if ($error) return ['success'=>false,'message'=>'cURL error: '.$error];

    $data = json_decode($response, true);
    if (($data['statusCode'] ?? '') !== '00') {
        return ['success'=>false,'message'=>$data['statusMessage']??'Duitku error'];
    }

    return [
        'success'     => true,
        'reference'   => $data['reference'],
        'payment_url' => $data['paymentUrl'],
    ];
}

// =============================================================================
// WhatsApp Notification via Fonnte
// =============================================================================
function send_whatsapp_notification(string $phone, string $name, array $data): bool {
    $first_name = explode(' ', $name)[0];
    $message    = build_wa_message($first_name, $data);
    return send_wa_direct($phone, $message);
}

function send_wa_direct(string $phone, string $message): bool {
    if (empty(FONNTE_TOKEN)) return false;

    // Normalize phone
    $phone = preg_replace('/\D/', '', $phone);
    if (str_starts_with($phone, '0')) $phone = '62'.substr($phone, 1);

    $ch = curl_init('https://api.fonnte.com/send');
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => json_encode(['target'=>$phone,'message'=>$message]),
        CURLOPT_HTTPHEADER     => ['Authorization: '.FONNTE_TOKEN,'Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
    ]);
    $response = curl_exec($ch);
    curl_close($ch);

    $result = json_decode($response, true);
    return !empty($result['status']);
}

function build_wa_message(string $name, array $data): string {
    $plan_emoji = match($data['plan'] ?? '') {
        'Starter'    => '🌱',
        'Pro'        => '⚡',
        'Agency'     => '🚀',
        'Enterprise' => '💎',
        default      => '✅',
    };

    $cycle_label = match($data['cycle'] ?? '') {
        'monthly'  => 'Bulanan',
        'yearly'   => 'Tahunan',
        'lifetime' => 'Lifetime',
        default    => '',
    };

    return <<<MSG
{$plan_emoji} *Pembayaran Berhasil!*

Hai *{$name}*, terima kasih telah berlangganan *Trustora WA News Booster*!

📋 *Detail Lisensi:*
• Plan: *{$data['plan']} ({$cycle_label})*
• Order: `{$data['order_number']}`
• Jumlah: *Rp {$data['amount_formatted']}*

🔑 *License Key Anda:*
`{$data['license_key']}`

📅 Berlaku hingga: *{$data['expires']}*

━━━━━━━━━━━━━━━━
📥 *Cara Aktivasi:*
1. Download plugin di portal.trustora.io
2. Upload ke WordPress: Plugin → Add New
3. Buka WA News Booster → License
4. Paste license key di atas → Aktifkan

🔗 Login portal: https://portal.trustora.io
📖 Dokumentasi: https://docs.trustora.io

Butuh bantuan? Balas pesan ini atau buka tiket support.

_Tim Trustora.io_
MSG;
}

// Notification for expire warning
function build_wa_expire_warning(string $name, string $plan, int $days_left, string $renew_url): string {
    $urgent = $days_left <= 3 ? "🚨 *SEGERA PERPANJANG!*\n\n" : ($days_left <= 7 ? "⚠️ *Penting!*\n\n" : "");
    return <<<MSG
{$urgent}Hai *{$name}*,

Lisensi *{$plan}* Anda akan berakhir dalam *{$days_left} hari*.

Perpanjang sekarang untuk menghindari gangguan layanan:
👉 {$renew_url}

_Tim Trustora.io_
MSG;
}

// =============================================================================
// Cron jobs helpers (called by server cron, e.g. */15 * * * *)
// =============================================================================

/** Send expire warning WA notifications */
function cron_expire_warnings(): void {
    $db = db();
    // 7 days warning
    $licenses = $db->query("
        SELECT l.*, c.name, c.phone, c.email
        FROM ts_licenses l JOIN ts_customers c ON c.id=l.customer_id
        WHERE l.status='active'
          AND l.expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)
          AND DATE(l.expires_at) IN (DATE_ADD(CURDATE(), INTERVAL 7 DAY), DATE_ADD(CURDATE(), INTERVAL 3 DAY), DATE_ADD(CURDATE(), INTERVAL 1 DAY))
    ")->fetchAll();

    foreach ($licenses as $lic) {
        $days_left  = (int) ceil((strtotime($lic['expires_at']) - time()) / 86400);
        $renew_url  = APP_BASE_URL.'/portal/billing';
        $message    = build_wa_expire_warning($lic['name'], strtoupper($lic['plan']), $days_left, $renew_url);
        send_wa_direct($lic['phone'], $message);
    }
}

/** Auto-expire licenses past their expiry date */
function cron_expire_licenses(): void {
    db()->exec("UPDATE ts_licenses SET status='expired' WHERE status='active' AND expires_at < NOW()");
}

// =============================================================================
// Utilities
// =============================================================================
function generate_license_key(string $plan): string {
    $prefix = 'TW-'.strtoupper(substr($plan,0,3)).'-';
    $part1  = strtoupper(substr(md5(random_bytes(8)), 0, 4));
    $part2  = strtoupper(substr(md5(random_bytes(8)), 0, 4));
    return $prefix.$part1.'-'.$part2;
}

function log_event(string $type, array $data): void {
    try {
        db()->prepare('INSERT INTO ts_usage_logs (license_id, domain, logged_at) VALUES (0, ?, NOW())')
            ->execute([json_encode(['type'=>$type,...$data])]);
    } catch (\Throwable) {}
}
