<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi Refactor AniCine v2.1 (db_anitrack — Schema anitrack)
 *
 * Perubahan skema idempoten pada database milik sendiri (`db_anitrack`)
 * tanpa memodifikasi database bioskop partner (`db_bioskop`):
 * 1. Menghapus tabel transaksional booking kursi lama (`cinema_booking_seats`, `cinema_bookings`)
 *    beserta policy RLS dan trigger audit terkait.
 * 2. Menambahkan kolom ringkasan rating komunitas (`community_score`, `community_review_count`)
 *    pada tabel `anitrack.anime` agar terpisah rapi dari skor katalog historis.
 * 3. Membuat tabel `anitrack.anime_review` (UNIQUE user_id+anime_id, RLS terpisah baca/tulis,
 *    optimistic locking `version`, dan trigger audit `fn_audit`).
 * 4. Membuat tabel `anitrack.anime_streaming_link` untuk tautan tonton legal (`https://` wajib,
 *    UNIQUE anime_id+platform_name, `version`, dan trigger audit `fn_audit`).
 * 5. Membuat PL/pgSQL function `anitrack.fn_recalc_anime_community_score(integer)` dengan
 *    pessimistic row locking (`FOR UPDATE`) serta memperbarui view `v_anime_theatrical` & `v_anime_detail`.
 */
class RefactorReviewsStreamingDropBookings extends Migration
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var string
     */
    protected $DBGroup = 'default';

    /**
     * Menerapkan perubahan skema AniCine v2.1 secara idempoten.
     */
    public function up(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        // 1. Bersihkan tabel booking transaksional lama beserta RLS & trigger audit-nya
        $this->dropLegacyBookingTables();

        // 2. Tambahkan kolom metrik rating komunitas pada tabel katalog anime
        $this->addCommunityScoreColumns();

        // 3. Buat tabel ulasan & rating komunitas (`anitrack.anime_review`) beserta RLS & trigger audit
        $this->createAnimeReviewTable();

        // 4. Buat tabel tautan platform tonton legal (`anitrack.anime_streaming_link`) beserta trigger audit
        $this->createStreamingLinkTable();

        // 5. Buat fungsi PL/pgSQL rekalkulasi skor komunitas dan perbarui view katalog
        $this->createRecalcFunctionAndUpdateViews();
    }

    /**
     * Mengembalikan perubahan skema AniCine v2.1 (rollback).
     */
    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        // Hapus policy RLS, trigger, tabel baru, dan function rekalkulasi
        $this->db->query('DROP POLICY IF EXISTS p_review_select ON anitrack.anime_review;');
        $this->db->query('DROP POLICY IF EXISTS p_review_insert ON anitrack.anime_review;');
        $this->db->query('DROP POLICY IF EXISTS p_review_update ON anitrack.anime_review;');
        $this->db->query('DROP POLICY IF EXISTS p_review_delete ON anitrack.anime_review;');
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_anime_review ON anitrack.anime_review;');
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_anime_streaming_link ON anitrack.anime_streaming_link;');

        $this->db->query('DROP FUNCTION IF EXISTS anitrack.fn_recalc_anime_community_score(integer);');
        $this->db->query('DROP TABLE IF EXISTS anitrack.anime_streaming_link CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.anime_review CASCADE;');

        // Kembalikan view sebelum menghapus kolom komunitas dari anitrack.anime
        $this->db->query('DROP VIEW IF EXISTS anitrack.v_anime_theatrical;');
        $this->db->query('DROP VIEW IF EXISTS anitrack.v_anime_detail;');

        $this->db->query('ALTER TABLE anitrack.anime DROP CONSTRAINT IF EXISTS anime_community_score_check;');
        $this->db->query('ALTER TABLE anitrack.anime DROP CONSTRAINT IF EXISTS anime_community_review_count_check;');
        $this->db->query('ALTER TABLE anitrack.anime DROP COLUMN IF EXISTS community_review_count;');
        $this->db->query('ALTER TABLE anitrack.anime DROP COLUMN IF EXISTS community_score;');
    }

    /**
     * Menghapus tabel booking lama yang tidak lagi digunakan pada AniCine v2.1.
     */
    private function dropLegacyBookingTables(): void
    {
        $this->db->query('DROP POLICY IF EXISTS p_cb_owner_or_admin ON anitrack.cinema_bookings;');
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_cinema_booking_seats ON anitrack.cinema_booking_seats;');
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_cinema_bookings ON anitrack.cinema_bookings;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.cinema_booking_seats CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.cinema_bookings CASCADE;');
    }

    /**
     * Menambahkan kolom `community_score` dan `community_review_count` pada `anitrack.anime`.
     */
    private function addCommunityScoreColumns(): void
    {
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.anime
                ADD COLUMN IF NOT EXISTS community_score numeric(4,2),
                ADD COLUMN IF NOT EXISTS community_review_count integer NOT NULL DEFAULT 0;
        SQL);

        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'anime_community_score_check'
                ) THEN
                    ALTER TABLE anitrack.anime
                        ADD CONSTRAINT anime_community_score_check
                        CHECK (community_score IS NULL OR (community_score >= 1.00 AND community_score <= 10.00));
                END IF;

                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'anime_community_review_count_check'
                ) THEN
                    ALTER TABLE anitrack.anime
                        ADD CONSTRAINT anime_community_review_count_check
                        CHECK (community_review_count >= 0);
                END IF;
            END $$;
        SQL);
    }

    /**
     * Membuat tabel ulasan & rating komunitas beserta index, RLS, dan audit trigger.
     */
    private function createAnimeReviewTable(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.anime_review (
                review_id serial PRIMARY KEY,
                user_id integer NOT NULL,
                anime_id integer NOT NULL,
                rating smallint NOT NULL,
                title character varying(120) NOT NULL,
                body text NOT NULL,
                is_spoiler boolean NOT NULL DEFAULT false,
                is_hidden boolean NOT NULL DEFAULT false,
                version integer NOT NULL DEFAULT 1,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT uq_anime_review_user_anime UNIQUE (user_id, anime_id),
                CONSTRAINT ar_user_id_fkey FOREIGN KEY (user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE CASCADE,
                CONSTRAINT ar_anime_id_fkey FOREIGN KEY (anime_id)
                    REFERENCES anitrack.anime(anime_id) ON DELETE RESTRICT,
                CONSTRAINT ar_rating_check CHECK (rating >= 1 AND rating <= 10),
                CONSTRAINT ar_title_check CHECK (char_length(btrim(title)) >= 3),
                CONSTRAINT ar_body_check CHECK (char_length(btrim(body)) >= 10),
                CONSTRAINT ar_version_check CHECK (version >= 1)
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_anime_review_anime_visible
                ON anitrack.anime_review (anime_id, is_hidden, created_at DESC);
        SQL);

        $this->db->query(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_anime_review_user_created
                ON anitrack.anime_review (user_id, created_at DESC);
        SQL);

        // Pasang trigger audit otomatis pada tabel ulasan
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_anime_review ON anitrack.anime_review;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_anime_review
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.anime_review
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('review_id');
        SQL);

        // Aktifkan Row Level Security (RLS): publik bisa baca yang tampil, hanya pemilik/admin yang bisa tulis
        $this->db->query('ALTER TABLE anitrack.anime_review ENABLE ROW LEVEL SECURITY;');
        $this->db->query('ALTER TABLE anitrack.anime_review FORCE ROW LEVEL SECURITY;');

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

        $this->db->query('DROP POLICY IF EXISTS p_review_insert ON anitrack.anime_review;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_review_insert ON anitrack.anime_review
            FOR INSERT
            TO PUBLIC
            WITH CHECK (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);

        $this->db->query('DROP POLICY IF EXISTS p_review_update ON anitrack.anime_review;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_review_update ON anitrack.anime_review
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

        $this->db->query('DROP POLICY IF EXISTS p_review_delete ON anitrack.anime_review;');
        $this->db->query(<<<'SQL'
            CREATE POLICY p_review_delete ON anitrack.anime_review
            FOR DELETE
            TO PUBLIC
            USING (
                (SELECT current_setting('app.user_role', true)) = 'admin'
                OR user_id = (SELECT NULLIF(current_setting('app.user_id', true), '')::integer)
            );
        SQL);
    }

    /**
     * Membuat tabel tautan platform tonton legal (`anitrack.anime_streaming_link`).
     */
    private function createStreamingLinkTable(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.anime_streaming_link (
                link_id serial PRIMARY KEY,
                anime_id integer NOT NULL,
                platform_name character varying(60) NOT NULL,
                watch_url character varying(500) NOT NULL,
                access_type character varying(20) NOT NULL DEFAULT 'SUBSCRIPTION',
                region character varying(20) NOT NULL DEFAULT 'ID',
                note character varying(120),
                version integer NOT NULL DEFAULT 1,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT uq_asl_anime_platform UNIQUE (anime_id, platform_name),
                CONSTRAINT asl_anime_id_fkey FOREIGN KEY (anime_id)
                    REFERENCES anitrack.anime(anime_id) ON DELETE CASCADE,
                CONSTRAINT asl_platform_name_check CHECK (char_length(btrim(platform_name)) >= 2),
                CONSTRAINT asl_watch_url_https_check CHECK (watch_url ~ '^https://'),
                CONSTRAINT asl_access_type_check CHECK (
                    access_type IN ('FREE', 'FREEMIUM', 'SUBSCRIPTION', 'RENT')
                ),
                CONSTRAINT asl_version_check CHECK (version >= 1)
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_asl_anime_platform
                ON anitrack.anime_streaming_link (anime_id, platform_name);
        SQL);

        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_anime_streaming_link ON anitrack.anime_streaming_link;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_anime_streaming_link
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.anime_streaming_link
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('link_id');
        SQL);
    }

    /**
     * Membuat PL/pgSQL function rekalkulasi rating komunitas dengan FOR UPDATE
     * serta memperbarui view `v_anime_theatrical` dan `v_anime_detail`.
     */
    private function createRecalcFunctionAndUpdateViews(): void
    {
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION anitrack.fn_recalc_anime_community_score(p_anime_id integer)
            RETURNS TABLE(r_community_score numeric, r_review_count integer)
            LANGUAGE plpgsql
            SECURITY DEFINER
            SET search_path = anitrack, public
            AS $function$
            DECLARE
                v_avg numeric(4,2);
                v_cnt integer;
            BEGIN
                -- Kunci baris anime terkait untuk mencegah race condition antar transaksi konkuren
                PERFORM 1 FROM anitrack.anime WHERE anime_id = p_anime_id FOR UPDATE;

                SELECT
                    CASE WHEN COUNT(*) > 0 THEN ROUND(AVG(rating)::numeric, 2) ELSE NULL END,
                    COUNT(*)::integer
                INTO v_avg, v_cnt
                FROM anitrack.anime_review
                WHERE anime_id = p_anime_id
                  AND is_hidden = false;

                UPDATE anitrack.anime
                SET community_score        = v_avg,
                    community_review_count = v_cnt
                WHERE anime_id = p_anime_id;

                RETURN QUERY SELECT v_avg, v_cnt;
            END;
            $function$;
        SQL);

        // Append kolom baru di akhir SELECT agar kompatibel dengan CREATE OR REPLACE VIEW PostgreSQL
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE VIEW anitrack.v_anime_theatrical AS
            SELECT
                m.map_id,
                m.anime_id,
                m.cinema_movie_id,
                m.screening_status,
                m.is_featured,
                m.release_note,
                m.version AS map_version,
                a.title,
                a.title_english,
                a.title_japanese,
                a.image_url,
                mt.type_name,
                a.episodes,
                a.status AS airing_status,
                a.duration_min,
                ar.rating_code,
                ar.description AS rating_description,
                a.score,
                a.score_rank,
                a.popularity,
                a.background,
                a.premiered_season,
                a.premiered_year,
                (
                    SELECT string_agg(g.genre_name::text, ', ' ORDER BY g.genre_name::text)
                    FROM anitrack.anime_genre ag
                    JOIN anitrack.genre g ON g.genre_id = ag.genre_id
                    WHERE ag.anime_id = a.anime_id
                ) AS genres,
                (
                    SELECT string_agg(c.company_name::text, ', ' ORDER BY c.company_name::text)
                    FROM anitrack.anime_company ac
                    JOIN anitrack.company c ON c.company_id = ac.company_id
                    WHERE ac.anime_id = a.anime_id AND ac.role = 'studio'
                ) AS studios,
                a.community_score,
                a.community_review_count
            FROM anitrack.anime_cinema_map m
            JOIN anitrack.anime a ON a.anime_id = m.anime_id
            JOIN anitrack.media_type mt ON mt.type_id = a.type_id
            LEFT JOIN anitrack.age_rating ar ON ar.rating_id = a.rating_id
            WHERE m.screening_status IN ('NOW_SHOWING', 'UPCOMING');
        SQL);

        $this->db->query(<<<'SQL'
            CREATE OR REPLACE VIEW anitrack.v_anime_detail AS
            SELECT a.anime_id,
                a.title,
                a.title_english,
                mt.type_name,
                a.episodes,
                a.status,
                a.score,
                a.members,
                ar.rating_code,
                (((a.premiered_season)::text || ' '::text) || a.premiered_year) AS premiered,
                ( SELECT string_agg((g.genre_name)::text, ', '::text ORDER BY (g.genre_name)::text) AS string_agg
                       FROM (anitrack.anime_genre ag
                         JOIN anitrack.genre g ON ((g.genre_id = ag.genre_id)))
                      WHERE (ag.anime_id = a.anime_id)) AS genres,
                ( SELECT string_agg((c.company_name)::text, ', '::text ORDER BY (c.company_name)::text) AS string_agg
                       FROM (anitrack.anime_company ac
                         JOIN anitrack.company c ON ((c.company_id = ac.company_id)))
                      WHERE ((ac.anime_id = a.anime_id) AND ((ac.role)::text = 'studio'::text))) AS studios,
                a.community_score,
                a.community_review_count
               FROM ((anitrack.anime a
                 JOIN anitrack.media_type mt ON ((mt.type_id = a.type_id)))
                 LEFT JOIN anitrack.age_rating ar ON ((ar.rating_id = a.rating_id)));
        SQL);
    }
}
