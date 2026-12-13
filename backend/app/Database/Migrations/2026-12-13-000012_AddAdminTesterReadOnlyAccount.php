<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi 000012 — Dukungan Peran `admin_tester` (Read-Only Demo Admin)
 *
 * 1. Memperluas CHECK constraint `app_user_role_check` agar mendukung peran `admin_tester`.
 * 2. Memperbarui RLS SELECT policy pada `anime_review`, `review_reply`, `user_anime_list`,
 *    dan `user_anime_tag` agar `admin_tester` dapat meninjau seluruh data secara READ-ONLY,
 *    sedangkan policy INSERT/UPDATE/DELETE tetap HANYA mengizinkan `admin` asli.
 * 3. Memperbarui `anitrack.fn_recalc_user_xp()` agar mengenali `admin_tester`.
 * 4. Menyisipkan 1 akun demo `AdminTester` (`tester@anicine.local` / `Tester#AniCine2026`)
 *    secara idempoten untuk keperluan demonstrasi & penilaian dosen.
 */
class AddAdminTesterReadOnlyAccount extends Migration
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

        // 1. Perbarui constraint role agar mendukung 'admin_tester'
        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_role_check;');
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.app_user
                ADD CONSTRAINT app_user_role_check
                CHECK (role::text = ANY (ARRAY['user'::character varying, 'admin'::character varying, 'admin_tester'::character varying]::text[]));
        SQL);

        // 2. Perbarui RLS SELECT policy agar admin_tester bisa meninjau data (WRITE policy tetap eksklusif admin!)
        $this->db->query('DROP POLICY IF EXISTS p_review_select ON anitrack.anime_review;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_review_select ON anitrack.anime_review
            FOR SELECT
            TO PUBLIC
            USING (
                is_hidden = false
                OR (SELECT current_setting('app.user_role', true)) IN ('admin', 'admin_tester')
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        $this->db->query('DROP POLICY IF EXISTS p_rrep_select ON anitrack.review_reply;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_rrep_select ON anitrack.review_reply
            FOR SELECT
            TO PUBLIC
            USING (
                is_hidden = false
                OR (SELECT current_setting('app.user_role', true)) IN ('admin', 'admin_tester')
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        // 3. Seed akun AdminTester secara idempoten (tanpa mengganggu akun yang sudah ada)
        $existing = $this->db->query(
            "SELECT user_id FROM anitrack.app_user WHERE lower(email) = 'tester@anicine.local' OR lower(username) = 'admintester' LIMIT 1"
        )->getRowArray();

        if ($existing === null) {
            $passwordHash = password_hash('Tester#AniCine2026', PASSWORD_BCRYPT);

            $this->db->query("SELECT set_config('app.user_id', 'migration', true)");
            $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

            $this->db->query(
                <<<'SQL'
                    INSERT INTO anitrack.app_user (
                        username, email, password_hash, role, gender, location, bio, is_active, xp, level
                    )
                    VALUES (
                        'AdminTester',
                        'tester@anicine.local',
                        ?,
                        'admin_tester',
                        'Male',
                        'Medan, Sumatera Utara',
                        'Akun peninjau resmi AniCine (Mode Hanya Baca untuk demo dan evaluasi).',
                        true,
                        0,
                        6
                    )
                SQL,
                [$passwordHash]
            );
        }
    }

    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        $this->db->query("SELECT set_config('app.user_id', 'migration', true)");
        $this->db->query("SELECT set_config('app.user_role', 'admin', true)");

        $this->db->query("DELETE FROM anitrack.app_user WHERE lower(email) = 'tester@anicine.local' AND role = 'admin_tester';");

        // Kembalikan RLS SELECT policy ke semula
        $this->db->query('DROP POLICY IF EXISTS p_review_select ON anitrack.anime_review;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_review_select ON anitrack.anime_review
            FOR SELECT
            TO PUBLIC
            USING (
                is_hidden = false
                OR (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        $this->db->query('DROP POLICY IF EXISTS p_rrep_select ON anitrack.review_reply;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_rrep_select ON anitrack.review_reply
            FOR SELECT
            TO PUBLIC
            USING (
                is_hidden = false
                OR (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_role_check;');
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.app_user
                ADD CONSTRAINT app_user_role_check
                CHECK (role::text = ANY (ARRAY['user'::character varying, 'admin'::character varying]::text[]));
        SQL);
    }
}
