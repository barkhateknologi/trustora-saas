<?php
/**
 * Trustora SaaS — Invoice PDF Generator
 *
 * Generates professional PDF invoices using pure PHP (no library required).
 * Uses HTML → PDF conversion via built-in output buffering.
 *
 * Usage:
 *   GET /api/invoice/download?order_id=INV-2025-001&token=xxx
 *   GET /api/invoice/preview?order_id=INV-2025-001&token=xxx  (HTML preview)
 *
 * @package Trustora\SaaS
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/payment/api.php';

$method = $_SERVER['REQUEST_METHOD'];
$path   = rtrim(str_replace('/api/invoice', '', parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH)), '/') ?: '/';

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if ($method === 'OPTIONS') { http_response_code(204); exit; }

match ([$method, $path]) {
    ['GET', '/download'] => invoice_download(),
    ['GET', '/preview']  => invoice_preview(),
    ['POST', '/send']    => invoice_send_email(),
    default              => json_err("Route not found", 404),
};

// ── Download PDF ──────────────────────────────────────────────────────────────
function invoice_download(): never {
    $order = get_order_for_request();
    $html  = build_invoice_html($order, false);

    // Use wkhtmltopdf if available, fallback to HTML download
    if (is_executable('/usr/local/bin/wkhtmltopdf') || is_executable('/usr/bin/wkhtmltopdf')) {
        $tmp_html = tempnam(sys_get_temp_dir(), 'inv_') . '.html';
        $tmp_pdf  = tempnam(sys_get_temp_dir(), 'inv_') . '.pdf';
        file_put_contents($tmp_html, $html);

        $wk = is_executable('/usr/local/bin/wkhtmltopdf') ? '/usr/local/bin/wkhtmltopdf' : '/usr/bin/wkhtmltopdf';
        exec("$wk --quiet --page-size A4 --margin-top 0 --margin-right 0 --margin-bottom 0 --margin-left 0 $tmp_html $tmp_pdf 2>/dev/null");

        if (file_exists($tmp_pdf) && filesize($tmp_pdf) > 1000) {
            header('Content-Type: application/pdf');
            header('Content-Disposition: attachment; filename="' . $order['order_number'] . '.pdf"');
            header('Content-Length: ' . filesize($tmp_pdf));
            readfile($tmp_pdf);
            unlink($tmp_html);
            unlink($tmp_pdf);
            exit;
        }
        @unlink($tmp_html);
        @unlink($tmp_pdf);
    }

    // Fallback: serve HTML as downloadable file
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $order['order_number'] . '.html"');
    echo $html;
    exit;
}

// ── Preview HTML ──────────────────────────────────────────────────────────────
function invoice_preview(): never {
    $order = get_order_for_request();
    header('Content-Type: text/html; charset=UTF-8');
    echo build_invoice_html($order, true);
    exit;
}

// ── Send Invoice via Email + WA ───────────────────────────────────────────────
function invoice_send_email(): never {
    $session = require_auth();
    $body    = get_body();
    $order_number = sanitize_str($body['order_number'] ?? '');

    $stmt = db()->prepare('SELECT o.*, c.name, c.email, c.phone FROM ts_orders o JOIN ts_customers c ON c.id=o.customer_id WHERE o.order_number=? AND o.customer_id=?');
    $stmt->execute([$order_number, $session['customer_id']]);
    $order = $stmt->fetch();
    if (!$order) json_err('Order tidak ditemukan.', 404);

    // Send WA notification
    $msg = build_invoice_wa_message($order);
    $wa_sent = send_wa_direct($order['phone'], $msg);

    // Send email (basic PHP mail)
    $email_sent = send_invoice_email($order);

    json_ok([
        'wa_sent'    => $wa_sent,
        'email_sent' => $email_sent,
        'message'    => 'Invoice dikirim via ' . ($wa_sent ? 'WhatsApp' : '') . ($email_sent ? ' & Email' : ''),
    ]);
}

// ── Build Invoice HTML ────────────────────────────────────────────────────────
function build_invoice_html(array $order, bool $preview = true): string {
    $subtotal    = round($order['amount'] / 1.11);
    $tax         = $order['amount'] - $subtotal;
    $plan        = PLANS[$order['plan']] ?? ['name' => ucfirst($order['plan'])];
    $cycle_label = ['monthly' => 'Bulanan', 'yearly' => 'Tahunan', 'lifetime' => 'Lifetime'][$order['billing_cycle']] ?? $order['billing_cycle'];
    $status_label= ['paid' => 'LUNAS', 'pending' => 'MENUNGGU', 'failed' => 'GAGAL'][$order['status']] ?? strtoupper($order['status']);
    $status_color= ['paid' => '#10b981', 'pending' => '#f59e0b', 'failed' => '#ef4444'][$order['status']] ?? '#6b7280';
    $paid_date   = $order['paid_at'] ? date('d F Y', strtotime($order['paid_at'])) : '—';
    $created_date= date('d F Y', strtotime($order['created_at']));
    $due_date    = date('d F Y', strtotime($order['created_at'] . ' +7 days'));

    return <<<HTML
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"/>
<meta name="viewport" content="width=device-width, initial-scale=1.0"/>
<title>Invoice {$order['order_number']} — Trustora.io</title>
<style>
  * { box-sizing: border-box; margin: 0; padding: 0; }
  body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif; font-size: 13px; color: #1e293b; background: #f8fafc; padding: {$preview? '30px': '0'}; }
  .page { background: #fff; max-width: 794px; margin: 0 auto; padding: 48px; box-shadow: {$preview? '0 4px 24px rgba(0,0,0,.08)': 'none'}; border-radius: {$preview? '12px': '0'}; }

  /* Header */
  .header { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 40px; padding-bottom: 24px; border-bottom: 2px solid #10b981; }
  .logo { display: flex; align-items: center; gap: 12px; }
  .logo-icon { width: 44px; height: 44px; background: #10b981; border-radius: 10px; display: flex; align-items: center; justify-content: center; color: #fff; font-size: 22px; font-weight: 700; }
  .logo-text .name { font-size: 20px; font-weight: 700; color: #0f172a; }
  .logo-text .tagline { font-size: 11px; color: #94a3b8; margin-top: 2px; }
  .invoice-meta { text-align: right; }
  .invoice-title { font-size: 28px; font-weight: 700; color: #0f172a; letter-spacing: -0.5px; }
  .invoice-number { font-size: 13px; color: #64748b; margin-top: 4px; font-family: monospace; }
  .status-badge { display: inline-block; padding: 4px 14px; border-radius: 20px; font-size: 12px; font-weight: 600; margin-top: 8px; background: {$status_color}20; color: {$status_color}; border: 1px solid {$status_color}40; }

  /* Info grid */
  .info-grid { display: grid; grid-template-columns: 1fr 1fr 1fr; gap: 24px; margin-bottom: 36px; }
  .info-block .label { font-size: 11px; font-weight: 600; color: #94a3b8; text-transform: uppercase; letter-spacing: 0.05em; margin-bottom: 8px; }
  .info-block .value { font-size: 13.5px; color: #1e293b; line-height: 1.7; }
  .info-block .value strong { font-weight: 600; color: #0f172a; }

  /* Table */
  .invoice-table { width: 100%; border-collapse: collapse; margin-bottom: 32px; }
  .invoice-table thead tr { background: #f8fafc; }
  .invoice-table th { text-align: left; padding: 12px 16px; font-size: 11px; font-weight: 600; color: #64748b; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid #e2e8f0; }
  .invoice-table th:last-child, .invoice-table td:last-child { text-align: right; }
  .invoice-table td { padding: 16px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
  .invoice-table tbody tr:last-child td { border-bottom: none; }
  .item-name { font-weight: 600; color: #0f172a; margin-bottom: 3px; }
  .item-desc { font-size: 12px; color: #64748b; }

  /* Totals */
  .totals { display: flex; justify-content: flex-end; margin-bottom: 36px; }
  .totals-box { width: 280px; }
  .total-row { display: flex; justify-content: space-between; padding: 7px 0; font-size: 13px; border-bottom: 1px solid #f1f5f9; }
  .total-row:last-child { border-bottom: none; font-size: 16px; font-weight: 700; color: #0f172a; padding-top: 12px; margin-top: 4px; border-top: 2px solid #10b981; }
  .total-row:last-child .tl { color: #10b981; }

  /* Footer */
  .footer { background: #f8fafc; border-radius: 10px; padding: 20px 24px; text-align: center; }
  .footer-title { font-size: 14px; font-weight: 600; color: #0f172a; margin-bottom: 4px; }
  .footer-text { font-size: 12px; color: #64748b; line-height: 1.7; }
  .footer-contact { display: flex; justify-content: center; gap: 24px; margin-top: 12px; font-size: 12px; color: #64748b; }
  .footer-contact span { display: flex; align-items: center; gap: 4px; }

  /* Payment info (if paid) */
  .payment-info { background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 8px; padding: 14px 18px; margin-bottom: 24px; }
  .payment-info .pi-title { font-size: 12px; font-weight: 600; color: #166534; margin-bottom: 6px; }
  .payment-info .pi-grid { display: grid; grid-template-columns: 1fr 1fr; gap: 6px; }
  .payment-info .pi-item { font-size: 12px; color: #166534; }
  .payment-info .pi-item strong { font-weight: 600; }

  @media print { body { padding: 0; background: #fff; } .page { box-shadow: none; border-radius: 0; } }
</style>
</head>
<body>
<div class="page">
  <!-- Header -->
  <div class="header">
    <div class="logo">
      <div class="logo-icon">T</div>
      <div class="logo-text">
        <div class="name">Trustora.io</div>
        <div class="tagline">WhatsApp Marketing Platform</div>
      </div>
    </div>
    <div class="invoice-meta">
      <div class="invoice-title">INVOICE</div>
      <div class="invoice-number">{$order['order_number']}</div>
      <div><span class="status-badge">{$status_label}</span></div>
    </div>
  </div>

  <!-- Info Grid -->
  <div class="info-grid">
    <div class="info-block">
      <div class="label">Dari</div>
      <div class="value">
        <strong>Trustora.io</strong><br>
        PT Trustora Digital Indonesia<br>
        Jl. Teknologi No. 1<br>
        Jakarta Selatan, 12110<br>
        NPWP: 12.345.678.9-000.000
      </div>
    </div>
    <div class="info-block">
      <div class="label">Kepada</div>
      <div class="value">
        <strong>{$order['name']}</strong><br>
        {$order['email']}<br>
        {$order['company'] ?? '—'}
      </div>
    </div>
    <div class="info-block">
      <div class="label">Detail Invoice</div>
      <div class="value">
        <strong>No:</strong> {$order['order_number']}<br>
        <strong>Tanggal:</strong> {$created_date}<br>
        <strong>Jatuh Tempo:</strong> {$due_date}<br>
        {$order['status'] === 'paid' ? "<strong>Dibayar:</strong> {$paid_date}" : ''}
      </div>
    </div>
  </div>

  <!-- Payment Info (if paid) -->
  {$order['status'] === 'paid' ? "<div class='payment-info'><div class='pi-title'>✓ Pembayaran Diterima</div><div class='pi-grid'><div class='pi-item'><strong>Metode:</strong> " . htmlspecialchars($order['payment_method'] ?? '—') . "</div><div class='pi-item'><strong>Tanggal:</strong> {$paid_date}</div><div class='pi-item'><strong>Gateway:</strong> Duitku</div><div class='pi-item'><strong>Referensi:</strong> " . htmlspecialchars($order['gateway_ref'] ?? '—') . "</div></div></div>" : ''}

  <!-- Items Table -->
  <table class="invoice-table">
    <thead>
      <tr>
        <th style="width:50%">Deskripsi</th>
        <th>Periode</th>
        <th>Jumlah</th>
        <th>Total</th>
      </tr>
    </thead>
    <tbody>
      <tr>
        <td>
          <div class="item-name">Trustora WA News Booster — {$plan['name']} Plan</div>
          <div class="item-desc">WhatsApp marketing automation plugin + cloud license<br>Max {$plan['max_subscribers']} subscriber · {$plan['has_ai'] ? 'AI Caption included' : 'Basic features'}</div>
        </td>
        <td><div style="font-size:12.5px">{$cycle_label}</div></td>
        <td><div style="font-size:12.5px">1</div></td>
        <td style="font-weight:600">Rp&nbsp;{$this_format($subtotal)}</td>
      </tr>
    </tbody>
  </table>

  <!-- Totals -->
  <div class="totals">
    <div class="totals-box">
      <div class="total-row"><span style="color:#64748b">Subtotal</span><span>Rp&nbsp;{$this_format($subtotal)}</span></div>
      <div class="total-row"><span style="color:#64748b">PPN 11%</span><span>Rp&nbsp;{$this_format((int)$tax)}</span></div>
      <div class="total-row"><span class="tl">TOTAL</span><span>Rp&nbsp;{$this_format($order['amount'])}</span></div>
    </div>
  </div>

  <!-- Footer -->
  <div class="footer">
    <div class="footer-title">Terima kasih telah berlangganan Trustora!</div>
    <div class="footer-text">
      Invoice ini dihasilkan secara otomatis. Untuk pertanyaan, hubungi tim kami.<br>
      Lisensi aktif dapat dikelola di <strong>portal.trustora.io</strong>
    </div>
    <div class="footer-contact">
      <span>📧 support@trustora.io</span>
      <span>📱 WhatsApp: 6281234567890</span>
      <span>🌐 trustora.io</span>
    </div>
  </div>
</div>
</body>
</html>
HTML;
}

function this_format(int $n): string {
    return number_format($n, 0, ',', '.');
}

function get_order_for_request(): array {
    $order_number = sanitize_str($_GET['order_number'] ?? '');
    $token        = $_GET['token'] ?? '';

    // Verify via session token or admin token
    $is_admin = ($token === getenv('ADMIN_SECRET'));
    if (!$order_number) json_err('order_number required.', 400);

    if ($is_admin) {
        $stmt = db()->prepare('SELECT o.*, c.name, c.email, c.phone, c.company FROM ts_orders o JOIN ts_customers c ON c.id=o.customer_id WHERE o.order_number=?');
        $stmt->execute([$order_number]);
    } else {
        // Validate customer session
        $stmt_s = db()->prepare('SELECT customer_id FROM ts_sessions WHERE id=? AND expires_at > NOW()');
        $stmt_s->execute([$token]);
        $session = $stmt_s->fetch();
        if (!$session) json_err('Unauthorized', 401);

        $stmt = db()->prepare('SELECT o.*, c.name, c.email, c.phone, c.company FROM ts_orders o JOIN ts_customers c ON c.id=o.customer_id WHERE o.order_number=? AND o.customer_id=?');
        $stmt->execute([$order_number, $session['customer_id']]);
    }

    $order = $stmt->fetch();
    if (!$order) json_err('Invoice tidak ditemukan.', 404);
    return $order;
}

function build_invoice_wa_message(array $order): string {
    $plan  = PLANS[$order['plan']]['name'] ?? ucfirst($order['plan']);
    $cycle = ['monthly'=>'Bulanan','yearly'=>'Tahunan','lifetime'=>'Lifetime'][$order['billing_cycle']] ?? '';
    $first = explode(' ', $order['name'])[0];
    return "🧾 *Invoice Trustora*\n\nHai *{$first}*,\n\nInvoice Anda sudah tersedia:\n\n📋 *{$order['order_number']}*\nPlan: {$plan} ({$cycle})\nJumlah: Rp ".number_format($order['amount'],0,',','.')." \nStatus: ".strtoupper($order['status'])."\n\n📥 Download invoice:\n".APP_BASE_URL."/api/invoice/preview?order_number={$order['order_number']}&token=xxx\n\n_Trustora.io_";
}

function send_invoice_email(array $order): bool {
    $to      = $order['email'];
    $subject = "Invoice {$order['order_number']} — Trustora.io";
    $headers = implode("\r\n", [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: Trustora <noreply@trustora.io>',
        'Reply-To: support@trustora.io',
        'X-Mailer: Trustora-Invoice/1.0',
    ]);
    $body = build_invoice_html($order, false);
    return @mail($to, $subject, $body, $headers);
}

function sanitize_str(string $s, int $max = 50): string {
    return substr(preg_replace('/[^a-zA-Z0-9\-_]/', '', $s), 0, $max);
}
