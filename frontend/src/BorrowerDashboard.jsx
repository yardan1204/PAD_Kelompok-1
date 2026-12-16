import { Link } from "react-router-dom";
import {
  ArrowRight,
  CalendarDays,
  Clock3,
  FileX2,
  ListChecks,
  Search,
} from "lucide-react";
import { PageHeading } from "./Layout";
import { useCatalog } from "./Catalog";
import {
  campusZone,
  dateKey,
  roomTypeLabel,
  statusLabels,
  withinCheckInWindow,
} from "./campus";
import { UpcomingSchedule } from "./UpcomingSchedule";
import "./design/student.css";

const activityDate = new Intl.DateTimeFormat("id-ID", {
  day: "numeric",
  month: "long",
  year: "numeric",
  timeZone: campusZone,
});
const activityTime = new Intl.DateTimeFormat("id-ID", {
  hour: "2-digit",
  minute: "2-digit",
  timeZone: campusZone,
});

const activityHeaders = [
  "No",
  "Keperluan",
  "Ruangan",
  "Jenis Ruangan",
  "Mulai",
  "Selesai",
  "Diajukan",
  "Status",
  "Aksi",
];

function ActivityTimestamp({ value }) {
  const instant = value == null ? null : new Date(value);
  if (!instant || !Number.isFinite(instant.getTime()))
    return <span aria-label="Waktu tidak tercatat">—</span>;
  return (
    <time dateTime={instant.toISOString()}>
      <span>
        <CalendarDays size={14} aria-hidden="true" />
        {activityDate.format(instant)}
      </span>
      <span>
        <Clock3 size={14} aria-hidden="true" />
        {activityTime.format(instant)}
      </span>
    </time>
  );
}

function RecentSubmissions({ bookings, roomFor }) {
  const latest = [...bookings]
    .sort((a, b) => (b.submittedAt ?? 0) - (a.submittedAt ?? 0))
    .slice(0, 5);
  return (
    <section
      className="student-panel student-activity"
      aria-labelledby="aktivitas-title"
    >
      <header className="student-toolbar">
        <h2 id="aktivitas-title">Aktivitas Pengajuan Terbaru</h2>
        <Link className="student-detail-btn" to="/bookings/mine">
          Lihat semua
          <ArrowRight size={14} aria-hidden="true" />
        </Link>
      </header>
      <div className="student-table-scroll">
        <table
          aria-labelledby="aktivitas-title"
          className="student-activity-table"
        >
          <thead>
            <tr>
              {activityHeaders.map((label) => (
                <th key={label} scope="col">
                  {label}
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {latest.length ? (
              latest.map((b, i) => {
                const room = roomFor(b);
                const detailUrl = "/peminjaman/" + b.id;
                return (
                  <tr key={b.id}>
                    <td>{i + 1}</td>
                    <td>
                      <Link to={detailUrl}>{b.title}</Link>
                    </td>
                    <td>
                      {room?.name || b.roomId}
                      {room?.code && (
                        <small className="activity-room-code">
                          {room.code}
                        </small>
                      )}
                    </td>
                    <td>{roomTypeLabel(room?.type) || "—"}</td>
                    <td>
                      <ActivityTimestamp
                        value={b.date + "T" + b.start + ":00+07:00"}
                      />
                    </td>
                    <td>
                      <ActivityTimestamp
                        value={(b.endDate || b.date) + "T" + b.end + ":00+07:00"}
                      />
                    </td>
                    <td>
                      <ActivityTimestamp value={b.submittedAt} />
                    </td>
                    <td>
                      <span
                        className="activity-status-text"
                        data-status={b.status}
                      >
                        {statusLabels[b.status]}
                      </span>
                    </td>
                    <td>
                      <Link
                        className="student-detail-btn"
                        to={detailUrl}
                        aria-label={"Lihat detail pengajuan " + b.title}
                      >
                        <Search size={14} aria-hidden="true" />
                        Detail
                      </Link>
                    </td>
                  </tr>
                );
              })
            ) : (
              <tr>
                <td colSpan={activityHeaders.length} className="student-empty">
                  Belum ada pengajuan.
                </td>
              </tr>
            )}
          </tbody>
        </table>
      </div>
    </section>
  );
}

export function BorrowerDashboard({ bookings, now }) {
  const { knownRooms } = useCatalog();
  const roomFor = (b) => knownRooms.find((r) => r.id === b.roomId);
  const today = dateKey(new Date(now));
  const events = bookings
    .filter((b) => ["approved", "checked_in"].includes(b.status))
    .sort((a, b) => (a.date + a.start).localeCompare(b.date + b.start));
  const isUpcoming = (b) =>
    b.status === "approved" &&
    Date.parse(b.date + "T" + b.start + ":00+07:00") >= now;
  const upcoming = events.filter(isUpcoming);
  const checkedIn = events.some((b) => b.status === "checked_in");
  function actionFor(b) {
    if (b.status === "checked_in") return "Check-out";
    if (
      !checkedIn &&
      b.status === "approved" &&
      roomFor(b)?.status === "available" &&
      withinCheckInWindow(b, now)
    )
      return "Check-in";
    return null;
  }
  const actions = events.filter(actionFor);
  const schedule = events.filter((b) => actionFor(b) || isUpcoming(b));
  const cards = [
    [CalendarDays, "Peminjaman Mendatang", upcoming.length, "blue"],
    [
      Clock3,
      "Pengajuan Diproses",
      bookings.filter((b) => b.status === "pending").length,
      "purple",
    ],
    [
      FileX2,
      "Pengajuan Ditolak",
      bookings.filter((b) => b.status === "rejected").length,
      "red",
    ],
    [ListChecks, "Perlu Tindakan", actions.length, "amber"],
  ];
  return (
    <div className="student-dashboard">
      <PageHeading title="Dashboard" />
      <div className="student-kpis">
        {cards.map(([Icon, label, count, tone]) => (
          <div className="student-kpi" data-tone={tone} key={label}>
            <div>
              {label}
              <span className="student-chip">
                <Icon size={16} />
              </span>
            </div>
            <p>
              {count} <small>Ajuan</small>
            </p>
          </div>
        ))}
      </div>
      <UpcomingSchedule
        schedule={schedule}
        calendarBookings={bookings}
        today={today}
        roomFor={roomFor}
        actionFor={actionFor}
      />
      <RecentSubmissions bookings={bookings} roomFor={roomFor} />
    </div>
  );
}
