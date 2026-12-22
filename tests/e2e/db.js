// @ts-check
const fs = require('fs');
const path = require('path');
const { DatabaseSync } = require('node:sqlite');

const repoRoot = path.resolve(__dirname, '../..');
const dbFile = path.join(repoRoot, 'var/knihobox.db');

function resetDb() {
	for (const suffix of ['', '-wal', '-shm', '-journal']) {
		fs.rmSync(dbFile + suffix, { force: true });
	}

	const db = new DatabaseSync(dbFile);
	db.exec('CREATE TABLE IF NOT EXISTS _migration (version TEXT PRIMARY KEY, applied_at TEXT NOT NULL)');
	const migrationsDir = path.join(repoRoot, 'migrations');
	for (const file of fs.readdirSync(migrationsDir).filter((f) => f.endsWith('.sql')).sort()) {
		db.exec(fs.readFileSync(path.join(migrationsDir, file), 'utf8'));
		db.prepare('INSERT INTO _migration (version, applied_at) VALUES (?, ?)').run(file.replace(/\.sql$/, ''), new Date().toISOString());
	}
	db.close();
	fs.chmodSync(dbFile, 0o666);
	fs.rmSync(path.join(repoRoot, 'temp/login-throttle.json'), { force: true });
	fs.rmSync(path.join(repoRoot, 'var/covers'), { recursive: true, force: true });
}

/**
 * @param {string} sql
 */
function runSql(sql) {
	const db = new DatabaseSync(dbFile);
	db.exec('PRAGMA foreign_keys = ON');
	db.exec(sql);
	db.close();
}

/**
 * @param {string} file
 */
function runSqlFile(file) {
	runSql(fs.readFileSync(path.join(__dirname, file), 'utf8'));
}

/**
 * @param {string} relative
 */
function placePhoto(relative) {
	const target = path.join(repoRoot, 'var/photos', relative);
	fs.mkdirSync(path.dirname(target), { recursive: true });
	fs.copyFileSync(path.join(repoRoot, 'tests/fixtures/cover.jpg'), target);
	fs.chmodSync(target, 0o666);
}

/**
 * @param {string} name
 */
function placeCover(name) {
	const target = path.join(repoRoot, 'var/covers', name);
	fs.mkdirSync(path.dirname(target), { recursive: true });
	fs.copyFileSync(path.join(repoRoot, 'tests/fixtures/cover.jpg'), target);
	fs.chmodSync(target, 0o666);
}

module.exports = { resetDb, runSql, runSqlFile, placePhoto, placeCover };
