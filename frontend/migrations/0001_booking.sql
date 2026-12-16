CREATE TABLE accounts (
  id TEXT PRIMARY KEY, email TEXT NOT NULL UNIQUE COLLATE NOCASE, name TEXT NOT NULL,
  role TEXT NOT NULL, salt TEXT NOT NULL, digest TEXT NOT NULL, active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE sessions (token TEXT PRIMARY KEY, account_id TEXT NOT NULL REFERENCES accounts(id), expires INTEGER NOT NULL);
CREATE TABLE login_attempts (bucket TEXT PRIMARY KEY, count INTEGER NOT NULL, expires INTEGER NOT NULL);
CREATE TABLE rooms (
  id TEXT PRIMARY KEY, code TEXT NOT NULL UNIQUE COLLATE NOCASE, name TEXT NOT NULL,
  capacity INTEGER, status TEXT NOT NULL, door_id INTEGER NOT NULL UNIQUE,
  qr TEXT NOT NULL UNIQUE DEFAULT (lower(hex(randomblob(24))))
);
CREATE TABLE bookings (
  id TEXT PRIMARY KEY, owner TEXT NOT NULL REFERENCES accounts(id), room TEXT NOT NULL REFERENCES rooms(id),
  status TEXT NOT NULL, data TEXT NOT NULL, version INTEGER NOT NULL DEFAULT 1, claim INTEGER NOT NULL DEFAULT 0
);
CREATE INDEX booking_owner ON bookings(owner);
CREATE UNIQUE INDEX one_active_visit ON bookings(owner) WHERE status = 'checked_in' OR claim > 0;
CREATE TABLE documents (id TEXT PRIMARY KEY, owner TEXT NOT NULL REFERENCES accounts(id), name TEXT NOT NULL, created INTEGER NOT NULL);
CREATE TABLE document_chunks (document TEXT NOT NULL REFERENCES documents(id) ON DELETE CASCADE, part INTEGER NOT NULL, bytes BLOB NOT NULL, PRIMARY KEY(document,part));
CREATE TABLE booking_log (id INTEGER PRIMARY KEY, booking TEXT NOT NULL, actor TEXT NOT NULL, action TEXT NOT NULL, occurred INTEGER NOT NULL DEFAULT (unixepoch()));
CREATE TRIGGER booking_creation AFTER INSERT ON bookings BEGIN
  INSERT INTO booking_log(booking,actor,action) VALUES(NEW.id,NEW.owner,'submitted');
END;
CREATE TRIGGER booking_update AFTER UPDATE OF status ON bookings WHEN OLD.status != NEW.status BEGIN
  INSERT INTO booking_log(booking,actor,action) VALUES(NEW.id,coalesce(json_extract(NEW.data,'$.lastActor'),NEW.owner),NEW.status);
END;
