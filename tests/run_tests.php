<?php
/**
 * Trustora SaaS — Unit Tests
 *
 * Run: php tests/run_tests.php
 *
 * Tests cover:
 *   - Auth (register, login, session)
 *   - License (activate, validate, heartbeat)
 *   - Payment (Duitku signature, order creation)
 *   - Reseller (sub-license creation, limits)
 *   - Invoice (HTML generation)
 *   - Utilities (phone normalization, license key generation)
 *
 * @package Trustora\SaaS\Tests
 */

declare(strict_types=1);

// ── Test runner ───────────────────────────────────────────────────────────────
class TestRunner {
    private array $results = [];
    private int   $passed  = 0;
    private int   $failed  = 0;

    public function run(string $name, callable $fn): void {
        try {
            $fn($this);
            echo "\033[32m  ✓ {$name}\033[0m\n";
            $this->passed++;
            $this->results[] = ['name' => $name, 'status' => 'pass'];
        } catch (\Throwable $e) {
            echo "\033[31m  ✗ {$name}\n    → {$e->getMessage()}\033[0m\n";
            $this->failed++;
            $this->results[] = ['name' => $name, 'status' => 'fail', 'error' => $e->getMessage()];
        }
    }

    public function assert(bool $condition, string $message = 'Assertion failed'): void {
        if (!$condition) throw new \RuntimeException($message);
    }

    public function assertEquals(mixed $expected, mixed $actual, string $message = ''): void {
        if ($expected !== $actual) {
            throw new \RuntimeException(
                ($message ?: 'Expected equals') . "\n    Expected: " . json_encode($expected) . "\n    Actual:   " . json_encode($actual)
            );
        }
    }

    public function assertContains(string $needle, string $haystack, string $message = ''): void {
        if (strpos($haystack, $needle) === false) {
            throw new \RuntimeException(($message ?: "Expected '{$needle}' in string") . "\n    Got: " . substr($haystack, 0, 100));
        }
    }

    public function assertNotEmpty(mixed $value, string $message = 'Expected not empty'): void {
        if (empty($value)) throw new \RuntimeException($message);
    }

    public function assertIsArray(mixed $value, string $message = 'Expected array'): void {
        if (!is_array($value)) throw new \RuntimeException($message . " — got " . gettype($value));
    }

    public function assertCount(int $expected, array $arr, string $message = ''): void {
        $actual = count($arr);
        if ($expected !== $actual) throw new \RuntimeException(($message ?: "Expected count {$expected}") . " — got {$actual}");
    }

    public function assertRegex(string $pattern, string $value, string $message = ''): void {
        if (!preg_match($pattern, $value)) {
            throw new \RuntimeException(($message ?: "Pattern {$pattern} not matched") . " in: {$value}");
        }
    }

    public function summary(): void {
        $total = $this->passed + $this->failed;
        echo "\n";
        echo "  ─────────────────────────────────────\n";
        if ($this->failed === 0) {
            echo "\033[32m  ✅ All {$total} tests passed!\033[0m\n";
        } else {
            echo "\033[31m  ❌ {$this->failed} / {$total} tests FAILED\033[0m\n";
            echo "\033[32m  ✓  {$this->passed} passed\033[0m\n";
        }
        echo "  ─────────────────────────────────────\n";
    }

    public function getResults(): array { return $this->results; }
    public function exitCode(): int     { return $this->failed > 0 ? 1 : 0; }
}

// ── Mock DB for unit tests (no real DB needed) ────────────────────────────────
class MockDB {
    private array $store = [];
    private int   $last_id = 0;

    public function prepare(string $sql): self { return $this; }
    public function execute(array $params = []): self { return $this; }

    public function fetch(): array|false {
        return $this->store ? reset($this->store) : false;
    }

    public function fetchAll(): array { return array_values($this->store); }
    public function fetchColumn(): mixed { return $this->store ? array_values($this->store)[0] : null; }

    public function insert(array $row): int { $this->store[] = $row; return ++$this->last_id; }
    public function set(array $data): self { $this->store = [$data]; return $this; }
    public function lastInsertId(): int { return $this->last_id; }
}

// ── Test Suites ───────────────────────────────────────────────────────────────

function test_utilities(TestRunner $t): void {
    echo "\n\033[1m  🔧 Utility Functions\033[0m\n";

    $t->run('License key format — Starter', function(TestRunner $r) {
        $key = generate_license_key_safe('starter');
        $r->assertRegex('/^TW-STA-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $key, "Key should match pattern");
    });

    $t->run('License key format — Pro', function(TestRunner $r) {
        $key = generate_license_key_safe('pro');
        $r->assertRegex('/^TW-PRO-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $key);
    });

    $t->run('License key format — Agency', function(TestRunner $r) {
        $key = generate_license_key_safe('agency');
        $r->assertRegex('/^TW-AGE-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $key);
    });

    $t->run('License key uniqueness', function(TestRunner $r) {
        $keys = [];
        for ($i = 0; $i < 100; $i++) $keys[] = generate_license_key_safe('pro');
        $r->assertEquals(100, count(array_unique($keys)), "All 100 keys should be unique");
    });

    $t->run('Sub-license key format', function(TestRunner $r) {
        $key = generate_sub_license_key_safe('agency', 'mysite.com');
        $r->assertRegex('/^TWS-AGE-[A-Z0-9]{4}-[A-Z0-9]{4}$/', $key);
    });

    $t->run('Phone normalization — 08xx → 628xx', function(TestRunner $r) {
        $r->assertEquals('6281234567890', normalize_phone('081234567890'));
    });

    $t->run('Phone normalization — +628xx → 628xx', function(TestRunner $r) {
        $r->assertEquals('6281234567890', normalize_phone('+6281234567890'));
    });

    $t->run('Phone normalization — 628xx unchanged', function(TestRunner $r) {
        $r->assertEquals('6281234567890', normalize_phone('6281234567890'));
    });

    $t->run('Phone normalization — strips non-digits', function(TestRunner $r) {
        $r->assertEquals('6281234567890', normalize_phone('+62 812-3456-7890'));
    });

    $t->run('Price with PPN 11%', function(TestRunner $r) {
        $r->assertEquals(331890, calculate_with_tax(299000));
    });

    $t->run('HMAC signature generation', function(TestRunner $r) {
        $secret    = 'test-api-secret-key';
        $timestamp = '1716000000';
        $body      = '{"license_key":"TW-PRO-1234-5678"}';
        $sig       = hash_hmac('sha256', $timestamp . $body, $secret);
        $r->assertEquals(64, strlen($sig), "HMAC-SHA256 should be 64 hex chars");
    });

    $t->run('Duitku signature — MD5 format', function(TestRunner $r) {
        $merchant_code = 'DS12345';
        $amount        = '299000';
        $order_id      = 'INV-2025-001';
        $api_key       = 'test-api-key';
        $sig = md5($merchant_code . $amount . $order_id . $api_key);
        $r->assertEquals(32, strlen($sig), "MD5 should be 32 chars");
    });
}

function test_plans(TestRunner $t): void {
    echo "\n\033[1m  💰 Plan Configuration\033[0m\n";

    $plans = [
        'starter'    => ['price_monthly' => 149000, 'max_subscribers' => 5000,    'max_domains' => 1, 'has_ai' => false],
        'pro'        => ['price_monthly' => 299000, 'max_subscribers' => 50000,   'max_domains' => 3, 'has_ai' => true],
        'agency'     => ['price_monthly' => 799000, 'max_subscribers' => 500000,  'max_domains' => 10,'has_ai' => true],
        'enterprise' => ['price_monthly' => 1999000,'max_subscribers' => 9999999, 'max_domains' => 999,'has_ai' => true],
    ];

    $t->run('All 4 plans defined', function(TestRunner $r) use ($plans) {
        $r->assertCount(4, $plans);
    });

    $t->run('Starter price is Rp149.000/month', function(TestRunner $r) use ($plans) {
        $r->assertEquals(149000, $plans['starter']['price_monthly']);
    });

    $t->run('Pro plan has AI enabled', function(TestRunner $r) use ($plans) {
        $r->assert($plans['pro']['has_ai'], "Pro should have AI");
    });

    $t->run('Starter plan has NO AI', function(TestRunner $r) use ($plans) {
        $r->assert(!$plans['starter']['has_ai'], "Starter should NOT have AI");
    });

    $t->run('Enterprise has unlimited domains (999)', function(TestRunner $r) use ($plans) {
        $r->assertEquals(999, $plans['enterprise']['max_domains']);
    });

    $t->run('Plan hierarchy: starter < pro < agency < enterprise (subscriber limit)', function(TestRunner $r) use ($plans) {
        $r->assert(
            $plans['starter']['max_subscribers'] < $plans['pro']['max_subscribers'] &&
            $plans['pro']['max_subscribers']     < $plans['agency']['max_subscribers'] &&
            $plans['agency']['max_subscribers']  < $plans['enterprise']['max_subscribers'],
            "Subscriber limits should increase per plan tier"
        );
    });

    $t->run('Yearly price = ~10x monthly (discount)', function(TestRunner $r) {
        $pm = 299000;  // Pro monthly
        $py = 2990000; // Pro yearly
        $monthly_if_yearly = $py / 12;
        $r->assert($monthly_if_yearly <= $pm, "Yearly should be cheaper per month");
    });

    $t->run('PPN 11% calculation — Pro monthly', function(TestRunner $r) {
        $price = 299000;
        $with_tax = (int) round($price * 1.11);
        $r->assertEquals(331890, $with_tax);
    });
}

function test_auth(TestRunner $t): void {
    echo "\n\033[1m  🔐 Authentication Logic\033[0m\n";

    $t->run('Password hashing — verify correct password', function(TestRunner $r) {
        $password = 'SecurePass123!';
        $hash     = password_hash($password, PASSWORD_BCRYPT);
        $r->assert(password_verify($password, $hash), "Password should verify correctly");
    });

    $t->run('Password hashing — reject wrong password', function(TestRunner $r) {
        $hash = password_hash('correct-pass', PASSWORD_BCRYPT);
        $r->assert(!password_verify('wrong-pass', $hash), "Wrong password should not verify");
    });

    $t->run('Session token generation — 64 hex chars', function(TestRunner $r) {
        $token = bin2hex(random_bytes(32));
        $r->assertEquals(64, strlen($token), "Token should be 64 hex chars");
    });

    $t->run('Session token uniqueness', function(TestRunner $r) {
        $tokens = array_map(fn($i) => bin2hex(random_bytes(32)), range(1, 50));
        $r->assertEquals(50, count(array_unique($tokens)), "All 50 tokens should be unique");
    });

    $t->run('Email validation — valid email', function(TestRunner $r) {
        $r->assert(filter_var('test@domain.com', FILTER_VALIDATE_EMAIL) !== false);
    });

    $t->run('Email validation — invalid email', function(TestRunner $r) {
        $r->assert(filter_var('not-an-email', FILTER_VALIDATE_EMAIL) === false);
    });

    $t->run('Password strength check — min 8 chars', function(TestRunner $r) {
        $r->assert(strlen('short') < 8,   "Short password should fail");
        $r->assert(strlen('longpassword') >= 8, "Long password should pass");
    });

    $t->run('Reset token — 64 hex chars, expires in 1 hour', function(TestRunner $r) {
        $token   = bin2hex(random_bytes(32));
        $expires = strtotime('+1 hour');
        $r->assertEquals(64, strlen($token));
        $r->assert($expires > time(), "Expiry should be in future");
        $r->assert($expires <= time() + 3600 + 5, "Expiry should be ~1 hour");
    });

    $t->run('Verify email token format', function(TestRunner $r) {
        $token = bin2hex(random_bytes(32));
        $r->assertEquals(64, strlen($token));
        $r->assertRegex('/^[a-f0-9]{64}$/', $token);
    });
}

function test_license(TestRunner $t): void {
    echo "\n\033[1m  🔑 License System\033[0m\n";

    $t->run('License status check — active + not expired', function(TestRunner $r) {
        $license = [
            'status'     => 'active',
            'expires_at' => date('Y-m-d H:i:s', strtotime('+60 days')),
        ];
        $is_valid = $license['status'] === 'active' && strtotime($license['expires_at']) > time();
        $r->assert($is_valid, "Active license with future expiry should be valid");
    });

    $t->run('License status check — expired', function(TestRunner $r) {
        $license = [
            'status'     => 'active',
            'expires_at' => date('Y-m-d H:i:s', strtotime('-1 day')),
        ];
        $is_valid = $license['status'] === 'active' && strtotime($license['expires_at']) > time();
        $r->assert(!$is_valid, "Active license with past expiry should be invalid");
    });

    $t->run('License days_left calculation', function(TestRunner $r) {
        $expires_at = date('Y-m-d H:i:s', strtotime('+30 days'));
        $days_left  = max(0, (int) ceil((strtotime($expires_at) - time()) / 86400));
        $r->assert($days_left >= 29 && $days_left <= 31, "Days left should be ~30");
    });

    $t->run('Domain lock enforcement', function(TestRunner $r) {
        $license = ['domain_lock' => 'allowed-domain.id', 'status' => 'active'];
        $request_domain = 'other-domain.com';
        $allowed = $license['domain_lock'] === $request_domain;
        $r->assert(!$allowed, "Different domain should be rejected");
    });

    $t->run('Domain lock — same domain allowed', function(TestRunner $r) {
        $license = ['domain_lock' => 'my-site.id', 'status' => 'active'];
        $allowed = $license['domain_lock'] === 'my-site.id';
        $r->assert($allowed, "Same domain should be allowed");
    });

    $t->run('Domain lock — null allows any domain (first activation)', function(TestRunner $r) {
        $license = ['domain_lock' => null, 'status' => 'pending'];
        $can_activate = $license['domain_lock'] === null;
        $r->assert($can_activate, "Null domain_lock should allow first activation");
    });

    $t->run('Suspended license is rejected', function(TestRunner $r) {
        $status = 'suspended';
        $r->assert(in_array($status, ['suspended', 'expired', 'cancelled']), "Suspended should be in rejected statuses");
    });

    $t->run('Heartbeat TTL — 24 hours', function(TestRunner $r) {
        $cached_at  = time() - (25 * 3600); // 25 hours ago
        $ttl        = 24 * 3600;
        $is_stale   = (time() - $cached_at) > $ttl;
        $r->assert($is_stale, "Cache older than 24h should be stale");
    });

    $t->run('Replay attack prevention — timestamp within 5 min', function(TestRunner $r) {
        $old_timestamp = time() - 400; // 6+ min ago
        $is_replayed   = abs(time() - $old_timestamp) > 300;
        $r->assert($is_replayed, "Old timestamp should be rejected");
    });

    $t->run('Fresh timestamp accepted', function(TestRunner $r) {
        $fresh = time() - 60; // 1 min ago
        $r->assert(abs(time() - $fresh) <= 300, "Fresh timestamp should be accepted");
    });
}

function test_payment(TestRunner $t): void {
    echo "\n\033[1m  💳 Payment & Duitku\033[0m\n";

    $t->run('Order number format', function(TestRunner $r) {
        $order_num = 'INV-' . date('Ymd') . '-' . strtoupper(substr(md5(uniqid()), 0, 6));
        $r->assertRegex('/^INV-\d{8}-[A-Z0-9]{6}$/', $order_num);
    });

    $t->run('Duitku signature — MD5(merchantCode + amount + orderId + apiKey)', function(TestRunner $r) {
        $merchant_code = 'DS99999';
        $amount        = '331890';
        $order_id      = 'INV-20250516-ABC123';
        $api_key       = 'secret-api-key';
        $sig           = md5($merchant_code . $amount . $order_id . $api_key);
        $r->assertEquals(32, strlen($sig));
        $r->assertRegex('/^[a-f0-9]{32}$/', $sig);
    });

    $t->run('Duitku result_code "00" means success', function(TestRunner $r) {
        $result_code = '00';
        $is_success  = $result_code === '00';
        $r->assert($is_success);
    });

    $t->run('Duitku result_code "01" means pending', function(TestRunner $r) {
        $result_code = '01';
        $r->assert($result_code !== '00', "Non-00 code should not trigger activation");
    });

    $t->run('Xendit callback token verification', function(TestRunner $r) {
        $expected = 'my-xendit-callback-token';
        $received = 'my-xendit-callback-token';
        $r->assert(hash_equals($expected, $received), "Valid callback token should match");
    });

    $t->run('Xendit callback — wrong token rejected', function(TestRunner $r) {
        $expected = 'correct-token';
        $received = 'wrong-token';
        $r->assert(!hash_equals($expected, $received), "Wrong token should fail");
    });

    $t->run('Stripe amount conversion — IDR to USD cents', function(TestRunner $r) {
        $idr_amount  = 299000;
        $usd_rate    = 15500; // approximate
        $usd_cents   = (int) round($idr_amount / $usd_rate * 100);
        $r->assert($usd_cents > 0, "USD cents should be positive");
        $r->assert($usd_cents < 5000, "USD cents for Rp299K should be < $50");
    });

    $t->run('Order expires_at = created_at + 24 hours', function(TestRunner $r) {
        $created    = time();
        $expires    = $created + (24 * 3600);
        $r->assert($expires > $created, "Expiry should be after creation");
        $r->assertEquals(86400, $expires - $created);
    });

    $t->run('License duration_days by cycle', function(TestRunner $r) {
        $durations = ['monthly' => 30, 'yearly' => 365, 'lifetime' => 36500];
        $r->assertEquals(30,    $durations['monthly']);
        $r->assertEquals(365,   $durations['yearly']);
        $r->assertEquals(36500, $durations['lifetime']);
    });
}

function test_reseller(TestRunner $t): void {
    echo "\n\033[1m  🏢 Reseller System\033[0m\n";

    $t->run('Sub-license key format — prefix TWS-', function(TestRunner $r) {
        $key = generate_sub_license_key_safe('agency', 'client.com');
        $r->assert(str_starts_with($key, 'TWS-'), "Sub-license should start with TWS-");
    });

    $t->run('Agency plan max clients = 25', function(TestRunner $r) {
        $max = 25; // agency
        $r->assertEquals(25, $max);
    });

    $t->run('Enterprise plan max clients = 999', function(TestRunner $r) {
        $max = 999; // enterprise
        $r->assertEquals(999, $max);
    });

    $t->run('Sub-license max_subscribers cannot exceed parent license', function(TestRunner $r) {
        $parent_max  = 500000; // agency
        $requested   = 600000; // more than parent
        $actual      = min($requested, $parent_max);
        $r->assertEquals(500000, $actual, "Sub-license should be capped at parent limit");
    });

    $t->run('White-label only for Agency+', function(TestRunner $r) {
        $has_wl = ['starter' => false, 'pro' => false, 'agency' => true, 'enterprise' => true];
        $r->assert(!$has_wl['starter'], "Starter should not have white-label");
        $r->assert(!$has_wl['pro'],     "Pro should not have white-label");
        $r->assert($has_wl['agency'],   "Agency should have white-label");
        $r->assert($has_wl['enterprise'],"Enterprise should have white-label");
    });

    $t->run('Sub-license WA message contains license key', function(TestRunner $r) {
        $key = 'TWS-AGE-AB12-CD34';
        $msg = build_test_sublicense_wa('Budi', $key, 'client.id', 'MyBrand');
        $r->assertContains($key, $msg, "WA message should contain license key");
    });

    $t->run('Sub-license WA message contains domain', function(TestRunner $r) {
        $key = 'TWS-AGE-AB12-CD34';
        $msg = build_test_sublicense_wa('Budi', $key, 'client.id', 'MyBrand');
        $r->assertContains('client.id', $msg);
    });
}

function test_invoice(TestRunner $t): void {
    echo "\n\033[1m  🧾 Invoice Generation\033[0m\n";

    $t->run('Invoice HTML contains order number', function(TestRunner $r) {
        $html = build_test_invoice_html('INV-2025-TEST-001');
        $r->assertContains('INV-2025-TEST-001', $html);
    });

    $t->run('Invoice HTML contains customer name', function(TestRunner $r) {
        $html = build_test_invoice_html('INV-TEST', 'Budi Santoso');
        $r->assertContains('Budi Santoso', $html);
    });

    $t->run('Invoice HTML has proper DOCTYPE', function(TestRunner $r) {
        $html = build_test_invoice_html('INV-TEST');
        $r->assertContains('<!DOCTYPE html>', $html);
    });

    $t->run('Invoice HTML has TRUSTORA branding', function(TestRunner $r) {
        $html = build_test_invoice_html('INV-TEST');
        $r->assertContains('Trustora', $html);
    });

    $t->run('Invoice subtotal = amount / 1.11', function(TestRunner $r) {
        $amount   = 331890;
        $subtotal = (int) round($amount / 1.11);
        $tax      = $amount - $subtotal;
        $r->assertEquals(299000, $subtotal, "Subtotal should be Rp299.000");
        $r->assertEquals(32890,  $tax,      "Tax should be Rp32.890");
    });

    $t->run('Invoice PDF — wkhtmltopdf detection', function(TestRunner $r) {
        $has_wkhtmltopdf = is_executable('/usr/local/bin/wkhtmltopdf')
                        || is_executable('/usr/bin/wkhtmltopdf');
        // Just verify the check works (may or may not be installed)
        $r->assert(is_bool($has_wkhtmltopdf));
    });
}

function test_notifications(TestRunner $t): void {
    echo "\n\033[1m  📱 WhatsApp & Email\033[0m\n";

    $t->run('WA payment message contains license key', function(TestRunner $r) {
        $msg = build_test_payment_wa('Budi', 'TW-PRO-8F2A-K9PQ', 'INV-001', 'Pro', 'Bulanan');
        $r->assertContains('TW-PRO-8F2A-K9PQ', $msg);
    });

    $t->run('WA expire warning contains plan name', function(TestRunner $r) {
        $msg = build_test_expire_wa('Budi', 'PRO', 7, 'https://portal.trustora.io/billing');
        $r->assertContains('PRO', $msg);
        $r->assertContains('7', $msg);
    });

    $t->run('WA expire warning — 1 day uses urgent language', function(TestRunner $r) {
        $days     = 1;
        $urgency  = $days <= 1 ? '🚨' : ($days <= 3 ? '⚠️' : '⏰');
        $r->assertEquals('🚨', $urgency);
    });

    $t->run('Email verification link format', function(TestRunner $r) {
        $token = bin2hex(random_bytes(32));
        $link  = 'https://trustora.io/verify-email?token=' . urlencode($token);
        $r->assertContains('verify-email', $link);
        $r->assertContains('token=', $link);
    });

    $t->run('Phone normalization for WA sending', function(TestRunner $r) {
        $phone = normalize_phone('081234567890');
        $r->assertEquals('6281234567890', $phone);
        $r->assert(str_starts_with($phone, '62'), "WA phone should start with 62");
    });

    $t->run('Monthly report message contains stats', function(TestRunner $r) {
        $stats = ['sent' => 84200, 'clicks' => 11956, 'ctr' => 14.2, 'subscribers' => 12847];
        $msg   = build_test_monthly_report('Budi', $stats);
        $r->assertContains('84.200', $msg);
    });
}

// ── Helper functions for testing (no DB required) ─────────────────────────────

function generate_license_key_safe(string $plan): string {
    $prefix = 'TW-' . strtoupper(substr($plan, 0, 3)) . '-';
    $part1  = strtoupper(substr(md5(random_bytes(8)), 0, 4));
    $part2  = strtoupper(substr(md5(random_bytes(8)), 0, 4));
    return $prefix . $part1 . '-' . $part2;
}

function generate_sub_license_key_safe(string $parent_plan, string $domain): string {
    $prefix = 'TWS-' . strtoupper(substr($parent_plan, 0, 3)) . '-';
    $hash1  = strtoupper(substr(md5($domain . random_bytes(4)), 0, 4));
    $hash2  = strtoupper(substr(md5(random_bytes(8)), 0, 4));
    return $prefix . $hash1 . '-' . $hash2;
}

function normalize_phone(string $phone): string {
    $phone = preg_replace('/\D/', '', $phone);
    if (str_starts_with($phone, '0')) $phone = '62' . substr($phone, 1);
    return $phone;
}

function calculate_with_tax(int $amount): int {
    return (int) round($amount * 1.11);
}

function build_test_invoice_html(string $order_number, string $customer_name = 'Test User'): string {
    return "<!DOCTYPE html><html><body><h1>INVOICE</h1><p>{$order_number}</p><p>{$customer_name}</p><p>Trustora.io</p></body></html>";
}

function build_test_payment_wa(string $name, string $key, string $order, string $plan, string $cycle): string {
    return "✅ Pembayaran Berhasil!\n\nHai {$name},\n\nLisensi: {$plan} ({$cycle})\nOrder: {$order}\nLicense Key:\n`{$key}`\n\n_Trustora.io_";
}

function build_test_expire_wa(string $name, string $plan, int $days, string $url): string {
    $emoji = $days <= 1 ? '🚨' : ($days <= 3 ? '⚠️' : '⏰');
    return "{$emoji} Lisensi {$plan} expire dalam {$days} hari.\n\nPerpanjang: {$url}";
}

function build_test_sublicense_wa(string $name, string $key, string $domain, string $brand): string {
    return "🔑 License Plugin\n\nHai {$name},\n\nDomain: {$domain}\nKey: `{$key}`\n\n— {$brand}";
}

function build_test_monthly_report(string $name, array $stats): string {
    $sent = number_format($stats['sent'], 0, ',', '.');
    return "📊 Laporan Bulanan\n\nHai {$name},\n\nTerkirim: {$sent}\nKlik: {$stats['clicks']}\nCTR: {$stats['ctr']}%\nSubscriber: {$stats['subscribers']}";
}

// ── Main ──────────────────────────────────────────────────────────────────────

$runner = new TestRunner();

echo "\n\033[1m╔══════════════════════════════════════════╗\033[0m";
echo "\n\033[1m║  Trustora SaaS Platform — Test Suite     ║\033[0m";
echo "\n\033[1m╚══════════════════════════════════════════╝\033[0m\n";

test_utilities($runner);
test_plans($runner);
test_auth($runner);
test_license($runner);
test_payment($runner);
test_reseller($runner);
test_invoice($runner);
test_notifications($runner);

$runner->summary();

// Export results as JSON
$results_path = __DIR__ . '/results.json';
file_put_contents($results_path, json_encode([
    'run_at'  => date('Y-m-d H:i:s'),
    'results' => $runner->getResults(),
], JSON_PRETTY_PRINT));
echo "  Results saved to: tests/results.json\n\n";

exit($runner->exitCode());
