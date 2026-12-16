import { useState } from "react";
import { Link } from "react-router-dom";
import {
  Activity,
  Users,
  Clock3,
  Monitor,
  ChevronLeft,
  ChevronRight,
} from "lucide-react";
import { addDays, dateKey, displayDate, startOfWeek } from "./campus";
import { periodUtilization, roomStates } from "./operations";
import { Metrics, Panel } from "./ManagementUI";
import { DataTable } from "./DataTable";

const fmt = (n) => n.toLocaleString("id-ID", { maximumFractionDigits: 1 });
const states = [
  ["available", "Tersedia", "#12b76a"],
  ["booked", "Terjadwal", "#f79009"],
  ["occupied", "Digunakan", "#465fff"],
  ["maintenance", "Perawatan", "#98a2b3"],
];

function LiveSummary({ stats }) {
  let angle = 0;
  const segments = states.map(([key, name, color]) => {
    const count = stats.filter((s) => s.live === key).length;
    const from = angle;
    angle += (count * 360) / (stats.length || 1);
    return {
      key,
      name,
      color,
      count,
      arc: color + " " + from + "deg " + angle + "deg",
    };
  });
  return (
    <Panel
      title="Status ruangan"
      tools={<span className="live-caption">Saat ini</span>}
    >
      <div className="room-breakdown">
        <div
          className="room-ring"
          style={{
            background: stats.length
              ? "conic-gradient(" + segments.map((s) => s.arc).join(",") + ")"
              : undefined,
          }}
        >
          <div>
            <strong>{stats.length}</strong>Ruangan
          </div>
        </div>
        <dl>
          {segments.map(({ key, name, color, count }) => (
            <div key={key}>
              <dt>
                <i style={{ background: color }} />
                {name}
              </dt>
              <dd>{count}</dd>
            </div>
          ))}
        </dl>
      </div>
    </Panel>
  );
}

function WeeklyUsage({
  week,
  setWeek,
  stats,
  visits,
  bookings,
  schedules,
  now,
}) {
  const first = startOfWeek(week);
  const shortDate = (date) =>
    displayDate(date, { day: "numeric", month: "short" });
  const days = ["Sen", "Sel", "Rab", "Kam", "Jum", "Sab", "Min"].map((label, i) => {
    const date = addDays(first, i);
    let scheduled = 0,
      actual = 0;
    for (const room of stats) {
      const usage = periodUtilization(
        room,
        visits,
        bookings,
        date,
        date,
        now,
        schedules,
      );
      scheduled += usage.scheduled;
      actual += usage.actual;
    }
    return { date, label, scheduled, actual };
  });
  const step = Math.max(
    1,
    Math.ceil(Math.max(...days.flatMap((d) => [d.scheduled, d.actual])) / 4),
  );
  return (
    <Panel
      title="Penggunaan ruangan"
      tools={
        <div className="week-picker">
          <button
            aria-label="Minggu sebelumnya"
            onClick={() => setWeek(addDays(first, -7))}
          >
            <ChevronLeft size={16} />
          </button>
          <label>
            {shortDate(first)} – {shortDate(addDays(first, 6))}
            <input
              aria-label="Minggu yang memuat tanggal"
              type="date"
              value={week}
              max={dateKey()}
              onChange={(e) => e.target.value && setWeek(e.target.value)}
            />
          </label>
          <button
            aria-label="Minggu berikutnya"
            disabled={first >= startOfWeek(dateKey())}
            onClick={() => setWeek(addDays(first, 7))}
          >
            <ChevronRight size={16} />
          </button>
        </div>
      }
    >
      <div className="usage-figure">
        <div className="usage-legend">
          <span>
            <i />
            Terjadwal
          </span>
          <span>
            <i />
            Aktual
          </span>
          <span>Dalam jam</span>
        </div>
        <div className="usage-chart">
          {[4, 3, 2, 1, 0].map((n) => (
            <div key={n} className="grid-line" style={{ bottom: n * 25 + "%" }}>
              <span>{step * n}</span>
            </div>
          ))}
          {days.map((d) => (
            <div className="usage-day" key={d.date} tabIndex={0}>
              <div className="usage-tip">
                {shortDate(d.date)} · {fmt(d.scheduled)} j terjadwal ·{" "}
                {fmt(d.actual)} j aktual
              </div>
              <i style={{ height: (d.scheduled / (4 * step)) * 100 + "%" }} />
              <i style={{ height: (d.actual / (4 * step)) * 100 + "%" }} />
              <span>{d.label}</span>
            </div>
          ))}
        </div>
      </div>
    </Panel>
  );
}

export function Overview({
  stats,
  week,
  setWeek,
  data,
  bookings,
  schedules,
  now,
}) {
  const [filter, setFilter] = useState("");
  const categories = ["Underutilized", "Normal", "Overutilized"];
  return (
    <>
      <Metrics
        items={[
          [
            Activity,
            "Ruang terisi",
            stats.filter((s) => s.live === "occupied").length,
            "brand",
            "/rooms/manage",
          ],
          [
            Users,
            "Orang di dalam",
            data.visits.filter((v) => !v.out).length +
              bookings.filter((b) => b.status === "checked_in").length,
            "green",
            "/dashboard?tab=attendance",
          ],
          [
            Clock3,
            "Menunggu persetujuan",
            bookings.filter((b) => b.status === "pending").length,
            "amber",
            "/admin/approval-pengajuan",
          ],
          [
            Monitor,
            "Keluhan terbuka",
            data.tickets.filter((t) => !t.closed).length,
            "purple",
            "/dashboard?tab=tickets",
          ],
        ]}
      />
      <div className="overview-grid">
        <WeeklyUsage
          week={week}
          setWeek={setWeek}
          stats={stats}
          visits={data.visits}
          bookings={bookings}
          schedules={schedules}
          now={now}
        />
        <LiveSummary stats={stats} />
      </div>
      <div>
        <div className="section-heading">
          <h2>Utilisasi per ruangan</h2>
          <Link className="cs-link" to="/dashboard/utilization">
            Laporan lengkap <ChevronRight size={15} />
          </Link>
        </div>
        <DataTable
          rows={stats.filter((room) => !filter || room.category === filter)}
          filterKey={filter}
          searchLabel="Cari nama atau kode"
          columns={[
            { title: "Ruangan", value: (r) => r.name + " " + r.code },
            { title: "Status saat ini", value: (r) => roomStates[r.live] },
            { title: "Terjadwal", value: (r) => r.scheduled },
            { title: "Aktual", value: (r) => r.actual },
            { title: "Utilisasi", value: (r) => r.rate ?? -1 },
            { title: "Kategori", value: (r) => r.category },
            { title: "" },
          ]}
          filters={
            <select
              className="list-filter"
              aria-label="Kategori"
              value={filter}
              onChange={(e) => setFilter(e.target.value)}
            >
              <option value="">Semua kategori</option>
              {categories.map((c) => (
                <option key={c} value={c}>
                  {c} ({stats.filter((s) => s.category === c).length})
                </option>
              ))}
            </select>
          }
          renderRow={(s) => (
            <tr key={s.id}>
              <td>
                <div className="mg-identity">
                  <div>
                    <Link to={"/ruangan/" + s.id}>{s.name}</Link>
                    <small>{s.code}</small>
                  </div>
                </div>
              </td>
              <td data-label="Status">
                <span className="cs-live-dot" data-status={s.live}>
                  {roomStates[s.live]}
                </span>
              </td>
              <td data-label="Terjadwal">
                {fmt(s.scheduled)} j
                {s.available
                  ? " · " + fmt((s.scheduled / s.available) * 100) + "%"
                  : ""}
              </td>
              <td data-label="Aktual">{fmt(s.actual)} j</td>
              <td data-label="Utilisasi">
                {s.rate === null ? (
                  "—"
                ) : (
                  <span className="usage-rate">
                    <meter min="0" max="100" value={s.rate} />
                    {fmt(s.rate)}%
                  </span>
                )}
              </td>
              <td data-label="Kategori">{s.category}</td>
              <td>
                <Link
                  className="cs-btn cs-btn-secondary cs-btn-sm"
                  to={"/ruangan/" + s.id}
                >
                  Detail
                </Link>
              </td>
            </tr>
          )}
        />
        <p className="cs-form-hint mt-3">
          Perhitungan mencakup jam yang sudah berlalu pada Senin–Jumat, pukul
          07.00–17.00 WIB. Utilisasi di bawah 30% tergolong underutilized, mulai
          80% overutilized.
        </p>
      </div>
    </>
  );
}
