import { useMemo, useState } from "react";
import { addDays, dateKey, displayDate, roomCommitments, calendarStartMinute as calendarStart, calendarEndMinute as calendarEnd } from "./campus.js";

function minutes(time) {
  const [hour, minute] = time.split(":").map(Number);
  return hour * 60 + minute;
}

function clock(minutes) {
  return [Math.floor(minutes / 60), minutes % 60].map(n => String(n).padStart(2, "0")).join(":");
}

export function BookingAvailability({ room, values, bookings, schedules, onChoose }) {
  const [selectedDay, setSelectedDay] = useState("");
  const { date, id, start, end } = values;
  const last = values.endDate || date;
  const days = useMemo(() => {
    const result = [];
    const span = Date.parse(last) - Date.parse(date);
    if (!room || !/^\d{4}-\d{2}-\d{2}$/.test(date) || !/^\d{4}-\d{2}-\d{2}$/.test(last) ||
        !Number.isFinite(span) || span < 0 || span > 366 * 86400000) return result;
    for (let day = date; day <= last; day = addDays(day, 1)) {
      result.push({ day, events: roomCommitments(room.id, day, bookings, schedules, id) });
    }
    return result;
  }, [room, date, last, bookings, schedules, id]);
  if (!days.length) return null;
  const shown = days.find(row => row.day === selectedDay) || days[0];
  const conflictDay = start && end && start < end && days.find(row => row.events.some(e => e.start < end && start < e.end));
  const clash = conflictDay && conflictDay.events.find(e => e.start < end && start < e.end);
  // Offer ranges that work on every requested day within the displayed room calendar.
  const now = Date.now();
  const today = dateKey(new Date(now));
  const midnight = Date.parse(date + "T00:00:00+07:00");
  let cursor = date < today ? calendarEnd : Math.max(calendarStart, Math.floor((now - midnight) / 60000) + 1);
  const free = [];
  for (const block of days.flatMap(row => row.events).sort((a,b) => a.start.localeCompare(b.start))) {
    const until = Math.min(minutes(block.start), calendarEnd);
    if (until > cursor) free.push([clock(cursor), clock(until)]);
    cursor = Math.max(cursor, minutes(block.end));
  }
  if (cursor < calendarEnd) free.push([clock(cursor), clock(calendarEnd)]);

  return <section className="booking-availability" aria-label="Ketersediaan ruangan">
    <div className="booking-section-row">
      <strong>Jadwal {room.code}</strong>
      {days.length === 1 ? <span>{displayDate(date)}</span> :
        <select className="cs-form-control" aria-label="Tanggal jadwal ruangan" value={shown.day} onChange={e => setSelectedDay(e.target.value)}>
          {days.map(row => <option key={row.day} value={row.day}>{displayDate(row.day)}</option>)}
        </select>}
    </div>
    {shown.events.length ? <ul className="booking-busy">
      {shown.events.map((e,i) => <li key={e.id || i}><strong>{e.start}–{e.end}</strong> {e.title || "Ruangan dipesan"}</li>)}
    </ul> : <p>Belum ada jadwal pada tanggal ini.</p>}
    <p className="font-semibold">{days.length > 1 ? "Waktu kosong pada seluruh tanggal pilihan" : "Waktu kosong"} (WIB)</p>
    <div className="booking-free">{free.length ? free.map(([a,b]) =>
      <button key={a} type="button" className="cs-btn cs-btn-secondary cs-btn-sm" onClick={() => onChoose(a,b)}>{a}–{b}</button>
    ) : <span>Tidak ada slot kosong dalam kalender 06:00–21:30.</span>}</div>
    {clash && <p className="booking-conflict" role="status">Waktu bertabrakan dengan {clash.title || "peminjaman lain"} pada {displayDate(conflictDay.day)}, {clash.start}–{clash.end} WIB.</p>}
  </section>;
}
