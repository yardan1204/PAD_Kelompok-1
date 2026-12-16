import { useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { ChevronLeft, ChevronRight } from "lucide-react";
import { PageHeading } from "./Layout";
import {
  bookingIncludesDate,
  schedulesForDay,
  dateKey,
  startOfWeek,
  addDays,
  displayDate,
} from "./campus";

import { useCatalog } from "./Catalog";
import { ScheduleList } from "./AcademicSchedule";

export function Schedule({ bookings }) {
  const { rooms, schedules } = useCatalog();
  const [params, setParams] = useSearchParams();
  const [mode, setMode] = useState("month");
  const [date, setDate] = useState(() =>
    /^\d{4}-\d{2}-\d{2}$/.test(params.get("date"))
      ? params.get("date")
      : dateKey(),
  );
  const room = params.get("ruang") || "";
  const first =
    mode === "week" ? startOfWeek(date) : startOfWeek(date.slice(0, 7) + "-01");
  const days = Array.from({ length: mode === "week" ? 7 : 42 }, (_, i) =>
    addDays(first, i),
  ).filter(
    (day, i) =>
      i < 7 ||
      mode === "week" ||
      addDays(day, -(i % 7)).slice(0, 7) <= date.slice(0, 7),
  );
  function shift(direction) {
    if (mode === "week") return setDate(addDays(date, direction * 7));
    const d = new Date(date.slice(0, 7) + "-01T00:00:00Z");
    d.setUTCMonth(d.getUTCMonth() + direction);
    setDate(d.toISOString().slice(0, 10));
  }
  const events = (day) =>
    [
      ...schedulesForDay(day, schedules),
      ...bookings.filter(
        (b) => bookingIncludesDate(b, day) && ["approved", "checked_in"].includes(b.status),
      ).map(item => ({ ...item, date: day })),
    ].filter(
      (e) =>
        rooms.some((r) => r.id === e.roomId) && (!room || e.roomId === room),
    );
  return (
    <>
      <PageHeading title="Jadwal Ruangan" />
      <section className="mb-10 space-y-4">
        <form
          key={room + date}
          className="cs-card mg-inline-form"
          onSubmit={(e) => {
            e.preventDefault();
            const data = new FormData(e.currentTarget);
            setDate(data.get("date"));
            setParams({ date: data.get("date"), ruang: data.get("room") });
          }}
        >
          <label className="cs-form-label">
            Ruang / Lab
            <select className="cs-form-control" name="room" defaultValue={room}>
              <option value="">Semua ruangan</option>
              {rooms.map((r) => (
                <option key={r.id} value={r.id}>
                  {r.code} · {r.name}
                </option>
              ))}
            </select>
          </label>
          <label className="cs-form-label">
            Tanggal
            <input
              className="cs-form-control"
              type="date"
              name="date"
              defaultValue={date}
              required
            />
          </label>
          <button className="cs-btn cs-btn-secondary">Tampilkan</button>
          <Link
            className="cs-btn cs-btn-primary schedule-action"
            to={
              "/peminjaman/baru?date=" + date + (room ? "&ruang=" + room : "")
            }
          >
            Ajukan Peminjaman
          </Link>
        </form>
        <ScheduleList date={date} room={room} />
        <div className="room-calendar">
          <div className="room-calendar-toolbar">
            <strong>Kalender</strong>
            <div className="flex items-center gap-3">
              <button
                className="cs-icon-btn"
                aria-label="Periode sebelumnya"
                onClick={() => shift(-1)}
              >
                <ChevronLeft />
              </button>
              <strong>
                {mode === "month"
                  ? displayDate(date, { month: "long", year: "numeric" })
                  : displayDate(first) + " – " + displayDate(days[6])}
              </strong>
              <button
                className="cs-icon-btn"
                aria-label="Periode berikutnya"
                onClick={() => shift(1)}
              >
                <ChevronRight />
              </button>
            </div>
            <select
              className="cs-form-control"
              value={mode}
              aria-label="Tampilan kalender"
              onChange={(e) => setMode(e.target.value)}
            >
              <option value="month">Bulan</option>
              <option value="week">Minggu</option>
            </select>
          </div>
          <div className="room-calendar-scroll">
            <div className="room-month">
              {["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"].map((d) => (
                <div className="room-weekday" key={d}>
                  {d}
                </div>
              ))}
              {days.map((day) => (
                <div
                  className={
                    "room-day" +
                    (mode === "month" && day.slice(0, 7) !== date.slice(0, 7)
                      ? " outside"
                      : "")
                  }
                  key={day}
                >
                  <button
                    className="room-date"
                    data-selected={day === date}
                    aria-current={day === dateKey() ? "date" : undefined}
                    onClick={() => setDate(day)}
                  >
                    {Number(day.slice(-2))}
                  </button>
                  {events(day).map((e) => (
                    <Link
                      key={e.id || e.title}
                      className="room-event"
                      data-type={e.status ? "booking" : "schedule"}
                      to={"/ruangan/" + e.roomId}
                    >
                      {e.start} {rooms.find((r) => r.id === e.roomId)?.name} ·{" "}
                      {e.title}
                    </Link>
                  ))}
                </div>
              ))}
            </div>
          </div>
        </div>
        <ul className="flex gap-4 text-sm">
          <li className="cs-calendar-legend" data-type="schedule">
            Jadwal akademik
          </li>
          <li className="cs-calendar-legend" data-type="booking">
            Peminjaman
          </li>
        </ul>
        <section className="cs-card cs-card-body space-y-4">
          <h2 className="cs-section-title">{displayDate(date)} · WIB</h2>
          {room ? (
            <>
              <Link className="cs-link" to={"/ruangan/" + room}>
                {rooms.find((r) => r.id === room)?.code}
              </Link>
              {events(date).map((e) => (
                <p key={e.id || e.title}>
                  {e.start}–{e.end} · {e.title}
                </p>
              ))}
              {!events(date).length && (
                <p>Tidak ada jadwal pada tanggal ini.</p>
              )}
              <Link
                className="cs-btn cs-btn-secondary"
                to={"/peminjaman/baru?ruang=" + room + "&date=" + date}
              >
                Ajukan Peminjaman
              </Link>
            </>
          ) : (
            <>
              <p>
                Pilih ruang untuk melihat jam penggunaan dan ketersediaannya.
              </p>
              <div className="flex flex-wrap gap-2">
                {rooms.map((r) => (
                  <button
                    className="cs-btn cs-btn-secondary"
                    key={r.id}
                    onClick={() => setParams({ ruang: r.id })}
                  >
                    {r.code} · {r.name}
                  </button>
                ))}
              </div>
            </>
          )}
        </section>
      </section>
    </>
  );
}
