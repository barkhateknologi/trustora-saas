<?php
/**
 * Trustora SaaS — Customer Auth API
 *
 * POST /api/auth/register
 * POST /api/auth/login
 * POST /api/auth/logout
 * GET  /api/auth/me
 * POST /api/auth/forgot-password
 * POST /api/auth/reset-password
 * GET  /api/auth/license
 * GET  /api/auth/orders
 * GET  /api/auth/notifications
 */

declare(strict_types=1);

require_once __DIR__.'/api.php'; // reuse db(), json_ok(), json_err(), get_body()

$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(str_replace('/api/auth', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/') ?: '/';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, DELETE, OPTIONS');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

match ([$method, $path]) {
    ['POST', '/register']        => handle_register(),
    ['POST', '/login']           => handle_login(),
    ['POST', '/logout']          => handle_logout(),
    ['GET',  '/me']              => handle_me(),
    ['POST', '/forgot-password'] => handle_forgot_password(),
    ['POST', '/reset-password']  => handle_reset_password(),
    ['GET',  '/license']         => handle_get_license(),
    ['GET',  '/orders']          => handle_get_orders(),
    ['GET',  '/notifications']   => handle_get_notifications(),
    ['PATCH','/profile']         => handle_update_profile(),
    ['POST', '/ticket']          => handle_create_ticket(),
    ['GET',  '/tickets']         => handle_get_tickets(),
    default                      => json_err("Route tidak ditemukan: $method $path", 404),
};

// =============================================================================
// REGISTER
// =============================================================================
function handle_register(): never {
    $b = get_body();

    $name    = trim($b['name']    ?? '');
    $email   = strtolower(trim($b['email']   ?? ''));
    $phone   = preg_replace('/\D/', '', $b['phone'] ?? '');
    $company = trim($b['company'] ?? '');
    $website = trim($b['website'] ?? '');
    $password= $b['password']     ?? '';

    // Validasi
    if (!$name || !$email || !$phone || !$password) json_err('Nama, email, nomor WA, dan password wajib diisi.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL))  json_err('Format email tidak valid.');
    if (strlen($password) < 8)                       json_err('Password minimal 8 karakter.');
    if (strlen($phone) < 10 || strlen($phone) > 15)  json_err('Nomor WA tidak valid.');

    // Normalize phone
    if (str_starts_with($phone, '0')) $phone = '62'.substr($phone, 1);

    // Check email unique
    $exists = db()->prepare('SELECT id FROM ts_customers WHERE email=?');
    $exists->execute([$email]);
    if ($exists->fetch()) json_err('Email sudah terdaftar. Silahkan login.');

    $hash         = password_hash($password, PASSWORD_BCRYPT);
    $verify_token = bin2hex(random_bytes(32));

    db()->prepare('INSERT INTO ts_customers (name, email, phone, company, website, password_hash, verify_token) VALUES (?,?,?,?,?,?,?)')
        ->execute([$name, $email, $phone, $company, $website, $hash, $verify_token]);

    $customer_id = (int) db()->lastInsertId();

    // Send welcome WA
    send_wa_direct($phone, build_welcome_message($name, $email));

    // Create session immediately (auto-login after register)
    $session_id = create_session($customer_id);

    json_ok([
        'token'   => $session_id,
        'message' => 'Akun berhasil dibuat! Cek WhatsApp Anda untuk konfirmasi.',
        'user'    => ['id'=>$customer_id,'name'=>$name,'email'=>$email,'phone'=>$phone],
    ], 201);
}

// =============================================================================
// LOGIN
// =============================================================================
function handle_login(): never {
    $b = get_body();

    $email    = strtolower(trim($b['email']    ?? ''));
    $password = $b['password'] ?? '';

    if (!$email || !$password) json_err('Email dan password wajib diisi.');

    $stmt = db()->prepare('SELECT * FROM ts_customers WHERE email=? AND status != "banned"');
    $stmt->execute([$email]);
    $customer = $stmt->fetch();

    if (!$customer || !password_verify($password, $customer['password_hash'])) {
        json_err('Email atau password salah.', 401);
    }

    // Update last login
    db()->prepare('UPDATE ts_customers SET last_login=NOW(), last_ip=? WHERE id=?')
        ->execute([$_SERVER['REMOTE_ADDR'] ?? '', $customer['id']]);

    $session_id = create_session((int)$customer['id']);

    json_ok([
        'token' => $session_id,
        'user'  => [
            'id'      => $customer['id'],
            'name'    => $customer['name'],
            'email'   => $customer['email'],
            'phone'   => $customer['phone'],
            'company' => $customer['company'],
            'website' => $customer['website'],
            'plan'    => get_customer_plan((int)$customer['id']),
        ],
    ]);
}

// =============================================================================
// LOGOUT
// =============================================================================
function handle_logout(): never {
    $token = str_replace('Bearer ', '', $_SERVER['HTTP_AUTHORIZATION'] ?? '');
    if ($token) {
        db()->prepare('DELETE FROM ts_sessions WHERE id=?')->execute([$token]);
    }
    json_ok(['message' => 'Logout berhasil.']);
}

// =============================================================================
// ME
// =============================================================================
function handle_me(): never {
    $session = require_auth();
    $user    = [
        'id'      => $session['customer_id'],
        'name'    => $session['name'],
        'email'   => $session['email'],
        'phone'   => $session['phone'],
        'company' => $session['company'],
        'website' => $session['website'],
        'plan'    => get_customer_plan((int)$session['customer_id']),
    ];
    json_ok(['user' => $user]);
}

// =============================================================================
// FORGOT PASSWORD
// =============================================================================
function handle_forgot_password(): never {
    $email = strtolower(trim(get_body()['email'] ?? ''));
    if (!$email) json_err('Email wajib diisi.');

    $stmt = db()->prepare('SELECT * FROM ts_customers WHERE email=?');
    $stmt->execute([$email]);
    $customer = $stmt->fetch();

    if (!$customer) {
        // Intentionally vague for security
        json_ok(['message' => 'Jika email terdaftar, link reset akan dikirim via WhatsApp.']);
    }

    $token   = bin2hex(random_bytes(32));
    $expires = date('Y-m-d H:i:s', strtotime('+1 hour'));

    db()->prepare('UPDATE ts_customers SET reset_token=?, reset_expires=? WHERE id=?')
        ->execute([$token, $expires, $customer['id']]);

    $reset_url = APP_BASE_URL.'/reset-password?token='.$token;
    $message   = "🔐 Reset Password Trustora\n\nHai {$customer['name']},\n\nKlik link berikut untuk reset password Anda:\n{$reset_url}\n\nLink berlaku 1 jam. Abaikan jika Anda tidak meminta reset password.\n\n_Tim Trustora.io_";
    send_wa_direct($customer['phone'], $message);

    json_ok(['message' => 'Link reset password telah dikirim via WhatsApp.']);
}

// =============================================================================
// RESET PASSWORD
// =============================================================================
function handle_reset_password(): never {
    $b        = get_body();
    $token    = $b['token']    ?? '';
    $password = $b['password'] ?? '';

    if (!$token || !$password) json_err('Token dan password baru wajib diisi.');
    if (strlen($password) < 8) json_err('Password minimal 8 karakter.');

    $stmt = db()->prepare('SELECT * FROM ts_customers WHERE reset_token=? AND reset_expires > NOW()');
    $stmt->execute([$token]);
    $customer = $stmt->fetch();

    if (!$customer) json_err('Token tidak valid atau sudah kadaluarsa.', 400);

    $hash = password_hash($password, PASSWORD_BCRYPT);
    db()->prepare('UPDATE ts_customers SET password_hash=?, reset_token=NULL, reset_expires=NULL WHERE id=?')
        ->execute([$hash, $customer['id']]);

    json_ok(['message' => 'Password berhasil direset. Silahkan login.']);
}

// =============================================================================
// GET LICENSE
// =============================================================================
function handle_get_license(): never {
    $session = require_auth();

    $stmt = db()->prepare('SELECT * FROM ts_licenses WHERE customer_id=? ORDER BY created_at DESC LIMIT 1');
    $stmt->execute([$session['customer_id']]);
    $license = $stmt->fetch();

    if (!$license) {
        json_ok(['license' => null, 'message' => 'Belum ada lisensi aktif.']);
    }

    $days_left = max(0, (int) ceil((strtotime($license['expires_at']) - time()) / 86400));

    json_ok([
        'license' => [
            ...$license,
            'days_left' => $days_left,
            'is_active' => $license['status'] === 'active' && $days_left > 0,
        ],
    ]);
}

// =============================================================================
// GET ORDERS
// =============================================================================
function handle_get_orders(): never {
    $session = require_auth();
    $page    = max((int)($_GET['page']??1), 1);
    $limit   = 10;
    $offset  = ($page - 1) * $limit;

    $stmt = db()->prepare('SELECT * FROM ts_orders WHERE customer_id=? ORDER BY created_at DESC LIMIT ? OFFSET ?');
    $stmt->execute([$session['customer_id'], $limit, $offset]);
    $orders = $stmt->fetchAll();

    $total = (int) db()->prepare('SELECT COUNT(*) FROM ts_orders WHERE customer_id=?')
                       ->execute([$session['customer_id']])->fetchColumn();

    json_ok(['orders'=>$orders,'total'=>$total,'page'=>$page,'per_page'=>$limit]);
}

// =============================================================================
// NOTIFICATIONS
// =============================================================================
function handle_get_notifications(): never {
    $session = require_auth();

    $stmt = db()->prepare('SELECT * FROM ts_notifications WHERE customer_id=? ORDER BY created_at DESC LIMIT 20');
    $stmt->execute([$session['customer_id']]);
    $notifs = $stmt->fetchAll();

    // Mark as read
    db()->prepare('UPDATE ts_notifications SET is_read=1 WHERE customer_id=?')->execute([$session['customer_id']]);

    json_ok(['notifications'=>$notifs]);
}

// =============================================================================
// UPDATE PROFILE
// =============================================================================
function handle_update_profile(): never {
    $session = require_auth();
    $b       = get_body();

    $name    = trim($b['name']    ?? '');
    $phone   = preg_replace('/\D/', '', $b['phone'] ?? '');
    $company = trim($b['company'] ?? '');
    $website = trim($b['website'] ?? '');

    if (!$name) json_err('Nama wajib diisi.');
    if ($phone && str_starts_with($phone, '0')) $phone = '62'.substr($phone, 1);

    db()->prepare('UPDATE ts_customers SET name=?, phone=?, company=?, website=?, updated_at=NOW() WHERE id=?')
        ->execute([$name, $phone ?: null, $company, $website, $session['customer_id']]);

    json_ok(['message' => 'Profil berhasil diperbarui.']);
}

// =============================================================================
// SUPPORT TICKET
// =============================================================================
function handle_create_ticket(): never {
    $session  = require_auth();
    $b        = get_body();
    $subject  = trim($b['subject']  ?? '');
    $message  = trim($b['message']  ?? '');
    $priority = $b['priority'] ?? 'normal';

    if (!$subject || !$message) json_err('Subjek dan pesan wajib diisi.');
    if (!in_array($priority, ['low','normal','high','urgent'])) $priority = 'normal';

    db()->prepare('INSERT INTO ts_tickets (customer_id, subject, message, priority) VALUES (?,?,?,?)')
        ->execute([$session['customer_id'], $subject, $message, $priority]);

    // Notify admin via WA
    $admin_phone = getenv('ADMIN_WA_PHONE') ?: '';
    if ($admin_phone) {
        send_wa_direct($admin_phone, "🎫 *Tiket Baru*\n\nDari: {$session['name']}\nSubjek: {$subject}\nPrioritas: {$priority}\n\nBalas di: ".APP_BASE_URL."/admin/tickets");
    }

    json_ok(['message' => 'Tiket berhasil dikirim. Tim kami akan segera merespons.'], 201);
}

function handle_get_tickets(): never {
    $session = require_auth();
    $stmt    = db()->prepare('SELECT * FROM ts_tickets WHERE customer_id=? ORDER BY created_at DESC');
    $stmt->execute([$session['customer_id']]);
    json_ok(['tickets' => $stmt->fetchAll()]);
}

// =============================================================================
// Utilities
// =============================================================================
function create_session(int $customer_id): string {
    $session_id = bin2hex(random_bytes(32));
    $expires    = date('Y-m-d H:i:s', strtotime('+30 days'));
    db()->prepare('INSERT INTO ts_sessions (id, customer_id, ip, user_agent, expires_at) VALUES (?,?,?,?,?)')
        ->execute([$session_id, $customer_id, $_SERVER['REMOTE_ADDR']??'', substr($_SERVER['HTTP_USER_AGENT']??'',0,490), $expires]);
    return $session_id;
}

function get_customer_plan(int $customer_id): array {
    $stmt = db()->prepare('SELECT plan, status, expires_at FROM ts_licenses WHERE customer_id=? AND status="active" ORDER BY created_at DESC LIMIT 1');
    $stmt->execute([$customer_id]);
    $lic = $stmt->fetch();
    return $lic ?: ['plan'=>'none','status'=>'none','expires_at'=>null];
}

function build_welcome_message(string $name, string $email): string {
    $first = explode(' ', $name)[0];
    return <<<MSG
🎉 *Selamat datang di Trustora WA News Booster!*

Hai *{$first}*,

Akun Anda berhasil dibuat dengan email *{$email}*.

🚀 *Langkah Selanjutnya:*
1. Login ke portal: https://portal.trustora.io
2. Pilih paket yang sesuai kebutuhan Anda
3. Setelah bayar, lisensi aktif otomatis!

💡 Butuh bantuan? Balas pesan ini kapan saja.

_Tim Trustora.io_
MSG;
}
