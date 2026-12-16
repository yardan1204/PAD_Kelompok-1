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
import { periodUtilization } from "./operations";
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
          <td>{b.requester || "Pemohon demo"}</td>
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
              CheckCircle2,
              "Pengajuan disetujui",
              count("approved"),
              "green",
              "/peminjaman?status=approved",
            ],
            [
              Clock3,
              "Menunggu persetujuan",
              count("pending"),
              "amber",
              "/dashboard?tab=approval",
            ],
            [
              XCircle,
              "Pengajuan ditolak",
              count("rejected"),
              "red",
              "/peminjaman?status=rejected",
            ],
            [
              DoorOpen,
              "Ruangan terdaftar",
              rooms.length,
              "brand",
              "/rooms/manage",
            ],
          ]}
        />
        <Panel
          title="Riwayat pengajuan"
          tools={
            <Link
              className="cs-btn cs-btn-secondary"
              to="/dashboard?tab=approval"
            >
              Kelola persetujuan
            </Link>
          }
        >
          <History bookings={bookings} />
        </Panel>
        <Panel
          title="Okupansi ruangan"
          tools={
            <Field label="Tanggal">
              <input
                className="cs-form-control"
                type="date"
                value={day}
                onChange={(e) => e.target.value && setDay(e.target.value)}
              />
            </Field>
          }
        >
          <RoomOccupancy
            buildings={buildings}
            rooms={rooms}
            schedules={schedules}
            bookings={bookings}
            day={day}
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
  const [range, setRange] = useState([week, addDays(week, 4)]);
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
            [Timer, "Jam pemakaian aktual", fmt(sum("actual")), "green"],
            [
              Activity,
              "Utilisasi aktual",
              available ? fmt((sum("actual") / available) * 100) + "%" : "—",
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
                <td>{fmt(r.actual)} j</td>
                <td>{r.rate == null ? "—" : fmt(r.rate) + "%"}</td>
                <td>{r.category}</td>
              </tr>
            ))}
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
              Perhitungan mencakup jam operasional yang sudah berlalu,
              Senin–Jumat pukul 07.00–17.00 WIB. Interval pemakaian yang tumpang
              tindih dihitung satu kali.
            </p>
          </div>
        </Panel>
      </div>
    </div>
  );
}
