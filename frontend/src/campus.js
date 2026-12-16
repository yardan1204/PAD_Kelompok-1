import { publishedRoomSchedule } from './publishedRoomSchedule.js'

export const roomTypeLabels = {
  Laboratorium: "Computer Lab",
  "Ruang kelas": "Class Lab",
  Studio: "Studio",
  Workshop: "Workshop",
};

export const buildingLabel = (name) => name.replace(/\s*\([^()]*\)\s*$/, "");

export function roomTypeLabel(type) {
  return Object.hasOwn(roomTypeLabels, type) ? roomTypeLabels[type] : type;
}

// [id, name, public code, building, floor, type, capacity, computers]
const roomRows = [
  ["TULT-0805", "R1", "TULT-0805", "tult", 8, "Laboratorium", 48, 48],
  ["TULT-0807", "R2", "TULT-0807", "tult", 8, "Laboratorium", 48, 48],
  ["TULT-0819", "R3", "TULT-0819", "tult", 8, "Ruang kelas", 50, 0],
  ["TULT-0906", "R5", "TULT-0906", "tult", 9, "Laboratorium", 48, 48],
  ["TULT-0912", "R6", "TULT-0912", "tult", 9, "Ruang kelas", 48, 0],
  ["TULT-0913", "R7", "TULT-0913", "tult", 9, "Laboratorium", 48, 48],
  ["KU2.02.04", "C1", "KU2.02.04", "ku2", 2, "Ruang kelas", 80, 0],
  ["KU2.02.10", "L3", "KU2.02.10", "ku2", 2, "Ruang kelas", 48, 0],
  ["KU2.02.09", "L4", "KU2.02.09", "ku2", 2, "Laboratorium", 48, 45],
  ["KU2.02.06", "L5", "KU2.02.06", "ku2", 2, "Laboratorium", 56, 50],
  ["KU2.02.12", "L6", "KU2.02.12", "ku2", 2, "Laboratorium", 48, 48],
  ["KU2.02.01", "L8", "KU2.02.01", "ku2", 2, "Ruang kelas", 56, 0],
  ["TULT-ELOG", "E-Log", "E-Log", "tult", "", "Laboratorium", 27, 9],
  ["MANUF-M1", "M1", "M1", "manuf", "", "Laboratorium", 51, 51],
  ["MANUF-WAREHOUSE", "Warehouse", "Warehouse", "manuf", "", "Laboratorium", 48, 48],
  ["TULT-0820", "Studio", "TULT-0820", "tult", 8, "Studio", null, 0],
  ["KU2-APKE", "APK&E", "APK&E", "ku2", "", "Workshop", 30, 0],
];

export const rooms = roomRows.map(
  ([id, name, code, buildingId, floor, type, capacity, computers]) => ({
    id, name, code, buildingId, floor, type, capacity,
    status: "available",
    facilities: computers ? ["Komputer"] : [],
    facilityCounts: computers ? { Komputer: computers } : {},
  }),
);

export const campusZone = 'Asia/Jakarta'

const dateKeyFormatter = new Intl.DateTimeFormat('en-CA', {
  timeZone: campusZone, year: 'numeric', month: '2-digit', day: '2-digit',
})

export function dateKey(now = new Date()) {
  return dateKeyFormatter.format(now)
}

export function addDays(date, offset) {
  const value = new Date(`${date}T00:00:00Z`)
  value.setUTCDate(value.getUTCDate() + offset)
  return value.toISOString().slice(0, 10)
}

export function displayDate(date, options = { day: 'numeric', month: 'long', year: 'numeric' }) {
  return new Intl.DateTimeFormat('id-ID', { ...options, timeZone: campusZone })
    .format(new Date(`${date}T00:00:00+07:00`))
}

export function isSunday(date) {
  return new Date(date + "T00:00:00Z").getUTCDay() === 0;
}

export function startOfWeek(date) {
  const day = new Date(`${date}T00:00:00Z`).getUTCDay()
  return addDays(date, -((day + 6) % 7))
}

function publishedEvents(date, holidays) {
  return (publishedRoomSchedule[date] ?? [])
    .filter(([, , , title]) => (title.toUpperCase() === 'LIBUR') === holidays)
    .map(([roomId, start, end, title]) => ({
      id: 'class-' + date + '-' + roomId + '-' + start, roomId, date, start, end, title,
    }))
}

export function roomClosures(date) {
  return publishedEvents(date, true)
}

export function hasRecurringSchedule(roomId) {
  return Object.values(publishedRoomSchedule).some(rows => rows.some(([id]) => id === roomId))
}

export function schedulesForDay(date, changes = [], includeCancelled = false) {
  const published = publishedEvents(date, false)
  const overridden = new Set(changes.map(item => item.id))
  return [...published.filter(item => !overridden.has(item.id)), ...changes.filter(item => item.date === date)]
    .filter(item => includeCancelled || !['cancelled', 'deleted'].includes(item.state))
    .filter(item => item.state !== 'deleted')
    .sort((a, b) => a.start.localeCompare(b.start))
}

export function withinCheckInWindow(booking, now = Date.now()) {
  const date = dateKey(new Date(now));
  if (!bookingIncludesDate(booking, date)) return false;
  if (booking.checkIns?.some(visit => visit.date === date && visit.checkedOutAt)) return false;
  const start = Date.parse(date + "T" + booking.start + ":00+07:00");
  const end = Date.parse(date + "T" + booking.end + ":00+07:00");
  return now >= start && now < end;
}

export function bookingIncludesDate(booking, date) {
  return booking.date <= date && date <= (booking.endDate || booking.date);
}

export function bookingCheckIns(booking) {
  return booking.checkIns ?? (booking.checkedInAt ? [{
    date: dateKey(new Date(booking.checkedInAt)),
    checkedInAt: booking.checkedInAt,
    checkedOutAt: booking.checkedOutAt,
  }] : []);
}

export function canDecideBooking(current, next) {
  return (current === "pending" && ["approved", "revision", "rejected"].includes(next)) ||
    (current === "approved" && next === "rejected");
}

export const statusLabels = {
  pending: 'Menunggu',
  revision: 'Perlu revisi',
  approved: 'Disetujui',
  rejected: 'Ditolak',
  cancelled: 'Dibatalkan',
  checked_in: 'Sedang digunakan',
  completed: 'Selesai',
}

// Kalender Integra Lab mencakup slot 21:00–21:30 WIB.
export const calendarStartMinute = 6 * 60;
export const calendarEndMinute = 21 * 60 + 30;
export const calendarSlotMinutes = 30;

export function roomCalendarEvents(date, changes, bookings, rooms = []) {
  if (isSunday(date)) return rooms.map(room => ({
    id: 'closed-' + room.id + '-' + date, roomId: room.id, date, start: '06:00', end: '21:30', title: 'Libur', status: 'closed',
  }));
  return [
    ...schedulesForDay(date, changes).map(e => ({ ...e, status: 'class' })),
    ...roomClosures(date).map(e => ({ ...e, status: 'closed' })),
    ...bookings.filter(b => ['approved','pending','checked_in','completed'].includes(b.status) && bookingIncludesDate(b,date))
      .map(b => ({ ...b, date })),
  ];
}

export function roomCommitments(roomId, date, bookings, changes, excludeId) {
  if (isSunday(date)) return [{ start: '00:00', end: '24:00', title: 'Tutup hari Minggu', reason: 'Booking ruangan tidak tersedia pada hari Minggu.' }]
  return [
    ...roomClosures(date).filter(e => e.roomId === roomId)
      .map(e => ({ ...e, title: 'Ruangan tutup', reason: 'Ruangan tutup pada waktu tersebut.' })),
    ...schedulesForDay(date, changes).filter(e => e.roomId === roomId)
      .map(e => ({ ...e, reason: 'Jam tersebut berbenturan dengan jadwal kuliah.' })),
    ...bookings.filter(b => b.roomId === roomId && (!excludeId || b.id !== excludeId) &&
      ['approved','pending','checked_in'].includes(b.status) && bookingIncludesDate(b, date))
      .map(b => ({ ...b, reason: 'Jam tersebut berbenturan dengan peminjaman lain.' })),
  ].sort((a,b) => a.start.localeCompare(b.start) || a.end.localeCompare(b.end))
}

export function checkBooking(booking, room, bookings, now = new Date(), changes = []) {
  if (!room || room.status !== 'available') return 'Ruangan sedang tidak dapat dipinjam.'
  if (!booking.title.trim()) return 'Isi nama kegiatan.'
  if (!booking.date || !booking.start || !booking.end) return 'Isi tanggal dan kedua jam.'
  const endDate = booking.endDate || booking.date;
  const last = Date.parse(endDate + 'T00:00:00Z');
  if (!Number.isFinite(last) || endDate < booking.date) return 'Tanggal selesai tidak boleh sebelum tanggal mulai.'
  if (booking.start >= booking.end) return 'Jam selesai harus setelah jam mulai.'
  const first = Date.parse(`${booking.date}T${booking.start}:00+07:00`);
  if (!Number.isFinite(first) || first <= now) {
    return 'Pilih waktu mulai setelah waktu saat ini (WIB).'
  }
  if (!Number.isInteger(booking.participants) || booking.participants < 1 || (room.capacity != null && booking.participants > room.capacity)) {
    if (room.capacity == null) return "Jumlah peserta minimal 1 orang."
    return `Jumlah peserta harus antara 1 dan ${room.capacity}.`
  }

  if (last - Date.parse(booking.date + 'T00:00:00Z') > 366 * 86400000) return 'Rentang peminjaman maksimal 366 hari antara tanggal mulai dan selesai.'
  for (let date = booking.date; date <= endDate; date = addDays(date, 1)) {
    const clash = roomCommitments(room.id, date, bookings, changes, booking.id)
      .find(event => event.start < booking.end && booking.start < event.end)
    if (clash) return clash.reason + ' ' + displayDate(date) + ' · ' + clash.start + '–' + clash.end + ' WIB.'
  }
  return ''
}
