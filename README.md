# Budgetin Backend

Backend REST API untuk aplikasi **Budgetin** — aplikasi pengelolaan keuangan pribadi (transaksi, anggaran, tabungan, wishlist, dan notifikasi). Dibangun dengan **Laravel 13** dan menggunakan **Laravel Reverb** untuk notifikasi real-time melalui WebSocket.

## Daftar Isi

- [Teknologi](#teknologi)
- [Prasyarat](#prasyarat)
- [Instalasi](#instalasi)
- [Konfigurasi Environment](#konfigurasi-environment)
- [Konfigurasi Laravel Reverb](#konfigurasi-laravel-reverb)
- [Menjalankan Aplikasi](#menjalankan-aplikasi)
- [Struktur Folder](#struktur-folder)
- [Alur Request (Arsitektur)](#alur-request-arsitektur)
- [Testing & Code Quality](#testing--code-quality)
- [Dokumentasi API](#dokumentasi-api)

---

## Teknologi

| Komponen | Keterangan |
|---|---|
| PHP | `^8.3` |
| Framework | Laravel `^13` |
| Database | MySQL |
| Autentikasi API | JWT (`php-open-source-saver/jwt-auth`) + refresh token via cookie |
| Login Google | `google/apiclient` |
| Real-time | Laravel Reverb (WebSocket, protokol Pusher) |
| Push notification | Firebase Cloud Messaging (`laravel-notification-channels/fcm`) |
| Queue | Driver `database` |
| Dokumentasi API | Swagger (`darkaonline/l5-swagger`) |
| Frontend bawaan | Inertia + React (sisa starter kit, hanya halaman welcome) |

## Prasyarat

Pastikan perangkat sudah terpasang:

- PHP **8.3** atau lebih baru, dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `curl`, `fileinfo`
- [Composer](https://getcomposer.org/) 2.x
- MySQL 8 / MariaDB 10.6+
- Node.js 20+ dan npm (untuk build aset frontend bawaan)
- Git

---

## Instalasi

### 1. Clone repositori

```bash
git clone https://github.com/Cuanara/Budgetin-Backend.git
cd Budgetin-Backend
```

### 2. Install dependency PHP

```bash
composer install
```

### 3. Salin file environment dan generate key aplikasi

```bash
cp .env.example .env
php artisan key:generate
```

### 4. Generate JWT secret

```bash
php artisan jwt:secret
```

Perintah ini mengisi `JWT_SECRET` di file `.env`.

### 5. Buat database

Buat database kosong di MySQL, lalu sesuaikan `.env`:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=budgetin
DB_USERNAME=root
DB_PASSWORD=
```

### 6. Install dependency frontend dan build aset

```bash
npm install
npm run build
```

### 7. (Opsional) Buat symbolic link storage

```bash
php artisan storage:link
```

> **Cara cepat:** langkah 2, 3, dan 7 bisa dijalankan sekaligus dengan `composer run setup`. `JWT_SECRET`, konfigurasi database, dan Reverb tetap perlu diatur manual.

---

## Konfigurasi Environment

Berikut variabel `.env` yang penting selain database:

### Aplikasi

```env
APP_NAME=Budgetin
APP_ENV=local
APP_DEBUG=true
APP_URL=http://localhost:8000
```

### Queue, Cache, dan Session

Notifikasi (`app/Notifications`) mengimplementasikan `ShouldQueue`, sehingga **queue worker wajib berjalan** agar notifikasi database, broadcast (Reverb), dan FCM terkirim.

```env
QUEUE_CONNECTION=database
CACHE_STORE=database
SESSION_DRIVER=database
```

### Mail (OTP verifikasi email & reset password)

Untuk development, `MAIL_MAILER=log` akan menulis email ke `storage/logs/laravel.log`. Untuk mengirim email sungguhan, gunakan SMTP:

```env
MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=email@anda.com
MAIL_PASSWORD=app-password
MAIL_SCHEME=null
MAIL_FROM_ADDRESS="no-reply@budgetin.app"
MAIL_FROM_NAME="${APP_NAME}"
```

### OTP

```env
OTP_LENGTH=6            # jumlah digit
OTP_EXPIRES_IN=10       # masa berlaku (menit)
OTP_MAX_ATTEMPTS=5      # maksimal percobaan salah
OTP_RESEND_COOLDOWN=60  # jeda kirim ulang (detik)
```

### JWT & Login Google

```env
JWT_SECRET=            # diisi oleh `php artisan jwt:secret`
GOOGLE_CLIENT_ID=      # OAuth Client ID dari Google Cloud Console
```

### Firebase Cloud Messaging (push notification)

1. Buka Firebase Console → **Project Settings → Service accounts → Generate new private key**.
2. Simpan file JSON ke `storage/app/firebase/service-account.json` (folder ini sudah di-ignore oleh Git, **jangan di-commit**).
3. Pastikan `.env`:

```env
FIREBASE_CREDENTIALS=storage/app/firebase/service-account.json
```

FCM hanya dipakai jika user sudah mendaftarkan token perangkat melalui `POST /api/users/token-device`.

---

## Konfigurasi Laravel Reverb

Reverb adalah server WebSocket first-party Laravel. Di proyek ini Reverb dipakai untuk mengirim **notifikasi real-time** ke user (misalnya transaksi berhasil dan masa tunda wishlist berakhir). Package `laravel/reverb` serta file `config/reverb.php` dan `config/broadcasting.php` sudah tersedia, jadi **tidak perlu menjalankan `php artisan install:broadcasting` lagi**.

### 1. Aktifkan broadcaster Reverb

```env
BROADCAST_CONNECTION=reverb
```

### 2. Isi kredensial aplikasi Reverb

`REVERB_APP_ID`, `REVERB_APP_KEY`, dan `REVERB_APP_SECRET` bebas diisi, asalkan sama antara server Reverb dan aplikasi Laravel (keduanya membaca `.env` yang sama). Contoh membuat nilai acak:

```bash
php -r "echo 'REVERB_APP_ID='.random_int(100000, 999999).PHP_EOL;"
php -r "echo 'REVERB_APP_KEY='.bin2hex(random_bytes(10)).PHP_EOL;"
php -r "echo 'REVERB_APP_SECRET='.bin2hex(random_bytes(10)).PHP_EOL;"
```

Lalu salin hasilnya ke `.env`:

```env
REVERB_APP_ID=123456
REVERB_APP_KEY=isi-app-key
REVERB_APP_SECRET=isi-app-secret
REVERB_HOST="localhost"
REVERB_PORT=8080
REVERB_SCHEME=http

VITE_REVERB_APP_KEY="${REVERB_APP_KEY}"
VITE_REVERB_HOST="${REVERB_HOST}"
VITE_REVERB_PORT="${REVERB_PORT}"
VITE_REVERB_SCHEME="${REVERB_SCHEME}"
```

> **Penting:** `REVERB_APP_KEY` boleh dibagikan ke aplikasi client (frontend/mobile), sedangkan `REVERB_APP_SECRET` **hanya untuk server** dan tidak boleh disebarkan.

### 3. Perbedaan `REVERB_HOST` dan `REVERB_SERVER_HOST`

| Variabel | Fungsi | Default |
|---|---|---|
| `REVERB_SERVER_HOST` | Alamat yang di-*bind* oleh proses server Reverb | `0.0.0.0` |
| `REVERB_SERVER_PORT` | Port yang didengarkan proses server Reverb | `8080` |
| `REVERB_HOST` | Host publik yang dipakai Laravel & client untuk menghubungi Reverb | `localhost` |
| `REVERB_PORT` | Port publik Reverb (di production biasanya `443` lewat reverse proxy) | `8080` |
| `REVERB_SCHEME` | `http` (lokal) atau `https` (production) | `http` |

Di lokal, cukup biarkan nilai default. Di production, Reverb biasanya tetap berjalan di `0.0.0.0:8080`, sementara `REVERB_HOST`/`REVERB_PORT`/`REVERB_SCHEME` diisi dengan domain publik (contoh `ws.budgetin.app`, `443`, `https`).

### 4. Jalankan server Reverb

```bash
php artisan reverb:start
```

Opsi yang berguna:

```bash
php artisan reverb:start --debug               # tampilkan log koneksi & pesan
php artisan reverb:start --host=0.0.0.0 --port=8080
php artisan reverb:restart                     # restart setelah deploy / ubah kode
```

### 5. Jalankan queue worker

Karena notifikasi bersifat queued, event **tidak akan sampai ke Reverb** tanpa worker:

```bash
php artisan queue:work
```

### 6. Channel & otorisasi

Channel didefinisikan di `routes/channels.php`:

```php
Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (string) $user->id === (string) $id;
});
```

- Tipe channel: **private** → nama lengkap di sisi client `private-App.Models.User.{uuid_user}`.
- Endpoint otorisasi didaftarkan di `bootstrap/app.php` dengan prefix `api` dan middleware `auth:api`, sehingga URL-nya:

  ```
  POST {APP_URL}/api/broadcasting/auth
  Authorization: Bearer {access_token_jwt}
  ```

### 7. Format payload notifikasi

Setiap notifikasi diturunkan dari `App\Notifications\BaseNotification` dan dikirim ke tiga channel sekaligus: `database`, `broadcast` (Reverb), dan FCM (jika user punya token perangkat). Contoh payload yang diterima client lewat Reverb:

```json
{
  "id": "9d6c1f2e-...",
  "type": "transaction_succeed",
  "title": "Transaksi Berhasil Diterima",
  "message": "Penerimaan transaksi sebesar Rp50.000 berupa pengeluaran",
  "transaction_id": "..."
}
```

Nilai `type` yang tersedia saat ini:

| `type` | Class | Pemicu |
|---|---|---|
| `transaction_succeed` | `TransactionSucceed` | Transaksi baru berhasil disimpan |
| `wishlist_delay_ended` | `WishlistDelayEnded` | Masa tunda item wishlist berakhir (dijalankan scheduler) |
| `budget_rollover_reminder` | `BudgetRolloverReminder` | Awal bulan saat masih ada sisa budget bulan sebelumnya (dijalankan scheduler) |

### 8. Contoh koneksi dari client (Laravel Echo)

```bash
npm install laravel-echo pusher-js
```

```js
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

const echo = new Echo({
  broadcaster: 'reverb',
  key: import.meta.env.VITE_REVERB_APP_KEY,
  wsHost: import.meta.env.VITE_REVERB_HOST,
  wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
  wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
  forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'https') === 'https',
  enabledTransports: ['ws', 'wss'],
  authEndpoint: `${API_URL}/api/broadcasting/auth`,
  auth: {
    headers: { Authorization: `Bearer ${accessToken}` },
  },
});

echo.private(`App.Models.User.${userId}`).notification((notification) => {
  console.log(notification.type, notification.title, notification.message);
});
```

Untuk client non-JavaScript (misalnya Flutter/Android), gunakan library client **Pusher protocol** dengan URL WebSocket:

```
ws://{REVERB_HOST}:{REVERB_PORT}/app/{REVERB_APP_KEY}
```

dan arahkan otorisasi private channel ke `/api/broadcasting/auth` dengan header `Authorization: Bearer ...`.

### 9. Deploy Reverb di production

**Reverse proxy Nginx** (WebSocket di-proxy ke Reverb yang berjalan di port 8080):

```nginx
server {
    listen 443 ssl;
    server_name ws.budgetin.app;

    # ssl_certificate ...; ssl_certificate_key ...;

    location / {
        proxy_http_version 1.1;
        proxy_set_header Host $http_host;
        proxy_set_header Scheme $scheme;
        proxy_set_header SERVER_PORT $server_port;
        proxy_set_header REMOTE_ADDR $remote_addr;
        proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "Upgrade";

        proxy_pass http://127.0.0.1:8080;
    }
}
```

```env
REVERB_HOST="ws.budgetin.app"
REVERB_PORT=443
REVERB_SCHEME=https
```

**Supervisor** agar Reverb dan queue worker tetap hidup:

```ini
[program:budgetin-reverb]
command=php /var/www/budgetin-backend/artisan reverb:start
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/budgetin-backend/storage/logs/reverb.log
minfds=10000

[program:budgetin-queue]
command=php /var/www/budgetin-backend/artisan queue:work --sleep=3 --tries=3
autostart=true
autorestart=true
user=www-data
numprocs=1
redirect_stderr=true
stdout_logfile=/var/www/budgetin-backend/storage/logs/queue.log
```

Catatan tambahan:

- Jika koneksi banyak, naikkan batas file terbuka (`ulimit -n`) dan pertimbangkan memasang ekstensi PHP `ev`/`event`.
- Untuk menjalankan lebih dari satu server Reverb, aktifkan scaling via Redis: `REVERB_SCALING_ENABLED=true` beserta konfigurasi `REDIS_*`.
- `allowed_origins` di `config/reverb.php` saat ini `['*']`; batasi ke domain frontend di production.

### Troubleshooting Reverb

| Gejala | Kemungkinan penyebab |
|---|---|
| Client tidak menerima event | `queue:work` tidak berjalan, atau `BROADCAST_CONNECTION` bukan `reverb` |
| `403` saat subscribe private channel | Token JWT tidak dikirim/kedaluwarsa, atau ID channel bukan milik user login |
| `cURL error 7 / Connection refused` di log Laravel | Server Reverb mati atau `REVERB_HOST`/`REVERB_PORT` salah |
| Event terkirim tapi client tidak tersambung | `REVERB_APP_KEY` di client berbeda dengan di server |
| Perubahan `.env` tidak terbaca | Jalankan `php artisan config:clear` lalu restart Reverb & worker |

---

## Menjalankan Aplikasi

Untuk development, jalankan proses berikut di terminal terpisah:

```bash
# 1. HTTP server API
php artisan dev

# 2. Server WebSocket Reverb
php artisan reverb:start --debug

# 3. Queue worker (notifikasi database, broadcast, FCM)
php artisan queue:work

# 4. Scheduler (tugas terjadwal)
php artisan schedule:work
```

### Tugas terjadwal (`routes/console.php`)

| Command | Jadwal | Fungsi |
|---|---|---|
| `budget:check-rollover` | Tanggal 1 tiap bulan, 00:01 | Pengecekan rollover anggaran bulanan |
| `model:prune` | Harian | Menghapus data model yang dapat di-prune |
| `notify:wishlist-delay-ended` | Tiap jam, 08:00–20:00 WIB | Mengirim notifikasi masa tunda wishlist berakhir |
| `wishlists:prune-archived --days=30` | Harian, 01:00 WIB | Menghapus wishlist yang diarsip lebih dari 30 hari |

Di production, tambahkan cron berikut:

```cron
* * * * * cd /var/www/budgetin-backend && php artisan schedule:run >> /dev/null 2>&1
```

---

## Struktur Folder

```
Budgetin-Backend/
├── .github/workflows/      # CI: Laravel SOP Check pada setiap pull request
├── app/
│   ├── Console/Commands/   # Artisan command custom (notifikasi & prune wishlist)
│   ├── Exceptions/         # Exception domain (Auth, Budget, Transaction)
│   ├── Helpers/            # Helper umum (format response, context auth, cookie refresh token)
│   ├── Http/
│   │   ├── Controllers/Api/  # Controller REST API (tipis, hanya memanggil Service)
│   │   ├── Middleware/       # Middleware (bawaan starter kit Inertia)
│   │   ├── Requests/         # FormRequest: validasi input per endpoint
│   │   └── Resources/        # API Resource: transformasi format response JSON
│   ├── Listeners/          # Listener event (penanganan notifikasi gagal)
│   ├── Mail/               # Mailable (email OTP & reset password)
│   ├── Models/             # Model Eloquent
│   ├── Notifications/      # Notifikasi multi-channel (database, Reverb, FCM)
│   ├── Providers/          # Service provider (termasuk binding Repository)
│   ├── Repositories/       # Akses data / query Eloquent
│   │   └── Contracts/      # Interface repository
│   └── Services/           # Business logic
├── bootstrap/              # Bootstrap aplikasi: routing, middleware, broadcasting
├── config/                 # Konfigurasi (reverb, broadcasting, jwt, firebase, otp, l5-swagger, dll.)
├── database/
│   ├── factories/          # Factory untuk testing/seeding
│   ├── migrations/         # Skema database
│   └── seeders/            # Data awal
├── public/                 # Document root web server (index.php, aset publik)
├── resources/
│   ├── css/, js/           # Frontend bawaan starter kit (Inertia + React)
│   └── views/              # Blade: layout app, template email OTP, UI Swagger
├── routes/
│   ├── api.php             # Endpoint REST API (prefix /api)
│   ├── channels.php        # Definisi & otorisasi channel broadcast (Reverb)
│   ├── console.php         # Jadwal scheduler
│   └── web.php             # Route web (halaman welcome)
├── storage/
│   ├── api-docs/           # File OpenAPI hasil generate Swagger
│   ├── app/                # File aplikasi (termasuk firebase/service-account.json)
│   ├── framework/          # Cache, session, view terkompilasi
│   └── logs/               # Log aplikasi
├── tests/
│   ├── Feature/            # Feature test (wishlist, notifikasi delay)
│   └── Unit/               # Unit test (login Google)
├── .env.example            # Template environment
├── composer.json           # Dependency PHP & script composer
├── package.json            # Dependency frontend
├── phpstan.neon            # Konfigurasi static analysis (Larastan)
├── phpunit.xml             # Konfigurasi PHPUnit
└── pint.json               # Konfigurasi code style (Laravel Pint)
```

### Penjelasan folder utama di `app/`

| Folder | Tanggung jawab | Contoh |
|---|---|---|
| `Http/Controllers/Api` | Menerima request, memanggil Service, mengembalikan Resource. **Tidak boleh** berisi query Eloquent atau validasi manual. | `TransactionController` |
| `Http/Requests` | Validasi input menggunakan FormRequest (`rules()`, dan sebaiknya `messages()`). Dikelompokkan per fitur bila banyak. | `Auth/LoginRequest`, `Wishlist/StoreWishlistRequest` |
| `Http/Resources` | Menentukan bentuk JSON response yang dikirim ke client. | `TransactionResource`, `WishlistResource` |
| `Services` | Business logic: aturan bisnis, transaksi database, pemicu notifikasi. Turunan `BaseService`. | `TransactionService` memanggil `notify(new TransactionSucceed(...))` |
| `Repositories` | Satu-satunya tempat query Eloquent. Turunan `BaseRepository`. | `WishlistRepository` |
| `Repositories/Contracts` | Interface tiap repository; di-*bind* ke implementasinya di `RepositoryServiceProvider`. | `WishlistRepositoryInterface` |
| `Models` | Definisi tabel, relasi, cast, dan scope. | `User`, `Budget`, `SavingsGoal` |
| `Notifications` | Notifikasi berbasis `BaseNotification`: cukup override `type()`, `title()`, `message()`, `payload()`. | `WishlistDelayEnded` |
| `Exceptions` | Exception khusus domain agar error konsisten. | `BudgetException` |
| `Helpers` | Fungsi pendukung lintas fitur. | `ResponseHelper`, `RefreshTokenCookie` |
| `Console/Commands` | Artisan command yang dipanggil scheduler. | `NotifyEndedWishlistDelays` |

### Modul fitur

| Modul | Endpoint (prefix `/api`) |
|---|---|
| Autentikasi | `login`, `login-google`, `register`, `verify-otp`, `resend-otp`, `forgot-password`, `reset-password`, `refresh`, `logout`, `me` |
| User | `users/{id}` (update, delete), `users/token-device` |
| Transaksi | `transactions` (index, store) |
| Anggaran | `budgets`, `budgets/allocations`, `budgets/rollover/check`, `budgets/rollover/history`, `budgets/rollover` |
| Tabungan | `savings-goals`, `savings-goals/{id}/deposits` |
| Wishlist | `wishlists`, `wishlists/{id}/archive`, `unarchive`, `confirm-purchase` |
| Dashboard | `dashboard`, `dashboard/annual-expenses` |
| Notifikasi | `notifications`, `notifications/unread-count`, `read-all`, `{id}/read` |
| Pengaturan | `settings` |
| Broadcasting | `broadcasting/auth` (otorisasi channel Reverb) |

---

## Alur Request (Arsitektur)

Proyek ini menerapkan pola **Controller → Service → Repository**:

```
Client
  │  HTTP request (Bearer JWT)
  ▼
routes/api.php ──► Middleware (auth:api, throttle)
  ▼
FormRequest          ← validasi input
  ▼
Controller           ← tipis, hanya orkestrasi
  ▼
Service              ← business logic, trigger Notification
  ▼
Repository (Interface) ← query Eloquent
  ▼
Model ──► Database
  │
  ▼
API Resource ──► JSON response ke client

Notification (queued) ──► database | Reverb (WebSocket) | FCM
```

### Menambah fitur baru (checklist)

1. Buat migration dan Model di `app/Models`.
2. Buat interface di `app/Repositories/Contracts` dan implementasinya di `app/Repositories`.
3. Daftarkan binding di `app/Providers/RepositoryServiceProvider.php`.
4. Tulis business logic di `app/Services`.
5. Buat FormRequest di `app/Http/Requests` dan Resource di `app/Http/Resources`.
6. Buat Controller di `app/Http/Controllers/Api` yang hanya memanggil Service dan mengembalikan Resource.
7. Daftarkan route di `routes/api.php`.

Aturan ini diperiksa otomatis oleh workflow **Laravel SOP Check** (`.github/workflows/laravel-sop-check.yml`) pada setiap pull request, antara lain: Controller tidak boleh mengakses Repository/Eloquent secara langsung, tidak boleh memakai `Validator::`/`->validate()`, wajib memakai Service dan Resource, serta setiap FormRequest wajib punya `rules()`.

---

## Testing & Code Quality

Test menggunakan database MySQL terpisah bernama `budgetin_test` (lihat `phpunit.xml`), jadi buat dulu databasenya:

```bash
php artisan test          # menjalankan seluruh test
composer lint             # merapikan kode dengan Laravel Pint
composer lint:check       # cek code style tanpa mengubah file
composer types:check      # static analysis dengan PHPStan/Larastan
composer test             # lint:check + types:check + test
```

---

## Dokumentasi API

Dokumentasi Swagger tersedia setelah server berjalan di:

```
{APP_URL}/api/documentation
```

Untuk meng-generate ulang dokumentasi setelah mengubah anotasi:

```bash
php artisan l5-swagger:generate
```
