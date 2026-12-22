UPDATE book
SET locked_fields = (SELECT json_group_array(value) FROM json_each(book.locked_fields) WHERE value <> 'cover')
WHERE source = 'import';

INSERT INTO job (book_id, kind, attempts, run_after, locked_until, last_error, created_at)
SELECT id, 'find_covers', 0, CAST(strftime('%s', 'now') AS INTEGER), NULL, NULL, strftime('%Y-%m-%dT%H:%M:%S+00:00', 'now')
FROM book
WHERE title IS NOT NULL
ON CONFLICT (book_id) DO NOTHING;
