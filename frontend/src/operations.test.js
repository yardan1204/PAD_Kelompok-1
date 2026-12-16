import test from "node:test";
import assert from "node:assert/strict";
import { rooms } from "./campus.js";
import {
  liveStatus,
  utilization,
  recordAttendance,
  initialOperations,
  approvalSla,
  normalizeSnapshot,
  addMeterReadings,
  hour,
} from "./operations.js";
const room = rooms[0],
  roomId = room.id;
const monday = Date.parse("2026-10-12T07:00:00+07:00");
test("absensi berpasangan dan penggunaan ruang tidak menggandakan peserta", () => {
  const args = { roomId, person: "P1", name: "Contoh", action: "in" };
  let s = recordAttendance(initialOperations, args, monday);
  assert.throws(() => recordAttendance(s, args, monday));
  s = recordAttendance(s, { ...args, person: "P2" }, monday + hour);
  s = recordAttendance(s, { ...args, action: "out" }, monday + 2 * hour);
  assert.throws(() =>
    recordAttendance(s, { ...args, action: "out" }, monday + 3 * hour),
  );
  const schedules = [{ id: "test-class", roomId, date: "2026-10-12", start: "10:00", end: "12:00" }];
  const stats = utilization(
    room,
    s.visits,
    [],
    "2026-10-12",
    monday + 4 * hour,
    schedules,
  );
  assert.equal(stats.actual, 4);
  assert.equal(stats.available, 4);
  assert.equal(stats.scheduled, 1);
  assert.equal(stats.category, "Overutilized");
  assert.equal(liveStatus(room, s.visits, [], monday + 3 * hour), "occupied");
  assert.equal(liveStatus(room, [], [], monday + 3 * hour, schedules), "booked");
  assert.equal(liveStatus(room, [], [], monday, schedules), "available");
});
test("SLA memakai waktu keputusan yang tetap", () => {
  const b = {
    status: "approved",
    submittedAt: monday,
    decidedAt: monday + 24 * hour,
    slaHours: 24,
  };
  assert.equal(approvalSla(b, monday + 50 * hour), "Tepat waktu");
  assert.match(
    approvalSla(
      { ...b, decidedAt: null, status: "pending" },
      monday + 25 * hour,
    ),
    /Lewat/,
  );
});
test("impor meter idempoten dan menolak kWh mundur", () => {
  const reading = {
    roomId,
    watts: 140,
    kwh: 1,
    measuredAt: new Date(monday).toISOString(),
  };
  const s = addMeterReadings(initialOperations, [reading], "Impor meter");
  assert.equal(
    addMeterReadings(s, [reading], "Impor meter").readings.length,
    1,
  );
  assert.throws(() =>
    addMeterReadings(
      s,
      [
        {
          ...reading,
          kwh: 0,
          measuredAt: new Date(monday + hour).toISOString(),
        },
      ],
      "Impor meter",
    ),
  );
});
test("Veyon memisahkan PC tidak terbaca dan menolak angka negatif", () => {
  const snapshot = {
    source: "veyon",
    measuredAt: new Date(monday).toISOString(),
    rooms: [{ roomId, used: 1, idle: 2, unknown: 3 }],
  };
  assert.equal(normalizeSnapshot(snapshot)[0].unknown, 3);
  snapshot.rooms[0].idle = -1;
  assert.throws(() => normalizeSnapshot(snapshot));
});
