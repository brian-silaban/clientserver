<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi 000013 — Pembaruan Email Akun Admin menjadi `adminsuper@anicine.id`
 *
 * Mengubah email akun Administrator utama dari `admin@anicine.local` (atau `admin@anicine.super`)
 * menjadi `adminsuper@anicine.id` secara idempoten.
 */
class UpdateAdminEmailToSuper extends Migration
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var string
     */
    protected $DBGroup = 'default';

    public function up(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');
        $this->db->query("SELECT set_config('app.user_id', 'migration', true)");
        $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

        $this->db->query(<<<'SQL'
            UPDATE anitrack.app_user
            SET email = 'adminsuper@anicine.id',
                version = version + 1,
                updated_at = now()
            WHERE lower(email) IN ('admin@anicine.local', 'admin@anicine.super')
              AND role = 'admin'
              AND NOT EXISTS (
                  SELECT 1 FROM anitrack.app_user WHERE lower(email) = 'adminsuper@anicine.id'
              );
        SQL);
    }

    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');
        $this->db->query("SELECT set_config('app.user_id', 'migration', true)");
        $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

        $this->db->query(<<<'SQL'
            UPDATE anitrack.app_user
            SET email = 'admin@anicine.local',
                version = version + 1,
                updated_at = now()
            WHERE lower(email) = 'adminsuper@anicine.id'
              AND role = 'admin'
              AND NOT EXISTS (
                  SELECT 1 FROM anitrack.app_user WHERE lower(email) = 'admin@anicine.local'
              );
        SQL);
    }
}
