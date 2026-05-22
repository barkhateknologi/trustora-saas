#!/usr/bin/env php
<?php
/**
 * Cron: Send monthly usage report to customers via WhatsApp
 * Run: 1st of every month at 8:00 AM
 * Crontab: 0 8 1 * * php /var/www/trustora/cron/monthly-report.php
 */

declare(strict_types=1);
chdir(dirname(__DIR__));
require_once 'payment/api.php';

echo "[".date('Y-m-d H:i:s')."] Running monthly report cron...\n";

$db         = db();
$last_month = date('Y-m', strtotime('-1 month'));
$month_name = strftime('%B %Y', strtotime('first day of last month'));

// Get all active customers with licenses
$customers = $db->query("
    SELECT c.id, c.name, c.phone, l.plan, l.expires_at, l.total_subscribers, l.total_sent
    FROM ts_customers c
    JOIN ts_licenses l ON l.customer_id = c.id
    WHERE l.status = 'active' AND c.phone IS NOT NULL
")->fetchAll(PDO::FETCH_ASSOC);

$sent = 0;

foreach ($customers as $c) {
    // Get monthly usage from logs
    $usage = $db->prepare("
        SELECT SUM(sent_today) as total_sent, SUM(clicks) as total_clicks, MAX(subscribers) as peak_subs, SUM(failed) as total_failed
        FROM ts_usage_logs
        WHERE license_id = (SELECT id FROM ts_licenses WHERE customer_id = ? LIMIT 1)
          AND DATE_FORMAT(logged_at, '%Y-%m') = ?
    ");
    $usage->execute([$c['id'], $last_month]);
    $u = $usage->fetch(PDO::FETCH_ASSOC);

    $sent_count   = number_format((int)($u['total_sent']   ?? 0), 0, ',', '.');
    $click_count  = number_format((int)($u['total_clicks'] ?? 0), 0, ',', '.');
    $peak_subs    = number_format((int)($u['peak_subs']    ?? $c['total_subscribers']), 0, ',', '.');
    $ctr          = ($u['total_sent'] ?? 0) > 0 ? round(($u['total_clicks'] / $u['total_sent']) * 100, 1) : 0;
    $first_name   = explode(' ', $c['name'])[0];
    $plan         = strtoupper($c['plan']);
    $days_left    = $c['expires_at'] ? max(0, (int) ceil((strtotime($c['expires_at']) - time()) / 86400)) : '∞';

    $message = <<<MSG
📊 *Laporan Bulanan Trustora*
*{$month_name}*

Hai *{$first_name}* 👋

Berikut ringkasan performa WhatsApp marketing Anda bulan lalu:

📤 *Pesan Terkirim:* {$sent_count}
👆 *Total Klik:* {$click_count}
🎯 *Click-Through Rate:* {$ctr}%
👥 *Peak Subscriber:* {$peak_subs}
⚡ *Plan:* {$plan}
📅 *Sisa Aktif:* {$days_left} hari

📈 Lihat analitik lengkap:
https://portal.trustora.io/analytics

_Terima kasih telah menggunakan Trustora!_
_Tim Trustora.io_
MSG;

    if (send_wa_direct($c['phone'], $message)) {
        $sent++;
        echo "  ✓ Report sent to {$c['name']}\n";
    }
    usleep(300000);
}

echo "[".date('Y-m-d H:i:s')."] Monthly reports done. Sent: {$sent} / ".count($customers)."\n";
