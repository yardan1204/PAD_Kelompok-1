import { useEffect, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import { Overview } from "./Overview";
import { GridTable } from "./ManagementUI";
import { PageHeading } from "./Layout";
import { dateKey, checkBooking, statusLabels } from "./campus.js";
import {
  liveStatus,
  utilization,
  recordAttendance,
  localTime,
  approvalSla,
  normalizeSnapshot,
  addMeterReadings,
  initialOperations,
} from "./operations.js";

import { useCatalog } from "./Catalog";
import { askForDecisionNote, notify } from "./alerts";

const key = "campus-space.operations.v1";
function read() {
  const raw = localStorage.getItem(key);
  return raw ? { ...initialOperations, ...JSON.parse(raw) } : initialOperations;
}
export function useOperations() {
  const [data, setData] = useState(read);
  const [now, setNow] = useState(Date.now);
  useEffect(() => {
    const update = (e) => {
      if (!e.key || e.key === key) setData(read());
    };
    window.addEventListener("storage", update);
    const timer = setInterval(() => setNow(Date.now()), 15000);
    return () => {
      window.removeEventListener("storage", update);
      clearInterval(timer);
    };
  }, []);
  async function save(transform) {
    const change = () => {
      const next = transform(read());
      localStorage.setItem(key, JSON.stringify(next));
      setData(next);
      setNow(Date.now());
    };
    if (navigator.locks) await navigator.locks.request(key, change);
    else change();
  }
  return { data, now, save };
}
const pages = {
  overview: "Ringkasan",
  attendance: "Absensi",
  energy: "Meter energi",
  pc: "PC Veyon",
  approval: "Approval & SLA",
  tickets: "Aduan Fasilitas",
};
const fmt = (n) =>
  Number(n).toLocaleString("id-ID", { maximumFractionDigits: 2 });
function Table({ labels, rows, empty = "Belum ada data." }) {
  return (
    <GridTable columns={labels} empty={!rows.length && empty}>
      {rows.map(([key, ...cells]) => (
        <tr key={key}>
          {cells.map((cell, i) => (
            <td key={labels[i]}>{cell}</td>
          ))}
        </tr>
      ))}
    </GridTable>
  );
}
function Field({ label, children }) {
  return (
    <label className="cs-form-label">
      {label}
      {children}
    </label>
  );
}
function Card({ title, children }) {
  return (
    <section className="cs-card cs-card-body ops-card space-y-4">
      <h2 className="cs-section-title">{title}</h2>
      {children}
    </section>
  );
}
export function Operations({ ops, bookings, onBookings }) {
  const { rooms, schedules } = useCatalog();
  const { data, now, save } = ops;
  const [params, setParams] = useSearchParams();
  const tab = Object.hasOwn(pages, params.get("tab"))
    ? params.get("tab")
    : "overview";
  const roomId = rooms.some((r) => r.id === params.get("room"))
    ? params.get("room")
    : rooms[0]?.id || "";
  const [week, setWeek] = useState(() => dateKey());
  const [day, setDay] = useState(() => dateKey());
  const change = (tab, room = roomId) => {
    setParams({ tab, room });
  };
  async function action(fn, msg) {
    try {
      await fn();
      if (msg) notify(msg);
      return true;
    } catch (e) {
      notify(e.message, "error");
      return false;
    }
  }
  function form(e) {
    e.preventDefault();
    return Object.fromEntries(new FormData(e.currentTarget));
  }
  const stats = rooms.map((room) => ({
    ...room,
    ...utilization(room, data.visits, bookings, week, now, schedules),
    live: liveStatus(room, data.visits, bookings, now, schedules),
  }));
  const currentVisits = data.visits.filter((v) => v.roomId === roomId);
  const roster = currentVisits.filter(
    (v) =>
      dateKey(new Date(v.in)) === day ||
      (v.out && dateKey(new Date(v.out)) === day) ||
      (v.in < Date.parse(day + "T00:00:00+07:00") &&
        (!v.out || v.out > Date.parse(day + "T00:00:00+07:00"))),
  );
  const readings = data.readings.filter((r) => r.roomId === roomId);
  const pc = data.pcs.find((p) => p.roomId === roomId);
  async function attendance(e) {
    const values = form(e);
    const node = e.currentTarget;
    const mode = e.nativeEvent.submitter?.value;
    if (
      await action(
        () =>
          save((s) =>
            recordAttendance(
              s,
              { ...values, roomId, action: mode },
              Date.now(),
              rooms,
            ),
          ),
        mode === "in" ? "Check-in tercatat." : "Checkout tercatat.",
      )
    )
      node.reset();
  }
  async function meter(e) {
    const values = form(e);
    const node = e.currentTarget;
    const watts = Number(values.watts),
      kwh = Number(values.kwh);
    if (
      await action(
        () =>
          save((s) =>
            addMeterReadings(
              s,
              [{ roomId, watts, kwh, measuredAt: new Date().toISOString() }],
              "Manual",
              rooms,
            ),
          ),
        "Pembacaan meter disimpan.",
      )
    )
      node.reset();
  }
  async function decide(b, status) {
    const note = status === "approved" ? null : await askForDecisionNote(
      status === "rejected" ? "Tolak pengajuan" : "Minta revisi",
      status === "rejected" ? "Alasan penolakan" : "Catatan revisi",
    );
    if (status !== "approved" && !note) return;
    action(() => {
      if (status === "approved") {
        const error = checkBooking(
          b,
          rooms.find((r) => r.id === b.roomId),
          bookings,
          new Date(),
          schedules,
        );
        if (error) throw Error(error);
      }
      return onBookings(
        bookings.map((item) =>
          item.id === b.id
            ? {
                ...item,
                status,
                ...(status === "rejected" && { rejectionReason: note }),
                ...(status === "revision" && { revisionNote: note }),
                decidedAt: Date.now(),
                slaHours: item.slaHours ?? data.slaHours,
              }
            : item,
        ),
        "Keputusan tersimpan.",
      );
    }, "");
  }
  async function snapshot(file) {
    if (!file) return;
    await action(async () => {
      const incoming = normalizeSnapshot(JSON.parse(await file.text()), rooms);
      await save((s) => {
        const merged = new Map(s.pcs.map((p) => [p.roomId, p]));
        for (const p of incoming)
          if (
            !merged.has(p.roomId) ||
            merged.get(p.roomId).measuredAt <= p.measuredAt
          )
            merged.set(p.roomId, p);
        return { ...s, pcs: [...merged.values()] };
      });
    }, "Snapshot Veyon diproses.");
  }
  return (
    <>
      <PageHeading title="Dashboard Super Admin" />
      <div className="ops-navigation" aria-label="Fitur operasional">
        {Object.entries(pages).map(([k, label]) => (
          <button
            key={k}
            className={"cs-btn cs-btn-" + (tab === k ? "primary" : "secondary")}
            onClick={() => change(k)}
            aria-pressed={tab === k}
          >
            {label}
          </button>
        ))}
      </div>
      <div className="space-y-5">
        {["attendance", "energy", "pc", "tickets"].includes(tab) && (
          <Field label="Ruangan">
            <select
              aria-label="Ruangan"
              className="cs-form-control ops-select"
              value={roomId}
              onChange={(e) => change(tab, e.target.value)}
            >
              {rooms.map((r) => (
                <option key={r.id} value={r.id}>
                  {r.code} · {r.name}
                </option>
              ))}
            </select>
          </Field>
        )}
        {tab === "overview" && (
          <Overview
            stats={stats}
            bookings={bookings}
            schedules={schedules}
            data={data}
            week={week}
            setWeek={setWeek}
            now={now}
          />
        )}
        {tab === "attendance" && (
          <>
            <Card title="Check-in dan checkout">
              <form onSubmit={attendance} className="ops-row">
                <Field label="ID peserta / NIM">
                  <input
                    name="person"
                    required
                    maxLength="60"
                    className="cs-form-control"
                  />
                </Field>
                <Field label="Nama saat check-in">
                  <input
                    name="name"
                    maxLength="100"
                    className="cs-form-control"
                  />
                </Field>
                <button className="cs-btn cs-btn-primary" value="in">
                  Check-in
                </button>
                <button className="cs-btn cs-btn-secondary" value="out">
                  Checkout
                </button>
              </form>
              <p className="cs-form-hint">
                Gunakan identitas contoh pada demo. ID peserta dipakai untuk
                memasangkan waktu masuk dan keluar.
              </p>
            </Card>
            <Card title="Daftar hadir">
              <Field label="Tanggal WIB">
                <input
                  type="date"
                  className="cs-form-control ops-select"
                  value={day}
                  onChange={(e) => setDay(e.target.value || dateKey())}
                />
              </Field>
              <p>
                Masuk{" "}
                {
                  currentVisits.filter((v) => dateKey(new Date(v.in)) === day)
                    .length
                }{" "}
                · Keluar{" "}
                {
                  currentVisits.filter(
                    (v) => v.out && dateKey(new Date(v.out)) === day,
                  ).length
                }{" "}
                · Di dalam sekarang {currentVisits.filter((v) => !v.out).length}
              </p>
              <Table
                labels={["ID peserta", "Nama", "Check-in WIB", "Checkout WIB"]}
                rows={roster.map((v) => [
                  v.id,
                  v.person,
                  v.name,
                  localTime(v.in),
                  localTime(v.out),
                ])}
              />
            </Card>
          </>
        )}
        {tab === "energy" && (
          <>
            <Card title="Pembacaan meter energi">
              <p>
                {readings.length
                  ? fmt(readings[0].watts) +
                    " W · " +
                    fmt(readings[0].kwh) +
                    " kWh kumulatif"
                  : "Belum ada pembacaan meter."}
              </p>
              <form className="ops-row" onSubmit={meter}>
                <Field label="Daya (W)">
                  <input
                    className="cs-form-control"
                    name="watts"
                    type="number"
                    min="0"
                    step="any"
                    required
                  />
                </Field>
                <Field label="Energi kumulatif (kWh)">
                  <input
                    className="cs-form-control"
                    name="kwh"
                    type="number"
                    min="0"
                    step="any"
                    required
                  />
                </Field>
                <button className="cs-btn cs-btn-primary">
                  Catat pembacaan
                </button>
              </form>
            </Card>
            <Card title="Impor pembacaan perangkat">
              <Field label="File meter (.json)">
                <input
                  className="cs-form-control"
                  type="file"
                  accept=".json"
                  onChange={(e) => {
                    const file = e.target.files[0];
                    e.target.value = "";
                    if (file)
                      action(async () => {
                        const samples = JSON.parse(await file.text());
                        await save((s) =>
                          addMeterReadings(s, samples, "Impor meter", rooms),
                        );
                      }, "Pembacaan perangkat diimpor.");
                  }}
                />
              </Field>
              <p className="cs-form-hint">
                Format array JSON dengan roomId, measuredAt (ISO 8601 dengan
                zona waktu), watts dan kwh kumulatif.
              </p>
            </Card>
            <Card title="Riwayat meter">
              <Table
                labels={[
                  "Waktu WIB",
                  "Daya (W)",
                  "Meter (kWh)",
                  "Pemakaian sejak catatan sebelumnya (kWh)",
                  "Sumber",
                ]}
                rows={readings.map((r, i) => [
                  r.id,
                  localTime(r.time),
                  fmt(r.watts),
                  fmt(r.kwh),
                  readings[i + 1] ? fmt(r.kwh - readings[i + 1].kwh) : "—",
                  r.source ?? "Manual",
                ])}
              />
            </Card>
          </>
        )}
        {tab === "pc" && (
          <Card title="Penggunaan PC melalui Veyon">
            <p className="cs-form-hint">
              PC terpakai memiliki sesi pengguna yang login. PC yang gagal
              dibaca masuk kategori tidak diketahui. Impor hasil kolektor Veyon
              dari jaringan lab.
            </p>
            <label className="cs-form-label">
              Snapshot Veyon (.json)
              <input
                type="file"
                accept=".json,application/json"
                className="cs-form-control"
                onChange={(e) => {
                  snapshot(e.target.files[0]);
                  e.target.value = "";
                }}
              />
            </label>
            <form
              className="ops-row"
              onSubmit={(e) => {
                const v = form(e);
                action(
                  () =>
                    save((s) => {
                      const counts = Object.fromEntries(
                        ["used", "idle", "unknown"].map((k) => [
                          k,
                          Number(v[k]),
                        ]),
                      );
                      if (
                        !Object.values(counts).every(
                          (n) => Number.isSafeInteger(n) && n >= 0,
                        )
                      )
                        throw Error("Jumlah PC harus bilangan bulat.");
                      return {
                        ...s,
                        pcs: [
                          ...s.pcs.filter((p) => p.roomId !== roomId),
                          {
                            roomId,
                            ...counts,
                            measuredAt: Date.now(),
                            source: "Manual",
                          },
                        ],
                      };
                    }),
                  "Hitungan PC manual disimpan.",
                );
              }}
            >
              {[
                ["used", "Terpakai"],
                ["idle", "Tidak terpakai"],
                ["unknown", "Tidak diketahui"],
              ].map(([k, label]) => (
                <Field key={k} label={label}>
                  <input
                    name={k}
                    type="number"
                    required
                    min="0"
                    className="cs-form-control"
                  />
                </Field>
              ))}
              <button className="cs-btn cs-btn-secondary">Catat manual</button>
            </form>
            <Table
              labels={[
                "Terpakai",
                "Tidak terpakai",
                "Tidak diketahui",
                "Dibaca pada (WIB)",
                "Sumber",
              ]}
              rows={
                pc
                  ? [
                      [
                        roomId,
                        pc.used,
                        pc.idle,
                        pc.unknown,
                        localTime(pc.measuredAt),
                        pc.source ?? "Veyon",
                      ],
                    ]
                  : []
              }
              empty="Belum ada snapshot Veyon untuk ruangan ini."
            />
          </Card>
        )}
        {tab === "approval" && (
          <>
            <Card title="SLA persetujuan">
              <form
                className="ops-row"
                onSubmit={(e) => {
                  const v = form(e);
                  action(
                    () => save((s) => ({ ...s, slaHours: Number(v.hours) })),
                    "Target untuk pengajuan baru disimpan.",
                  );
                }}
              >
                <Field label="Batas keputusan pengajuan baru (jam kalender)">
                  <input
                    className="cs-form-control"
                    defaultValue={data.slaHours}
                    name="hours"
                    min="1"
                    max="720"
                    type="number"
                    required
                  />
                </Field>
                <button className="cs-btn cs-btn-secondary">
                  Simpan target
                </button>
              </form>
            </Card>
            <Card title="Antrean dan riwayat keputusan">
              <Table
                labels={[
                  "Kegiatan",
                  "Ruangan",
                  "Diajukan (WIB)",
                  "Keputusan (WIB)",
                  "SLA",
                  "Status / tindakan",
                ]}
                rows={bookings.map((b) => [
                  b.id,
                  <Link className="cs-link" to={"/peminjaman/" + b.id}>
                    {b.title}
                  </Link>,
                  rooms.find((r) => r.id === b.roomId)?.code ?? b.roomId,
                  localTime(b.submittedAt),
                  localTime(b.decidedAt),
                  approvalSla(b, now, data.slaHours),
                  b.status === "pending" ? (
                    <div className="ops-row">
                      <button
                        className="cs-btn cs-btn-primary cs-btn-sm"
                        onClick={() => decide(b, "approved")}
                      >
                        Setujui
                      </button>
                      <button
                        className="cs-btn cs-btn-secondary cs-btn-sm"
                        onClick={() => decide(b, "rejected")}
                      >
                        Tolak
                      </button>
                      <button className="cs-btn cs-btn-secondary cs-btn-sm" onClick={() => decide(b, "revision")}>
                        Minta revisi
                      </button>
                    </div>
                  ) : (
                    <span className="cs-badge" data-status={b.status}>
                      {statusLabels[b.status]}
                    </span>
                  ),
                ])}
              />
            </Card>
          </>
        )}
        {tab === "tickets" && (
          <>
            <Card title="Form keluhan kerusakan PC">
              <form
                className="space-y-4"
                onSubmit={async (e) => {
                  const v = form(e),
                    node = e.currentTarget;
                  if (
                    await action(
                      () =>
                        save((s) => {
                          if (!v.pc.trim() || !v.issue.trim())
                            throw Error("Isi identitas PC dan keluhan.");
                          return {
                            ...s,
                            tickets: [
                              {
                                id: crypto.randomUUID(),
                                roomId,
                                pc: v.pc.trim(),
                                issue: v.issue.trim(),
                                time: Date.now(),
                                closed: null,
                              },
                              ...s.tickets,
                            ],
                          };
                        }),
                      "Keluhan tersimpan.",
                    )
                  )
                    node.reset();
                }}
              >
                <Field label="Nomor aset / nama PC">
                  <input
                    name="pc"
                    className="cs-form-control"
                    maxLength="80"
                    required
                  />
                </Field>
                <Field label="Keluhan kerusakan">
                  <textarea
                    name="issue"
                    className="cs-form-control"
                    maxLength="1500"
                    required
                  />
                </Field>
                <button className="cs-btn cs-btn-primary">Kirim keluhan</button>
              </form>
            </Card>
            <Card title="Riwayat keluhan">
              <Table
                labels={["Dilaporkan", "Fasilitas", "Keluhan", "Penanganan"]}
                rows={data.tickets
                  .filter((t) => t.roomId === roomId)
                  .map((t) => [
                    t.id,
                    localTime(t.time),
                    t.facility ?? t.pc,
                    t.issue,
                    t.closed ? (
                      "Selesai · " + localTime(t.closed)
                    ) : (
                      <button
                        className="cs-btn cs-btn-secondary cs-btn-sm"
                        onClick={() =>
                          action(
                            () =>
                              save((s) => ({
                                ...s,
                                tickets: s.tickets.map((item) =>
                                  item.id === t.id
                                    ? { ...item, closed: Date.now() }
                                    : item,
                                ),
                              })),
                            "Keluhan ditandai selesai.",
                          )
                        }
                      >
                        Tandai selesai
                      </button>
                    ),
                  ])}
              />
            </Card>
          </>
        )}
      </div>
    </>
  );
}
