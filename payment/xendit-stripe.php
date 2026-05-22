<?php
/**
 * Trustora SaaS — Xendit & Stripe Payment Handlers
 *
 * Supports:
 *   Xendit: VA BNI/BRI/Permata, DANA, OVO, LinkAja, QRIS, Invoice
 *   Stripe: Card, Bank Transfer
 *
 * Routes (append to payment/api.php dispatcher):
 *   POST /api/payment/xendit/create
 *   POST /api/payment/xendit/callback
 *   POST /api/payment/stripe/create
 *   POST /api/payment/stripe/webhook
 *
 * @package Trustora\SaaS
 */

declare(strict_types=1);

// ── Xendit ────────────────────────────────────────────────────────────────────

class TrustorXendit {

    const API_BASE = 'https://api.xendit.co';

    public static function create_invoice(array $params): array {
        $secret_key = getenv('XENDIT_SECRET_KEY') ?: '';
        if (!$secret_key) return ['success' => false, 'message' => 'Xendit not configured.'];

        $body = [
            'external_id'        => $params['order_number'],
            'amount'             => $params['amount'],
            'payer_email'        => $params['customer_email'],
            'description'        => $params['product_name'],
            'invoice_duration'   => 86400, // 24h
            'customer'           => [
                'given_names' => $params['customer_name'],
                'email'       => $params['customer_email'],
                'mobile_number' => $params['customer_phone'] ?? '',
            ],
            'items' => [[
                'name'     => $params['product_name'],
                'quantity' => 1,
                'price'    => $params['amount'],
                'category' => 'Software',
            ]],
            'fees' => [],
            'success_redirect_url' => $params['return_url'],
            'failure_redirect_url' => $params['return_url'] . '&status=failed',
            'currency'             => 'IDR',
            'payment_methods'      => ['BNI', 'BRI', 'PERMATA', 'DANA', 'OVO', 'LINKAJA', 'SHOPEEPAY', 'QRIS'],
        ];

        $response = self::request('POST', '/v2/invoices', $body, $secret_key);
        if (!$response['success']) return $response;

        $data = $response['data'];
        return [
            'success'     => true,
            'reference'   => $data['id'],
            'payment_url' => $data['invoice_url'],
            'external_id' => $data['external_id'],
        ];
    }

    public static function handle_callback(): never {
        // Xendit sends X-CALLBACK-TOKEN header for verification
        $token    = $_SERVER['HTTP_X_CALLBACK_TOKEN'] ?? '';
        $expected = getenv('XENDIT_CALLBACK_TOKEN') ?: '';

        if ($expected && !hash_equals($expected, $token)) {
            http_response_code(401);
            echo json_encode(['error' => 'Invalid callback token']);
            exit;
        }

        $payload = json_decode(file_get_contents('php://input'), true);
        if (!$payload) { echo 'OK'; exit; }

        $event_type   = $payload['event_type'] ?? $payload['status'] ?? '';
        $external_id  = $payload['external_id'] ?? '';
        $payment_method = $payload['payment_method'] ?? ($payload['payment_channel'] ?? '');

        // Only process paid/completed
        if (!in_array($event_type, ['PAID', 'SETTLED', 'COMPLETED', 'invoice.paid'])) {
            echo 'OK'; exit;
        }

        self::activate_license($external_id, $payment_method, 'xendit');
        echo 'OK'; exit;
    }

    public static function check_status(string $external_id): array {
        $secret_key = getenv('XENDIT_SECRET_KEY') ?: '';
        $response   = self::request('GET', '/v2/invoices?external_id=' . urlencode($external_id), [], $secret_key);
        if (!$response['success']) return ['status' => 'unknown'];
        $invoices = $response['data'];
        if (empty($invoices)) return ['status' => 'not_found'];
        return ['status' => strtolower($invoices[0]['status'] ?? 'pending'), 'data' => $invoices[0]];
    }

    private static function request(string $method, string $path, array $body, string $key): array {
        $ch = curl_init(self::API_BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_USERPWD        => $key . ':',
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
        }
        $res  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) return ['success' => false, 'message' => $err];
        $data = json_decode($res, true);
        if ($code >= 400) return ['success' => false, 'message' => $data['message'] ?? "HTTP $code"];
        return ['success' => true, 'data' => $data];
    }

    private static function activate_license(string $order_number, string $payment_method, string $gateway): void {
        require_once dirname(__DIR__) . '/payment/api.php';

        $stmt = db()->prepare('SELECT o.*, c.email, c.name, c.phone FROM ts_orders o JOIN ts_customers c ON c.id=o.customer_id WHERE o.order_number=? AND o.status="pending"');
        $stmt->execute([$order_number]);
        $order = $stmt->fetch();
        if (!$order) return;

        $db = db();
        $db->beginTransaction();
        try {
            $db->prepare('UPDATE ts_orders SET status="paid", payment_method=?, payment_gateway=?, paid_at=NOW() WHERE order_number=?')
               ->execute([$payment_method, $gateway, $order_number]);

            $plan       = PLANS[$order['plan']];
            $cycle      = $order['billing_cycle'];
            $days       = $plan['duration_days'][$cycle];
            $license_key= generate_license_key($order['plan']);
            $api_secret = bin2hex(random_bytes(32));

            $existing = $db->prepare('SELECT id FROM ts_licenses WHERE customer_id=?');
            $existing->execute([$order['customer_id']]);
            $existing_lic = $existing->fetch();

            if ($existing_lic) {
                $db->prepare('UPDATE ts_licenses SET plan=?,billing_cycle=?,status="active",max_subscribers=?,max_blast=?,max_domains=?,has_ai=?,starts_at=NOW(),expires_at=DATE_ADD(NOW(),INTERVAL ? DAY),updated_at=NOW() WHERE customer_id=?')
                   ->execute([$order['plan'],$cycle,$plan['max_subscribers'],$plan['max_blast'],$plan['max_domains'],$plan['has_ai']?1:0,$days,$order['customer_id']]);
                $db->prepare('UPDATE ts_orders SET license_id=? WHERE order_number=?')
                   ->execute([$existing_lic['id'], $order_number]);
            } else {
                $db->prepare('INSERT INTO ts_licenses (customer_id,license_key,plan,billing_cycle,status,max_subscribers,max_blast,max_domains,has_ai,api_secret,starts_at,expires_at) VALUES(?,?,?,?,"active",?,?,?,?,?,NOW(),DATE_ADD(NOW(),INTERVAL ? DAY))')
                   ->execute([$order['customer_id'],$license_key,$order['plan'],$cycle,$plan['max_subscribers'],$plan['max_blast'],$plan['max_domains'],$plan['has_ai']?1:0,$api_secret,$days]);
                $db->prepare('UPDATE ts_orders SET license_id=? WHERE order_number=?')
                   ->execute([(int)$db->lastInsertId(), $order_number]);
            }

            $db->commit();
            send_whatsapp_notification($order['phone'], $order['name'], [
                'order_number'    => $order_number,
                'plan'            => $plan['name'],
                'cycle'           => $cycle,
                'amount'          => $order['amount'],
                'amount_formatted'=> number_format($order['amount'],0,',','.'),
                'license_key'     => $license_key,
                'expires'         => date('d M Y', strtotime("+{$days} days")),
            ]);
        } catch (\Throwable $e) {
            $db->rollBack();
            error_log('[Trustora Xendit] Activation failed: ' . $e->getMessage());
        }
    }
}

// ── Stripe ────────────────────────────────────────────────────────────────────

class TrustorStripe {

    const API_BASE = 'https://api.stripe.com/v1';

    public static function create_checkout(array $params): array {
        $secret_key = getenv('STRIPE_SECRET_KEY') ?: '';
        if (!$secret_key) return ['success' => false, 'message' => 'Stripe not configured.'];

        // Convert IDR to USD (approximate, use real exchange rate in production)
        $amount_idr = $params['amount'];
        $amount_usd = (int) round($amount_idr / 15500 * 100); // cents

        $body = [
            'payment_method_types' => ['card'],
            'line_items'           => [[
                'price_data' => [
                    'currency'     => 'usd',
                    'product_data' => ['name' => $params['product_name']],
                    'unit_amount'  => $amount_usd,
                ],
                'quantity' => 1,
            ]],
            'mode'                  => 'payment',
            'customer_email'        => $params['customer_email'],
            'metadata'              => ['order_number' => $params['order_number']],
            'success_url'           => $params['return_url'] . '?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url'            => $params['return_url'] . '?status=cancelled',
            'expires_at'            => time() + 86400,
        ];

        $response = self::request('POST', '/checkout/sessions', $body, $secret_key);
        if (!$response['success']) return $response;

        $data = $response['data'];

        // Store Stripe session ID in order
        require_once dirname(__DIR__) . '/payment/api.php';
        db()->prepare('UPDATE ts_orders SET gateway_ref=? WHERE order_number=?')
            ->execute([$data['id'], $params['order_number']]);

        return [
            'success'     => true,
            'reference'   => $data['id'],
            'payment_url' => $data['url'],
        ];
    }

    public static function handle_webhook(): never {
        $payload   = file_get_contents('php://input');
        $sig       = $_SERVER['HTTP_STRIPE_SIGNATURE']  ?? '';
        $wh_secret = getenv('STRIPE_WEBHOOK_SECRET')    ?? '';

        // Verify Stripe webhook signature
        if ($wh_secret && $sig) {
            $parts    = [];
            foreach (explode(',', $sig) as $part) {
                [$k, $v] = explode('=', $part, 2);
                $parts[$k][] = $v;
            }
            $timestamp    = $parts['t'][0]  ?? '';
            $signatures   = $parts['v1']    ?? [];
            $signed_payload = $timestamp . '.' . $payload;
            $expected       = hash_hmac('sha256', $signed_payload, $wh_secret);

            $valid = false;
            foreach ($signatures as $s) {
                if (hash_equals($expected, $s)) { $valid = true; break; }
            }
            if (!$valid) { http_response_code(400); echo 'Invalid signature'; exit; }
        }

        $event = json_decode($payload, true);
        $type  = $event['type'] ?? '';

        if ($type === 'checkout.session.completed') {
            $session      = $event['data']['object'];
            $order_number = $session['metadata']['order_number'] ?? '';
            if ($order_number) {
                TrustorXendit::activate_license($order_number, 'Stripe Card', 'stripe');
            }
        }

        http_response_code(200);
        echo json_encode(['received' => true]);
        exit;
    }

    private static function request(string $method, string $path, array $body, string $key): array {
        $ch = curl_init(self::API_BASE . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 30,
            CURLOPT_HTTPAUTH       => CURLAUTH_BASIC,
            CURLOPT_USERPWD        => $key . ':',
            CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        ]);
        if ($method === 'POST') {
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query(self::flatten($body)));
        }
        $res  = curl_exec($ch);
        $err  = curl_error($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($err) return ['success' => false, 'message' => $err];
        $data = json_decode($res, true);
        if ($code >= 400) return ['success' => false, 'message' => $data['error']['message'] ?? "HTTP $code"];
        return ['success' => true, 'data' => $data];
    }

    /** Flatten nested array for Stripe's form-encoded format */
    private static function flatten(array $arr, string $prefix = ''): array {
        $result = [];
        foreach ($arr as $key => $val) {
            $full_key = $prefix ? "{$prefix}[{$key}]" : $key;
            if (is_array($val)) {
                $result += self::flatten($val, $full_key);
            } else {
                $result[$full_key] = $val;
            }
        }
        return $result;
    }
}

// ── Unified payment creation handler ─────────────────────────────────────────

function create_multi_gateway_payment(string $gateway, array $params): array {
    return match($gateway) {
        'xendit' => TrustorXendit::create_invoice($params),
        'stripe' => TrustorStripe::create_checkout($params),
        default  => duitku_create_invoice($params),
    };
}
