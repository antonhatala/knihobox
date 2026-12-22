ALTER TABLE cover_candidate ADD COLUMN source TEXT NOT NULL DEFAULT 'google';
ALTER TABLE cover_candidate ADD COLUMN isbn TEXT;
ALTER TABLE cover_candidate ADD COLUMN file_path TEXT;

CREATE TABLE job_new (
	id INTEGER PRIMARY KEY,
	book_id INTEGER NOT NULL UNIQUE REFERENCES book (id) ON DELETE CASCADE,
	kind TEXT NOT NULL CHECK (kind IN ('recognize_photo', 'enrich_text', 'find_covers')),
	attempts INTEGER NOT NULL DEFAULT 0,
	run_after INTEGER NOT NULL,
	locked_until INTEGER,
	last_error TEXT,
	created_at TEXT NOT NULL
);

INSERT INTO job_new (id, book_id, kind, attempts, run_after, locked_until, last_error, created_at)
SELECT id, book_id, kind, attempts, run_after, locked_until, last_error, created_at FROM job;

DROP TABLE job;

ALTER TABLE job_new RENAME TO job;

CREATE INDEX job_run_after ON job (run_after);
