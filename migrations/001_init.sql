CREATE TABLE category (
	id INTEGER PRIMARY KEY,
	name TEXT NOT NULL UNIQUE,
	slug TEXT NOT NULL UNIQUE,
	color TEXT NOT NULL,
	phrase TEXT NOT NULL,
	created_by_ai INTEGER NOT NULL DEFAULT 0 CHECK (created_by_ai IN (0, 1)),
	created_at TEXT NOT NULL
);

CREATE TABLE book (
	id INTEGER PRIMARY KEY,
	profile TEXT NOT NULL CHECK (profile IN ('anton', 'anna')),
	list TEXT NOT NULL CHECK (list IN ('read', 'wish')),
	title TEXT,
	author TEXT,
	category_id INTEGER REFERENCES category (id) ON DELETE SET NULL,
	read_on TEXT,
	read_precision TEXT CHECK (read_precision IN ('day', 'month', 'year')),
	unfinished INTEGER NOT NULL DEFAULT 0 CHECK (unfinished IN (0, 1)),
	status TEXT NOT NULL CHECK (status IN ('pending', 'done', 'failed')),
	source TEXT NOT NULL CHECK (source IN ('photo', 'manual', 'import')),
	photo_path TEXT,
	cover_source TEXT NOT NULL CHECK (cover_source IN ('candidate', 'photo', 'none')),
	cover_candidate_id INTEGER REFERENCES cover_candidate (id) ON DELETE SET NULL,
	locked_fields TEXT NOT NULL DEFAULT '[]',
	created_at TEXT NOT NULL,
	updated_at TEXT NOT NULL,
	CHECK (
		(list = 'read' AND read_on IS NOT NULL AND read_precision IS NOT NULL)
		OR (list = 'wish' AND read_on IS NULL AND read_precision IS NULL)
	)
);

CREATE INDEX book_profile_list_read_on ON book (profile, list, read_on);

CREATE TABLE cover_candidate (
	id INTEGER PRIMARY KEY,
	book_id INTEGER NOT NULL REFERENCES book (id) ON DELETE CASCADE,
	url TEXT NOT NULL,
	volume_id TEXT,
	published_year INTEGER,
	position INTEGER NOT NULL
);

CREATE INDEX cover_candidate_book ON cover_candidate (book_id, position);

CREATE TABLE job (
	id INTEGER PRIMARY KEY,
	book_id INTEGER NOT NULL UNIQUE REFERENCES book (id) ON DELETE CASCADE,
	kind TEXT NOT NULL CHECK (kind IN ('recognize_photo', 'enrich_text')),
	attempts INTEGER NOT NULL DEFAULT 0,
	run_after INTEGER NOT NULL,
	locked_until INTEGER,
	last_error TEXT,
	created_at TEXT NOT NULL
);

CREATE INDEX job_run_after ON job (run_after);

CREATE TABLE wish_share (
	id INTEGER PRIMARY KEY,
	profile TEXT NOT NULL CHECK (profile IN ('anton', 'anna')),
	token TEXT NOT NULL UNIQUE,
	created_at TEXT NOT NULL,
	revoked_at TEXT
);

CREATE UNIQUE INDEX wish_share_active ON wish_share (profile) WHERE revoked_at IS NULL;

CREATE TABLE reservation (
	id INTEGER PRIMARY KEY,
	book_id INTEGER NOT NULL UNIQUE REFERENCES book (id) ON DELETE CASCADE,
	visitor_hash TEXT NOT NULL,
	created_at INTEGER NOT NULL
);

CREATE TABLE reservation_attempt (
	id INTEGER PRIMARY KEY,
	ip_hash TEXT NOT NULL,
	created_at INTEGER NOT NULL
);

CREATE INDEX reservation_attempt_ip ON reservation_attempt (ip_hash, created_at);

CREATE TABLE photo_deleted (
	path TEXT PRIMARY KEY,
	deleted_at INTEGER NOT NULL
);

CREATE TABLE import_run (
	profile TEXT PRIMARY KEY CHECK (profile IN ('anton', 'anna')),
	imported_at TEXT NOT NULL,
	count INTEGER NOT NULL
);
