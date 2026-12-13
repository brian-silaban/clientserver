<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi 000014 — Gelar Eksklusif Pendiri Lv. 10 (Eternal Sovereign):
 * - Mengizinkan nilai level = 10 pada tabel anitrack.app_user tanpa membuka Lv. 7–9.
 * - Memperbarui fungsi anitrack.fn_recalc_user_xp() agar hanya akun admin utama
 *   (adminsuper@anicine.id) yang menyandang Lv. 10 Eternal Sovereign.
 * - Admin Tester maupun akun admin lain tetap berada di Lv. 6 Supreme Being,
 *   dan pengguna umum tetap mengikuti progres 6 tingkatan XP (Lv. 1–6).
 */
class AddExclusiveFounderLevel10 extends Migration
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

        // 1. Perbarui constraint CHECK level agar mengizinkan Lv. 1–6 dan eksklusif Lv. 10
        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_level_check;');
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.app_user
                ADD CONSTRAINT app_user_level_check
                CHECK ((level >= 1 AND level <= 6) OR level = 10);
        SQL);

        // 2. Perbarui fn_recalc_user_xp agar akun admin utama otomatis Lv. 10
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION anitrack.fn_recalc_user_xp(p_user_id integer)
            RETURNS TABLE (r_xp integer, r_level smallint)
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = anitrack, public
            AS $$
            DECLARE
                v_role            varchar(20);
                v_email           varchar(150);
                v_review_xp       integer := 0;
                v_helpful_xp      integer := 0;
                v_completed_xp    integer := 0;
                v_total_xp        integer := 0;
                v_level           smallint := 1;
            BEGIN
                SELECT u.role, u.email
                INTO v_role, v_email
                FROM anitrack.app_user u
                WHERE u.user_id = p_user_id
                FOR UPDATE;

                IF NOT FOUND THEN
                    RETURN;
                END IF;

                -- +15 XP per ulasan aktif bermutu (minimal 80 karakter)
                SELECT COALESCE(COUNT(*), 0)::integer * 15
                INTO v_review_xp
                FROM anitrack.anime_review
                WHERE user_id = p_user_id
                  AND is_hidden = false
                  AND char_length(btrim(body)) >= 80;

                -- +5 XP per tanda Bermanfaat yang diterima pada ulasan aktif milik user
                SELECT COALESCE(COUNT(*), 0)::integer * 5
                INTO v_helpful_xp
                FROM anitrack.review_reaction rr
                JOIN anitrack.anime_review r ON r.review_id = rr.review_id
                WHERE r.user_id = p_user_id
                  AND r.is_hidden = false;

                -- +2 XP per anime Completed di watchlist (dibatasi maksimal 40 XP)
                SELECT LEAST(COALESCE(COUNT(*), 0)::integer * 2, 40)
                INTO v_completed_xp
                FROM anitrack.user_anime_list
                WHERE user_id = p_user_id
                  AND status_id = 2;

                v_total_xp := v_review_xp + v_helpful_xp + v_completed_xp;

                -- Akun admin utama (pendiri) eksklusif menyandang Lv. 10 Eternal Sovereign
                IF v_role = 'admin' AND LOWER(COALESCE(v_email, '')) = 'adminsuper@anicine.id' THEN
                    v_level := 10;
                ELSIF v_role IN ('admin', 'admin_tester') THEN
                    v_level := 6;
                ELSIF v_total_xp >= 750 THEN
                    v_level := 6;
                ELSIF v_total_xp >= 450 THEN
                    v_level := 5;
                ELSIF v_total_xp >= 250 THEN
                    v_level := 4;
                ELSIF v_total_xp >= 130 THEN
                    v_level := 3;
                ELSIF v_total_xp >= 50 THEN
                    v_level := 2;
                ELSE
                    v_level := 1;
                END IF;

                UPDATE anitrack.app_user
                SET xp = v_total_xp,
                    level = v_level
                WHERE user_id = p_user_id;

                RETURN QUERY SELECT v_total_xp, v_level;
            END;
            $$;
        SQL);

        // 3. Terapkan langsung pada akun admin utama & admin_tester agar sinkron
        $this->db->query(<<<'SQL'
            DO $$
            DECLARE
                v_uid integer;
            BEGIN
                PERFORM set_config('app.user_id', 'migration', true);
                PERFORM set_config('app.user_role', 'admin', true);

                FOR v_uid IN
                    SELECT user_id
                    FROM anitrack.app_user
                    WHERE role IN ('admin', 'admin_tester')
                LOOP
                    PERFORM * FROM anitrack.fn_recalc_user_xp(v_uid);
                END LOOP;
            END;
            $$;
        SQL);
    }

    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                PERFORM set_config('app.user_id', 'migration', true);
                PERFORM set_config('app.user_role', 'admin', true);

                UPDATE anitrack.app_user
                SET level = 6
                WHERE level = 10;
            END;
            $$;
        SQL);

        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_level_check;');
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.app_user
                ADD CONSTRAINT app_user_level_check
                CHECK (level >= 1 AND level <= 6);
        SQL);

        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION anitrack.fn_recalc_user_xp(p_user_id integer)
            RETURNS TABLE (r_xp integer, r_level smallint)
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = anitrack, public
            AS $$
            DECLARE
                v_role            varchar(20);
                v_review_xp       integer := 0;
                v_helpful_xp      integer := 0;
                v_completed_xp    integer := 0;
                v_total_xp        integer := 0;
                v_level           smallint := 1;
            BEGIN
                SELECT u.role
                INTO v_role
                FROM anitrack.app_user u
                WHERE u.user_id = p_user_id
                FOR UPDATE;

                IF NOT FOUND THEN
                    RETURN;
                END IF;

                SELECT COALESCE(COUNT(*), 0)::integer * 15
                INTO v_review_xp
                FROM anitrack.anime_review
                WHERE user_id = p_user_id
                  AND is_hidden = false
                  AND char_length(btrim(body)) >= 80;

                SELECT COALESCE(COUNT(*), 0)::integer * 5
                INTO v_helpful_xp
                FROM anitrack.review_reaction rr
                JOIN anitrack.anime_review r ON r.review_id = rr.review_id
                WHERE r.user_id = p_user_id
                  AND r.is_hidden = false;

                SELECT LEAST(COALESCE(COUNT(*), 0)::integer * 2, 40)
                INTO v_completed_xp
                FROM anitrack.user_anime_list
                WHERE user_id = p_user_id
                  AND status_id = 2;

                v_total_xp := v_review_xp + v_helpful_xp + v_completed_xp;

                IF v_role IN ('admin', 'admin_tester') THEN
                    v_level := 6;
                ELSIF v_total_xp >= 750 THEN
                    v_level := 6;
                ELSIF v_total_xp >= 450 THEN
                    v_level := 5;
                ELSIF v_total_xp >= 250 THEN
                    v_level := 4;
                ELSIF v_total_xp >= 130 THEN
                    v_level := 3;
                ELSIF v_total_xp >= 50 THEN
                    v_level := 2;
                ELSE
                    v_level := 1;
                END IF;

                UPDATE anitrack.app_user
                SET xp = v_total_xp,
                    level = v_level
                WHERE user_id = p_user_id;

                RETURN QUERY SELECT v_total_xp, v_level;
            END;
            $$;
        SQL);
    }
}
