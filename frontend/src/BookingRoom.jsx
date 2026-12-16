import { useRef, useState } from "react";
import { Link, useNavigate, useSearchParams } from "react-router-dom";
import {
  Check,
  ChevronDown,
  ChevronLeft,
  ChevronRight,
  RotateCcw,
  Search,
} from "lucide-react";
import { confirmAction } from "./alerts";
import { useCatalog } from "./Catalog";
import {
  addDays,
  dateKey,
  displayDate,
  isSunday,
  startOfWeek,
  roomClosures,
  buildingLabel,
  roomTypeLabels,
  roomTypeLabel,
  schedulesForDay,
  bookingIncludesDate,
} from "./campus";
import "./design/booking-room.css";

const startMinute = 6 * 60;
const endMinute = 21 * 60;
const duration = endMinute - startMinute;
const slotLength = 30;
const slotCount = duration / slotLength;
const hours = Array.from(
  { length: duration / 60 },
  (_, index) => startMinute + index * 60,
);

const bookingStatuses = {
  approved: "Approved",
  pending: "Request",
  checked_in: "Approved",
  completed: "Approved",
  class: "Terjadwal",
  closed: "LIBUR",
};


const toMinutes = (time) => {
  const [hours, minutes] = time.split(":").map(Number);
  return hours * 60 + minutes;
};

const formatTime = (minutes) =>
  String(Math.floor(minutes / 60)).padStart(2, "0") +
  ":" +
  String(minutes % 60).padStart(2, "0");

function timelineTracks(events) {
  const endTimes = [];
  const blocks = [...events]
    .sort((a, b) => a.start.localeCompare(b.start))
    .map((event) => {
      let lane = endTimes.findIndex((end) => end <= event.start);
      if (lane === -1) lane = endTimes.length;
      endTimes[lane] = event.end;
      return { ...event, lane };
    });
  return { blocks, laneCount: Math.max(1, endTimes.length) };
}

function AvailableSlots({
  room,
  blocks,
  now,
  day,
  onChoose,
  selectedRange,
  vertical,
}) {
  const [selection, setSelection] = useState(null);
  const slots = Array.from({ length: slotCount }, (_, index) => {
    const start = formatTime(startMinute + index * slotLength);
    const end = formatTime(startMinute + (index + 1) * slotLength);
    const elapsed = Date.parse(day + "T" + start + ":00+07:00") <= now;
    return {
      start,
      end,
      elapsed,
      free:
        room.status === "available" &&
        !isSunday(day) &&
        !elapsed &&
        !blocks.some((block) => block.start < end && block.end > start),
    };
  });

  function startSelection(event) {
    if (
      event.pointerType !== "mouse" ||
      event.button !== 0 ||
      event.ctrlKey ||
      event.metaKey ||
      event.altKey ||
      event.shiftKey
    )
      return;
    const slot = event.target.closest("[data-booking-slot]");
    if (!slot) return;
    const anchor = Number(slot.dataset.bookingSlot);
    let min = anchor;
    let max = anchor;
    while (slots[min - 1]?.free) min--;
    while (slots[max + 1]?.free) max++;
    event.preventDefault();
    event.currentTarget.setPointerCapture(event.pointerId);
    setSelection({ anchor, end: anchor, min, max, pointerId: event.pointerId });
  }

  function cursorSlot(event) {
    const { left, top, width, height } =
      event.currentTarget.getBoundingClientRect();
    const fraction = vertical
      ? (event.clientY - top) / height
      : (event.clientX - left) / width;
    const index = Math.floor(fraction * slotCount);
    return Math.max(selection.min, Math.min(selection.max, index));
  }

  function moveSelection(event) {
    if (selection?.pointerId !== event.pointerId) return;
    const end = cursorSlot(event);
    if (end !== selection.end) setSelection({ ...selection, end });
  }

  function finishSelection(event) {
    if (selection?.pointerId !== event.pointerId) return;
    const end = cursorSlot(event);
    const first = slots[Math.min(selection.anchor, end)];
    const last = slots[Math.max(selection.anchor, end)];
    setSelection(null);
    onChoose({ room, day, start: first.start, end: last.end });
  }

  return (
    <div
      className="booking-timeline-slots"
      onPointerDown={onChoose && startSelection}
      onPointerMove={onChoose && moveSelection}
      onPointerUp={onChoose && finishSelection}
      onLostPointerCapture={() => setSelection(null)}
    >
      {slots.map(({ start, end, free, elapsed }, index) => {
        const selected = selection
          ? index >= Math.min(selection.anchor, selection.end) &&
            index <= Math.max(selection.anchor, selection.end)
          : selectedRange?.room.id === room.id &&
            selectedRange.day === day &&
            start >= selectedRange.start &&
            end <= selectedRange.end;
        const label =
          "Pesan " +
          room.name +
          " pada " +
          start +
          "–" +
          end +
          " · " +
          displayDate(day);
        return free && onChoose ? (
          <button
            type="button"
            key={start}
            className="booking-timeline-slot"
            onClick={() => onChoose({ room, day, start, end })}
            data-booking-slot={index}
            data-selected={selected || undefined}
            aria-label={label}
            title={label}
          />
        ) : (
          <span key={start} data-elapsed={elapsed || undefined} />
        );
      })}
    </div>
  );
}

function TimeTrack({
  room,
  events,
  day,
  now,
  onChoose,
  selectedRange,
  vertical = false,
}) {
  const { blocks, laneCount } = timelineTracks(events);
  return (
    <div
      className="booking-timeline-track"
      style={{ "--timeline-lanes": laneCount }}
    >
      <AvailableSlots
        key={day}
        room={room}
        blocks={blocks}
        now={now}
        day={day}
        onChoose={onChoose}
        selectedRange={selectedRange}
        vertical={vertical}
      />
      {blocks.map((block) => {
        const time = block.start + "–" + block.end;
        const status = bookingStatuses[block.status];
        const start = Math.max(startMinute, toMinutes(block.start));
        const end = Math.min(endMinute, toMinutes(block.end));
        if (block.status === "closed") {
          const offset = ((start - startMinute) / duration) * 100 + "%";
          const length = ((end - start) / duration) * 100 + "%";
          return (
            <div
              key={block.id}
              className="booking-closure"
              style={vertical ? { top: offset, height: length } : { left: offset, width: length }}
            >
              LIBUR
            </div>
          );
        }
        return (
          <div
            className="booking-timeline-event"
            key={block.id}
            data-status={status}
            data-short={end - start <= slotLength || undefined}
            title={[block.title, time, status].filter(Boolean).join(" · ")}
            style={{
              "--timeline-left": ((start - startMinute) / duration) * 100 + "%",
              "--timeline-width": ((end - start) / duration) * 100 + "%",
              "--timeline-lane": block.lane,
            }}
          >
            <span>{time}</span>
            <strong>{block.status === "class" ? block.title : status}</strong>
          </div>
        );
      })}
    </div>
  );
}

function BookingWeek({
  room,
  days,
  today,
  events,
  now,
  onChoose,
  selectedRange,
}) {
  return (
    <div
      className="booking-timeline-scroll booking-week-scroll"
      tabIndex={0}
      role="region"
      aria-label="Jadwal peminjaman mingguan"
    >
      <div className="booking-week-grid" style={{ "--slot-count": slotCount }}>
        <div className="booking-week-heading">
          <strong className="booking-week-hours-label">Jam</strong>
          {days.map((day) => (
            <div
              key={day}
              aria-current={day === today ? "date" : undefined}
            >
              <strong>{displayDate(day, { weekday: "long" })}</strong>
              <span>
                {displayDate(day, {
                  day: "numeric",
                  month: "short",
                  year: "numeric",
                })}
              </span>
            </div>
          ))}
        </div>
        <div className="booking-week-content">
          <div className="booking-week-hours">
            {hours.map((hour) => (
              <span key={hour}>{formatTime(hour)}</span>
            ))}
          </div>
          {days.map((date) => {
            const dayEvents = events.get(room.id + "|" + date) ?? [];
            const closed = isSunday(date) || dayEvents.some(event =>
              event.status === "closed" &&
              toMinutes(event.start) <= startMinute &&
              toMinutes(event.end) >= endMinute
            );
            return (
              <section
                key={date}
                data-closed={closed || undefined}
                title={closed ? "LIBUR" : undefined}
                aria-disabled={date < today || closed || undefined}
                aria-label={displayDate(date, {
                  weekday: "long",
                  day: "numeric",
                  month: "long",
                  year: "numeric",
                })}
              >
                {closed ? "LIBUR" : (
                  <TimeTrack
                    room={room}
                    events={dayEvents}
                    day={date}
                    now={now}
                    onChoose={onChoose}
                    selectedRange={selectedRange}
                    vertical
                  />
                )}
              </section>
            );
          })}
        </div>
      </div>
    </div>
  );
}

function BookingDatePicker({ day, today, onSelect }) {
  const disclosure = useRef(null);
  const trigger = useRef(null);
  const [month, setMonth] = useState(day.slice(0, 7));
  const monthStart = month + "-01";
  const nextMonth = addDays(monthStart, 32).slice(0, 7);
  const gridStart = startOfWeek(monthStart);
  const weekdays = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"];

  function closePicker() {
    disclosure.current.open = false;
    trigger.current.focus();
  }

  function selectDate(date) {
    closePicker();
    onSelect(date);
  }

  return (
    <details
      className="booking-date-picker"
      ref={disclosure}
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget))
          event.currentTarget.open = false;
      }}
      onKeyDown={(event) => {
        if (event.key === "Escape" && disclosure.current.open) {
          event.preventDefault();
          closePicker();
        }
      }}
    >
      <summary
        ref={trigger}
        aria-label={"Pilih tanggal: " + displayDate(day)}
        onClick={() => {
          if (!disclosure.current.open) setMonth(day.slice(0, 7));
        }}
      >
        {displayDate(day)}
      </summary>
      <div
        className="booking-date-picker-panel"
        role="group"
        aria-label="Kalender"
      >
        <div className="booking-date-picker-month">
          <button
            type="button"
            className="booking-week-arrow"
            aria-label="Bulan sebelumnya"
            onClick={() => setMonth(addDays(monthStart, -1).slice(0, 7))}
          >
            <ChevronLeft size={16} aria-hidden="true" />
          </button>
          <span aria-live="polite">
            {displayDate(monthStart, { month: "long", year: "numeric" })}
          </span>
          <button
            type="button"
            className="booking-week-arrow"
            aria-label="Bulan berikutnya"
            onClick={() => setMonth(nextMonth)}
          >
            <ChevronRight size={16} aria-hidden="true" />
          </button>
        </div>
        <div className="booking-date-picker-grid">
          {weekdays.map((name) => (
            <span key={name} aria-hidden="true">
              {name}
            </span>
          ))}
          {Array.from({ length: 42 }, (_, index) => {
            const date = addDays(gridStart, index);
            return (
              <button
                key={date}
                type="button"
                aria-label={displayDate(date, {
                  weekday: "long",
                  day: "numeric",
                  month: "long",
                  year: "numeric",
                })}
                aria-current={date === today ? "date" : undefined}
                aria-pressed={date === day}
                className={
                  date.startsWith(month) ? undefined : "booking-date-outside"
                }
                onClick={() => selectDate(date)}
              >
                {Number(date.slice(-2))}
              </button>
            );
          })}
        </div>
        <div className="booking-date-picker-footer">
          <button
            type="button"
            className="cs-btn cs-btn-secondary cs-btn-sm"
            onClick={() => selectDate(today)}
          >
            Hari ini
          </button>
        </div>
      </div>
    </details>
  );
}

function RoomPicker({ rooms, selected, onSelect }) {
  const disclosure = useRef(null);
  const trigger = useRef(null);
  const input = useRef(null);
  const [query, setQuery] = useState("");
  const matches = rooms.filter(({ name }) =>
    name.toLocaleLowerCase("id").includes(query.trim().toLocaleLowerCase("id")),
  );

  function closePicker() {
    disclosure.current.open = false;
    trigger.current.focus();
  }

  function selectRoom(room) {
    onSelect(room.id);
    closePicker();
  }

  return (
    <details
      className="booking-room-picker"
      ref={disclosure}
      onToggle={(event) => {
        if (event.currentTarget.open) input.current?.focus();
        else setQuery("");
      }}
      onBlur={(event) => {
        if (!event.currentTarget.contains(event.relatedTarget))
          event.currentTarget.open = false;
      }}
      onKeyDown={(event) => {
        if (event.key === "Escape" && disclosure.current.open) {
          event.preventDefault();
          event.stopPropagation();
          closePicker();
        }
      }}
    >
      <summary
        ref={trigger}
        className="cs-form-control"
        aria-label={"Ruangan: " + (selected?.name ?? "Belum tersedia")}
        onClick={(event) => {
          if (!rooms.length) event.preventDefault();
        }}
        aria-disabled={!rooms.length}
      >
        <span>{selected?.name ?? "Tidak ada ruangan"}</span>
        <ChevronDown size={16} aria-hidden="true" />
      </summary>
      <div className="booking-room-picker-panel">
        <label className="booking-room-picker-search">
          <Search size={15} aria-hidden="true" />
          <input
            ref={input}
            type="search"
            aria-label="Cari nama ruangan"
            placeholder="Cari ruangan…"
            value={query}
            onChange={(event) => setQuery(event.target.value)}
            onKeyDown={(event) => {
              if (event.key === "Enter" && matches.length === 1) {
                event.preventDefault();
                selectRoom(matches[0]);
              }
              if (event.key === "ArrowDown") {
                event.preventDefault();
                disclosure.current.querySelector("button")?.focus();
              }
            }}
          />
        </label>
        <ul aria-label="Pilihan ruangan">
          {matches.map((room) => (
            <li key={room.id}>
              <button
                type="button"
                aria-pressed={room.id === selected?.id}
                onClick={() => selectRoom(room)}
              >
                {room.name}
                {room.id === selected?.id && (
                  <Check size={15} aria-hidden="true" />
                )}
              </button>
            </li>
          ))}
        </ul>
        {!matches.length && (
          <p className="booking-room-picker-empty">Ruangan tidak ditemukan.</p>
        )}
      </div>
    </details>
  );
}

export default function BookingRoom({ bookings, now, readOnly = false }) {
  const { rooms, buildings, schedules } = useCatalog();
  const [params, setParams] = useSearchParams();
  const [selectedRange, setSelectedRange] = useState(null);
  const navigate = useNavigate();
  const today = dateKey(new Date(now));
  const dateParam = params.get("date");
  const day =
    dateParam &&
    /^\d{4}-\d{2}-\d{2}$/.test(dateParam) &&
    Number.isFinite(Date.parse(dateParam + "T00:00:00+07:00"))
      ? dateParam
      : today;
  const weekly = params.get("view") === "week";
  const weekStart = startOfWeek(day);
  const currentWeek = startOfWeek(today);
  const weekDays = Array.from({ length: 7 }, (_, index) =>
    addDays(weekStart, index),
  );
  const building = params.get("gedung") || "";
  const type = params.get("type") || "";
  const visibleRooms = rooms.filter(
    (room) =>
      (!building || room.buildingId === building) &&
      (!type || room.type === type),
  );
  const room =
    visibleRooms.find(({ id }) => id === params.get("ruang")) ??
    visibleRooms[0];
  const shownRooms = room && (weekly || room.id === params.get("ruang")) ? [room] : visibleRooms;
  const visibleRoomIds = new Set(shownRooms.map(({ id }) => id));
  const eventsByRoom = new Map();
  const events = [
    ...(weekly ? weekDays : [day]).flatMap((date) =>
      [
        ...schedulesForDay(date, schedules).map(item => ({ ...item, status: "class" })),
        ...roomClosures(date).map(item => ({ ...item, status: "closed" })),
        ...bookings.filter(item => Object.hasOwn(bookingStatuses, item.status) && bookingIncludesDate(item, date))
          .map(item => ({ ...item, date })),
      ],
    ),
  ];
  for (const event of events) {
    if (
      !visibleRoomIds.has(event.roomId) ||
      toMinutes(event.end) <= startMinute ||
      toMinutes(event.start) >= endMinute
    )
      continue;
    const key = event.roomId + "|" + event.date;
    if (!eventsByRoom.has(key)) eventsByRoom.set(key, []);
    eventsByRoom.get(key).push(event);
  }
  const groups = buildings
    .map(({ id, name }) => ({
      id,
      name,
      rooms: shownRooms.filter((room) => room.buildingId === id),
    }))
    .filter((group) => group.rooms.length);
  const bookingLink = (roomId, date, times) =>
    "/peminjaman/baru?" +
    new URLSearchParams({
      mode: (roomId ? rooms.find(item => item.id === roomId)?.type : type) === "Studio" ? "studio" : "room",
      date,
      ...(roomId && { ruang: roomId }),
      ...times,
    });

  async function onChoose(range) {
    setSelectedRange(range);
    const { room, day, start, end } = range;
    const confirmed = await confirmAction(
      "Ingin memesan ruangan ini?",
      room.name + " · " + displayDate(day) + " · " + start + "–" + end,
      "Lanjut ke formulir",
      "question",
    );
    setSelectedRange(null);
    if (confirmed) navigate(bookingLink(room.id, day, { start, end }));
  }

  const earliestDate = day < today ? today : day;
  const requestDate = isSunday(earliestDate)
    ? addDays(earliestDate, 1)
    : earliestDate;

  function updateFilter(name, value) {
    setSelectedRange(null);
    setParams(
      (previous) => {
        const next = new URLSearchParams(previous);
        if (value) next.set(name, value);
        else next.delete(name);
        if (name === "gedung" || name === "type") next.delete("ruang");
        return next;
      },
      { replace: true },
    );
  }

  return (
    <section
      className="cs-card booking-timeline"
      aria-labelledby="booking-room-title"
    >
      <header className="booking-timeline-header">
        <h1 id="booking-room-title">{readOnly ? "Jadwal Ruangan" : "Booking Ruangan"}</h1>
        {!readOnly && <Link
          className="cs-btn cs-btn-primary"
          to={bookingLink(weekly || params.has("ruang") ? room?.id : undefined, requestDate)}
        >
          Ajukan Booking
        </Link>}
      </header>
      <div className="booking-timeline-body">
        <div
          className={
            "booking-timeline-filters" +
            (weekly ? "" : " booking-daily-filters")
          }
        >
          <label className="booking-filter-field">
            <span className="cs-form-label">Gedung</span>
            <span className="booking-select-control">
              <select
                name="gedung"
                aria-label="Gedung"
                className="cs-form-control"
                value={building}
                onChange={(event) => updateFilter("gedung", event.target.value)}
              >
                <option value="">Semua gedung</option>
                {buildings.map(({ id, name }) => (
                  <option key={id} value={id}>
                    {buildingLabel(name)}
                  </option>
                ))}
              </select>
              <ChevronDown size={16} aria-hidden="true" />
            </span>
          </label>
          <label className="booking-filter-field">
            <span className="cs-form-label">Jenis Ruangan</span>
            <span className="booking-select-control">
              <select
                name="type"
                aria-label="Jenis Ruangan"
                className="cs-form-control"
                value={type}
                onChange={(event) => updateFilter("type", event.target.value)}
              >
                <option value="">Semua jenis ruangan</option>
                {Object.entries(roomTypeLabels)
                  .map(([value, label]) => (
                    <option key={value} value={value}>
                      {label}
                    </option>
                  ))}
              </select>
              <ChevronDown size={16} aria-hidden="true" />
            </span>
          </label>
          {weekly && (
            <div className="booking-filter-field">
              <span className="cs-form-label">Ruangan</span>
              <RoomPicker
                rooms={visibleRooms}
                selected={room}
                onSelect={(id) => updateFilter("ruang", id)}
              />
            </div>
          )}
          <div className="booking-timeline-actions">
            <Link
              className="cs-btn cs-btn-secondary"
              to={{ search: weekly ? "?view=week" : "" }}
              onClick={() => setSelectedRange(null)}
              aria-label="Reset filter"
              title="Reset filter"
            >
              <RotateCcw size={16} aria-hidden="true" />
            </Link>
          </div>
        </div>
        <div className="booking-week-toolbar">
          {weekly && room && weekStart !== currentWeek && (
            <button
              type="button"
              className="cs-btn cs-btn-secondary cs-btn-sm booking-today"
              onClick={() => updateFilter("date", today)}
            >
              Hari ini
            </button>
          )}
          {weekly && room && (
            <div className="booking-week-nav">
              <button
                type="button"
                className="booking-week-arrow"
                aria-label="Minggu sebelumnya"
                onClick={() => updateFilter("date", addDays(day, -7))}
              >
                <ChevronLeft size={16} aria-hidden="true" />
              </button>
              <div className="booking-week-period" aria-live="polite">
                {displayDate(weekStart)} – {displayDate(weekDays.at(-1))}
              </div>
              <button
                type="button"
                className="booking-week-arrow"
                aria-label="Minggu berikutnya"
                onClick={() => updateFilter("date", addDays(day, 7))}
              >
                <ChevronRight size={16} aria-hidden="true" />
              </button>
            </div>
          )}
          {!weekly && (
            <div className="booking-daily-date">
              <button
                type="button"
                className="booking-week-arrow"
                aria-label="Hari sebelumnya"
                onClick={() => updateFilter("date", addDays(day, -1))}
              >
                <ChevronLeft size={16} aria-hidden="true" />
              </button>
              <BookingDatePicker
                day={day}
                today={today}
                onSelect={(date) => updateFilter("date", date)}
              />
              <button
                type="button"
                className="booking-week-arrow"
                aria-label="Hari berikutnya"
                onClick={() => updateFilter("date", addDays(day, 1))}
              >
                <ChevronRight size={16} aria-hidden="true" />
              </button>
            </div>
          )}
          <div
            className="booking-view-switch"
            role="group"
            aria-label="Tampilan jadwal"
          >
            <button
              type="button"
              aria-pressed={weekly}
              onClick={() => updateFilter("view", "week")}
            >
              Mingguan
            </button>
            <button
              type="button"
              aria-pressed={!weekly}
              onClick={() => updateFilter("view", "")}
            >
              Harian
            </button>
          </div>
        </div>
        {weekly && room ? (
          <BookingWeek
            key={room.id + weekStart}
            room={room}
            days={weekDays}
            today={today}
            events={eventsByRoom}
            now={now}
            onChoose={readOnly ? undefined : onChoose}
            selectedRange={selectedRange}
          />
        ) : groups.length ? (
          <div
            className="booking-timeline-scroll"
            tabIndex={0}
            role="region"
            aria-label="Jadwal peminjaman ruangan"
          >
            <div
              className="booking-timeline-grid"
              style={{
                "--timeline-hours": duration / 60,
                "--slot-count": slotCount,
              }}
            >
              <div className="booking-timeline-sticky-header">
                <div className="booking-timeline-room">Ruangan</div>
                <div className="booking-timeline-hours">
                  {hours.map((time) => (
                    <span key={time}>{formatTime(time)}</span>
                  ))}
                </div>
              </div>
              {groups.map((group) => (
                <section key={group.id} aria-label={buildingLabel(group.name)}>
                  {!building && (
                    <div className="booking-timeline-building-band">
                      <h2 className="booking-timeline-building">{buildingLabel(group.name)}</h2>
                    </div>
                  )}
                  {group.rooms.map((room) => {
                    const roomEvents =
                      eventsByRoom.get(room.id + "|" + day) ?? [];
                    return (
                      <div className="booking-timeline-row" key={room.id}>
                        <div className="booking-timeline-room">
                          <strong>
                            {room.name === roomTypeLabel(room.type) ? room.code + " - " + room.name : room.name + " - " + roomTypeLabel(room.type)}
                          </strong>
                          <span>
                            {room.capacity != null ? "Maks. " + room.capacity + " orang" : "Kapasitas belum tercatat"}
                            {room.facilityCounts?.Komputer > 0 &&
                              " · " +
                                room.facilityCounts.Komputer +
                                " komputer"}
                            {room.status !== "available" && " · Tidak tersedia"}
                          </span>
                          <div className="booking-timeline-links">
                            <Link to={"/ruangan/" + room.id}>
                              Lihat Ruangan
                            </Link>
                          </div>
                        </div>
                        <TimeTrack
                          room={room}
                          events={roomEvents}
                          day={day}
                          now={now}
                          onChoose={readOnly ? undefined : onChoose}
                          selectedRange={selectedRange}
                        />
                      </div>
                    );
                  })}
                </section>
              ))}
            </div>
          </div>
        ) : (
          <p className="mg-empty">
            Tidak ada ruangan yang cocok dengan filter.
          </p>
        )}
      </div>
    </section>
  );
}
