<?php

namespace App\Database\Migrations;

use App\Database\Seeds\DummyCommunityReviewsSeeder;
use CodeIgniter\Database\Migration;
use Config\Database;

/**
 * Migrasi 000009 — Pengisian Data Dummy Ulasan Komunitas (Khusus 407 Anime Kurasi)
 *
 * Menjalankan `DummyCommunityReviewsSeeder` secara idempoten saat `php spark migrate`
 * dijalankan pada server lokal maupun produksi:
 * - Mengisi 10–15 ulasan berbahasa Indonesia pada tepat 407 judul anime kurasi.
 * - Sebaran level pengulas dummy acak pada Level 1–4 (Mortal s.d. Monarch),
 *   dengan batas ketat sehingga TIDAK ADA akun dummy pada Level 5 atau Level 6.
 * - Rollback (`down()`) menghapus bersih hanya akun & ulasan dummy (`@dummy.anicine.local`)
 *   lalu menghitung ulang skor komunitas tanpa menyentuh akun/ulasan asli.
 */
class SeedDummyCommunityReviews extends Migration
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var string
     */
    protected $DBGroup = 'default';

    /**
     * Menjalankan pengisian ulasan komunitas dummy untuk 407 anime kurasi.
     */
    public function up(): void
    {
        $seeder = new DummyCommunityReviewsSeeder(new Database(), $this->db);
        $seeder->setSilent(true);
        $seeder->run();
    }

    /**
     * Menghapus seluruh akun & ulasan dummy hasil migrasi ini (rollback bersih).
     */
    public function down(): void
    {
        $seeder = new DummyCommunityReviewsSeeder(new Database(), $this->db);
        $seeder->setSilent(true);
        $seeder->rollbackDummyData();
    }
}
