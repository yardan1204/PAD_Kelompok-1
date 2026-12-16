import { useState } from "react";
import { Link } from "react-router-dom";
import {
  Activity,
  CalendarDays,
  CheckCircle2,
  Clock3,
  DoorOpen,
  Printer,
  Timer,
  XCircle,
} from "lucide-react";
import { useCatalog } from "./Catalog";
import {
  addDays,
  dateKey,
  displayDate,
  startOfWeek,
} from "./campus";
import { bookingAttendance, evidenceLabels, localTime, periodUtilization, usageDuration } from "./operations";
import { Field, GridTable, Panel, Metrics } from "./ManagementUI";
import { RoomOccupancy } from "./RoomOccupancy";
import { PageHeading } from "./Layout";

const approvalColumns = ["Waktu Pengajuan", "Keperluan Peminjaman", "Pemohon", "Ruangan", "Waktu Peminjaman", "Aksi"];

function PendingBookings({ bookings }) {
  const { knownRooms: rooms } = useCatalog();
  const pending = bookings.filter(b => b.status === "pending")
    .sort((a, b) => (a.submittedAt ?? 0) - (b.submittedAt ?? 0)).slice(0, 5);
  return (
    <section className="cs-card approval-preview" aria-labelledby="pending-heading">
      <header>
        <h2 id="pending-heading">Waiting For Approval</h2>
        <Link className="cs-link" to="/admin/approval-pengajuan">Lihat Semua</Link>
      </header>
      <div className="mg-scroll">
        <table aria-labelledby="pending-heading">
          <thead><tr>{approvalColumns.map(label => <th scope="col" key={label}>{label}</th>)}</tr></thead>
          <tbody>{pending.map(b => (
            <tr key={b.id}>
              <td>{localTime(b.submittedAt)}</td>
              <td>{b.title}</td>
              <td>{b.requester || "—"}</td>
              <td>{rooms.find(r => r.id === b.roomId)?.code ?? b.roomId}</td>
              <td>{displayDate(b.date)}{b.endDate && b.endDate !== b.date && " – " + displayDate(b.endDate)}
                <br />{b.start}–{b.end} WIB</td>
              <td><Link className="cs-link" to={"/peminjaman/" + b.id} state={{ fromApproval: true }}>Tinjau</Link></td>
            </tr>
          ))}</tbody>
        </table>
      </div>
      {!pending.length && <p className="approval-empty">Tidak ada pengajuan yang menunggu persetujuan.</p>}
    </section>
  );
}

export function AdminDashboard({ bookings, title }) {
  const { rooms, buildings, schedules } = useCatalog();
  const [day, setDay] = useState(dateKey);
  const count = (state) => bookings.filter((b) => b.status === state).length;
  return (
    <>
      <PageHeading title={title} />
      <div className="space-y-5">
        <Metrics
          items={[
            [
              Clock3,
              "Pengajuan Perlu Diproses",
              count("pending"),
              "amber",
              "/admin/approval-pengajuan",
            ],
            [
              CheckCircle2,
              "Pengajuan Disetujui",
              count("approved"),
              "green",
              "/peminjaman?status=approved",
            ],
            [
              XCircle,
              "Pengajuan Ditolak",
              count("rejected"),
              "red",
              "/peminjaman?status=rejected",
            ],
          ]}
        />
        <PendingBookings bookings={bookings} />
        <Panel
          title="Okupansi Ruangan"
        >
          <RoomOccupancy
            buildings={buildings}
            rooms={rooms}
            schedules={schedules}
            bookings={bookings}
            day={day}
            setDay={setDay}
          />
        </Panel>
      </div>
    </>
  );
}

const fmt = (n) => n.toLocaleString("id-ID", { maximumFractionDigits: 1 });
export function UtilizationReport({ ops, bookings }) {
  const { rooms, schedules } = useCatalog();
  const week = startOfWeek(dateKey());
  const [range, setRange] = useState([week, addDays(week, 6)]);
  const rows = rooms.map((room) => ({
    ...room,
    ...periodUtilization(
      room,
      ops.data.visits,
      bookings,
      ...range,
      ops.now,
      schedules,
    ),
  }));
  const sum = (key) =>
    rows
      .filter((r) => r.status === "available")
      .reduce((v, r) => v + r[key], 0);
  const available = sum("available");
  const attendance = bookingAttendance(bookings, ...range, ops.now);
  const ghostCount = attendance.filter(row => row.ghost).length;
  const sessions = rows.flatMap(room => room.sessions.map(s => ({...s, room}))).sort((a,b) => b.start-a.start);
  const low = rows.filter((r) => r.category === "Underutilized"),
    high = rows.filter((r) => r.category === "Overutilized");
  return (
    <div className="mg-report">
      <PageHeading
        title="Laporan Utilisasi"
        description={displayDate(range[0]) + " – " + displayDate(range[1])}
      >
        <button
          className="cs-btn cs-btn-secondary"
          onClick={() => window.print()}
        >
          <Printer size={16} />
          Cetak laporan
        </button>
      </PageHeading>
      <div className="space-y-5">
        <form
          className="cs-card mg-inline-form"
          onSubmit={(e) => {
            e.preventDefault();
            const fields = new FormData(e.currentTarget);
            setRange([fields.get("start"), fields.get("end")]);
          }}
        >
          <Field label="Tanggal awal">
            <input
              className="cs-form-control"
              type="date"
              name="start"
              required
              defaultValue={range[0]}
              onChange={(e) =>
                (e.target.form.elements.end.min = e.target.value)
              }
            />
          </Field>
          <Field label="Tanggal akhir">
            <input
              className="cs-form-control"
              type="date"
              name="end"
              required
              min={range[0]}
              defaultValue={range[1]}
            />
          </Field>
          <button className="cs-btn cs-btn-primary">Tampilkan laporan</button>
        </form>
        <Metrics
          items={[
            [
              DoorOpen,
              "Ruangan aktif",
              rows.filter((r) => r.status === "available").length,
            ],
            [CalendarDays, "Jam terjadwal", fmt(sum("scheduled")), "purple"],
            [Timer, "Pemakaian aktual", usageDuration(sum("actual") * 3600000), "green"],
            [
              Activity,
              "Utilisasi aktual",
              available ? fmt((sum("operatingActual") / available) * 100) + "%" : "—",
              "amber",
            ],
          ]}
        />
        <Panel title="Kehadiran per peminjaman" tools={<strong>{ghostCount} ghost booking</strong>}>
          <GridTable columns={["Tanggal", "Ruangan", "Pemohon dan kegiatan", "Diajukan", "Check-in unik", "Kehadiran", "Status"]}
            empty={!attendance.length && "Belum ada jadwal peminjaman yang dimulai pada periode ini."}>
            {attendance.map(({booking,day,expected,present,ghost,unverified}) => (
              <tr key={booking.id + day}>
                <td>{displayDate(day)}<small className="block">{booking.start}–{booking.end} WIB</small></td>
                <td>{rooms.find(r => r.id === booking.roomId)?.code ?? booking.roomId}</td>
                <td><Link className="cs-link" to={"/peminjaman/" + booking.id}>{booking.requester || booking.id}</Link>
                  <small className="block">{booking.title}</small></td>
                <td>{expected || "—"}</td><td>{present}</td>
                <td>{expected ? fmt(100 * present / expected) + "%" : "—"}</td>
                <td>{ghost ? <strong className="text-danger">Ghost booking</strong> : unverified ? "Menunggu log" :
                  !present ? "Belum check-in" : present > expected ? "Melebihi pengajuan" :
                  present === expected ? "Lengkap" : (expected - present) + " belum hadir"}</td>
              </tr>
            ))}
          </GridTable>
          <p className="occ-note mt-3">Setiap akun dihitung satu kali per peminjaman per hari, termasuk pemohon yang check-in. Scan biasa langsung tercatat. Scan dengan unlock memerlukan log pembukaan gagang Seyven.</p>
        </Panel>
        <Panel title="Terjadwal dan aktual per ruangan">
          <GridTable
            columns={[
              "Ruangan",
              "Jam tersedia",
              "Terjadwal",
              "Aktual",
              "Utilisasi",
              "Kategori",
            ]}
            empty={!rows.length && "Belum ada ruangan."}
          >
            {rows.map((r) => (
              <tr key={r.id}>
                <td>
                  <Link className="cs-link" to={"/ruangan/" + r.id}>
                    {r.code} · {r.name}
                  </Link>
                </td>
                <td>{r.status === "maintenance" ? "—" : fmt(r.available)}</td>
                <td>{fmt(r.scheduled)} j</td>
                <td>{usageDuration(r.actual * 3600000)}</td>
                <td>{r.rate == null ? "—" : fmt(r.rate) + "%"}</td>
                <td>{r.category}</td>
              </tr>
            ))}
          </GridTable>
        </Panel>
        <Panel title="Sesi pemakaian dan ghost booking">
          <GridTable columns={["Ruangan", "Pengajuan", "Check-in pertama (WIB)", "Check-out terakhir (WIB)", "Log gagang", "Pemakaian aktual"]}
            empty={!sessions.length && "Belum ada sesi pemakaian pada periode ini."}>
            {sessions.map(s => <tr key={s.room.id + "/" + s.key}>
              <td>{s.room.code}</td>
              <td>{s.booking ? <Link className="cs-link" to={"/peminjaman/" + s.booking.id}>{s.booking.title}</Link> : "Absensi"}</td>
              <td>{localTime(s.start)}</td><td>{s.end ? localTime(s.end) : "Belum check-out"}</td>
              <td>{evidenceLabels[s.evidence]}{s.openedAt && <small className="block">{localTime(s.openedAt)}</small>}</td>
              <td>{s.evidence === "ghost" ? "0 detik" : ["opened","attendance"].includes(s.evidence)
                ? usageDuration(s.duration) : "—"}</td>
            </tr>)}
          </GridTable>
        </Panel>
        <Panel title="Rekomendasi keputusan">
          <div className="mg-form space-y-2">
            {high.length > 0 && (
              <p>
                Tinjau distribusi jadwal pada{" "}
                {high.map((r) => r.code).join(", ")}. Pemakaian aktual mencapai
                80% atau lebih.
              </p>
            )}
            {low.length > 0 && (
              <p>
                Periksa jadwal dan catatan kehadiran di{" "}
                {low.map((r) => r.code).join(", ")}. Pemakaian aktual berada di
                bawah 30%.
              </p>
            )}
            {!high.length && !low.length && (
              <p>
                {available
                  ? "Pertahankan distribusi jadwal saat ini."
                  : "Belum ada jam operasional yang dapat dinilai."}
              </p>
            )}
            <p className="cs-form-hint">
              Durasi sesi dihitung dari check-in pertama sampai check-out terakhir. Sesi aktif memakai waktu berjalan.
              Persentase utilisasi memakai jam operasional Senin–Jumat pukul 07.00–17.00 WIB.
              Scan tanpa log pembukaan gagang dalam lima detik akses Seyven tercatat sebagai ghost booking.
            </p>
          </div>
        </Panel>
      </div>
    </div>
  );
}
