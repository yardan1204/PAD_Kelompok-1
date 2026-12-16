import { useState } from "react";
import { Link } from "react-router-dom";
import { ChevronLeft, ChevronRight, FilterX, Users } from "lucide-react";
import { addDays, displayDate } from "./campus";

const defaultRange = "7";
const weekdays = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"];

export function UpcomingSchedule({
  schedule,
  calendarBookings,
  today,
  roomFor,
  actionFor,
}) {
  const [month, setMonth] = useState(today.slice(0, 7));
  const [filter, setFilter] = useState(defaultRange);
  const range = Number(filter);
  const pickedDay = Number.isNaN(range) ? filter : null;
  const monthStart = month + "-01";
  const startOffset = new Date(monthStart + "T00:00:00Z").getUTCDay();
  const nextMonth = addDays(monthStart, 32).slice(0, 7) + "-01";
  const monthLength = Number(addDays(nextMonth, -1).slice(-2));
  const days = Array.from({ length: monthLength }, (_, i) =>
    addDays(monthStart, i),
  );
  const booked = calendarBookings.filter(({ status }) =>
    ["approved", "checked_in", "completed"].includes(status),
  );
  const calendarDates = new Set(booked.map(({ date }) => date));
  const lastDay = pickedDay ?? addDays(today, range - 1);
  const entries = pickedDay
    ? booked
        .filter(({ date }) => date === pickedDay)
        .sort((a, b) => a.start.localeCompare(b.start))
    : schedule.filter(({ date }) => date >= today && date <= lastDay);

  function moveMonth(direction) {
    setMonth((direction < 0 ? addDays(monthStart, -1) : nextMonth).slice(0, 7));
  }

  return (
    <section
      className="student-panel upcoming-schedule"
      aria-labelledby="jadwal-title"
    >
      <header className="upcoming-header">
        <h2 id="jadwal-title">Jadwal Peminjaman Mendatang</h2>
      </header>
      <div className="upcoming-layout">
        <div>
          <div className="upcoming-month">
            <button
              type="button"
              className="upcoming-month-nav"
              aria-label="Bulan sebelumnya"
              onClick={() => moveMonth(-1)}
            >
              <ChevronLeft size={16} />
            </button>
            <strong aria-live="polite">
              {displayDate(monthStart, { month: "long", year: "numeric" })}
            </strong>
            <button
              type="button"
              className="upcoming-month-nav"
              aria-label="Bulan berikutnya"
              onClick={() => moveMonth(1)}
            >
              <ChevronRight size={16} />
            </button>
          </div>
          <div
            className="upcoming-week"
            role="group"
            aria-label="Kalender bulanan"
          >
            {weekdays.map((day) => (
              <small
                key={day}
                className="upcoming-weekday"
                data-sunday={day === "Min"}
              >
                {day}
              </small>
            ))}
            {Array.from({ length: (startOffset + 6) % 7 }, (_, index) => (
              <span key={"blank-" + index} aria-hidden="true" />
            ))}
            {days.map((date) => (
              <button
                type="button"
                key={date}
                aria-label={
                  displayDate(date, {
                    weekday: "long",
                    day: "numeric",
                    month: "long",
                    year: "numeric",
                  }) + (calendarDates.has(date) ? ", ada peminjaman" : "")
                }
                data-sunday={new Date(date + "T00:00:00Z").getUTCDay() === 0}
                data-past={date < today}
                aria-current={date === today ? "date" : undefined}
                aria-pressed={date === pickedDay}
                onClick={() => setFilter(date)}
              >
                <span>{Number(date.slice(-2))}</span>
                {calendarDates.has(date) && (
                  <i
                    aria-hidden="true"
                    data-prev={calendarDates.has(addDays(date, -1))}
                    data-next={calendarDates.has(addDays(date, 1))}
                  />
                )}
              </button>
            ))}
          </div>
        </div>
        <div className="upcoming-results">
          <div className="upcoming-filters">
            <h3>Daftar Peminjaman</h3>
            <div className="upcoming-filter-controls">
              <select
                className="upcoming-range"
                aria-label="Rentang jadwal peminjaman"
                value={filter}
                onChange={(event) => setFilter(event.target.value)}
              >
                {pickedDay && (
                  <option value={pickedDay}>{displayDate(pickedDay)}</option>
                )}
                {[7, 14, 30].map((days) => (
                  <option key={days} value={days}>
                    {days} Hari
                  </option>
                ))}
              </select>
              <button
                type="button"
                className="student-detail-btn upcoming-reset"
                disabled={filter === defaultRange}
                onClick={() => setFilter(defaultRange)}
              >
                <FilterX size={14} aria-hidden="true" />
                Reset
              </button>
            </div>
          </div>
          <div className="upcoming-list" aria-live="polite">
            {entries.map((b) => {
              const action = actionFor(b);
              return (
                <article className="upcoming-entry" key={b.id}>
                  <Link
                    className="student-title-link"
                    to={"/peminjaman/" + b.id}
                  >
                    {b.title}
                  </Link>
                  <p>
                    {displayDate(b.date)} · {b.start}–{b.end}{" "}
                    <span>· {roomFor(b)?.code || b.roomId}</span>
                  </p>
                  <footer>
                    <div className="upcoming-people">
                      <span>
                        <Users size={15} />
                      </span>
                      {b.participants
                        ? b.participants + " peserta"
                        : "Jumlah peserta belum tercatat"}
                    </div>
                    <Link
                      className="upcoming-action"
                      to={action ? "/scan" : "/peminjaman/" + b.id}
                    >
                      {action || "Lihat detail"}
                    </Link>
                  </footer>
                </article>
              );
            })}
            {!entries.length && (
              <p className="upcoming-entry student-empty">
                {pickedDay
                  ? "Tidak ada jadwal peminjaman pada tanggal ini."
                  : "Tidak ada jadwal peminjaman dalam " +
                    range +
                    " hari ke depan."}
              </p>
            )}
          </div>
        </div>
      </div>
    </section>
  );
}
