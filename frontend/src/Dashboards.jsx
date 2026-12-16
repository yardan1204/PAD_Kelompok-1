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
  statusLabels,
} from "./campus";
import { evidenceLabels, localTime, periodUtilization, usageDuration } from "./operations";
import { Field, GridTable, Panel, Metrics } from "./ManagementUI";
import { RoomOccupancy } from "./RoomOccupancy";
import { PageHeading } from "./Layout";

function History({ bookings }) {
  const { knownRooms: rooms } = useCatalog();
  return (
    <GridTable
      columns={["Pemohon", "Ruangan", "Kegiatan", "Waktu", "Status"]}
      empty={!bookings.length && "Belum ada pengajuan."}
    >
      {bookings.map((b) => (
        <tr key={b.id}>
          <td>{b.requester || "Pemohon lama"}</td>
          <td>{rooms.find((r) => r.id === b.roomId)?.code}</td>
          <td>
            <Link className="cs-link" to={"/peminjaman/" + b.id}>
              {b.title}
            </Link>
          </td>
          <td>
            {displayDate(b.date)} · {b.start}–{b.end}
          </td>
          <td>
            <span className="cs-badge" data-status={b.status}>
              {statusLabels[b.status]}
            </span>
          </td>
        </tr>
      ))}
    </GridTable>
  );
}

export function AdminDashboard({ bookings }) {
  const { rooms, buildings, schedules } = useCatalog();
  const [day, setDay] = useState(dateKey);
  const count = (state) => bookings.filter((b) => b.status === state).length;
  return (
    <>
      <PageHeading title="Dashboard Admin" />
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
        <Panel
          title="Riwayat pengajuan"
          tools={
            <Link
              className="cs-btn cs-btn-secondary"
              to="/admin/approval-pengajuan"
            >
              Approval Pengajuan
            </Link>
          }
        >
          <History bookings={bookings} />
        </Panel>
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
                ? usageDuration((s.end ?? ops.now)-s.start) : "—"}</td>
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
