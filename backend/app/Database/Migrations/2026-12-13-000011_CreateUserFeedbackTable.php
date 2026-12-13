<?php

namespace App\Database\Migrations;

use CodeIgniter\Database\Migration;

/**
 * Migrasi 000011 — Tabel Masukan & Saran Pengunjung (`anitrack.user_feedback`)
 *
 * Menyimpan masukan, saran fitur, laporan kendala, dan permintaan judul anime
 * dari pengunjung publik (tanpa wajib login) maupun member terdaftar,
 * untuk ditinjau dan dikelola melalui Panel Administrator.
 */
class CreateUserFeedbackTable extends Migration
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
            CREATE TABLE IF NOT EXISTS anitrack.user_feedback (
                feedback_id serial PRIMARY KEY,
                user_id integer,
                sender_name character varying(80),
                sender_contact character varying(120),
                category character varying(30) NOT NULL DEFAULT 'FEATURE',
                message text NOT NULL,
                page_url character varying(255),
                status character varying(20) NOT NULL DEFAULT 'NEW',
                admin_note text,
                resolved_by integer,
                created_at timestamptz NOT NULL DEFAULT now(),
                updated_at timestamptz NOT NULL DEFAULT now(),
                CONSTRAINT uf_user_id_fkey FOREIGN KEY (user_id)
                    REFERENCES anitrack.app_user(user_id) ON DELETE SET NULL,
                CONSTRAINT uf_resolved_by_fkey FOREIGN KEY (resolved_by)
                    REFERENCES anitrack.app_user(user_id) ON DELETE SET NULL,
                CONSTRAINT uf_category_check CHECK (
                    category IN ('FEATURE', 'BUG', 'ANIME_REQUEST', 'OTHER')
                ),
                CONSTRAINT uf_status_check CHECK (
                    status IN ('NEW', 'READ', 'RESOLVED')
                ),
                CONSTRAINT uf_message_check CHECK (
                    char_length(btrim(message)) >= 10 AND char_length(message) <= 1000
                ),
                CONSTRAINT uf_admin_note_check CHECK (
                    admin_note IS NULL OR char_length(admin_note) <= 400
                )
            );
        SQL);

        $this->db->query(<<<'SQL'
            CREATE INDEX IF NOT EXISTS idx_user_feedback_status_created
                ON anitrack.user_feedback (status, created_at DESC);
        SQL);

        // Pasang trigger audit otomatis pada tabel user_feedback
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_user_feedback ON anitrack.user_feedback;');
        $this->db->query(<<<'SQL'
            CREATE TRIGGER trg_audit_user_feedback
            AFTER INSERT OR UPDATE OR DELETE ON anitrack.user_feedback
            FOR EACH ROW EXECUTE FUNCTION anitrack.fn_audit('feedback_id');
        SQL);

        // Berikan hak akses tabel & sequence kepada role aplikasi (least privilege) bila ada
        $this->db->query(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'r_anicine_app') THEN
                    GRANT SELECT, INSERT, UPDATE, DELETE ON anitrack.user_feedback TO r_anicine_app;
                    GRANT USAGE, SELECT ON SEQUENCE anitrack.user_feedback_feedback_id_seq TO r_anicine_app;
                END IF;
            END $$;
        SQL);
    }

    public function down(): void
    {
        $this->db->query('SET search_path TO anitrack, public;');
        $this->db->query('DROP TRIGGER IF EXISTS trg_audit_user_feedback ON anitrack.user_feedback;');
        $this->db->query('DROP TABLE IF EXISTS anitrack.user_feedback CASCADE;');
    }
}
