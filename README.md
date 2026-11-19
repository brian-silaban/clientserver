# 🎬 AniCine v2.3 — Anime Catalog, Soundtrack, Community Reviews, Legal Watch & Medan Cinema Guide

Platform web **Client-Server Full-Stack** yang menggabungkan katalog anime (**`db_anitrack`**), katalog **Soundtrack Anime (OST)**, **Rating & Ulasan Komunitas** (dengan sistem XP & Gelar), **Tautan Tonton Legal**, serta panduan **jadwal tayang bioskop Medan khusus film anime**.

Dibangun dengan standar keamanan dan manajemen basis data: **JWT + RBAC (`Guest`, `User`, `Admin`, `Admin Tester` *Read-Only*)**, **PostgreSQL Least Privilege & Row Level Security (RLS)**, **Audit Trigger JSONB**, **Transaksi ACID + Row Locking (`FOR UPDATE`) + Optimistic Locking (`version`)**, **Security Headers & Rate Limiting**, serta **Logical Backup & Verifikasi Database (`pg_dump -Fc` + SHA-256 + `pg_restore -l`)**.

---

## ✨ Fitur Utama

### 1. Pengunjung Publik (*Guest* — Tanpa Login)
- **Beranda & Pencarian Cepat:** Carousel anime trending, pencarian instan dari hero & navbar, anime yang sedang/akan tayang di bioskop Medan, serta navigasi langsung (*Beranda, Anime, Bioskop, Soundtrack, Tentang*).
- **Katalog Anime & Indeks A–Z (`/anime`):** Jelajahi ribuan judul anime (`db_anitrack`) dengan pencarian, indeks abjad A–Z, filter genre/tipe/tahun, sorting, dan paginasi.
- **Detail Anime Lengkap (`/anime/:id`):** Sinopsis Bahasa Indonesia, trailer resmi, daftar karakter & pengisi suara (*seiyuu*), soundtrack (OST), rekomendasi anime terkait, tombol **Tonton Secara Legal** (Crunchyroll, Netflix, Muse Indonesia, Bstation, iQIYI, dll.), jadwal bioskop Medan (jika sedang/akan tayang), serta ulasan komunitas dengan proteksi spoiler.
- **Anime di Bioskop Medan (`/bioskop`):** Integrasi *read-only* yang menyaring otomatis dan **hanya menampilkan film anime** berstatus *Now Showing* atau *Upcoming* lengkap dengan lokasi bioskop, studio, jam tayang, dan estimasi harga tiket.
- **Katalog Soundtrack Anime (`/soundtrack`):** Telusuri lagu *Opening, Ending, Theme Song, Insert Song, BGM,* hingga *OST* khusus anime lengkap dengan artis, komposer, dan detail kemunculannya.
- **Profil Publik Pengguna (`/u/:username`):** Lihat statistik tontonan, gelar/level, dan riwayat ulasan publik pengguna lain tanpa mengekspos data pribadi (email/tanggal lahir).
- **Tentang AniCine (`/about`) & Masukan Pengunjung:** Halaman informasi proyek & pengembang serta widget melayang **Masukan & Saran** tanpa wajib login (dilindungi *rate limiting* & *honeypot*).

### 2. Member Terdaftar (*User* — JWT)
- **Rating, Ulasan & Interaksi Komunitas:** Memberi rating (1–10) dan menulis/mengedit/menghapus ulasan pribadi (1 ulasan per anime dengan transaksi ACID + `SELECT ... FOR UPDATE` + sinkronisasi otomatis ke skor Watchlist + proteksi RLS), menandai ulasan **Bermanfaat**, menulis **balasan 1 tingkat**, serta melaporkan ulasan atau profil yang melanggar.
- **Daftar Tontonan Saya / Watchlist (`/watchlist`):** Kelola status tontonan (*Watching, Completed, On-Hold, Dropped, Plan to Watch*), progres episode, rating pribadi, dan statistik tontonan (`v_user_stats`).
- **Profil, Avatar & Sistem Gelar (`/profil`):** Kelola biodata, unggah/hapus foto profil (JPG/PNG/WebP maks. 1 MB dengan validasi MIME & biner gambar), ubah kata sandi, dan kumpulkan XP dari aktivitas komunitas untuk naik gelar (*Mortal → Apostle → Demigod → Monarch → Celestial → Supreme Being*).

### 3. Panel Administrator (`/admin` — JWT `admin` & `admin_tester`)
- **Dashboard Admin (`/admin`):** Ringkasan metrik katalog, penayangan bioskop, ulasan, laporan pengguna, masukan, tautan legal, dan audit log.
- **Kelola Katalog Anime & Karakter (`/admin/anime`):** CRUD anime (*optimistic locking* `version`) beserta manajemen karakter & pengisi suara (*seiyuu*) per anime.
- **Pemetaan Anime ↔ Bioskop (`/admin/bioskop`):** Kelola status penayangan film anime di bioskop Medan (`NOW_SHOWING`, `UPCOMING`, `ENDED`).
- **Moderasi Ulasan (`/admin/reviews`) & Pusat Laporan (`/admin/reports`):** Sembunyikan/tampilkan/hapus ulasan (dengan rekalkulasi skor komunitas atomik) serta tindak lanjuti laporan ulasan dan profil pengguna.
- **Masukan & Saran (`/admin/feedback`):** Tinjau, perbarui status, dan kelola masukan dari pengunjung.
- **Tautan Tonton Legal (`/admin/streaming`):** CRUD tautan platform streaming resmi dengan validasi ketat `https://`.
- **Kelola Pengguna (`/admin/users`):** Manajemen akun, peran, dan status aktif pengguna.
- **Audit Log Viewer (`/admin/audit-logs`):** Pemantauan perubahan data (`INSERT/UPDATE/DELETE` beserta `old_data` vs `new_data` JSONB).
- **Backup & Verifikasi Database (`/admin/backups`):** Buat snapshot `pg_dump -Fc` dan verifikasi integritas (SHA-256 + `pg_restore -l`) tanpa membuka endpoint restore/unduh publik lewat HTTP.
- **Mode Admin Tester (`admin_tester`):** Akun inspeksi khusus *read-only* yang dapat meninjau seluruh panel admin, namun seluruh request mutasi (`POST/PUT/PATCH/DELETE`) otomatis diblokir di `JwtFilter`.

---

## 🧩 Tech Stack & Integrasi Partner

- **Backend (`backend/`, Port `8083`):** PHP 8.2+, CodeIgniter 4.7, `firebase/php-jwt` 7.2, PostgreSQL 16/17.
- **Frontend (`frontend/`, Port `8084`):** Vue 3.5 (`<script setup>`), Vite 5, Vue Router 4, Pinia 2, Tailwind CSS 3, `lucide-vue-next`.
- **Integrasi Bioskop (*Read-Only* — `CinemaService`):** Mengonsumsi REST API partner NontonYuk (`cinema.api.baseURL`) khusus film anime dengan caching CI4 (+ *stale fallback*) dan *fail-safe* ke `db_bioskop` lokal (`LOCAL_FALLBACK`).
- **Integrasi Soundtrack (*Read-Only* — `SoundtrackService`):** Mengonsumsi REST API partner BelakangLayar (`soundtrack.api.baseURL`) khusus `media_type = ANIME` dengan caching CI4 (+ *stale fallback*) serta dukungan opsional proxy audio preview terproteksi.

---

## 📁 Struktur Direktori

```text
clientserver/
├── backend/                        # REST API v1 — CodeIgniter 4 (Port 8083)
│   ├── app/Controllers/Api/        # Auth, Anime, AnimeCharacter, Watchlist, Review,
│   │                               # ReviewInteraction, StreamingLink, Cinema, Soundtrack,
│   │                               # Profile, Feedback, Admin, Backup
│   ├── app/Filters/                # JwtFilter (Auth + RBAC + Read-Only Tester),
│   │                               # ThrottleFilter (Rate Limiting), SecurityHeadersFilter
│   ├── app/Libraries/              # CinemaService & SoundtrackService (Read-Only Adapter)
│   ├── app/Services/               # BackupService, JwtService, RlsContextService, UserRankService
│   ├── app/Commands/               # php spark backup:run, EnrichAnimeCatalog
│   ├── app/Database/Migrations/    # Migrasi skema, trigger audit, view, function, RLS, gamifikasi
│   ├── app/Database/Seeds/         # AniCineSeeder, AniCineV2Seeder, AnitrackSeeder, BioskopSeeder, dll.
│   └── database/                   # security_setup.sql (role, least privilege, RLS), skrip utilitas SQL
├── frontend/                       # SPA Multi-Halaman — Vue 3 + Vite (Port 8084)
│   └── src/                        # api/, stores/, router/, layouts/, components/, views/ (+ views/admin/)
├── scripts/                        # backup.sh & verify.sh (verifikasi bertingkat & retensi)
├── postman/                        # Koleksi pengujian REST API v1 (Postman)
├── Dokumentasi_API_AniCine.docx    # Dokumentasi spesifikasi REST API
├── AGENTS.md                       # Panduan arsitektur & konvensi pengembangan
└── README.md
```

---

## 🔌 Ringkasan Endpoint REST API (`/api/v1`)

| Kategori | Akses | Contoh Endpoint Utama |
| --- | --- | --- |
| **Autentikasi** | Publik (*Rate Limited*) | `POST /auth/register`, `POST /auth/login` |
| **Katalog & Detail Anime** | Publik (*Read-Only*) | `GET /anime`, `/anime/meta`, `/anime/trending`, `/anime/upcoming`, `/anime/theatrical`, `/anime/{id}`, `/anime/{id}/characters`, `/anime/{id}/recommendations`, `/anime/{id}/soundtracks`, `/anime/{id}/reviews`, `/anime/{id}/streaming-links` |
| **Bioskop & Soundtrack** | Publik (*Read-Only*) | `GET /cinema/status`, `/cinema/movies`, `/cinema/showtimes`, `/cinema/studios`, `GET /soundtracks/status`, `/soundtracks`, `/soundtracks/{id}` |
| **Profil Publik & Masukan** | Publik | `GET /users/{username}`, `POST /feedback` (*Rate Limited*) |
| **Akun, Watchlist & Ulasan** | JWT (`user`, `admin`) | `GET/PUT /auth/me`, `POST/DELETE /auth/avatar`, `GET /watchlist`, `PUT/DELETE /watchlist/{animeId}`, `POST /anime/{id}/reviews`, `GET /reviews/me`, `PUT/DELETE /reviews/{id}`, `POST /reviews/{id}/helpful`, `POST /reviews/{id}/replies`, `DELETE /replies/{id}`, `POST /reviews/{id}/report`, `POST /users/{username}/report` |
| **Panel Admin & Backup** | JWT (`admin` / `admin_tester` *GET only*) | `GET /admin/dashboard`, CRUD `/anime`, `/admin/anime/{id}/characters`, `/admin/theatrical`, `/admin/reviews`, `/admin/reports`, `/admin/feedback`, `/admin/streaming-links`, `/admin/users`, `GET /admin/audit-logs`, `GET/POST /backups`, `GET /backups/{name}/verify` |

---

## ⚡ Panduan Instalasi & Menjalankan Secara Lokal

### Prasyarat
- PHP 8.2+ (ekstensi `pgsql`, `intl`, `mbstring`, `curl`, `fileinfo`, `gd`) & Composer
- PostgreSQL 16/17 (`psql`, `pg_dump`, `pg_restore`)
- Node.js 20+ & `npm`

### 1. Siapkan Database PostgreSQL & Konfigurasi `.env`
Buat database `db_anitrack` (serta `db_bioskop` opsional bila ingin memakai mode `LOCAL_FALLBACK`), lalu salin template konfigurasi backend:
```bash
cp backend/env backend/.env
```
Sesuaikan kredensial database, `jwt.secret`, `cors.allowedOrigins`, serta URL API partner (`cinema.api.baseURL` dan `soundtrack.api.baseURL`) di `backend/.env`.

Jalankan instalasi dependensi, migrasi, dan seeder dari folder `backend/`:
```bash
cd backend
composer install
php spark migrate
php spark db:seed AniCineSeeder
```
*(Disarankan)* Terapkan *least privilege role* (`api_anicine`, `auditor_anicine`, `r_backup`), `REVOKE PUBLIC`, dan kebijakan RLS database:
```bash
psql -U postgres -d db_anitrack -f backend/database/security_setup.sql
```

### 2. Jalankan Backend REST API v1 (Port `8083`)
```bash
cd backend
php spark serve --host 0.0.0.0 --port 8083
```
Verifikasi API di browser: `http://localhost:8083` atau `http://localhost:8083/api/v1/anime/theatrical`.

### 3. Jalankan Frontend Vue 3 SPA (Port `8084`)
Buka terminal baru:
```bash
cd frontend
npm install
npm run dev -- --host 0.0.0.0 --port 8084
```
Buka aplikasi AniCine di browser: **`http://localhost:8084`**.

---

## 💾 Backup & Verifikasi Database (CLI & Cron)

Fitur backup menggunakan akun PostgreSQL *read-only* `r_backup` dan file kredensial `PGPASSFILE` (izin wajib `0600`) yang diarahkan melalui `backup.pgpass` di `backend/.env`.

```bash
# Jalankan backup manual via Spark CLI (tersimpan di backend/writable/backups/)
cd backend
php spark backup:run

# Contoh jadwal crontab harian (01:30 backup) & mingguan (Minggu 03:00 verifikasi restore)
30 1 * * * cd /path/to/clientserver/backend && php spark backup:run >> writable/logs/backup.log 2>&1
0  3 * * 0 /path/to/clientserver/scripts/verify.sh >> /var/log/anicine_verify.log 2>&1
```

---

## 👤 Pengembang

- **Brian Decon Christoffel Silaban** — D-4 Teknologi Rekayasa Perangkat Lunak, Politeknik Negeri Medan
- GitHub: [github.com/brian-silaban](https://github.com/brian-silaban)
