<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi 000008 — Penyeimbangan Rumus XP Pengguna (Opsi 1):
 * - Ulasan aktif bermutu (>= 80 karakter): +15 XP
 * - Tanda Bermanfaat diterima dari pengguna lain: +5 XP
 * - Anime selesai (Completed) di Watchlist: +2 XP (maksimal 40 XP agar tidak bisa di-farming)
 * - Akun administrator (role = 'admin') tetap otomatis menyandang Lv. 6 Supreme Being.
 */
class RebalanceUserXpFormula extends Migration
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

                -- Admin otomatis menyandang gelar tertinggi (Lv. 6 Supreme Being)
                IF v_role = 'admin' THEN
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

        // Rekalkulasi ulang XP & level seluruh akun terdaftar dengan rumus baru
        $this->db->query(<<<'SQL'
            DO $$
            DECLARE
                v_uid integer;
            BEGIN
                PERFORM set_config('app.user_id', 'migration', true);
                PERFORM set_config('app.user_role', 'admin', true);

                FOR v_uid IN SELECT user_id FROM anitrack.app_user WHERE email IS NOT NULL LOOP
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

                SELECT COALESCE(COUNT(*), 0)::integer * 20
                INTO v_review_xp
                FROM anitrack.anime_review
                WHERE user_id = p_user_id
                  AND is_hidden = false
                  AND char_length(btrim(body)) >= 30;

                SELECT COALESCE(COUNT(*), 0)::integer * 5
                INTO v_helpful_xp
                FROM anitrack.review_reaction rr
                JOIN anitrack.anime_review r ON r.review_id = rr.review_id
                WHERE r.user_id = p_user_id
                  AND r.is_hidden = false;

                SELECT COALESCE(COUNT(*), 0)::integer * 5
                INTO v_completed_xp
                FROM anitrack.user_anime_list
                WHERE user_id = p_user_id
                  AND status_id = 2;

                v_total_xp := v_review_xp + v_helpful_xp + v_completed_xp;

                IF v_role = 'admin' THEN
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
