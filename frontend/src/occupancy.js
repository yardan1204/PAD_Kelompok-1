import { addDays, calendarEndMinute, calendarSlotMinutes, calendarStartMinute, isSunday, roomCalendarEvents } from "./campus.js";
import { publishedRoomSchedule } from "./publishedRoomSchedule.js";

// Kalender jadwal Integra Lab 2026/2027 ganjil. Satu slot berlangsung 30 menit.
export const semesterStart = "2026-09-14";
export const weekStarts = Array.from({ length: 16 }, (_, w) => addDays(semesterStart, 7 * w));
export const slotTimes = Array.from({ length: (calendarEndMinute - calendarStartMinute) / calendarSlotMinutes }, (_, i) => {
  const minutes = calendarStartMinute + i * calendarSlotMinutes;
  return String(Math.floor(minutes / 60)).padStart(2,"0") + ":" + String(minutes % 60).padStart(2,"0");
});

export function dailyOccupancy(date, schedules, bookings) {
  const byRoom = new Map();
  const events = roomCalendarEvents(date, schedules, bookings);
  for (const event of events) {
    const room = byRoom.get(event.roomId) ?? { slots: new Map(), notes: new Map(), shifts: 0 };
    let included = false;
    slotTimes.forEach((start, index) => {
      if (event.start >= (slotTimes[index + 1] ?? "21:30") || event.end <= start) return;
      const counted = event.status !== "pending" && event.status !== "closed";
      const cells = counted ? room.slots : room.notes;
      const titles = cells.get(start) ?? new Set();
      titles.add(event.status === "pending" ? "Menunggu persetujuan" : event.title);
      cells.set(start, titles);
      if (counted) included = true;
    });
    if (included) room.shifts++;
    byRoom.set(event.roomId, room);
  }
  return byRoom;
}

export function rangeOccupancy(rooms, schedules, bookings, from, to) {
  const duration = (Date.parse(to) - Date.parse(from)) / 86400000 + 1;
  const firstWeekday = new Date(from + "T00:00:00Z").getUTCDay();
  const firstSunday = (7 - firstWeekday) % 7;
  const sundays = Math.floor((duration + 6 - firstSunday) / 7);
  const capacity = (duration - sundays) * slotTimes.length;

  // Unscheduled days contribute capacity without needing a calendar scan.
  const dates = new Set([...Object.keys(publishedRoomSchedule), ...schedules.map(s => s.date)]
    .filter(date => date >= from && date <= to));
  for (const booking of bookings) {
    const last = booking.endDate || booking.date;
    for (let date = booking.date > from ? booking.date : from; date <= last && date <= to; date = addDays(date,1)) dates.add(date);
  }
  const totals = new Map(rooms.map(room => [room.id, {room, used:0, shifts:0, capacity}]));
  for (const date of dates) {
    if (isSunday(date)) continue;
    for (const [roomId, usage] of dailyOccupancy(date, schedules, bookings)) {
      const total = totals.get(roomId);
      if (total) { total.used += usage.slots.size; total.shifts += usage.shifts; }
    }
  }
  return [...totals.values()];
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
