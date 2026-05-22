#!/usr/bin/env php
<?php
/**
 * Cron: Send WhatsApp expire warnings
 * Run daily at 9:00 AM
 */

declare(strict_types=1);
chdir(dirname(__DIR__));
require_once 'payment/api.php';

echo "[".date('Y-m-d H:i:s')."] Running expire warnings cron...\n";

$db = db();

// Find licenses expiring in 1, 3, or 7 days
$licenses = $db->query("
    SELECT l.*, c.name, c.phone, c.email
    FROM ts_licenses l
    JOIN ts_customers c ON c.id = l.customer_id
    WHERE l.status = 'active'
      AND l.expires_at IS NOT NULL
      AND l.expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 7 DAY)
      AND c.phone IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);

$sent = 0;
foreach ($licenses as $lic) {
    $days_left  = max(1, (int) ceil((strtotime($lic['expires_at']) - time()) / 86400));
    $first_name = explode(' ', $lic['name'])[0];
    $plan       = strtoupper($lic['plan']);
    $renew_url  = APP_BASE_URL . '/portal/billing';

    // Only send on specific days: 7, 3, 1
    if (!in_array($days_left, [7, 3, 1])) continue;

    $emoji   = $days_left <= 1 ? '🚨' : ($days_left <= 3 ? '⚠️' : '⏰');
    $urgency = $days_left <= 1 ? 'HARI INI kadaluarsa!' : ($days_left <= 3 ? "kadaluarsa $days_left hari lagi" : "kadaluarsa dalam $days_left hari");

    $message = <<<MSG
{$emoji} *Peringatan Lisensi Trustora*

Hai *{$first_name}*,

Lisensi *{$plan} Plan* Anda akan *{$urgency}*.

Perpanjang sekarang agar layanan tidak terganggu:
👉 {$renew_url}

💡 Diskon 5% jika perpanjang sebelum expire!

_Tim Trustora.io_
MSG;

    if (send_wa_direct($lic['phone'], $message)) {
        $sent++;
        echo "  ✓ Sent warning to {$lic['name']} ({$days_left}d) - {$lic['phone']}\n";
    } else {
        echo "  ✗ Failed to send to {$lic['name']} - {$lic['phone']}\n";
    }

    // Small delay to avoid rate limiting
    usleep(300000); // 300ms
}

echo "[".date('Y-m-d H:i:s')."] Expire warnings done. Sent: {$sent} / ".count($licenses)." eligible\n";
