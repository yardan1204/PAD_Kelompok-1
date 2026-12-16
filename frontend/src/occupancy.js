import { addDays, bookingIncludesDate, schedulesForDay } from "./campus.js";

// Kalender jadwal Integra Lab 2026/2027 ganjil. Satu slot berlangsung 30 menit.
export const semesterStart = "2026-09-14";
export const weekStarts = Array.from({ length: 16 }, (_, w) => addDays(semesterStart, 7 * w));
export const slotTimes = Array.from({ length: 31 }, (_, i) =>
  String(6 + Math.floor(i / 2)).padStart(2, "0") + (i % 2 ? ":30" : ":00"));
const reserved = new Set(["approved", "checked_in", "completed"]);

export function dailyOccupancy(date, schedules, bookings) {
  const byRoom = new Map();
  const events = [...schedulesForDay(date, schedules), ...bookings.filter(
    booking => reserved.has(booking.status) && bookingIncludesDate(booking, date),
  )];
  for (const event of events) {
    const room = byRoom.get(event.roomId) ?? { slots: new Map(), shifts: 0 };
    let included = false;
    slotTimes.forEach((start, index) => {
      if (event.start >= (slotTimes[index + 1] ?? "21:30") || event.end <= start) return;
      const titles = room.slots.get(start) ?? new Set();
      titles.add(event.title);
      room.slots.set(start, titles);
      included = true;
    });
    if (included) room.shifts++;
    byRoom.set(event.roomId, room);
  }
  return byRoom;
}

export function semesterOccupancy(rooms, schedules, bookings) {
  const weeks = weekStarts.map(start => Array.from({ length: 6 }, (_, i) =>
    dailyOccupancy(addDays(start, i), schedules, bookings)));
  return rooms.map(room => {
    let maxShifts = 0;
    const rates = weeks.map(days => {
      let slots = 0, shifts = 0;
      for (const day of days) {
        const usage = day.get(room.id);
        slots += usage?.slots.size ?? 0;
        shifts += usage?.shifts ?? 0;
      }
      maxShifts = Math.max(maxShifts, shifts);
      return 100 * slots / (days.length * slotTimes.length);
    });
    return { room, rates, maxShifts, peak: Math.max(...rates),
      average: rates.reduce((sum, rate) => sum + rate, 0) / rates.length };
  });
}
