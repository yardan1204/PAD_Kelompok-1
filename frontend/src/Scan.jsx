import { useEffect, useRef, useState } from "react";
import { Camera, SwitchCamera, Flashlight, Pause, LogIn, LogOut, Clock3, Building, DoorOpen, ScanLine } from "lucide-react";
import { Link, useParams } from "react-router-dom";
import { PageHeading } from "./Layout";

import { useCatalog } from "./Catalog";
import { ownsBooking } from "./management";
import { bookingCheckIns, buildingLabel, campusZone, dateKey, withinCheckInWindow } from "./campus";
import { localTime } from "./operations";
import { notify } from "./alerts";
import { api, serverMode } from "./serverApi";
import "./design/scan.css";

const sessionClock = new Intl.DateTimeFormat("id-ID", {
  timeZone: campusZone, hour: "2-digit", minute: "2-digit",
});
const sessionDate = new Intl.DateTimeFormat("id-ID", {
  timeZone: campusZone, dateStyle: "long",
});

async function decode(source, width, height) {
  const { default: jsQR } = await import("jsqr");
  const canvas = document.createElement("canvas");
  const side = Math.min(width, height) * 0.7;
  canvas.width = canvas.height = Math.min(800, Math.round(side));
  const ctx = canvas.getContext("2d", { willReadFrequently: true });
  ctx.drawImage(source, (width - side) / 2, (height - side) / 2, side, side, 0, 0, canvas.width, canvas.height);
  const pixels = ctx.getImageData(0, 0, canvas.width, canvas.height);
  return jsQR(pixels.data, pixels.width, pixels.height)?.data;
}
export function Scan({ bookings, account, onChange, onServerScan, kampusku = false }) {
  const { knownRooms: rooms, buildings } = useCatalog();
  const { token } = useParams();
  const [code, setCode] = useState("");
  const [message, setMessage] = useState("");

  const [mode, setMode] = useState("attendance");
  const [active, setActive] = useState(false);
  const [now, setNow] = useState(Date.now);
  useEffect(() => {
    const timer = setInterval(() => setNow(Date.now()), 1000);
    return () => clearInterval(timer);
  }, []);
  const video = useRef(null);
  const [device, setDevice] = useState("");
  const [devices, setDevices] = useState([]);
  const [track, setTrack] = useState(null);
  const [flash, setFlash] = useState(false);
  const scanned = useRef(false);
  const saving = useRef(false);
  const raw = (code || token || "").trim();
  const key = raw.split(/[?#]/)[0].split("/").filter(Boolean).pop() || "";
  const [resolved, setResolved] = useState(null);
  useEffect(() => {
    if (!serverMode || !key) return;
    let current = true;
    api("resolve-qr",{ qr:key }).then(room => {
      if (current) setResolved({ key, id:room.id });
    }).catch(error => {
      if (current) { setResolved({key}); setMessage(error.message); }
    });
    return () => { current = false; };
  }, [key]);
  const tokenRoom = serverMode ? resolved?.key === key && rooms.find(r => r.id === resolved.id) : rooms.find((r) => r.token === key);
  const manual = !serverMode && !raw.includes("/") && !token;
  const targetRoom =
    tokenRoom ||
    (manual && rooms.find((r) => r.code.toUpperCase() === key.toUpperCase()));
  const candidates = bookings.filter(
    (b) =>
      (ownsBooking(b, account) || (mode === "attendance" && ["approved","checked_in"].includes(b.status))) &&
      (b.roomId === targetRoom?.id || (manual && b.id === key.toUpperCase())),
  );
  const found = candidates.find(b => ["approved","checked_in"].includes(b.status) && withinCheckInWindow(b,now)) ||
    candidates.find(b => ownsBooking(b, account) && b.status === "approved");
  const history = bookings.flatMap(booking => {
    const ownerVisits = ownsBooking(booking, account) ? bookingCheckIns(booking) : [];
    const participantVisits = (booking.participantVisits || []).filter(v => v.accountId === account.id);
    return [...ownerVisits, ...participantVisits].map(v => ({ ...booking, ...v, checkedOutAt:v.checkedOutAt }));
  }).sort((a, b) => (b.checkedOutAt || b.checkedInAt) - (a.checkedOutAt || a.checkedInAt));
  const activeVisit = history.find(v => !v.checkedOutAt && (v.accountId === account.id || v.status === "checked_in"));
  const displayVisit = activeVisit;
  const visitRoom = rooms.find(room => room.id === displayVisit?.roomId);
  const visitBuilding = buildings.find(building => building.id === visitRoom?.buildingId);
  const activities = history.flatMap(visit => [
    { visit, time: visit.checkedInAt, label: "Check-in", Icon: LogIn },
    { visit, time: visit.checkedOutAt, label: "Check-out", Icon: LogOut },
  ]).filter(event => event.time).sort((a, b) => b.time - a.time);

  const session = displayVisit ?? history[0];

  function lookup(value) {
    setCode(value.trim());
    setMessage("");
  }
  async function record(booking, out = false) {
    if (saving.current) return;
    const participant = !ownsBooking(booking, account);
    const scanMode = out && participant ? "attendance" : mode;
    if (
      !out &&
      (activeVisit || (participant && scanMode !== "attendance") ||
        !withinCheckInWindow(booking) ||
        rooms.find((r) => r.id === booking.roomId)?.status !== "available")
    ) {
      return notify(
        "Check-in hanya tersedia selama jadwal peminjaman, saat ruangan tersedia dan Anda belum memiliki sesi aktif.",
        "error",
      );
    }
    saving.current = true;
    try {
      if (serverMode) {
        await onServerScan({ id:booking.id, qr:key, checkout:out, mode:scanMode });
        const text = out ? "Check-out berhasil dicatat." : scanMode === "attendance" ? "Kehadiran tercatat tanpa membuka kunci." : "Check-in tercatat. Kunci Seyven terbuka otomatis. Aktivitas gagang dicatat terpisah.";
        setMessage(text);
        notify(text);
        return;
      }
      const timestamp = Date.now();
      if (participant) {
        const day = dateKey(new Date(timestamp));
        const entries = booking.participantVisits || [];
        if (!out && entries.some(v => v.accountId === account.id && v.date === day)) throw new Error("Kehadiran sudah tercatat.");
        const participantVisits = out
          ? entries.map(v => v.accountId === account.id && !v.checkedOutAt ? { ...v, checkedOutAt:timestamp } : v)
          : [...entries, { accountId:account.id, date:day, checkedInAt:timestamp }];
        await onChange(bookings.map(b => b.id === booking.id ? { ...b, participantVisits } : b), out ? "Check-out tercatat." : "Kehadiran tercatat.");
        return;
      }
      const visits = bookingCheckIns(booking);
      const visitDate = dateKey(new Date(out ? booking.checkedInAt : timestamp));
      const lastDate = booking.endDate || booking.date;
      const checkIns = out
        ? visits.map(visit => visit.checkedInAt === booking.checkedInAt ? { ...visit, checkedOutAt: timestamp } : visit)
        : [...visits, { date: visitDate, checkedInAt: timestamp, mode, ...(mode === "attendance" && {doorEvidence:"attendance"}) }];
      const saved = await onChange(
        bookings.map((b) =>
          b.id === booking.id
            ? {
                ...b,
                checkIns,
                status: out ? (dateKey(new Date(timestamp)) >= lastDate ? "completed" : "approved") : "checked_in",
                checkedInAt: out ? b.checkedInAt : timestamp,
                checkedOutAt: out ? timestamp : null,
              }
            : b,
        ),
        out ? "Check-out berhasil dicatat." : "Check-in berhasil dicatat.",
      );
      if (saved) setMessage(out ? "Kunjungan selesai." : "");
    } catch (error) {
      scanError(error.message);
    } finally {
      saving.current = false;
    }
  }
  useEffect(() => {
    if (!scanned.current || active) return;
    if (serverMode && resolved?.key !== key) return;
    scanned.current = false;
    if (found && !activeVisit) void record(found);
  });

  async function toggleFlash() {
    try {
      await track.applyConstraints({ advanced: [{ torch: !flash }] });
      setFlash(!flash);
    } catch {
      scanError("Flash tidak dapat diaktifkan pada kamera ini.");
    }
  }
  function scanError(text) {
    setMessage(text);
    notify(text, "error");
  }
  useEffect(() => {
    if (!active) return;
    let closed = false,
      stream,
      timer;
    async function start() {
      try {
        stream = await navigator.mediaDevices.getUserMedia({
          video: device ? { deviceId: { exact: device } } : { facingMode: { ideal: "environment" } },
          audio: false,
        });
        if (closed) {
          stream.getTracks().forEach((t) => t.stop());
          return;
        }
        const player = video.current;
        player.srcObject = stream;
        await player.play();
        if (closed) return;
        setTrack(stream.getVideoTracks()[0]);
        const cameras = await navigator.mediaDevices.enumerateDevices().catch(() => []);
        if (closed) return;
        setDevices(cameras.filter(camera => camera.kind === "videoinput"));
        async function scanFrame() {
          if (closed) return;
          try {
            const data =
              player.videoWidth &&
              (await decode(player, player.videoWidth, player.videoHeight));
            if (closed) return;
            if (data) {
              scanned.current = true;
              lookup(data);
              setActive(false);
              return;
            }
            timer = setTimeout(scanFrame, 300);
          } catch {
            if (!closed) {
              scanError("Kamera gagal membaca gambar.");
              setActive(false);
            }
          }
        }
        scanFrame();
      } catch {
        if (!closed) {
          scanError("Kamera tidak dapat dibuka. Periksa izin kamera dan gunakan HTTPS atau localhost.");
          setActive(false);
        }
      }
    }
    start();
    return () => {
      closed = true;
      setTrack(null);
      setFlash(false);
      clearTimeout(timer);
      stream?.getTracks().forEach((t) => t.stop());
    };
  }, [active, device]);
  return (
    <>
      <PageHeading
        title={kampusku ? "Kampusku · Akses ruangan" : "Pindai QR"}
      />
      <div className="scan-layout">
        <section className="cs-card cs-card-body">
          <fieldset className="mb-4">
            <legend className="cs-form-label">Mode check-in</legend>
            <div className="flex flex-wrap gap-4">
              <label><input type="radio" name="scan-mode" checked={mode === "attendance"} onChange={() => setMode("attendance")} /> Scan biasa</label>
              <label><input type="radio" name="scan-mode" checked={mode === "unlock"} onChange={() => setMode("unlock")} /> Scan dan buka kunci</label>
            </div>
            <p className="cs-caption">{mode === "attendance" ? "Peminjam dan peserta dapat mencatat kehadiran tanpa membuka pintu." : "Khusus peminjam. Scan mencatat check-in dan meminta Seyven membuka kunci."}</p>
          </fieldset>
          <div className="scan-preview">
            {active && <video ref={video} muted playsInline autoPlay />}
            <div className="scan-frame" aria-hidden="true">
              {active && track && <span />}
            </div>
            {active ? (
              <button type="button" className="cs-btn cs-btn-primary scan-stop" onClick={() => setActive(false)}>
                <Pause size={16} aria-hidden="true" />Hentikan kamera
              </button>
            ) : <button className="cs-btn cs-btn-primary scan-start" onClick={() => {
              setMessage(""); setCode(""); setDevice(""); setActive(true);
            }}><Camera size={16} />Buka kamera</button>}
          </div>
          <div className="scan-controls">
            <button className="cs-btn cs-btn-secondary" aria-pressed={flash}
              disabled={!track?.getCapabilities?.().torch} onClick={toggleFlash}>
              <Flashlight size={16} />Flash
            </button>
            <button className="cs-btn cs-btn-secondary" disabled={!track || devices.length < 2}
              onClick={() => {
                const index = devices.findIndex(camera => camera.deviceId === track.getSettings().deviceId);
                setDevice(devices[(index + 1) % devices.length].deviceId);
              }}>
              <SwitchCamera size={16} />Ganti kamera
            </button>
          </div>
        </section>
        <div className="scan-session-panels">
          <dl className="scan-kpis">
            {[
              { label: "Waktu check-in", value: session?.checkedInAt, Icon: LogIn },
              { label: "Waktu check-out", value: session?.checkedOutAt, Icon: LogOut },
            ].map(({ label, value, Icon }) => (
              <div className="cs-card cs-card-body" key={label}>
                <dt><Icon size={16} aria-hidden="true" />{label}</dt>
                <dd>{value ? <time dateTime={new Date(value).toISOString()}>
                  <strong>{sessionClock.format(value)}</strong>
                  <small>{sessionDate.format(value)}</small>
                </time> : <span>{label === "Waktu check-out" && displayVisit ? "Belum check-out" : "Belum tercatat"}</span>}</dd>
              </div>
            ))}
          </dl>
        <aside className="cs-card scan-session-card" data-active={Boolean(displayVisit)} aria-live="polite">
          <header className="scan-session-header">
            <h2 className="cs-section-title">Sesi aktif</h2>
            {displayVisit && (
              <button type="button" className="cs-btn cs-btn-primary cs-btn-sm" onClick={() => record(activeVisit, true)}>
                <LogOut size={16} aria-hidden="true" />Check-out
              </button>
            )}
          </header>
          <div className="cs-card-body space-y-3 scan-session-body">
            {displayVisit ? (
              <>
                <h3 className="scan-visit-title">{displayVisit.title}</h3>
                <div className="scan-visit-meta">
                  <Clock3 size={16} aria-hidden="true" />
                  <span>{displayVisit.start && displayVisit.end
                    ? displayVisit.start + " – " + displayVisit.end + " WIB"
                    : "Jam pengajuan belum tercatat"}</span>
                  <span className="scan-visit-status">Sedang berlangsung</span>
                </div>
                <dl className="scan-location">
                  <dt><Building size={16} aria-hidden="true" /><span className="sr-only">Gedung</span></dt>
                  <dd>{visitBuilding ? buildingLabel(visitBuilding.name) : "—"}</dd>
                  <dt><DoorOpen size={16} aria-hidden="true" /><span className="sr-only">Ruangan</span></dt>
                  <dd>{visitRoom?.code ?? displayVisit.roomId}</dd>
                </dl>
              </>
            ) : found ? (
              <>
                <p>{found.title} · {found.date} · {found.start}–{found.end}</p>
                {withinCheckInWindow(found,now)
                  ? <button className="cs-btn cs-btn-primary" onClick={() => record(found)}>{mode === "attendance" ? "Catat kehadiran" : "Check-in dan buka kunci"}</button>
                  : <p className="cs-caption">Check-in hanya tersedia selama jadwal peminjaman (WIB).</p>}
              </>
            ) : (
              <div className="scan-session-empty">
                <span className="scan-empty-icon" aria-hidden="true"><ScanLine size={22} /></span>
                <div>
                  <h3>Belum ada sesi aktif</h3>
                  <p>{message || (raw
                    ? (mode === "unlock" ? "Scan dan buka kunci memerlukan peminjaman aktif milik Anda." : "Belum ada peminjaman yang sedang berlangsung untuk QR ini.")
                    : "Pindai QR ruangan untuk memulai sesi peminjaman.")}</p>
                </div>
              </div>
            )}
            {message && (displayVisit || found) && <p>{message}</p>}
            {(activeVisit || found) && ownsBooking(activeVisit || found,account) && <Link className="cs-link block" to={"/peminjaman/" + (activeVisit || found).id}>Detail peminjaman</Link>}
          </div>
        </aside>
        </div>
        <section className="cs-card scan-history-card">
          <h2 className="cs-section-title" id="scan-history-title">Riwayat sesi</h2>
          <div className="scan-history" tabIndex={0} role="region" aria-labelledby="scan-history-title">
            <table aria-labelledby="scan-history-title">
              <thead>
                <tr>{["Aktivitas", "Gedung", "Ruangan", "Kegiatan", "Waktu"].map(title =>
                  <th key={title} scope="col">{title}</th>
                )}</tr>
              </thead>
              <tbody>
                {activities.map(({ visit, time, label, Icon }, index) => {
                  const room = rooms.find(item => item.id === visit.roomId);
                  const building = buildings.find(item => item.id === room?.buildingId);
                  return (
                    <tr key={visit.id + label + time} data-connected={activities[index + 1]?.visit.id === visit.id || undefined}>
                      <td><div className="scan-history-action">
                        <span className="scan-history-icon" data-action={label}><Icon size={17} aria-hidden="true" /></span>
                        <strong>{label}</strong>
                      </div></td>
                      <td>{building ? buildingLabel(building.name) : "—"}</td>
                      <td>{room?.code ?? visit.roomId}</td>
                      <td>{visit.title}</td>
                      <td><time dateTime={new Date(time).toISOString()}>{localTime(time)}</time></td>
                    </tr>
                  );
                })}
                {!activities.length && <tr><td colSpan={5}>Belum ada riwayat sesi.</td></tr>}
              </tbody>
            </table>
          </div>
        </section>
      </div>
    </>
  );
}
