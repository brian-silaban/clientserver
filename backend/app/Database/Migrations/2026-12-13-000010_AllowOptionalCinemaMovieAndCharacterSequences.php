<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi 000010 — Opsi B Penayangan Bioskop & CRUD Karakter/Pengisi Suara Admin
 *
 * 1. Mengizinkan `cinema_movie_id` bernilai NULL pada `anitrack.anime_cinema_map`
 *    agar Admin dapat mengkurasi anime tayang di Medan tanpa wajib menautkan ID film mitra.
 * 2. Menambahkan sequence auto-increment pada `anitrack.character(character_id)` dan
 *    `anitrack.voice_actor(va_id)` agar Admin dapat menambah karakter & seiyuu baru.
 * 3. Memberikan hak `USAGE, SELECT` sequence baru ke role aplikasi `r_anicine_app`
 *    serta memasang audit trigger pada `character` & `voice_actor`.
 */
class AllowOptionalCinemaMovieAndCharacterSequences extends Migration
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

        // 1. Izinkan cinema_movie_id menjadi NULL (opsional pada Opsi B)
        $this->db->query('ALTER TABLE anitrack.anime_cinema_map ALTER COLUMN cinema_movie_id DROP NOT NULL;');

        // 2. Buat & tautkan sequence untuk anitrack.character.character_id (samakan owner dengan owner tabel)
        $this->db->query(<<<'SQL'
            CREATE SEQUENCE IF NOT EXISTS anitrack.character_character_id_seq;
            DO $$
            DECLARE
                v_owner name;
            BEGIN
                SELECT tableowner INTO v_owner
                FROM pg_tables
                WHERE schemaname = 'anitrack' AND tablename = 'character';
                IF v_owner IS NOT NULL THEN
                    EXECUTE format('ALTER SEQUENCE anitrack.character_character_id_seq OWNER TO %I', v_owner);
                END IF;
            END $$;
            ALTER SEQUENCE anitrack.character_character_id_seq OWNED BY anitrack.character.character_id;
            ALTER TABLE anitrack.character
                ALTER COLUMN character_id SET DEFAULT nextval('anitrack.character_character_id_seq');
            SELECT pg_catalog.setval(
                'anitrack.character_character_id_seq',
                GREATEST(COALESCE((SELECT MAX(character_id) FROM anitrack.character), 0), 1),
                true
            );
        SQL);

        // 3. Buat & tautkan sequence untuk anitrack.voice_actor.va_id (samakan owner dengan owner tabel)
        $this->db->query(<<<'SQL'
            CREATE SEQUENCE IF NOT EXISTS anitrack.voice_actor_va_id_seq;
            DO $$
            DECLARE
                v_owner name;
            BEGIN
                SELECT tableowner INTO v_owner
                FROM pg_tables
                WHERE schemaname = 'anitrack' AND tablename = 'voice_actor';
                IF v_owner IS NOT NULL THEN
                    EXECUTE format('ALTER SEQUENCE anitrack.voice_actor_va_id_seq OWNER TO %I', v_owner);
                END IF;
            END $$;
            ALTER SEQUENCE anitrack.voice_actor_va_id_seq OWNED BY anitrack.voice_actor.va_id;
            ALTER TABLE anitrack.voice_actor
                ALTER COLUMN va_id SET DEFAULT nextval('anitrack.voice_actor_va_id_seq');
            SELECT pg_catalog.setval(
                'anitrack.voice_actor_va_id_seq',
                GREATEST(COALESCE((SELECT MAX(va_id) FROM anitrack.voice_actor), 0), 1),
                true
            );
        SQL);

        // 4. Berikan hak akses sequence baru kepada role aplikasi (least privilege) bila role ada
        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'r_anicine_app') THEN
                    GRANT USAGE, SELECT ON SEQUENCE
                        anitrack.character_character_id_seq,
                        anitrack.voice_actor_va_id_seq
                    TO r_anicine_app;
                END IF;
            END $$;
        SQL);

        // 5. Pasang trigger audit pada tabel character dan voice_actor
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_character ON anitrack.character;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_character
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.character
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('character_id');
        SQL);

        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_voice_actor ON anitrack.voice_actor;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_voice_actor
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.voice_actor
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('va_id');
        SQL);
    }

    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');

        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_voice_actor ON anitrack.voice_actor;');
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_character ON anitrack.character;');

        $this->db->query('ALTER TABLE anitrack.voice_actor ALTER COLUMN va_id DROP DEFAULT;');
        $this->db->query('DROP SEQUENCE IF EXISTS anitrack.voice_actor_va_id_seq;');

        $this->db->query('ALTER TABLE anitrack.character ALTER COLUMN character_id DROP DEFAULT;');
        $this->db->query('DROP SEQUENCE IF EXISTS anitrack.character_character_id_seq;');

        // Kembalikan NOT NULL hanya apabila tidak ada baris bernilai NULL
        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                IF NOT EXISTS (SELECT 1 FROM anitrack.anime_cinema_map WHERE cinema_movie_id IS NULL) THEN
                    ALTER TABLE anitrack.anime_cinema_map ALTER COLUMN cinema_movie_id SET NOT NULL;
                END IF;
            END $$;
        SQL);
    }
}
