import { liveStatus, roomStates } from "./operations.js";
import {
  Link,
  useLocation,
  useParams,
  useSearchParams,
} from "react-router-dom";
import {
  Presentation,
  Monitor,
  Users,
  Building2,
  CalendarDays,
  CalendarPlus,
} from "lucide-react";
import {
  addDays,
  dateKey,
  displayDate,
  schedulesForDay,
  roomTypeLabel,
  roomTypeLabels,
} from "./campus";
import { PageHeading } from "./Layout";

import { useCatalog } from "./Catalog";

function RoomMedia({ room }) {
  if (room.photo)
    return <img className="mg-room-photo" src={room.photo} alt={room.name} />;
  const lab = room.type === "Laboratorium";
  const Icon = lab ? Monitor : Presentation;
  return (
    <div className="room-kind" data-lab={lab}>
      <span>
        <Icon size={18} />
      </span>
      {roomTypeLabel(room.type)}
    </div>
  );
}
export function RoomCatalog({ bookings, ops, bookingMode }) {
  const { rooms, schedules, buildings } = useCatalog();
  const [params, setParams] = useSearchParams();
  const location = useLocation();
  const q = (params.get("q") || "").toLowerCase();
  const studio = bookingMode === "studio";
  const title = studio ? "Booking Studio" : "Jelajahi Ruangan";
  const filtered = rooms.filter(
    (room) =>
      (!bookingMode || (room.type === "Studio") === studio) &&
      (
        room.name +
        " " +
        room.code +
        " " +
        room.type +
        " " +
        roomTypeLabel(room.type)
      )
        .toLowerCase()
        .includes(q) &&
      (studio || !params.get("type") || room.type === params.get("type")) &&
      room.capacity >= Number(params.get("capacity") || 0) &&
      (!params.get("facility") ||
        room.facilities.includes(params.get("facility"))),
  );
  const page = Math.max(
    1,
    Math.min(Math.ceil(filtered.length / 12), Number(params.get("page")) || 1),
  );
  return (
    <>
      <PageHeading title={title}>
        <Link to="/jadwal" className="cs-btn cs-btn-secondary">
          <CalendarDays size={16} />
          Lihat Jadwal
        </Link>
      </PageHeading>
      <form
        key={location.search}
        className="cs-filter-bar"
        style={{ "--cs-filter-cols": studio ? 4 : 5 }}
        onSubmit={(e) => {
          e.preventDefault();
          setParams([...new FormData(e.currentTarget)].filter(([, v]) => v));
        }}
      >
        <label className="md:col-span-2">
          <span className="cs-form-label">Cari ruangan</span>
          <input
            className="cs-form-control"
            name="q"
            type="search"
            defaultValue={params.get("q") || ""}
            placeholder="Nama ruangan atau kode lokasi…"
          />
        </label>
        {!studio && (
          <label>
            <span className="cs-form-label">Jenis Ruangan</span>
            <select
              className="cs-form-control"
              name="type"
              defaultValue={params.get("type") || ""}
            >
              <option value="">Semua jenis</option>
              {Object.entries(roomTypeLabels)
                .filter(([value]) => !bookingMode || value !== "Studio")
                .map(([value, label]) => (
                  <option key={value} value={value}>
                    {label}
                  </option>
                ))}
            </select>
          </label>
        )}
        <label>
          <span className="cs-form-label">Peserta</span>
          <input
            className="cs-form-control"
            name="capacity"
            type="number"
            min="1"
            defaultValue={params.get("capacity") || ""}
            placeholder="Jumlah"
          />
        </label>
        <label>
          <span className="cs-form-label">Fasilitas</span>
          <select
            className="cs-form-control"
            name="facility"
            defaultValue={params.get("facility") || ""}
          >
            <option value="">Semua fasilitas</option>
            {["Komputer", "Proyektor", "AC"].map((f) => (
              <option key={f}>{f}</option>
            ))}
          </select>
        </label>
        <div className="cs-filter-bar-actions">
          <button className="cs-btn cs-btn-primary">Cari</button>
          {location.search && (
            <Link className="cs-btn cs-btn-ghost" to={location.pathname}>
              Reset
            </Link>
          )}
        </div>
      </form>
      <div className="mb-4 flex flex-wrap items-center justify-between gap-2">
        <h2 className="text-ink-soft">
          {filtered.length} {studio ? "studio" : "ruangan"} ditemukan
        </h2>
      </div>
      <div className="grid gap-6 md:grid-cols-2 xl:grid-cols-3">
        {filtered.slice((page - 1) * 12, page * 12).map((room) => (
          <article className="cs-room-card" key={room.id}>
            <RoomMedia room={room} />
            <div className="cs-room-card-body">
              <div className="flex items-start justify-between gap-3">
                <h3 className="cs-room-card-name">{room.name}</h3>
                <span
                  className="cs-live-dot mt-2"
                  data-status={liveStatus(
                    room,
                    ops.data.visits,
                    bookings,
                    ops.now,
                    schedules,
                  )}
                >
                  {
                    roomStates[
                      liveStatus(
                        room,
                        ops.data.visits,
                        bookings,
                        ops.now,
                        schedules,
                      )
                    ]
                  }
                </span>
              </div>
              <p className="text-ink-soft">{room.code}</p>
              <p className="room-location">
                <Building2 size={14} />
                {buildings.find((b) => b.id === room.buildingId)?.name}
                {room.floor && " · Lt. " + room.floor}
              </p>
              <p className="cs-room-card-meta">
                <span>
                  <Users className="cs-icon" />
                  {room.capacity != null ? room.capacity + " orang" : "Kapasitas belum tercatat"}
                </span>
                <span>
                  <Monitor className="cs-icon" />
                  {room.facilities.includes("Komputer")
                    ? room.facilityCounts?.Komputer
                      ? room.facilityCounts.Komputer + " komputer"
                      : "Komputer tersedia"
                    : "Nonkomputer"}
                </span>
              </p>
              <Link
                className="cs-btn cs-btn-secondary mt-4 w-full"
                to={"/ruangan/" + room.id}
              >
                Lihat Ruangan
              </Link>
              {bookingMode && room.status === "available" && (
                <Link
                  className="cs-btn cs-btn-primary mt-2 w-full"
                  to={
                    "/peminjaman/baru?" +
                    new URLSearchParams({
                      ruang: room.id,
                      mode: bookingMode,
                    })
                  }
                >
                  <CalendarPlus size={16} aria-hidden="true" />
                  {studio ? "Booking Studio" : "Booking Ruangan"}
                </Link>
              )}
            </div>
          </article>
        ))}
      </div>
      {!filtered.length && (
        <p className="cs-card cs-card-body">
          {studio && !rooms.some((room) => room.type === "Studio")
            ? "Belum ada studio yang terdaftar."
            : studio
              ? "Tidak ada studio yang cocok."
              : "Tidak ada ruangan yang cocok."}
        </p>
      )}
      {filtered.length > 12 && (
        <div className="mt-6 flex gap-2">
          {Array.from(
            { length: Math.ceil(filtered.length / 12) },
            (_, i) => i + 1,
          ).map((p) => (
            <button
              key={p}
              className={
                "cs-btn cs-btn-" + (p === page ? "primary" : "secondary")
              }
              onClick={() => {
                const next = new URLSearchParams(params);
                next.set("page", p);
                setParams(next);
                window.scrollTo(0, 0);
              }}
            >
              {p}
            </button>
          ))}
        </div>
      )}
    </>
  );
}
export function RoomDetails({ bookings, ops, showOperations }) {
  const { roomId } = useParams();
  const { knownRooms, buildings, faculties, schedules } = useCatalog();
  const room = knownRooms.find((r) => r.id === roomId);
  if (!room) return <PageHeading title="Ruangan tidak ditemukan" />;
  const upcoming = Array.from({ length: 7 }, (_, i) =>
    schedulesForDay(addDays(dateKey(), i), schedules),
  )
    .flat()
    .concat(
      bookings.filter((b) => ["approved", "checked_in"].includes(b.status)),
    )
    .filter(
      (e) =>
        e.roomId === roomId &&
        new Date(e.date + "T" + e.end + ":00+07:00") > new Date(),
    )
    .sort((a, b) => (a.date + a.start).localeCompare(b.date + b.start))
    .slice(0, 5);
  return (
    <>
      <PageHeading
        title={"Ruangan " + room.name}
        description={
          room.code +
          " · " +
          (faculties.find((f) => f.id === room.facultyId)?.name || "")
        }
      >
        {!room.archived && room.status === "available" && (
          <Link
            className="cs-btn cs-btn-primary"
            to={"/peminjaman/baru?ruang=" + room.id}
          >
            Ajukan Peminjaman
          </Link>
        )}
      </PageHeading>
      <section className="cs-card cs-card-body mb-6">
        <h2 className="cs-section-title">Operasional ruangan</h2>
        <p className="mt-2">
          {
            roomStates[
              liveStatus(room, ops.data.visits, bookings, ops.now, schedules)
            ]
          }{" "}
          ·{" "}
          {ops.data.visits.filter((v) => v.roomId === room.id && !v.out).length}{" "}
          orang di dalam
        </p>
        {showOperations && <div className="ops-tabs mt-3">
          {[
            ["attendance", "Absensi"],
            ["energy", "Meter energi"],
            ["pc", "PC Veyon"],
            ["tickets", "Aduan Fasilitas"],
          ].map(([tab, title]) => (
            <Link
              key={tab}
              className="cs-btn cs-btn-secondary"
              to={"/dashboard?tab=" + tab + "&room=" + room.id}
            >
              {title}
            </Link>
          ))}
        </div>}
      </section>
      <div className="grid gap-6 lg:grid-cols-3">
        <section className="cs-card cs-card-body space-y-6 lg:col-span-2">
          <RoomMedia room={room} />
          <h2 className="text-xl font-extrabold text-ink">Tentang ruangan</h2>
          <p>
            {room.description ||
              (room.type === "Laboratorium"
                ? "Laboratorium komputer untuk praktikum dan kerja kelompok."
                : room.type === "Ruang kelas"
                  ? "Ruang kelas untuk perkuliahan dan diskusi."
                  : roomTypeLabel(room.type))}
          </p>
          <dl className="grid gap-5 sm:grid-cols-2">
            {[
              ["Kapasitas", room.capacity != null ? room.capacity + " orang" : "Belum tercatat"],
              [
                "Komputer",
                room.facilities.includes("Komputer")
                  ? (room.facilityCounts?.Komputer ?? "Tersedia")
                  : "Nonkomputer",
              ],
              [
                "Lokasi",
                [
                  buildings.find((b) => b.id === room.buildingId)?.name,
                  room.floor && "Lantai " + room.floor,
                ]
                  .filter(Boolean)
                  .join(" · "),
              ],
              ["Jenis", roomTypeLabel(room.type)],
            ].map(([label, value]) => (
              <div key={label}>
                <dt className="cs-caption">{label}</dt>
                <dd className="text-lg font-bold text-ink">{value}</dd>
              </div>
            ))}
          </dl>
          {room.buildingId === "tult" && (
            <section>
              <h3 className="cs-section-title">Lokasi gedung</h3>
              <iframe
                className="mt-3 w-full rounded-xl border"
                height="240"
                loading="lazy"
                title="Peta TULT"
                src="https://maps.google.com/maps?q=-6.969282,107.628157&amp;output=embed"
              />
              <a
                className="cs-link"
                href="https://share.google/Tj6woZ4yBDRkDnynD"
                target="_blank"
                rel="noopener"
              >
                Buka Google Maps
              </a>
            </section>
          )}
          <div>
            <h3 className="text-lg font-extrabold text-ink">
              Fasilitas tercatat
            </h3>
            <ul className="mt-3 flex flex-wrap gap-2">
              {room.facilities.map((f) => (
                <li key={f} className="cs-badge" data-status="completed">
                  {f}
                  {room.facilityCounts?.[f]
                    ? " · " + room.facilityCounts[f]
                    : ""}
                </li>
              ))}
            </ul>
          </div>
        </section>
        <aside className="cs-card cs-card-body space-y-4 self-start">
          <h2 className="text-xl font-extrabold text-ink">Jadwal mendatang</h2>
          <p className="text-sm text-ink-soft">
            Hanya jadwal kuliah dan peminjaman yang sudah disetujui.
          </p>
          {upcoming.map((e) => (
            <div
              key={e.id || e.date + e.start}
              className="border-t border-border pt-3"
            >
              <p className="font-semibold text-ink">{e.title}</p>
              <p className="text-sm text-ink-soft">
                {displayDate(e.date)} · {e.start}–{e.end} WIB
              </p>
            </div>
          ))}
          {!upcoming.length && <p>Belum ada jadwal mendatang.</p>}
          <Link
            className="cs-btn cs-btn-secondary"
            to={"/jadwal?ruang=" + room.id}
          >
            Buka Kalender
          </Link>
        </aside>
      </div>
    </>
  );
}
