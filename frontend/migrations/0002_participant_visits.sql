CREATE TABLE participant_visits (
  booking TEXT NOT NULL REFERENCES bookings(id) ON DELETE CASCADE,
  account TEXT NOT NULL REFERENCES accounts(id),
  date TEXT NOT NULL,
  checkedInAt INTEGER NOT NULL,
  checkedOutAt INTEGER,
  PRIMARY KEY (booking, account, date)
);
CREATE UNIQUE INDEX one_active_participant_visit ON participant_visits(account) WHERE checkedOutAt IS NULL;
