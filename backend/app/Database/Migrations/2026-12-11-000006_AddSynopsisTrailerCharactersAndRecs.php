<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi AniCine v2.2 (db_anitrack — Schema anitrack)
 *
 * Menambahkan fitur katalog kaya secara ternormalisasi (3NF) tanpa menyentuh `db_bioskop`:
 * 1. Kolom `synopsis` (Bahasa Indonesia) dan `trailer_youtube_id` (validasi 11 karakter YouTube)
 *    pada `anitrack.anime`.
 * 2. Tiga tabel ternormalisasi untuk karakter & pengisi suara:
 *    - `anitrack.character`
 *    - `anitrack.voice_actor`
 *    - `anitrack.anime_character`
 * 3. PL/pgSQL Function `anitrack.fn_rekomendasi_anime(p_anime_id, p_limit)` berbasis
 *    kemiripan genre (`anime_genre`), studio (`anime_company`), dan tipe media (`type_id`).
 * 4. Pembaruan view `anitrack.v_anime_theatrical` untuk mengekspos `synopsis` & `trailer_youtube_id`.
 */
class AddSynopsisTrailerCharactersAndRecs extends Migration
{
    /**
     * Grup koneksi target (default -> db_anitrack).
     *
     * @var string
     */
    protected $DBGroup = 'default';

    /**
     * Menerapkan perubahan skema AniCine v2.2 secara idempoten.
     */
    public function up(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        // 1. Tambah kolom synopsis & trailer_youtube_id pada anitrack.anime
        $this->addSynopsisAndTrailerColumns();

        // 2. Buat tabel 3NF karakter & pengisi suara (seiyuu)
        $this->createCharacterTables();

        // 3. Buat PL/pgSQL function rekomendasi berbasis katalog & perbarui view theatrical
        $this->createRecommendationFunctionAndUpdateView();
    }

    /**
     * Mengembalikan perubahan skema AniCine v2.2 (rollback).
     */
    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        $this->db->query('DROP FUNCTION IF EXISTS anitrack.fn_rekomendasi_anime(integer, integer);');
        $this->db->query('DROP TABLE IF EXISTS anitrack.anime_character CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.voice_actor CASCADE;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.character CASCADE;');
        $this->db->query('DROP VIEW IF EXISTS anitrack.v_anime_theatrical;');

        $this->db->query('ALTER TABLE anitrack.anime DROP CONSTRAINT IF EXISTS anime_trailer_youtube_id_check;');
        $this->db->query('ALTER TABLE anitrack.anime DROP COLUMN IF EXISTS trailer_youtube_id;');
        $this->db->query('ALTER TABLE anitrack.anime DROP COLUMN IF EXISTS synopsis;');
    }

    /**
     * Menambahkan kolom `synopsis` dan `trailer_youtube_id` pada `anitrack.anime`.
     */
    private function addSynopsisAndTrailerColumns(): void
    {
        $this->db->query(<<<'SQL'
            ALTER TABLE anitrack.anime
                ADD COLUMN IF NOT EXISTS synopsis text,
                ADD COLUMN IF NOT EXISTS trailer_youtube_id character varying(20);
        SQL);

        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (
                    SELECT 1 FROM pg_constraint WHERE conname = 'anime_trailer_youtube_id_check'
                ) THEN
                    ALTER TABLE anitrack.anime
                        ADD CONSTRAINT anime_trailer_youtube_id_check
                        CHECK (trailer_youtube_id IS NULL OR trailer_youtube_id ~ '^[A-Za-z0-9_-]{11}$');
                END IF;
            END $$;
        SQL);
    }

    /**
     * Membuat tabel ternormalisasi 3NF: `character`, `voice_actor`, dan `anime_character`.
     */
    private function createCharacterTables(): void
    {
        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.character (
                character_id integer NOT NULL,
                name character varying(150) NOT NULL,
                image_url character varying(255),
                CONSTRAINT character_pkey PRIMARY KEY (character_id),
                CONSTRAINT character_name_check CHECK (btrim(name) <> '')
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.voice_actor (
                va_id integer NOT NULL,
                name character varying(150) NOT NULL,
                language character varying(30) NOT NULL DEFAULT 'Japanese',
                image_url character varying(255),
                CONSTRAINT voice_actor_pkey PRIMARY KEY (va_id),
                CONSTRAINT voice_actor_name_check CHECK (btrim(name) <> '')
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE TABLE IF NOT EXISTS anitrack.anime_character (
                anime_id integer NOT NULL,
                character_id integer NOT NULL,
                va_id integer,
                role character varying(20) NOT NULL DEFAULT 'SUPPORTING',
                display_order smallint NOT NULL DEFAULT 1,
                CONSTRAINT anime_character_pkey PRIMARY KEY (anime_id, character_id),
                CONSTRAINT ac_anime_id_fkey FOREIGN KEY (anime_id)
                    REFERENCES anitrack.anime(anime_id) ON DELETE CASCADE,
                CONSTRAINT ac_character_id_fkey FOREIGN KEY (character_id)
                    REFERENCES anitrack.character(character_id) ON DELETE CASCADE,
                CONSTRAINT ac_va_id_fkey FOREIGN KEY (va_id)
                    REFERENCES anitrack.voice_actor(va_id) ON DELETE SET NULL,
                CONSTRAINT ac_role_check CHECK (role IN ('MAIN', 'SUPPORTING')),
                CONSTRAINT ac_display_order_check CHECK (display_order > 0)
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_anime_character_order
                ON anitrack.anime_character (anime_id, display_order ASC);
        SQL);
    }

    /**
     * Membuat PL/pgSQL Function rekomendasi berbasis kemiripan genre, studio, & tipe media,
     * serta memperbarui view `v_anime_theatrical`.
     */
    private function createRecommendationFunctionAndUpdateView(): void
    {
        $this->db->query(<<<'SQL'
            CREATE OR REPLACE FUNCTION anitrack.fn_rekomendasi_anime(
                p_anime_id integer,
                p_limit integer DEFAULT 6
            )
            RETURNS TABLE(
                anime_id integer,
                title character varying,
                title_english character varying,
                image_url character varying,
                type_name character varying,
                episodes integer,
                score numeric,
                community_score numeric,
                community_review_count integer,
                premiered_year smallint,
                rating_code character varying,
                matched_genres integer,
                relevance_score integer
            )
            LANGUAGE plpgsql
            STABLE
            SET search_path = anitrack, public
            AS $function$
            DECLARE
                v_type_id smallint;
                v_limit   integer := LEAST(GREATEST(COALESCE(p_limit, 6), 1), 12);
            BEGIN
                SELECT a.type_id INTO v_type_id
                FROM anitrack.anime a
                WHERE a.anime_id = p_anime_id;

                RETURN QUERY
                WITH target_genres AS (
                    SELECT ag.genre_id
                    FROM anitrack.anime_genre ag
                    WHERE ag.anime_id = p_anime_id
                ),
                target_studios AS (
                    SELECT ac.company_id
                    FROM anitrack.anime_company ac
                    WHERE ac.anime_id = p_anime_id
                      AND ac.role = 'studio'
                ),
                scored AS (
                    SELECT
                        a.anime_id,
                        a.title,
                        a.title_english,
                        a.image_url,
                        mt.type_name,
                        a.episodes,
                        a.score,
                        a.community_score,
                        a.community_review_count,
                        a.premiered_year,
                        ar.rating_code,
                        a.popularity,
                        (
                            SELECT COUNT(*)::integer
                            FROM anitrack.anime_genre ag2
                            JOIN target_genres tg ON tg.genre_id = ag2.genre_id
                            WHERE ag2.anime_id = a.anime_id
                        ) AS matched_genres,
                        (
                            SELECT COUNT(*)::integer
                            FROM anitrack.anime_company ac2
                            JOIN target_studios ts ON ts.company_id = ac2.company_id
                            WHERE ac2.anime_id = a.anime_id
                              AND ac2.role = 'studio'
                        ) AS matched_studios,
                        CASE WHEN a.type_id = v_type_id THEN 1 ELSE 0 END AS same_type
                    FROM anitrack.anime a
                    LEFT JOIN anitrack.media_type mt ON mt.type_id = a.type_id
                    LEFT JOIN anitrack.age_rating ar ON ar.rating_id = a.rating_id
                    WHERE a.anime_id <> p_anime_id
                )
                SELECT
                    s.anime_id,
                    s.title,
                    s.title_english,
                    s.image_url,
                    s.type_name,
                    s.episodes,
                    s.score,
                    s.community_score,
                    s.community_review_count,
                    s.premiered_year,
                    s.rating_code,
                    s.matched_genres,
                    (s.matched_genres * 3 + s.matched_studios * 2 + s.same_type)::integer AS relevance_score
                FROM scored s
                WHERE s.matched_genres > 0 OR s.matched_studios > 0
                ORDER BY
                    (s.matched_genres * 3 + s.matched_studios * 2 + s.same_type) DESC,
                    s.score DESC NULLS LAST,
                    s.popularity ASC NULLS LAST
                LIMIT v_limit;
            END;
            $function$;
        SQL);

        // Append synopsis & trailer_youtube_id di akhir daftar kolom view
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
                a.community_review_count,
                a.synopsis,
                a.trailer_youtube_id
            FROM anitrack.anime_cinema_map m
            JOIN anitrack.anime a ON a.anime_id = m.anime_id
            JOIN anitrack.media_type mt ON mt.type_id = a.type_id
            LEFT JOIN anitrack.age_rating ar ON ar.rating_id = a.rating_id
            WHERE m.screening_status IN ('NOW_SHOWING', 'UPCOMING');
        SQL);
    }
}
