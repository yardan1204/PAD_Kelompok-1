import { useEffect, useState } from "react";
import { QRCodeSVG } from "qrcode.react";
import {
  Check,
  Box,
  ChevronDown,
  Eye,
  Maximize2,
  Minimize2,
  ExternalLink,
  Printer,
  RefreshCw,
  ShieldCheck,
} from "lucide-react";
import { Link } from "react-router-dom";
import { useCatalog } from "./Catalog";
import { PageHeading } from "./Layout";
import { Panel, SearchBox } from "./ManagementUI";
import { confirmAction, notify } from "./alerts";
import { api, appUrl, serverMode } from "./serverApi";
import { menu } from "./navigation";

export function ParticipantQR({ bookingId, localToken }) {
  const [url, setUrl] = useState("");
  async function show() {
    try {
      const qr = serverMode ? (await api("participant-qr",{id:bookingId})).qr : localToken;
      if (qr) setUrl(appUrl("/scan/" + encodeURIComponent(qr)));
    } catch (error) { notify(error.message,"error"); }
  }

  return <div className="space-y-2">
    <button type="button" className="cs-btn cs-btn-secondary" onClick={url ? () => setUrl("") : show}>
      {url ? "Tutup QR peserta" : "Tampilkan QR peserta"}
    </button>
    {url && <div className="space-y-2">
      <QRCodeSVG value={url} size={160} marginSize={4} title="QR check-in peserta" />
      <p className="cs-caption">Bagikan QR ruangan ini. Setiap peserta masuk dengan akunnya dan memilih Scan biasa saat jadwal berlangsung.</p>
      <button type="button" className="cs-link" onClick={() => navigator.clipboard.writeText(url)
        .then(() => notify("Tautan QR disalin.")).catch(() => notify("Tautan gagal disalin.","error"))}>Salin tautan QR</button>
    </div>}
  </div>;
}

export function RoomQR() {
  const { rooms, buildings, save } = useCatalog();
  const [query, setQuery] = useState("");
  const [remoteQr, setRemoteQr] = useState({});
  const storeCodes = data => setRemoteQr(Object.fromEntries(data.map(room => [room.id,room.qr])));
  useEffect(() => {
    if (serverMode) api("room-qr").then(storeCodes).catch(error => notify(error.message,"error"));
  }, []);
  const roomToken = room => serverMode ? remoteQr[room.id] : room.token;
  const rows = rooms.filter((r) =>
    [r.code, r.name]
      .join(" ")
      .toLowerCase()
      .includes(query.trim().toLowerCase()),
  );
  async function rotate(room) {
    if (
      !(await confirmAction(
        "Perbarui QR ruangan?",
        "QR lama untuk " +
          room.code +
          " akan berhenti berlaku.",
        "Perbarui QR",
      ))
    )
      return;
    if (serverMode) {
      try { storeCodes(await api("room-qr",{id:room.id})); notify("QR baru siap dicetak."); }
      catch (error) { notify(error.message,"error"); }
      return;
    }
    await save(
      (data) => ({
        ...data,
        rooms: data.rooms.map((r) =>
          r.id === room.id ? { ...r, token: crypto.randomUUID() } : r,
        ),
      }),
      "QR baru siap dicetak.",
    );
  }
  return (
    <div className="qr-page">
      <PageHeading title="Cetak QR Ruangan" />
      <div className="mg-toolbar qr-tools">
        <SearchBox
          label="Cari kode atau nama ruangan"
          value={query}
          onChange={setQuery}
        />
        <button
          disabled={!rows.length}
          className="cs-btn cs-btn-primary"
          onClick={() => window.print()}
        >
          <Printer size={17} />
          Cetak {rows.length} QR
        </button>
      </div>
      <div className="qr-grid">
        {rows.map((r) => (
          <article key={r.id} className="cs-card qr-card">
            <div className="qr-label">
              <small>
                {buildings.find((b) => b.id === r.buildingId)?.name}
              </small>
              <h2>{r.name}</h2>
              <p>{r.code}</p>
            </div>
            {roomToken(r) ? <QRCodeSVG
              value={appUrl("/scan/" + encodeURIComponent(roomToken(r)))}
              size={152}
              marginSize={4}
              title={"QR " + r.code}
            /> : <p>QR server belum tersedia.</p>}
            <p className="qr-print-hint">
              QR ruangan berlaku tanpa batas waktu. Pindai saat jadwal peminjaman.
            </p>
            <div className="qr-actions">
              {roomToken(r) && <Link className="mg-back" to={"/scan/" + roomToken(r)}>
                Buka tautan <ExternalLink size={14} />
              </Link>}
              <button
                className="mg-icon-btn"
                aria-label={"Perbarui QR " + r.code}
                title="Perbarui QR"
                onClick={() => rotate(r)}
              >
                <RefreshCw size={16} />
              </button>
            </div>
          </article>
        ))}
      </div>
      {!rows.length && (
        <p className="mg-empty">Tidak ada ruangan yang cocok.</p>
      )}
    </div>
  );
}

export function Access() {
  const modules = menu.map((group) =>
    group.items.some(([path]) => path === "/rooms/manage")
      ? {
          ...group,
          items: [
            ...group.items,
            ["/rooms/qr-codes", "Cetak QR Ruangan", Printer],
          ],
        }
      : group,
  );
  const items = modules.flatMap((group) => group.items);
  const [selected, setSelected] = useState(items[0][0]);
  const [query, setQuery] = useState("");
  const [expanded, setExpanded] = useState(false);
  const [tab, setTab] = useState("preview");
  const [path, label, Icon] = items.find(([p]) => p === selected);
  const groups = modules
    .map((group) => ({
      ...group,
      items: group.items.filter(([, name]) =>
        name.toLowerCase().includes(query.trim().toLowerCase()),
      ),
    }))
    .filter((group) => group.items.length);
  return (
    <>
      <PageHeading title="Role dan Hak Akses" />
      <div className="mg-access" data-expanded={expanded}>
        {!expanded && (
          <Panel
            title={
              <span className="module-heading">
                <span className="mg-symbol">
                  <Box size={16} />
                </span>
                Modul &amp; Halaman
              </span>
            }
          >
            <div className="module-picker">
              <SearchBox
                label="Cari modul atau halaman"
                value={query}
                onChange={setQuery}
              />
              {!groups.length && (
                <p className="mg-empty">Modul tidak ditemukan.</p>
              )}
              {groups.map((group) => (
                <details
                  className="module-group"
                  key={group.title + Boolean(query)}
                  open
                >
                  <summary>
                    {group.title}
                    <ChevronDown size={15} />
                  </summary>
                  <div className="mg-module-list">
                    {group.items.map(([p, name, Glyph]) => (
                      <button
                        key={p}
                        aria-pressed={selected === p}
                        onClick={() => setSelected(p)}
                      >
                        <Glyph size={16} />
                        {name}
                      </button>
                    ))}
                  </div>
                </details>
              ))}
            </div>
          </Panel>
        )}
        <Panel
          title={
            <span className="module-heading">
              <Icon size={18} />
              {label}
            </span>
          }
          tools={
            <div className="mg-actions">
              <span className="mg-role">
                <ShieldCheck size={15} />
                Superadmin
              </span>
              <button
                className="mg-icon-btn"
                aria-label={expanded ? "Perkecil panel" : "Perbesar panel"}
                title={expanded ? "Perkecil panel" : "Perbesar panel"}
                onClick={() => setExpanded(!expanded)}
              >
                {expanded ? <Minimize2 size={16} /> : <Maximize2 size={16} />}
              </button>
            </div>
          }
        >
          <div className="access-tools">
            <div className="segmented">
              {[
                [Eye, "preview", "Pratinjau"],
                [ShieldCheck, "access", "Hak akses"],
              ].map(([Glyph, key, text]) => (
                <button
                  key={key}
                  aria-pressed={tab === key}
                  onClick={() => setTab(key)}
                >
                  <Glyph size={15} />
                  {text}
                </button>
              ))}
            </div>
            <Link className="mg-back" to={path}>
              Buka halaman <ExternalLink size={14} />
            </Link>
          </div>
          {tab === "preview" ? (
            window.self === window.top && path !== "/admin/rbac" ? (
              <div className="preview-frame">
                <iframe
                  className="mg-preview"
                  title={"Pratinjau " + label}
                  src={path + "?preview=1"}
                  tabIndex={-1}
                  inert
                />
              </div>
            ) : (
              <p className="mg-empty">Halaman ini sedang dibuka.</p>
            )
          ) : (
            <div className="access-rights">
              <Check size={17} />
              <div>
                <strong>Akses penuh</strong>
                <p>Superadmin memiliki akses penuh ke modul ini.</p>
              </div>
            </div>
          )}
        </Panel>
      </div>
    </>
  );
}
