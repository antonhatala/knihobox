INSERT INTO book (id, profile, list, title, author, category_id, read_on, read_precision, unfinished, status, source, photo_path, cover_source, cover_candidate_id, locked_fields, created_at, updated_at) VALUES
(201, 'anton', 'read', 'Saturnin', 'Zdeněk Jirotka', (SELECT id FROM category WHERE slug = 'roman'), '2026-11-12', 'day', 0, 'done', 'photo', 'anton/e2e00000000000000000000000000201.jpg', 'none', NULL, '[]', '2026-11-12T10:00:00+01:00', '2026-11-12T10:00:00+01:00'),
(202, 'anton', 'read', 'Ztracená obálka', 'Jan Vymyšlený', (SELECT id FROM category WHERE slug = 'roman'), '2026-10-01', 'day', 0, 'done', 'photo', 'anton/e2e00000000000000000000000000202.jpg', 'none', NULL, '[]', '2026-10-01T10:00:00+02:00', '2026-10-01T10:00:00+02:00'),
(203, 'anton', 'read', 'Bez fotky', 'Eva Vymyšlená', (SELECT id FROM category WHERE slug = 'fantasy'), '2026-09-01', 'day', 0, 'done', 'manual', NULL, 'none', NULL, '[]', '2026-09-01T10:00:00+02:00', '2026-09-01T10:00:00+02:00');
INSERT INTO cover_candidate (id, book_id, url, volume_id, published_year, position, file_path) VALUES
(301, 201, 'https://books.google.com/e2e-cover-2022', 'a', 2022, 0, 'e2e00000000000000000000000000301.jpg'),
(302, 201, 'https://books.google.com/e2e-cover-2008', 'b', 2008, 1, 'e2e00000000000000000000000000302.jpg'),
(303, 201, 'https://books.google.com/e2e-cover-1990', 'c', 1990, 2, 'e2e00000000000000000000000000303.jpg'),
(304, 202, 'https://books.google.com/nonexistent-cover', 'd', 2015, 0, 'e2e00000000000000000000000000304.jpg'),
(305, 203, 'https://books.google.com/nonexistent-cover-2', 'e', NULL, 0, 'e2e00000000000000000000000000305.jpg');
UPDATE book SET cover_source = 'candidate', cover_candidate_id = 301 WHERE id = 201;
UPDATE book SET cover_source = 'candidate', cover_candidate_id = 304 WHERE id = 202;
UPDATE book SET cover_source = 'candidate', cover_candidate_id = 305 WHERE id = 203;
