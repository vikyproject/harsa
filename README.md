# Harsa Event Organizer

Aplikasi web terpusat untuk mengelola penyelenggaraan acara organisasi — mulai dari perencanaan event, panitia, keuangan, sponsor, turnamen, dokumentasi SOP, hingga penilaian risiko — dilengkapi pencarian pengetahuan (knowledge base) berbasis AI.

![Laravel](https://img.shields.io/badge/Laravel-13.x-FF2D20?logo=laravel&logoColor=white)
![PHP](https://img.shields.io/badge/PHP-8.3-777BB4?logo=php&logoColor=white)
![Vue](https://img.shields.io/badge/Vue-3.5-4FC08D?logo=vue.js&logoColor=white)
![Vite](https://img.shields.io/badge/Vite-8.x-646CFF?logo=vite&logoColor=white)
![Tailwind CSS](https://img.shields.io/badge/Tailwind_CSS-4.x-06B6D4?logo=tailwindcss&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-8.0-4479A1?logo=mysql&logoColor=white)
![Docker](https://img.shields.io/badge/Docker_Compose-ready-2496ED?logo=docker&logoColor=white)

---

## Daftar Isi

- [Tentang Proyek](#tentang-proyek)
- [Fitur Utama](#fitur-utama)
- [Teknologi](#teknologi)
- [Struktur Repositori](#struktur-repositori)
- [Peran dan Hak Akses](#peran-dan-hak-akses)
- [Menjalankan Proyek dengan Docker](#menjalankan-proyek-dengan-docker)
- [Menjalankan Proyek Tanpa Docker](#menjalankan-proyek-tanpa-docker)
- [Konfigurasi Environment](#konfigurasi-environment)
- [Ringkasan API](#ringkasan-api)
- [Fitur AI (Google Gemini)](#fitur-ai-google-gemini)
- [Pengujian dan Kualitas Kode](#pengujian-dan-kualitas-kode)
- [Deployment](#deployment)
- [Keamanan](#keamanan)
- [Kontribusi](#kontribusi)
- [Referensi](#referensi)

---

## Tentang Proyek

**Harsa Event Organizer** adalah sistem manajemen acara untuk organisasi (khususnya organisasi mahasiswa) yang menyatukan seluruh proses pengelolaan event dalam satu platform.

- **Backend**: REST API berbasis **Laravel 13** (PHP 8.3) dengan autentikasi token **Laravel Sanctum**.
- **Frontend**: Single Page Application berbasis **Vue 3**, **Vite**, **Pinia**, dan **Tailwind CSS 4**.
- **Database**: **MySQL 8.0** (`utf8mb4` / `utf8mb4_unicode_ci`).
- **AI**: integrasi **Google Gemini** untuk embedding dokumen, tanya-jawab knowledge base, dan analisis risiko.
- **Struktur repo**: monorepo (`backend/`, `frontend/`, `nginx/`, file Docker Compose).

Sistem bersifat **single-organization** (satu organisasi dalam satu instalasi) dan **event-centric** — panitia, anggaran, sponsor, turnamen, serta risiko terhubung ke event tertentu.

---

## Fitur Utama

### Autentikasi dan Akun
- Login/logout berbasis token Sanctum, profil pengguna, dan ubah kata sandi.
- Akun nonaktif (`is_active = false`) tidak dapat mengakses API.
- Pembatasan percobaan login (throttle 10 permintaan/menit) dan pembatasan laju pada endpoint tertentu.

### Event dan Panitia
- CRUD event dengan status: `draft`, `berjalan`, `selesai`, `dibatalkan`.
- Penghapusan lunak (*soft delete*) untuk event.
- Manajemen panitia per event beserta jabatan: `ketua`, `koordinator`, `sekretaris`, `bendahara`, `anggota`.

### Keuangan Event
- Kategori anggaran (*budget*) per event.
- Pencatatan transaksi pemasukan/pengeluaran, unggah bukti transaksi, alur status transaksi, dan riwayat log transaksi.
- Ringkasan keuangan per event (*financial summary*).

### Sponsor
- Master data sponsor (lintas event).
- Kesepakatan sponsor (*sponsorship*) per event beserta paket, nilai, dan status kesepakatan.

### Turnamen
- Manajemen turnamen per event dan tim peserta.
- Impor tim massal melalui template (PHP Spreadsheet).
- Pembuatan dan reset bagan sistem gugur (*single elimination*), pengaturan status, hasil, dan jadwal pertandingan.

### Dokumentasi dan Knowledge Base
- Manajemen dokumen/SOP dengan level akses, riwayat versi, dan unduhan.
- Indeks dokumen otomatis/terpilih menjadi potongan teks + embedding untuk pencarian semantik.
- Tanya-jawab AI (`knowledge/ask`) dengan konteks dari dokumen yang terindeks.

### Risiko
- CRUD risiko per event dengan penilaian kemungkinan dan dampak.
- *Insight* risiko berbasis aturan (rule-based).
- Analisis risiko berbasis AI (dibatasi 20 permintaan/menit).

### Dashboard, Analitik, dan Operasional
- Dashboard ringkas dan analitik lintas event maupun per event.
- Pencarian global dan notifikasi.
- Log aktivitas pengguna dengan filter dan ekspor.
- Pengelolaan organisasi (profil dan logo) serta pengelolaan pengguna oleh Admin.

---

## Teknologi

| Lapisan | Teknologi |
|---|---|
| Bahasa | PHP 8.3, JavaScript (ES Modules) |
| Backend | Laravel 13, Laravel Sanctum 4 |
| Frontend | Vue 3.5, Vue Router 5, Pinia 4, Axios |
| Styling & Build | Tailwind CSS 4, Vite 8 |
| Database | MySQL 8.0 |
| AI | Google Gemini API (embedding & text generation) |
| Pengolahan Berkas | `phpoffice/phpspreadsheet`, `smalot/pdfparser` |
| Pengujian & Kualitas | PHPUnit 12, Laravel Pint, Laravel Pail |
| Infrastruktur | Docker, Docker Compose, Nginx, Caddy |

---

## Struktur Repositori

```text
Harsa-event-organizer/
├── backend/                    # API Laravel 13
│   ├── app/
│   │   ├── Http/               # Controller, Request, Resource, Middleware
│   │   ├── Models/             # Model Eloquent
│   │   ├── Policies/           # Otorisasi
│   │   ├── Services/           # Logika bisnis (Analytics, RiskInsights, Gemini, Knowledge, dll.)
│   │   └── ...
│   ├── config/                 # Konfigurasi (gemini, knowledge, risk, security, activity, ...)
│   ├── database/
│   │   ├── migrations/         # Skema database
│   │   ├── seeders/            # OrganizationSeeder, AdminSeeder
│   │   └── factories/
│   ├── deploy/                 # Caddyfile, template env compose, konfigurasi MySQL (Docker)
│   ├── docker/                 # Konfigurasi PHP/Nginx untuk image produksi
│   ├── routes/
│   │   └── api.php             # Seluruh endpoint /api/v1
│   ├── tests/                  # Feature & Unit test (PHPUnit)
│   ├── Dockerfile              # Image pengembangan
│   ├── Dockerfile.prod         # Image produksi (app + web)
│   ├── Dockerfile.render       # Image untuk Render
│   └── render.yaml             # Blueprint deploy Render
├── frontend/                   # SPA Vue 3 + Vite
│   ├── src/
│   │   ├── api/                # Klien HTTP per modul
│   │   ├── components/         # Komponen Vue
│   │   ├── composables/
│   │   ├── layouts/
│   │   ├── router/
│   │   ├── stores/             # Pinia
│   │   ├── utils/
│   │   └── views/              # Halaman (event/, Dashboard, Events, Sponsors, ...)
│   ├── vercel.json             # Konfigurasi deploy Vercel
│   └── vite.config.js          # Proxy /api ke backend
├── nginx/
│   └── default.conf            # Reverse proxy Nginx (pengembangan)
├── docker-compose.yml          # Stack pengembangan (app, nginx, db, queue, scheduler)
├── docker-compose.prod.yml     # Stack produksi (app, web, db, queue, scheduler, caddy)
└── .gitignore
```

---

## Peran dan Hak Akses

### Role Global
| Role | Kode | Keterangan |
|---|---|---|
| Admin | `admin` | Akses penuh, termasuk manajemen pengguna, organisasi, dan log aktivitas |
| Anggota | `anggota` | Akses terbatas pada event yang diikuti sebagai panitia |

### Jabatan pada Event
`ketua`, `koordinator`, `sekretaris`, `bendahara`, `anggota`.

Otorisasi diperiksa melalui **Policies** Laravel (antara lain `EventPolicy`, `SponsorPolicy`, `DocumentPolicy`). Ringkasan hak akses:

- **Event**: panitia dapat melihat event yang diikuti; pengelolaan mengikuti `EventPolicy`.
- **Keuangan (budget)**: dapat dilihat panitia event; dikelola Admin dan bendahara.
- **Transaksi**: dicatat bendahara atau Admin; status diputuskan ketua, koordinator, atau Admin.
- **Risiko**: dapat dilihat panitia event; dikelola Admin, ketua, dan koordinator.
- **Turnamen dan tim**: dapat dilihat panitia event; dikelola Admin, ketua, koordinator, dan sekretaris.
- **Dokumen**: mengikuti tingkat akses dokumen (`DocumentPolicy`).
- **Organisasi, pengguna, log aktivitas**: khusus Admin.

---

## Menjalankan Proyek dengan Docker

Cara ini paling disarankan untuk pengembangan lokal karena menjalankan backend, database, antrean (*queue*), dan penjadwal (*scheduler*) sekaligus.

### Prasyarat
- [Docker Desktop](https://www.docker.com/products/docker-desktop/) dengan Docker Compose v2 (`docker compose`).
- Git.
- Node.js 20.19+ atau 22.12+ dan npm (untuk menjalankan frontend).
- Port `8080` (Nginx), `3308` (MySQL), dan `5173` (Vite) tersedia.

### Langkah

1. **Clone repositori**

   ```powershell
   git clone https://github.com/vikyproject/harsa.git
   cd harsa
   ```

2. **Siapkan environment backend**

   ```powershell
   Copy-Item backend\.env.example backend\.env
   ```

   Buka `backend/.env`, lalu sesuaikan minimal nilai berikut:

   ```dotenv
   APP_DEBUG=true
   APP_URL=http://localhost:8080

   LOG_CHANNEL=stack
   LOG_STACK=single
   LOG_LEVEL=debug

   DB_CONNECTION=mysql
   DB_HOST=db
   DB_PORT=3306
   DB_DATABASE=harsa_event_organizer
   DB_USERNAME=harsa_user
   DB_PASSWORD=harsa_pass

   CACHE_STORE=file
   QUEUE_CONNECTION=database
   FILESYSTEM_DISK=local

   ADMIN_NAME="Admin Organisasi"
   ADMIN_EMAIL=admin@kampus.test
   ADMIN_PASSWORD=<isi-dengan-kata-sandi-kuat>
   ```

   > Nilai `DB_*` di atas mengikuti layanan `db` pada `docker-compose.yml` (kredensial pengembangan lokal).
   > Jangan pernah memakai kredensial ini di produksi. Pastikan `QUEUE_CONNECTION` hanya diisi satu kali (`database`) bila terdapat baris ganda.
   > `GEMINI_API_KEY` boleh dikosongkan bila belum membutuhkan fitur AI.

3. **Instal dependensi backend dan generate application key**

   ```powershell
   docker compose build
   docker compose run --rm app composer install
   docker compose run --rm app php artisan key:generate
   ```

   > Jika Composer dan PHP 8.3 tersedia di komputer, `composer install` dan `php artisan key:generate` juga bisa dijalankan langsung dari folder `backend`.

4. **Jalankan seluruh layanan**

   ```powershell
   docker compose up -d
   ```

   Layanan yang berjalan: `app` (PHP-FPM), `nginx` (port 8080), `db` (MySQL 8, port host 3308), `queue` (worker antrean), dan `scheduler`.

5. **Migrasi dan data awal**

   ```powershell
   docker compose exec app php artisan migrate --seed
   docker compose exec app php artisan storage:link
   ```

   Seeder akan membuat data organisasi awal serta akun Admin dari `ADMIN_EMAIL` dan `ADMIN_PASSWORD`.

6. **Jalankan frontend**

   ```powershell
   cd frontend
   npm install
   npm run dev
   ```

   Buka `http://localhost:5173`. Permintaan ke `/api` otomatis diproksikan Vite ke `http://localhost:8080`.

### Ringkasan Alamat Lokal
| Layanan | Alamat |
|---|---|
| Frontend (Vite) | `http://localhost:5173` |
| Backend / API (Nginx) | `http://localhost:8080` |
| Base URL API | `http://localhost:8080/api/v1` |
| Health check Laravel | `http://localhost:8080/up` |
| MySQL (host) | `localhost:3308` |

Perintah Docker yang sering dipakai:

```powershell
docker compose ps                  # status layanan
docker compose logs -f app         # log backend
docker compose exec app php artisan migrate
docker compose down                # hentikan layanan
docker compose down -v             # hentikan dan hapus volume data (hati-hati!)
```

---

## Menjalankan Proyek Tanpa Docker

### Prasyarat
- PHP 8.3+ dengan ekstensi: `pdo_mysql`, `mbstring`, `bcmath`, `gd`, `zip`, `exif`, `pcntl`, `xml`, `ctype`, `fileinfo`, `openssl`, `tokenizer`, `curl`.
- Composer 2.x.
- MySQL 8.0.
- Node.js 20.19+ atau 22.12+ dan npm.

### Backend

```powershell
cd backend
composer install
Copy-Item .env.example .env
```

Sesuaikan `.env` (minimal `APP_DEBUG=true`, `APP_KEY` akan dibuat otomatis, `LOG_*`, `DB_CONNECTION=mysql`, `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`, `CACHE_STORE=file`, `QUEUE_CONNECTION=database`, `FILESYSTEM_DISK=local`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`).

Buat database `harsa_event_organizer` dengan charset `utf8mb4` dan collation `utf8mb4_unicode_ci`, lalu:

```powershell
php artisan key:generate
php artisan migrate --seed
php artisan storage:link
php artisan serve --port=8080
```

Di terminal terpisah, jalankan proses latar belakang (dibutuhkan untuk antrean/indeks AI dan tugas terjadwal):

```powershell
cd backend
php artisan queue:work
```

```powershell
cd backend
php artisan schedule:work
```

### Frontend

```powershell
cd frontend
npm install
npm run dev
```

Vite memproksikan `/api` ke `http://localhost:8080` (sesuai `php artisan serve --port=8080` di atas). Jika backend berjalan di port lain:

```powershell
$env:VITE_PROXY_TARGET="http://localhost:8000"
npm run dev
```

> Tidak perlu membuat `frontend/.env` untuk pengembangan lokal. `VITE_API_BASE_URL` hanya diisi saat build produksi (mengarah ke URL backend).

---

## Konfigurasi Environment

### Backend (`backend/.env`)

| Variabel | Keterangan |
|---|---|
| `APP_NAME`, `APP_ENV`, `APP_DEBUG`, `APP_URL` | Konfigurasi dasar aplikasi |
| `APP_KEY` | Application key (hasil `php artisan key:generate`, rahasia) |
| `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Koneksi database |
| `LOG_CHANNEL`, `LOG_STACK`, `LOG_LEVEL` | Konfigurasi logging |
| `SESSION_DRIVER`, `CACHE_STORE`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK` | Driver sesi, cache, antrean, penyimpanan |
| `ADMIN_NAME`, `ADMIN_EMAIL`, `ADMIN_PASSWORD` | Akun Admin awal untuk `AdminSeeder` (rahasia) |
| `GEMINI_API_KEY` | Kunci API Google Gemini (rahasia, hanya di server) |
| `GEMINI_EMBEDDING_MODEL`, `GEMINI_EMBEDDING_DIMENSIONS` | Model & dimensi embedding |
| `GEMINI_CHAT_MODEL`, `GEMINI_RISK_MODEL`, `GEMINI_TIMEOUT` | Model chat/analisis risiko & timeout |
| `RISK_AI_DAILY_LIMIT`, `RISK_AI_PER_MINUTE` | Batas pemakaian AI risiko |
| `KNOWLEDGE_*` | Pengaturan indeks & tanya-jawab knowledge base (auto index, batas token/permintaan, ambang kemiripan) |
| `ACTIVITY_LOG_ENABLED`, `ACTIVITY_LOG_RETENTION_DAYS` | Pengaturan log aktivitas |
| `SANCTUM_TOKEN_EXPIRATION`, `API_RATE_LIMIT_PER_MINUTE`, `CORS_ALLOWED_ORIGINS`, `TRUSTED_PROXIES`, `SECURITY_HSTS` | Pengaturan keamanan & API (lihat `config/security.php`, `config/cors.php`, `config/sanctum.php`) |

Daftar variabel lengkap (tanpa nilai rahasia) tersedia di `backend/.env.example`.

### Frontend

| Variabel | Keterangan |
|---|---|
| `VITE_API_BASE_URL` | Base URL API untuk build produksi, mis. `https://api.domainkamu.id/api/v1`. Jika kosong, klien memakai `/api/v1` (cocok untuk lokal dengan proxy Vite). |
| `VITE_PROXY_TARGET` | Tujuan proxy Vite saat `npm run dev` (default `http://localhost:8080`). |

Contoh tersedia di `frontend/.env.example`.

> **Penting:** Jangan pernah meng-commit file `.env` atau `.env.production` berisi kredensial asli. Keduanya sudah masuk `.gitignore`.

---

## Ringkasan API

- **Base URL**: `/api/v1` (lokal: `http://localhost:8080/api/v1`).
- **Autentikasi**: Laravel Sanctum. Ambil token dengan `POST /api/v1/auth/login`, lalu kirim header `Authorization: Bearer <token>` pada setiap permintaan.
- Seluruh endpoint selain login dilindungi middleware `auth:sanctum` dan `active`.
- Format respons sukses: `{ "data": ... }`; kesalahan validasi mengembalikan HTTP `422`.

| Modul | Endpoint Utama |
|---|---|
| Autentikasi | `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `PUT /auth/password` |
| Organisasi | `GET /organization`, `PUT /organization` (Admin), `POST /organization/logo` (Admin) |
| Event | `GET/POST /events`, `GET/PUT/DELETE /events/{event}`, `PATCH /events/{event}/status` |
| Panitia | `GET/POST /events/{event}/committee`, `PUT/DELETE /events/{event}/committee/{member}` |
| Sponsor | `GET/POST /sponsors`, `GET/PUT/DELETE /sponsors/{sponsor}`, `GET/POST /events/{event}/sponsorships`, `PUT/DELETE /sponsorships/{sponsorship}` |
| Anggaran | `GET/POST /events/{event}/budgets`, `PUT/DELETE /budgets/{budget}`, `GET /events/{event}/financial-summary` |
| Transaksi | `GET/POST /events/{event}/transactions`, `GET/PUT/DELETE /transactions/{transaction}`, `PATCH /transactions/{transaction}/status`, `GET /transactions/{transaction}/logs`, `POST/PUT/DELETE /transactions/{transaction}/proof` |
| Risiko | `GET/POST /events/{event}/risks`, `PUT/DELETE /risks/{risk}`, `GET /events/{event}/risks/insights`, `GET/POST /events/{event}/risks/analysis` |
| Turnamen | `GET/POST /events/{event}/tournaments`, `GET/PUT/DELETE /tournaments/{tournament}`, `POST /tournaments/{tournament}/teams`, `PUT/DELETE /teams/{team}`, `GET /tournaments/{tournament}/teams/template`, `POST /tournaments/{tournament}/teams/import`, `GET/POST/DELETE /tournaments/{tournament}/bracket`, `PATCH /matches/{match}/status`, `PUT /matches/{match}/result`, `PUT /matches/{match}/schedule` |
| Dokumen | `GET/POST /documents`, `GET/PUT/DELETE /documents/{document}`, `GET /documents/{document}/download`, `GET/POST /documents/{document}/versions`, `GET /documents/{document}/versions/{version}/download`, `POST /documents/index-all`, `POST /documents/{document}/index` |
| Knowledge Base | `GET /knowledge/status`, `POST /knowledge/ask` |
| Dashboard & Analitik | `GET /dashboard`, `GET /analytics/overview`, `GET /analytics/events/{event}`, `GET /search`, `GET /notifications` |
| Log Aktivitas | `GET /logs`, `GET /logs/filters`, `GET /logs/export` |
| Pengguna | `GET /users/options`, `GET/POST/PUT /users`, `PATCH /users/{user}/status` (Admin) |

Daftar rute lengkap dapat dilihat di `backend/routes/api.php` atau melalui `php artisan route:list --path=api`.

---

## Fitur AI (Google Gemini)

Integrasi Gemini berada di backend (`app/Services/Gemini` dan `app/Services/Knowledge`, `app/Services/RiskAi`):

1. **Indeks dokumen** — dokumen dipecah menjadi *chunk* dan diubah menjadi embedding, lalu disimpan di `document_chunks`.
2. **Tanya-jawab knowledge base** — pertanyaan pengguna dijawab menggunakan potongan dokumen paling relevan sebagai konteks.
3. **Analisis risiko** — AI membantu menganalisis risiko event dengan batas pemakaian harian dan per menit.
4. **Insight risiko rule-based** — tetap tersedia tanpa AI melalui `GET /events/{event}/risks/insights`.

Untuk mengaktifkan fitur AI:
- Isi `GEMINI_API_KEY` pada `backend/.env`.
- Pastikan koneksi internet tersedia dan `queue` worker berjalan (indeks dokumen dapat diproses lewat antrean).
- Sesuaikan `GEMINI_*`, `KNOWLEDGE_*`, dan `RISK_AI_*` bila diperlukan.

Kunci API hanya disimpan di server dan dikirim melalui header `x-goog-api-key`; jangan pernah menaruhnya di frontend atau repositori.

---

## Pengujian dan Kualitas Kode

```powershell
cd backend
php artisan test          # menjalankan feature & unit test (PHPUnit 12)
vendor\bin\pint          # merapikan format kode (Laravel Pint)
```

Frontend belum memiliki test runner konfigurasi; lakukan verifikasi build dengan:

```powershell
cd frontend
npm run build
npm run preview
```

---

## Deployment

### Frontend ke Vercel
- Root directory: `frontend` (konfigurasi `vercel.json`, framework Vite, output `dist`).
- Atur environment variable `VITE_API_BASE_URL` ke base URL backend produksi, mis. `https://api.domainkamu.id/api/v1`.
- Pastikan origin frontend diizinkan di `CORS_ALLOWED_ORIGINS` pada backend.

### Backend dengan Docker Compose Produksi
- Gunakan `docker-compose.prod.yml` (layanan `app`, `web`, `db`, `queue`, `scheduler`, `caddy` dengan HTTPS otomatis).
- Siapkan:
  - `backend/.env.production` (variabel aplikasi: `APP_KEY`, `APP_URL`, `GEMINI_API_KEY`, `CORS_ALLOWED_ORIGINS`, dll.).
  - File `.env` untuk variabel Compose: `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `API_DOMAIN`, `ACME_EMAIL` (lihat contoh di `backend/deploy/compose.env.example`).
- Frontend dibangun terpisah (`npm run build`) dan dapat dilayani dari Vercel atau web server statis.

### Backend ke Render
- Blueprint `backend/render.yaml` mendefinisikan layanan web Docker `harsa-api` dan layanan MySQL privat `harsa-db` dengan disk persisten.
- Gunakan root directory `backend` saat membuat Blueprint di Render, lalu isi variabel bertanda `sync: false` (`APP_KEY`, `APP_URL`, `CORS_ALLOWED_ORIGINS`, `GEMINI_API_KEY`, `ADMIN_EMAIL`, `ADMIN_PASSWORD`).

---

## Keamanan

- Jangan meng-commit `.env`, kunci API, token, atau kata sandi. Gunakan `.env.example` sebagai template.
- Ganti kata sandi Admin awal setelah login pertama.
- Di produksi, set `APP_ENV=production` dan `APP_DEBUG=false`.
- Batasi `CORS_ALLOWED_ORIGINS` hanya ke domain frontend.
- Token Sanctum, rate limit API, middleware `active` dan `admin`, serta security headers diatur melalui konfigurasi di `backend/config/security.php` dan `backend/config/sanctum.php`.
- Kata sandi di-hash menggunakan bcrypt (12 rounds).

---

## Kontribusi

1. Buat branch fitur: `git checkout -b feat/nama-fitur`.
2. Lakukan perubahan dan uji secara lokal.
3. Commit dengan pesan yang jelas (disarankan format [Conventional Commits](https://www.conventionalcommits.org/)): `feat: ...`, `fix: ...`, `chore: ...`, `docs: ...`.
4. Push branch dan buat Pull Request.

Jangan sertakan file `.env`, `vendor/`, `node_modules/`, `dist/`, atau berkas lokal lain yang sudah diabaikan `.gitignore`.

---

## Referensi

- [Laravel 13 Documentation](https://laravel.com/docs/13.x)
- [Laravel Sanctum](https://laravel.com/docs/13.x/sanctum)
- [Vue 3 Documentation](https://vuejs.org/guide/)
- [Vite Documentation](https://vite.dev/guide/)
- [Tailwind CSS Documentation](https://tailwindcss.com/docs)
- [Pinia Documentation](https://pinia.vuejs.org/)
- [Google Gemini API](https://ai.google.dev/gemini-api/docs)
- [Docker Compose](https://docs.docker.com/compose/)
- [MySQL 8.0 Reference Manual](https://dev.mysql.com/doc/refman/8.0/en/)
