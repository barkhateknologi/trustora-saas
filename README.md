# Trustora SaaS Platform — Panduan Deploy Lengkap

## Arsitektur Sistem

```
┌─────────────────────────────────────────────────────────────────┐
│                    TRUSTORA SAAS PLATFORM                        │
│                                                                  │
│  ┌──────────────────┐  ┌───────────────────┐  ┌──────────────┐ │
│  │  Super Admin     │  │  Customer Portal  │  │  WP Plugin   │ │
│  │  Dashboard       │  │  (Login/Register) │  │  (Client)    │ │
│  │  (React SPA)     │  │  (React SPA)      │  │  (PHP)       │ │
│  └────────┬─────────┘  └────────┬──────────┘  └──────┬───────┘ │
│           │                     │                     │         │
│  ┌────────▼─────────────────────▼─────────────────────▼───────┐ │
│  │                   REST API Layer (PHP)                       │ │
│  │   /api/auth/*     /api/payment/*     /api/v2/license/*      │ │
│  └──────────────────────────┬──────────────────────────────────┘ │
│                             │                                    │
│  ┌──────────────────────────▼──────────────────────────────────┐ │
│  │              MySQL Database (ts_* tables)                    │ │
│  └─────────────────────────────────────────────────────────────┘ │
│                                                                  │
│  External Services:                                              │
│  • Duitku Payment Gateway (VA, QRIS, GoPay, OVO, DANA)         │
│  • Fonnte WhatsApp API (notifikasi otomatis)                    │
└─────────────────────────────────────────────────────────────────┘
```

---

## 1. Persyaratan Server

- **PHP** 8.1+ dengan ekstensi: PDO, PDO_MySQL, curl, json, openssl
- **MySQL** 8.0+ atau MariaDB 10.6+
- **Node.js** 20+ (untuk build React)
- **Nginx** atau Apache
- **SSL Certificate** (wajib untuk Duitku)
- **Minimum:** 2 CPU, 4GB RAM, 40GB SSD

---

## 2. Setup Database

```sql
-- Buat database
CREATE DATABASE trustora_saas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'trustora'@'localhost' IDENTIFIED BY 'password_kuat_anda';
GRANT ALL PRIVILEGES ON trustora_saas.* TO 'trustora'@'localhost';
FLUSH PRIVILEGES;

-- Import schema
mysql -u trustora -p trustora_saas < schema.sql
```

---

## 3. Environment Variables

Buat file `.env` di root project:

```env
# Database
DB_HOST=localhost
DB_NAME=trustora_saas
DB_USER=trustora
DB_PASS=password_kuat_anda

# App
APP_BASE_URL=https://trustora.io
ADMIN_SECRET=random-secret-string-64-chars

# Duitku Payment
DUITKU_MERCHANT_CODE=Dxxxxxxxx
DUITKU_API_KEY=your-duitku-api-key
DUITKU_SANDBOX=false

# WhatsApp (Fonnte)
FONNTE_TOKEN=your-fonnte-token
ADMIN_WA_PHONE=6281234567890

# JWT (for admin panel)
JWT_SECRET=random-64-char-secret
```

---

## 4. Deploy Super Admin Dashboard (React)

```bash
# Install dependencies
cd super-admin
npm install

# Build untuk production
npm run build

# Output: dist/
# Deploy ke: https://admin.trustora.io
```

**Vite config (vite.config.js):**
```js
export default {
  plugins: [react()],
  base: '/',
  build: { outDir: 'dist' }
}
```

---

## 5. Deploy Customer Portal (React)

```bash
cd customer-portal
npm install
npm run build
# Deploy ke: https://portal.trustora.io
```

---

## 6. Deploy API (PHP)

**Struktur folder server:**
```
/var/www/trustora/
├── api/
│   ├── auth.php          ← Customer auth API
│   └── v2/
│       └── license.php   ← License validation API
├── payment/
│   └── api.php           ← Payment & Duitku webhook
├── public/               ← React builds
│   ├── admin/            ← Super Admin Dashboard
│   └── portal/           ← Customer Portal
└── .env
```

---

## 7. Nginx Config

```nginx
server {
    listen 443 ssl http2;
    server_name trustora.io www.trustora.io portal.trustora.io admin.trustora.io;

    ssl_certificate /etc/letsencrypt/live/trustora.io/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/trustora.io/privkey.pem;

    root /var/www/trustora/public;

    # API endpoints
    location /api/ {
        try_files $uri $uri/ @php;
    }

    location @php {
        fastcgi_pass unix:/run/php/php8.1-fpm.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/trustora$fastcgi_script_name;
    }

    # Customer Portal (React SPA)
    location /portal/ {
        alias /var/www/trustora/public/portal/;
        try_files $uri $uri/ /portal/index.html;
    }

    # Admin Dashboard (React SPA)
    location /admin/ {
        alias /var/www/trustora/public/admin/;
        try_files $uri $uri/ /admin/index.html;
    }

    # Redirect root to portal
    location = / {
        return 301 /portal/;
    }
}

# HTTP redirect to HTTPS
server {
    listen 80;
    server_name trustora.io www.trustora.io portal.trustora.io admin.trustora.io;
    return 301 https://$host$request_uri;
}
```

---

## 8. Setup Duitku

1. Daftar merchant di [duitku.com](https://duitku.com)
2. Verifikasi akun & dokumen bisnis
3. Masuk ke **Dashboard → Settings → Merchant**
4. Copy **Merchant Code** dan **API Key**
5. Set **Callback URL**: `https://trustora.io/api/payment/callback`
6. Set **Return URL**: `https://trustora.io/portal/billing?status=success`

**Payment methods yang didukung:**
| Kode | Metode |
|------|--------|
| BT   | Transfer Bank |
| VA   | Virtual Account (BCA, Mandiri, BNI, dll) |
| Q    | QRIS |
| GP   | GoPay |
| OV   | OVO |
| DA   | DANA |
| CC   | Kartu Kredit/Debit |

---

## 9. Setup Fonnte (WhatsApp)

1. Daftar di [fonnte.com](https://fonnte.com)
2. Klik **Add Device** → scan QR dengan WhatsApp
3. Setelah connected, klik menu **Token**
4. Copy token → masukkan ke `.env` sebagai `FONNTE_TOKEN`

**Notifikasi yang dikirim otomatis:**
- ✅ Selamat datang saat register baru
- 🎉 Konfirmasi pembayaran + license key
- ⚠️ Peringatan expire 7, 3, dan 1 hari sebelumnya
- 🔐 Link reset password
- 🎫 Notifikasi tiket support ke admin

---

## 10. Setup Cron Jobs

Tambahkan ke crontab server (`crontab -e`):

```bash
# Kirim peringatan expire WA (setiap hari jam 9 pagi)
0 9 * * * php /var/www/trustora/payment/api.php cron_expire_warnings

# Auto-expire lisensi lewat tanggal (setiap jam)
0 * * * * php /var/www/trustora/payment/api.php cron_expire_licenses

# Bersihkan sessions expired (setiap hari tengah malam)
0 0 * * * mysql -u trustora -p trustora_saas -e "DELETE FROM ts_sessions WHERE expires_at < NOW();"
```

---

## 11. Alur Pembayaran (Flow)

```
Pelanggan pilih plan
        ↓
POST /api/payment/create
        ↓
Trustora buat invoice Duitku
        ↓
Pelanggan redirect ke Duitku payment page
        ↓
Pelanggan bayar (VA / QRIS / GoPay / dll)
        ↓
Duitku POST ke /api/payment/callback
        ↓
Trustora verifikasi signature MD5
        ↓
Update order status = "paid"
        ↓
Generate / extend license key
        ↓
Update ts_licenses status = "active"
        ↓
Kirim notifikasi WhatsApp (license key + panduan aktivasi)
        ↓
Pelanggan redirect ke portal (/portal/billing?status=success)
```

---

## 12. License Activation Flow (Plugin WP → Cloud)

```
Plugin WordPress publish artikel
        ↓
Cek license lokal (cache 24 jam)
        ↓
Jika cache expired: POST ke /api/v2/license/validate
        ↓
Cloud verifikasi HMAC-SHA256 signature
        ↓
Return: status, plan, limits
        ↓
Plugin update cache lokal
        ↓
Queue blast campaign
```

---

## 13. API Reference Lengkap

### Auth Endpoints

| Method | Endpoint | Auth | Keterangan |
|--------|----------|------|-----------|
| POST | `/api/auth/register` | — | Daftar pelanggan baru |
| POST | `/api/auth/login` | — | Login, return Bearer token |
| POST | `/api/auth/logout` | ✓ | Invalidate session |
| GET  | `/api/auth/me` | ✓ | Info user saat ini |
| POST | `/api/auth/forgot-password` | — | Kirim link reset via WA |
| POST | `/api/auth/reset-password` | — | Reset dengan token |
| GET  | `/api/auth/license` | ✓ | Info lisensi aktif |
| GET  | `/api/auth/orders` | ✓ | Riwayat pesanan |
| PATCH| `/api/auth/profile` | ✓ | Update profil |
| POST | `/api/auth/ticket` | ✓ | Buat tiket support |
| GET  | `/api/auth/tickets` | ✓ | List tiket saya |

### Payment Endpoints

| Method | Endpoint | Auth | Keterangan |
|--------|----------|------|-----------|
| POST | `/api/payment/create` | ✓ | Buat invoice Duitku |
| POST | `/api/payment/callback` | Duitku sig | Webhook otomatis |
| GET  | `/api/payment/status` | ✓ | Cek status pembayaran |
| POST | `/api/payment/notify-wa` | Admin | Manual kirim notif WA |

### License Endpoints (untuk WordPress plugin)

| Method | Endpoint | Auth | Keterangan |
|--------|----------|------|-----------|
| POST | `/api/v2/license/activate` | HMAC | Aktivasi dari plugin |
| POST | `/api/v2/license/validate` | HMAC | Heartbeat harian |
| POST | `/api/v2/license/deactivate` | HMAC | Deactivate domain |

---

## 14. Security Checklist

- [x] HTTPS wajib (SSL/TLS)
- [x] Duitku signature verification (MD5)
- [x] HMAC-SHA256 untuk license API
- [x] Password hashing dengan bcrypt
- [x] Session token 64-char hex
- [x] SQL injection prevention (PDO prepared statements)
- [x] Rate limiting (implementasi via Nginx)
- [x] CORS headers dikonfigurasi
- [x] `.env` tidak di-commit ke git (add ke `.gitignore`)
- [x] DB credentials tidak hardcoded

---

## 15. Harga & Pricing (IDR)

| Plan | Bulanan | Tahunan | Lifetime |
|------|---------|---------|---------|
| Starter | Rp 149.000 | Rp 1.490.000 | Rp 2.990.000 |
| Pro | Rp 299.000 | Rp 2.990.000 | Rp 5.990.000 |
| Agency | Rp 799.000 | Rp 7.990.000 | Rp 14.990.000 |
| Enterprise | Rp 1.999.000 | Rp 19.990.000 | Rp 39.990.000 |

*Semua harga belum termasuk PPN 11%*

---

## 16. Tech Stack

| Komponen | Teknologi |
|----------|-----------|
| Super Admin UI | React 18 + Recharts + Tailwind CSS |
| Customer Portal | React 18 + Recharts + Tailwind CSS |
| Backend API | PHP 8.1 (vanilla, no framework) |
| Database | MySQL 8.0 |
| Payment | Duitku Payment Gateway |
| WhatsApp | Fonnte API |
| WordPress Plugin | PHP 7.4+ OOP |
| Web Server | Nginx + PHP-FPM |
| SSL | Let's Encrypt |

---

**© 2025 Trustora.io — All Rights Reserved**
