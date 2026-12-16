import {
  addDays,
  dateKey,
  rooms,
  bookingCheckIns,
  bookingIncludesDate,
  schedulesForDay,
  startOfWeek,
} from "./campus.js";

export const hour = 3600000;
export const initialOperations = {
  visits: [],
  readings: [],
  pcs: [],
  tickets: [],
  slaHours: 24,
};
export const roomStates = {
  available: "Tersedia",
  booked: "Terjadwal",
  occupied: "Digunakan",
  maintenance: "Perawatan",
};
export const localTime = (t) =>
  t == null
    ? "—"
    : new Date(t).toLocaleString("id-ID", {
        timeZone: "Asia/Jakarta",
        hour12: false,
      });
const at = (date, time) => Date.parse(date + "T" + time + ":00+07:00");
const span = (b) => [at(b.date, b.start), at(b.date, b.end)];
function events(roomId, date, bookings, schedules) {
  return [
    ...schedulesForDay(date, schedules),
    ...bookings.filter(
      (b) =>
        bookingIncludesDate(b, date) &&
        ["approved", "checked_in", "completed"].includes(b.status),
    ).map(item => ({ ...item, date })),
  ].filter((b) => b.roomId === roomId);
}
export function liveStatus(room, visits, bookings, now, schedules) {
  if (bookings.some((b) => b.roomId === room.id && b.status === "checked_in"))
    return "occupied";
  if (visits.some((v) => v.roomId === room.id && !v.out)) return "occupied";
  if (room.status === "maintenance") return "maintenance";
  return events(room.id, dateKey(new Date(now)), bookings, schedules).some(
    (b) => {
      const [start, end] = span(b);
      return start <= now && now < end;
    },
  )
    ? "booked"
    : "available";
}
function union(intervals, min, max) {
  let total = 0,
    cursor = min;
  for (const [start, end] of intervals.sort((a, b) => a[0] - b[0])) {
    total += Math.max(0, Math.min(max, end) - Math.max(cursor, start));
    cursor = Math.max(cursor, end);
  }
  return total;
}
export function utilization(room, visits, bookings, day, now, schedules) {
  const week = startOfWeek(day);
  return periodUtilization(
    room,
    visits,
    bookings,
    week,
    addDays(week, 4),
    now,
    schedules,
  );
}

export function periodUtilization(
  room,
  visits,
  bookings,
  first,
  last,
  now,
  schedules,
) {
  let available = 0,
    actual = 0,
    scheduled = 0;
  const intervals = visits
    .filter((v) => v.roomId === room.id)
    .map((v) => [v.in, v.out ?? now])
    .concat(
      bookings
        .filter((b) => b.roomId === room.id)
        .flatMap(b => bookingCheckIns(b).map(visit => [visit.checkedInAt, visit.checkedOutAt ?? now])),
    );
  const lastElapsed = dateKey(new Date(now));
  for (
    let date = first;
    date <= last && date <= lastElapsed;
    date = addDays(date, 1)
  ) {
    const weekday = new Date(date + "T00:00:00Z").getUTCDay();
    if (weekday === 0 || weekday === 6) continue;
    const start = at(date, "07:00"),
      end = Math.min(at(date, "17:00"), now);
    if (end <= start) continue;
    available += end - start;
    actual += union([...intervals], start, end);
    scheduled += union(
      events(room.id, date, bookings, schedules).map(span),
      start,
      end,
    );
  }
  const rate =
    available && room.status !== "maintenance"
      ? (actual / available) * 100
      : null;
  return {
    actual: actual / hour,
    scheduled: scheduled / hour,
    available: available / hour,
    rate,
    category:
      rate === null
        ? "—"
        : rate < 30
          ? "Underutilized"
          : rate >= 80
            ? "Overutilized"
            : "Normal",
  };
}
export function recordAttendance(
  state,
  { roomId, person, name, action },
  now = Date.now(),
  inventory = rooms,
) {
  const key = person.trim().toUpperCase(),
    room = inventory.find((r) => r.id === roomId);
  if (!key || !room) throw Error("Pilih ruang dan isi ID peserta.");
  const open = state.visits.find((v) => v.person === key && v.out === null);
  if (action === "out") {
    if (!open || open.roomId !== roomId)
      throw Error("Peserta belum check-in di ruangan ini.");
    return {
      ...state,
      visits: state.visits.map((v) => (v === open ? { ...v, out: now } : v)),
    };
  }
  if (action !== "in" || !name.trim())
    throw Error("Isi nama peserta untuk check-in.");
  if (open)
    throw Error(
      "Peserta sudah check-in di " +
        open.roomId +
        ". Catat checkout terlebih dahulu.",
    );
  if (room.status === "maintenance")
    throw Error("Ruangan sedang dalam perawatan.");
  if (
    state.visits.filter((v) => v.roomId === roomId && !v.out).length >=
    room.capacity
  )
    throw Error("Kapasitas ruang sudah penuh.");
  return {
    ...state,
    visits: [
      {
        id: crypto.randomUUID(),
        roomId,
        person: key,
        name: name.trim(),
        in: now,
        out: null,
      },
      ...state.visits,
    ],
  };
}
export function approvalSla(b, now, defaultHours = 24) {
  if (!b.submittedAt) return "Waktu pengajuan lama tidak tercatat";
  if (b.status === "cancelled" && !b.decidedAt) return "Dibatalkan";
  if (!b.decidedAt && b.status !== "pending")
    return "Waktu keputusan tidak tercatat";
  const deadline = b.submittedAt + (b.slaHours ?? defaultHours) * hour;
  const minutes = Math.ceil(Math.abs(deadline - (b.decidedAt ?? now)) / 60000);
  const duration = Math.floor(minutes / 60) + " j " + (minutes % 60) + " m";
  return b.decidedAt
    ? b.decidedAt <= deadline
      ? "Tepat waktu"
      : "Terlambat " + duration
    : (now > deadline ? "Lewat " : "Tersisa ") + duration;
}
export function normalizeSnapshot(data, inventory = rooms) {
  if (
    data?.source !== "veyon" ||
    !Number.isFinite(Date.parse(data.measuredAt)) ||
    Date.parse(data.measuredAt) > Date.now() + 60000 ||
    !Array.isArray(data.rooms) ||
    !data.rooms.length
  )
    throw Error("Snapshot Veyon tidak valid.");
  const seen = new Set();
  return data.rooms.map(({ roomId: code, used, idle, unknown }) => {
    const roomId = inventory.find(
      (r) => r.id === code || (r.code && r.code === code),
    )?.id;
    if (
      !inventory.some((r) => r.id === roomId) ||
      seen.has(roomId) ||
      ![used, idle, unknown].every((n) => Number.isSafeInteger(n) && n >= 0) ||
      used + idle + unknown < 1
    )
      throw Error("Inventaris atau hasil pembacaan PC tidak valid.");
    seen.add(roomId);
    return {
      roomId,
      used,
      idle,
      unknown,
      measuredAt: Date.parse(data.measuredAt),
    };
  });
}

export function addMeterReadings(state, samples, source, inventory = rooms) {
  if (!Array.isArray(samples) || samples.length === 0)
    throw Error("File meter harus berisi pembacaan.");
  const indexed = new Map(
    state.readings.map((r) => [r.roomId + "/" + r.time, r]),
  );
  for (const sample of samples) {
    const { watts, kwh } = sample;
    const roomId = inventory.find(
      (r) => r.id === sample.roomId || (r.code && r.code === sample.roomId),
    )?.id;
    const time = Date.parse(sample.measuredAt);
    if (
      !inventory.some((r) => r.id === roomId) ||
      !Number.isFinite(time) ||
      time > Date.now() + 60000 ||
      ![watts, kwh].every((n) => Number.isFinite(n) && n >= 0)
    )
      throw Error("Periksa ruangan, waktu, W dan kWh pada pembacaan meter.");
    const key = roomId + "/" + time;
    const existing = indexed.get(key);
    if (existing && (existing.watts !== watts || existing.kwh !== kwh))
      throw Error("Ada pembacaan berbeda untuk waktu dan ruang yang sama.");
    if (!existing)
      indexed.set(key, {
        id: crypto.randomUUID(),
        roomId,
        time,
        watts,
        kwh,
        source,
      });
  }
  const readings = [...indexed.values()].sort((a, b) => a.time - b.time);
  const last = new Map();
  for (const r of readings) {
    if (last.has(r.roomId) && r.kwh < last.get(r.roomId))
      throw Error(
        "kWh kumulatif berkurang. Periksa urutan waktu dan data meter.",
      );
    last.set(r.roomId, r.kwh);
  }
  return { ...state, readings: readings.reverse() };
}
