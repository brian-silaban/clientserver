<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi AniCine v2.3 (db_anitrack — Schema anitrack)
 *
 * Menambahkan ekosistem komunitas, profil pengguna, sistem Level/XP (6 Gelar),
 * interaksi ulasan (reaksi Bermanfaat & balasan komentar), serta laporan moderasi:
 * 1. Kolom profil & gamifikasi pada `anitrack.app_user`: `avatar_url`, `bio`, `xp`, `level`.
 * 2. Tabel 3NF `anitrack.review_reaction` (reaksi Bermanfaat dengan PK komposit & RLS).
 * 3. Tabel 3NF `anitrack.review_reply` (balasan komentar 1 tingkat dengan RLS & Audit Trigger).
 * 4. Tabel 3NF `anitrack.review_report` (laporan ulasan bermasalah dengan UNIQUE pelapor).
 * 5. Tabel 3NF `anitrack.user_profile_report` (laporan profil pengguna lain).
 * 6. PL/pgSQL Function `anitrack.fn_recalc_user_xp(integer)` (SECURITY DEFINER + FOR UPDATE)
 *    dengan aturan 6 gelar (Mortal -> Supreme Being) dan Admin otomatis Level 6.
 */
class AddGamificationProfilesRepliesAndReports extends Migration
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var string
     */
    protected $DBGroup = 'default';

    /**
     * Menerapkan perubahan skema AniCine v2.3 secara idempoten.
     */
    public function up(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        // 1. Tambah kolom profil & XP/Level pada app_user
        $this->upgradeAppUserProfileColumns();

        // 2. Buat tabel reaksi, balasan ulasan, laporan ulasan, & laporan profil
        $this->createInteractionAndReportTables();

        // 3. Buat PL/pgSQL function rekalkulasi XP/Level dan sinkronkan seluruh akun terdaftar
        $this->createRecalcUserXpFunctionAndBackfill();
    }

    /**
     * Mengembalikan perubahan skema AniCine v2.3 (rollback).
     */
    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        $this->db->query('DROP FUNCTION IF EXISTS anitrack.fn_recalc_user_xp(integer);');
        $this->db->query('DROP TABLE IF EXISTS anitrack.user_profile_report CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.review_report CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.review_reply CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.review_reaction CASCADE;');

        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_bio_check;');
        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_xp_check;');
        $this->db->query('ALTER TABLE anitrack.app_user DROP CONSTRAINT IF EXISTS app_user_level_check;');
        $this->db->query('ALTER TABLE anitrack.app_user DROP COLUMN IF EXISTS level;');
        $this->db->query('ALTER TABLE anitrack.app_user DROP COLUMN IF EXISTS xp;');
        $this->db->query('ALTER TABLE anitrack.app_user DROP COLUMN IF EXISTS bio;');
        $this->db->query('ALTER TABLE anitrack.app_user DROP COLUMN IF EXISTS avatar_url;');
    }

    /**
     * Menambahkan kolom `avatar_url`, `bio`, `xp`, dan `level` pada `anitrack.app_user`.
     */
    private function upgradeAppUserProfileColumns(): void
    {
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.app_user
                ADD COLUMN IF NOT EXISTS avatar_url character varying(255),
                ADD COLUMN IF NOT EXISTS bio text,
                ADD COLUMN IF NOT EXISTS xp integer NOT NULL DEFAULT 0,
                ADD COLUMN IF NOT EXISTS level smallint NOT NULL DEFAULT 1;
        SQL);

        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'app_user_bio_check') THEN
                    ALTER TABLE anitrack.app_user
                        ADD CONSTRAINT app_user_bio_check CHECK (bio IS NULL OR char_length(bio) <= 300);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'app_user_xp_check') THEN
                    ALTER TABLE anitrack.app_user
                        ADD CONSTRAINT app_user_xp_check CHECK (xp >= 0);
                END IF;

                IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'app_user_level_check') THEN
                    ALTER TABLE anitrack.app_user
                        ADD CONSTRAINT app_user_level_check CHECK (level >= 1 AND level <= 6);
                END IF;
            END $$;
        SQL);
    }

    /**
     * Membuat 4 tabel 3NF beserta index, RLS, dan audit trigger.
     */
    private function createInteractionAndReportTables(): void
    {
        // 1. Reaksi "Bermanfaat" (HELPFUL) pada ulasan
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.review_reaction (
                review_id integer NOT NULL,
                user_id integer NOT NULL,
                reaction_type character varying(20) NOT NULL DEFAULT 'HELPFUL',
                created_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT review_reaction_pkey PRIMARY KEY (review_id, user_id),
                CONSTRAINT rr_review_id_fkey FOREIGN KEY (review_id)
                    REFERENCES anitrack.anime_review(review_id) ON DELETE CASCADE,
                CONSTRAINT rr_user_id_fkey FOREIGN KEY (user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE CASCADE,
                CONSTRAINT rr_type_check CHECK (reaction_type IN ('HELPFUL'))
            );
        SQL);

        $this->db->query('CREATE INDEX IF NOT EXISTS idx_rr_user_id ON anitrack.review_reaction (user_id);');

        $this->db->query('ALTER TABLE anitrack.review_reaction ENABLE ROW LEVEL SECURITY;');
        $this->db->query('ALTER TABLE anitrack.review_reaction FORCE ROW LEVEL SECURITY;');

        $this->db->query('DROP POLICY IF EXISTS p_rr_select ON anitrack.review_reaction;');
        $this->db->query('CREATE POLICY p_rr_select ON anitrack.review_reaction FOR SELECT TO PUBLIC USING (true);');

        $this->db->query('DROP POLICY IF EXISTS p_rr_write ON anitrack.review_reaction;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_rr_write ON anitrack.review_reaction
            FOR ALL
            TO PUBLIC
            USING (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            )
            WITH CHECK (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        // 2. Balasan komentar (1 tingkat) pada ulasan
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.review_reply (
                reply_id serial PRIMARY KEY,
                review_id integer NOT NULL,
                user_id integer NOT NULL,
                body text NOT NULL,
                is_hidden boolean NOT NULL DEFAULT false,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT rrep_review_id_fkey FOREIGN KEY (review_id)
                    REFERENCES anitrack.anime_review(review_id) ON DELETE CASCADE,
                CONSTRAINT rrep_user_id_fkey FOREIGN KEY (user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE CASCADE,
                CONSTRAINT rrep_body_check CHECK (char_length(btrim(body)) >= 2 AND char_length(body) <= 500)
            );
        SQL);

        $this->db->query('CREATE INDEX IF NOT EXISTS idx_rrep_review_created ON anitrack.review_reply (review_id, created_at ASC);');

        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_review_reply ON anitrack.review_reply;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_review_reply
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.review_reply
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('reply_id');
        SQL);

        $this->db->query('ALTER TABLE anitrack.review_reply ENABLE ROW LEVEL SECURITY;');
        $this->db->query('ALTER TABLE anitrack.review_reply FORCE ROW LEVEL SECURITY;');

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

        $this->db->query('DROP POLICY IF EXISTS p_rrep_insert ON anitrack.review_reply;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_rrep_insert ON anitrack.review_reply
            FOR INSERT
            TO PUBLIC
            WITH CHECK (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        $this->db->query('DROP POLICY IF EXISTS p_rrep_update ON anitrack.review_reply;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_rrep_update ON anitrack.review_reply
            FOR UPDATE
            TO PUBLIC
            USING (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            )
            WITH CHECK (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        $this->db->query('DROP POLICY IF EXISTS p_rrep_delete ON anitrack.review_reply;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_rrep_delete ON anitrack.review_reply
            FOR DELETE
            TO PUBLIC
            USING (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        // 3. Laporan ulasan bermasalah
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.review_report (
                report_id serial PRIMARY KEY,
                review_id integer NOT NULL,
                reporter_user_id integer NOT NULL,
                reason character varying(30) NOT NULL,
                detail text,
                status character varying(20) NOT NULL DEFAULT 'OPEN',
                resolved_by integer,
                admin_note text,
                created_at timestamptz NOT NULL DEFAULT now(),
                resolved_at timestamptz,
                CONSTRAINT uq_review_report_user UNIQUE (review_id, reporter_user_id),
                CONSTRAINT rpt_review_id_fkey FOREIGN KEY (review_id)
                    REFERENCES anitrack.anime_review(review_id) ON DELETE CASCADE,
                CONSTRAINT rpt_reporter_fkey FOREIGN KEY (reporter_user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE CASCADE,
                CONSTRAINT rpt_resolved_by_fkey FOREIGN KEY (resolved_by)
                    REFERENCES anitrack.app_user(user_id) ON DELETE SET NULL,
                CONSTRAINT rpt_reason_check CHECK (
                    reason IN ('SPOILER_NO_TAG', 'TOXIC', 'SPAM', 'OFF_TOPIC')
                ),
                CONSTRAINT rpt_status_check CHECK (
                    status IN ('OPEN', 'RESOLVED', 'DISMISSED')
                ),
                CONSTRAINT rpt_detail_check CHECK (detail IS NULL OR char_length(detail) <= 300)
            );
        SQL);

        $this->db->query('CREATE INDEX IF NOT EXISTS idx_rpt_status_created ON anitrack.review_report (status, created_at DESC);');

        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_review_report ON anitrack.review_report;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_review_report
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.review_report
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('report_id');
        SQL);

        // 4. Laporan profil pengguna lain
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.user_profile_report (
                report_id serial PRIMARY KEY,
                reported_user_id integer NOT NULL,
                reporter_user_id integer NOT NULL,
                reason character varying(30) NOT NULL,
                detail text,
                status character varying(20) NOT NULL DEFAULT 'OPEN',
                action_taken character varying(30),
                resolved_by integer,
                admin_note text,
                created_at timestamptz NOT NULL DEFAULT now(),
                resolved_at timestamptz,
                CONSTRAINT upr_reported_fkey FOREIGN KEY (reported_user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE CASCADE,
                CONSTRAINT upr_reporter_fkey FOREIGN KEY (reporter_user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE CASCADE,
                CONSTRAINT upr_resolved_by_fkey FOREIGN KEY (resolved_by)
                    REFERENCES anitrack.app_user(user_id) ON DELETE SET NULL,
                CONSTRAINT upr_no_self_report CHECK (reported_user_id <> reporter_user_id),
                CONSTRAINT upr_reason_check CHECK (
                    reason IN ('INAPPROPRIATE_AVATAR', 'TOXIC_BIO', 'INAPPROPRIATE_USERNAME', 'SPAM')
                ),
                CONSTRAINT upr_status_check CHECK (
                    status IN ('OPEN', 'RESOLVED', 'DISMISSED')
                ),
                CONSTRAINT upr_detail_check CHECK (detail IS NULL OR char_length(detail) <= 300)
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE UNIQUE INDEX IF NOT EXISTS uq_upr_open_pair
                ON anitrack.user_profile_report (reported_user_id, reporter_user_id)
                WHERE status = 'OPEN';
        SQL);

        $this->db->query('CREATE INDEX IF NOT EXISTS idx_upr_status_created ON anitrack.user_profile_report (status, created_at DESC);');

        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_user_profile_report ON anitrack.user_profile_report;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_user_profile_report
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.user_profile_report
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('report_id');
        SQL);
    }

    /**
     * Membuat PL/pgSQL Function `fn_recalc_user_xp()` dan menghitung ulang XP/Level seluruh akun aktif.
     */
    private function createRecalcUserXpFunctionAndBackfill(): void
    {
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION anitrack.fn_recalc_user_xp(p_user_id integer)
            RETURNS TABLE(r_xp integer, r_level smallint)
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = anitrack, public
            AS $function$
            DECLARE
                v_role            text;
                v_review_xp       integer := 0;
                v_helpful_xp      integer := 0;
                v_completed_xp    integer := 0;
                v_total_xp        integer := 0;
                v_level           smallint := 1;
            BEGIN
                SELECT role INTO v_role
                FROM anitrack.app_user
                WHERE user_id = p_user_id
                FOR UPDATE;

                IF v_role IS NULL THEN
                    RETURN;
                END IF;

                -- +20 XP per ulasan aktif (tidak disembunyikan admin) minimal 30 karakter
                SELECT COALESCE(COUNT(*) * 20, 0)::integer
                INTO v_review_xp
                FROM anitrack.anime_review
                WHERE user_id = p_user_id
                  AND is_hidden = false
                  AND char_length(btrim(body)) >= 30;

                -- +5 XP per vote "Bermanfaat" yang diterima pada ulasan aktif milik pengguna
                SELECT COALESCE(COUNT(*) * 5, 0)::integer
                INTO v_helpful_xp
                FROM anitrack.review_reaction rr
                JOIN anitrack.anime_review r ON r.review_id = rr.review_id
                WHERE r.user_id = p_user_id
                  AND r.is_hidden = false;

                -- +5 XP per anime berstatus Completed di daftar tontonan pribadi
                SELECT COALESCE(COUNT(*) * 5, 0)::integer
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
                SET xp    = v_total_xp,
                    level = v_level
                WHERE user_id = p_user_id;

                RETURN QUERY SELECT v_total_xp, v_level;
            END;
            $function$;
        SQL);

        // Backfill XP & Level seluruh akun terdaftar yang sudah ada (termasuk Admin -> Lv. 6)
        $this->db->query(<<<'SQL'
            DO $$
            DECLARE
                u RECORD;
            BEGIN
                PERFORM set_config('app.user_id', 'migration', true);
                PERFORM set_config('app.user_role', 'admin', true);

                FOR u IN SELECT user_id FROM anitrack.app_user WHERE email IS NOT NULL LOOP
                    PERFORM * FROM anitrack.fn_recalc_user_xp(u.user_id);
                END LOOP;
            END $$;
        SQL);
    }
}
