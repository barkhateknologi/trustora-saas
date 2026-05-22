<?php
/**
 * Trustora SaaS — Email Service
 *
 * Handles all transactional emails:
 *   - Email verification on register
 *   - Password reset link
 *   - Welcome email after register
 *   - Payment confirmation
 *   - License expiry warning
 *   - Monthly usage report
 *
 * Uses PHP mail() with HTML templates.
 * In production, replace with SMTP via PHPMailer or Postmark API.
 *
 * @package Trustora\SaaS
 */

declare(strict_types=1);

class TWANB_Mailer {

    const FROM_NAME  = 'Trustora.io';
    const FROM_EMAIL = 'noreply@trustora.io';
    const REPLY_TO   = 'support@trustora.io';
    const BASE_URL   = APP_BASE_URL;

    // ── Public send methods ───────────────────────────────────────────────────

    public static function send_verification(string $to_email, string $to_name, string $token): bool {
        $link    = self::BASE_URL . '/verify-email?token=' . urlencode($token);
        $subject = '✅ Verifikasi Email — Trustora.io';
        $body    = self::wrap_template('Verifikasi Email Anda', "
            <p>Hai <strong>{$to_name}</strong>,</p>
            <p>Terima kasih telah mendaftar di <strong>Trustora WA News Booster</strong>!</p>
            <p>Klik tombol di bawah untuk memverifikasi alamat email Anda:</p>
            " . self::button($link, '✅ Verifikasi Email Sekarang', '#10b981') . "
            <p style='color:#64748b;font-size:13px;margin-top:20px'>
                Link ini berlaku selama <strong>24 jam</strong>. Jika Anda tidak mendaftar, abaikan email ini.
            </p>
            <p style='color:#94a3b8;font-size:12px;margin-top:10px'>Atau salin link berikut ke browser:<br>
            <a href='{$link}' style='color:#10b981;word-break:break-all'>{$link}</a></p>
        ");
        return self::send($to_email, $to_name, $subject, $body);
    }

    public static function send_password_reset(string $to_email, string $to_name, string $token): bool {
        $link    = self::BASE_URL . '/reset-password?token=' . urlencode($token);
        $subject = '🔐 Reset Password — Trustora.io';
        $body    = self::wrap_template('Reset Password', "
            <p>Hai <strong>{$to_name}</strong>,</p>
            <p>Kami menerima permintaan untuk mereset password akun Trustora Anda.</p>
            " . self::button($link, '🔐 Reset Password Sekarang', '#3b82f6') . "
            <div style='background:#fef3c7;border:1px solid #f59e0b;border-radius:8px;padding:14px;margin:20px 0;font-size:13px;color:#92400e'>
                ⚠️ Link ini hanya berlaku <strong>1 jam</strong>. Jika Anda tidak meminta reset password, abaikan email ini — akun Anda tetap aman.
            </div>
        ");
        return self::send($to_email, $to_name, $subject, $body);
    }

    public static function send_welcome(string $to_email, string $to_name, string $portal_url): bool {
        $subject = '🎉 Selamat Datang di Trustora WA News Booster!';
        $body    = self::wrap_template('Selamat Datang!', "
            <p>Hai <strong>" . explode(' ', $to_name)[0] . "</strong>,</p>
            <p>Akun Trustora Anda berhasil dibuat! Anda sekarang bisa mulai menggunakan platform WhatsApp Marketing terbaik untuk media & portal berita.</p>
            <div style='background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:20px;margin:20px 0'>
                <p style='font-weight:600;color:#166534;margin-bottom:12px'>🚀 Langkah selanjutnya:</p>
                <ol style='color:#166534;font-size:13px;line-height:2.2;padding-left:20px'>
                    <li>Pilih paket yang sesuai kebutuhan Anda</li>
                    <li>Bayar via Virtual Account / QRIS / GoPay / OVO / Dana</li>
                    <li>Lisensi aktif otomatis setelah pembayaran dikonfirmasi</li>
                    <li>Download plugin WordPress dari dashboard</li>
                    <li>Pasang plugin & masukkan license key — selesai!</li>
                </ol>
            </div>
            " . self::button($portal_url, '🚀 Buka Dashboard Saya', '#10b981') . "
            <p style='color:#64748b;font-size:13px;margin-top:24px'>Butuh bantuan? Balas email ini atau buka tiket support di portal.</p>
        ");
        return self::send($to_email, $to_name, $subject, $body);
    }

    public static function send_payment_confirmation(array $order): bool {
        $plan        = PLANS[$order['plan']]['name'] ?? ucfirst($order['plan']);
        $cycle       = ['monthly'=>'Bulanan','yearly'=>'Tahunan','lifetime'=>'Lifetime'][$order['billing_cycle']] ?? '';
        $amount_fmt  = 'Rp ' . number_format($order['amount'], 0, ',', '.');
        $portal_link = self::BASE_URL . '/portal/license';
        $inv_link    = self::BASE_URL . '/api/invoice/preview?order_number=' . urlencode($order['order_number']);
        $subject     = '✅ Pembayaran Berhasil — ' . $order['order_number'];
        $first       = explode(' ', $order['name'])[0];

        $body = self::wrap_template('Pembayaran Dikonfirmasi', "
            <p>Hai <strong>{$first}</strong>,</p>
            <p>Pembayaran Anda telah berhasil dikonfirmasi. Terima kasih! 🎉</p>
            <div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:10px;padding:20px;margin:20px 0'>
                <table style='width:100%;font-size:13px;border-collapse:collapse'>
                    " . self::detail_rows([
                        ['No. Invoice',  $order['order_number']],
                        ['Paket',        "{$plan} Plan ({$cycle})"],
                        ['Jumlah',       $amount_fmt],
                        ['Metode',       $order['payment_method'] ?? 'Duitku'],
                        ['Tanggal',      date('d F Y', strtotime($order['paid_at'] ?? $order['created_at']))],
                        ['License Key',  $order['license_key'] ?? '(lihat di portal)'],
                    ]) . "
                </table>
            </div>
            <div style='background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:16px;margin:16px 0;font-size:13px;color:#166534'>
                🔑 <strong>Lisensi Anda sudah aktif!</strong><br>
                Download plugin & license key tersedia di dashboard Anda.
            </div>
            <div style='display:flex;gap:12px;margin-top:20px'>
                " . self::button($portal_link, '🔑 Lihat Lisensi', '#10b981') . "
                &nbsp;&nbsp;
                " . self::button($inv_link, '📄 Download Invoice', '#64748b') . "
            </div>
        ");
        return self::send($order['email'], $order['name'], $subject, $body);
    }

    public static function send_expiry_warning(array $license, string $customer_name, string $customer_email, int $days_left): bool {
        $plan      = strtoupper($license['plan']);
        $expires   = date('d F Y', strtotime($license['expires_at']));
        $renew_url = self::BASE_URL . '/portal/billing';
        $urgency   = $days_left <= 1 ? '🚨 HARI INI' : ($days_left <= 3 ? '⚠️ Segera' : '⏰ Perhatian');
        $subject   = "{$urgency}: Lisensi {$plan} Expire dalam {$days_left} Hari";
        $first     = explode(' ', $customer_name)[0];

        $body = self::wrap_template("Lisensi Akan Expire ({$days_left} Hari)", "
            <p>Hai <strong>{$first}</strong>,</p>
            <p>Lisensi <strong>{$plan} Plan</strong> Anda akan berakhir pada <strong>{$expires}</strong> ({$days_left} hari lagi).</p>
            <div style='background:" . ($days_left <= 3 ? '#fef2f2' : '#fef3c7') . ";border:1px solid " . ($days_left <= 3 ? '#fecaca' : '#fde68a') . ";border-radius:8px;padding:16px;margin:16px 0;font-size:13px;color:" . ($days_left <= 3 ? '#991b1b' : '#92400e') . "'>
                " . ($days_left <= 3 ? '🚨 <strong>Perlu tindakan segera!</strong> Layanan akan terhenti jika tidak diperpanjang.' : '⏰ Perpanjang sekarang untuk menghindari gangguan layanan.') . "
            </div>
            " . self::button($renew_url, '🔄 Perpanjang Lisensi Sekarang', $days_left <= 3 ? '#ef4444' : '#f59e0b') . "
            <p style='color:#64748b;font-size:13px;margin-top:20px'>
                Perlu bantuan? Hubungi tim kami sebelum lisensi berakhir.
            </p>
        ");
        return self::send($customer_email, $customer_name, $subject, $body);
    }

    public static function send_monthly_report(array $customer, array $stats): bool {
        $month   = date('F Y', strtotime('first day of last month'));
        $subject = "📊 Laporan Bulanan {$month} — Trustora";
        $first   = explode(' ', $customer['name'])[0];

        $body = self::wrap_template("Laporan Bulanan — {$month}", "
            <p>Hai <strong>{$first}</strong>,</p>
            <p>Berikut ringkasan performa WhatsApp marketing Anda bulan lalu:</p>
            <div style='display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:20px 0'>
                " . self::stat_box('📤 Pesan Terkirim', number_format($stats['sent'] ?? 0, 0, ',', '.'), '#10b981') . "
                " . self::stat_box('👆 Total Klik', number_format($stats['clicks'] ?? 0, 0, ',', '.'), '#3b82f6') . "
                " . self::stat_box('🎯 CTR', ($stats['ctr'] ?? 0) . '%', '#8b5cf6') . "
                " . self::stat_box('👥 Subscriber', number_format($stats['subscribers'] ?? 0, 0, ',', '.'), '#f59e0b') . "
            </div>
            " . self::button(self::BASE_URL . '/portal/analytics', '📈 Lihat Analitik Lengkap', '#10b981') . "
            <p style='color:#64748b;font-size:13px;margin-top:20px'>
                Terima kasih telah menggunakan Trustora WA News Booster!
            </p>
        ");
        return self::send($customer['email'], $customer['name'], $subject, $body);
    }

    // ── Core send function ────────────────────────────────────────────────────

    public static function send(string $to_email, string $to_name, string $subject, string $html_body): bool {
        $smtp_host = getenv('SMTP_HOST') ?: '';

        if ($smtp_host) {
            return self::send_smtp($to_email, $to_name, $subject, $html_body);
        }
        // Fallback to PHP mail()
        $headers = implode("\r\n", [
            'MIME-Version: 1.0',
            'Content-Type: text/html; charset=UTF-8',
            'From: ' . self::FROM_NAME . ' <' . self::FROM_EMAIL . '>',
            'Reply-To: ' . self::REPLY_TO,
            'X-Mailer: Trustora/2.0',
        ]);
        $result = @mail($to_email, $subject, $html_body, $headers);
        return $result !== false;
    }

    private static function send_smtp(string $to, string $name, string $subject, string $body): bool {
        // PHPMailer integration (if available)
        // Fallback to PHP socket SMTP
        $host     = getenv('SMTP_HOST');
        $port     = (int) (getenv('SMTP_PORT') ?: 587);
        $user     = getenv('SMTP_USER');
        $pass     = getenv('SMTP_PASS');
        $from     = getenv('SMTP_FROM') ?: self::FROM_EMAIL;

        $sock = @fsockopen($host, $port, $errno, $errstr, 10);
        if (!$sock) return false;

        $read = fn() => fgets($sock, 1024);
        $send = function($cmd) use ($sock, $read) {
            fwrite($sock, $cmd . "\r\n");
            return $read();
        };

        $read(); // 220 greeting
        $send("EHLO trustora.io");
        $read(); $read(); $read(); $read(); $read();
        $send("STARTTLS");
        $read();
        stream_socket_enable_crypto($sock, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
        $send("EHLO trustora.io");
        $read(); $read(); $read(); $read(); $read();
        $send("AUTH LOGIN");
        $read();
        $send(base64_encode($user));
        $read();
        $send(base64_encode($pass));
        $read();
        $send("MAIL FROM:<{$from}>");
        $read();
        $send("RCPT TO:<{$to}>");
        $read();
        $send("DATA");
        $read();

        $msg  = "From: " . self::FROM_NAME . " <{$from}>\r\n";
        $msg .= "To: {$name} <{$to}>\r\n";
        $msg .= "Subject: {$subject}\r\n";
        $msg .= "MIME-Version: 1.0\r\n";
        $msg .= "Content-Type: text/html; charset=UTF-8\r\n";
        $msg .= "X-Mailer: Trustora/2.0\r\n\r\n";
        $msg .= $body . "\r\n.";
        $send($msg);
        $read();
        $send("QUIT");
        fclose($sock);
        return true;
    }

    // ── Template helpers ──────────────────────────────────────────────────────

    private static function wrap_template(string $title, string $content): string {
        $year = date('Y');
        return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head><meta charset="UTF-8"/><meta name="viewport" content="width=device-width,initial-scale=1"/>
<title>{$title} — Trustora.io</title>
<style>
body{margin:0;padding:0;background:#f1f5f9;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Arial,sans-serif}
.wrapper{max-width:600px;margin:30px auto;padding:0 16px}
.header{background:linear-gradient(135deg,#10b981,#0d9488);border-radius:12px 12px 0 0;padding:28px 36px;text-align:center}
.header-logo{width:44px;height:44px;background:rgba(255,255,255,.25);border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-size:22px;font-weight:700;color:#fff;margin-bottom:8px}
.header-name{color:#fff;font-size:20px;font-weight:700}
.body{background:#fff;padding:36px;border-left:1px solid #e2e8f0;border-right:1px solid #e2e8f0}
.body p{color:#374151;font-size:14px;line-height:1.8;margin-bottom:14px}
.footer{background:#f8fafc;border:1px solid #e2e8f0;border-radius:0 0 12px 12px;padding:20px 36px;text-align:center}
.footer p{color:#94a3b8;font-size:12px;line-height:1.8;margin:0}
a{color:#10b981}
</style>
</head>
<body>
<div class="wrapper">
  <div class="header">
    <div class="header-logo">T</div>
    <div class="header-name">Trustora.io</div>
  </div>
  <div class="body">
    <h2 style="color:#0f172a;font-size:20px;font-weight:700;margin:0 0 20px">{$title}</h2>
    {$content}
  </div>
  <div class="footer">
    <p>© {$year} Trustora.io — WhatsApp Marketing Platform<br>
    <a href="mailto:support@trustora.io">support@trustora.io</a> · <a href="https://trustora.io">trustora.io</a></p>
    <p style="margin-top:8px"><a href="{$this->BASE_URL}/unsubscribe" style="color:#94a3b8;font-size:11px">Berhenti terima email</a></p>
  </div>
</div>
</body>
</html>
HTML;
    }

    private static function button(string $url, string $label, string $color = '#10b981'): string {
        return "<div style='text-align:center;margin:24px 0'><a href='{$url}' style='display:inline-block;background:{$color};color:#fff;padding:13px 28px;border-radius:8px;text-decoration:none;font-weight:600;font-size:14px'>{$label}</a></div>";
    }

    private static function detail_rows(array $rows): string {
        return implode('', array_map(fn($r) =>
            "<tr><td style='padding:7px 0;border-bottom:1px solid #f1f5f9;color:#64748b;width:40%'>{$r[0]}</td><td style='padding:7px 0;border-bottom:1px solid #f1f5f9;font-weight:500;color:#0f172a'>" . htmlspecialchars((string)$r[1]) . "</td></tr>",
            $rows
        ));
    }

    private static function stat_box(string $label, string $value, string $color): string {
        return "<div style='background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:16px;text-align:center'><div style='font-size:11px;color:#94a3b8;margin-bottom:6px'>{$label}</div><div style='font-size:22px;font-weight:700;color:{$color}'>{$value}</div></div>";
    }
}
