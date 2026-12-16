import test from "node:test";
import assert from "node:assert/strict";
import { saveRecord, removeRecord, ownsBooking } from "./management.js";
import { schedulesForDay, checkBooking } from "./campus.js";
import {
  addMeterReadings,
  initialOperations,
  liveStatus,
  periodUtilization,
} from "./operations.js";

const catalog = {
  buildings: [{ id: "building", name: "Gedung A" }],
  faculties: [{ id: "faculty", code: "FU", name: "Fakultas Uji" }],
  rooms: [],
  programs: [],
  schedules: [],
  users: [],
};
const fields = {
  name: "Studio",
  code: "A-01",
  facultyId: "faculty",
  buildingId: "building",
  capacity: 12,
  status: "available",
};

test("perubahan kode ruangan mempertahankan ID, QR, dan relasi gedung serta fakultas", () => {
  const data = saveRecord(catalog, "rooms", null, fields, "studio");
  const changed = saveRecord(data, "rooms", "studio", {
    ...fields,
    code: "A-02",
  });
  assert.equal(data.rooms[0].token, changed.rooms[0].token);
  assert.equal(changed.rooms[0].id, "studio");
  assert.throws(
    () => saveRecord(changed, "rooms", null, { ...fields, code: "a-02" }),
    /sudah digunakan/,
  );
  assert.throws(
    () => removeRecord(changed, "buildings", "building", [], initialOperations),
    /memiliki ruangan/,
  );
  assert.throws(
    () => removeRecord(changed, "faculties", "faculty", [], initialOperations),
    /memiliki ruangan/,
  );
  assert.throws(
    () =>
      removeRecord(
        changed,
        "rooms",
        "studio",
        [{ roomId: "studio" }],
        initialOperations,
      ),
    /peminjaman/,
  );
  assert.equal(
    removeRecord(changed, "rooms", "studio", [], initialOperations).rooms
      .length,
    0,
  );
});

test("jadwal berulang yang dipindah hanya menempati tanggal baru dan menghalangi peminjaman di jam itu", () => {
  const original = schedulesForDay("2026-12-14")[0];
  const moved = { ...original, date: "2026-12-19", roomId: "studio" };
  const draft = { ...moved, id: "booking", participants: 1 };
  const room = { ...fields, id: "studio" };
  assert(
    !schedulesForDay(original.date, [moved]).some((s) => s.id === original.id),
  );
  assert(
    schedulesForDay(moved.date, [moved]).some((s) => s.id === original.id),
  );
  assert.match(
    checkBooking(draft, room, [], new Date(0), [moved]),
    /jadwal kuliah/,
  );
  assert.equal(
    checkBooking(draft, room, [], new Date(0), [
      { ...moved, state: "cancelled" },
    ]),
    "",
  );
});

test("laporan menggabungkan jam QR dan absensi, serta melewati akhir pekan", () => {
  const room = { ...fields, id: "studio" };
  const start = Date.parse("2026-12-11T08:00:00+07:00"),
    end = start + 7200000;
  const booking = { roomId: room.id, status: "checked_in", checkedInAt: start };
  assert.notEqual(liveStatus(room, [], [booking], start), "occupied");
  const stats = periodUtilization(
    room,
    [{ roomId: room.id, in: start, out: end }],
    [{ ...booking, status: "completed", checkedOutAt: end }],
    "2026-12-11",
    "2026-12-13",
    Date.parse("2026-12-14T12:00:00+07:00"),
    [],
  );
  assert.equal(stats.actual, 2);
  assert.equal(stats.available, 10);
});

test("impor perangkat memakai kode publik ruang dan menyimpan referensi ID stabil", () => {
  const sample = {
    roomId: "A-01",
    watts: 30,
    kwh: 1,
    measuredAt: "2025-01-01T00:00:00Z",
  };
  const next = addMeterReadings(initialOperations, [sample], "Impor", [
    { ...fields, id: "studio" },
  ]);
  assert.equal(next.readings[0].roomId, "studio");
});

test("riwayat akun memakai ID pemohon dan mempertahankan data dari versi demo lama", () => {
  assert(ownsBooking({ requester: "Super Admin" }, { id: "demo" }));
  assert(!ownsBooking({ requester: "Super Admin" }, { id: "other" }));
  assert(
    !ownsBooking(
      { requesterId: "other", requester: "Super Admin" },
      { id: "demo" },
    ),
  );
});
