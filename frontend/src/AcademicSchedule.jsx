import { useState } from "react";
import {
  Link,
  useNavigate,
  useParams,
  useSearchParams,
} from "react-router-dom";
import { Ban, Plus, Save } from "lucide-react";
import { schedulesForDay, dateKey } from "./campus";
import { useCatalog } from "./Catalog";
import { confirmAction, notify } from "./alerts";
import { Field, GridTable, Panel, RowActions } from "./ManagementUI";
import { PageHeading } from "./Layout";

function replaceEvent(data, event) {
  return {
    ...data,
    schedules: [...data.schedules.filter((s) => s.id !== event.id), event],
  };
}

export function ScheduleList({ date, room }) {
  const data = useCatalog();
  const rows = schedulesForDay(date, data.schedules, true).filter(
    (s) =>
      (!room || s.roomId === room) && data.rooms.some((r) => r.id === s.roomId),
  );
  async function change(event, state) {
    const verb = state === "deleted" ? "Hapus" : "Batalkan";
    if (await confirmAction(verb + " jadwal?", event.title, verb + " jadwal"))
      await data.save(
        (current) => replaceEvent(current, { ...event, state }),
        "Jadwal diperbarui.",
      );
  }
  return (
    <Panel
      title="Kelola jadwal akademik"
      tools={
        <Link
          className="cs-btn cs-btn-primary"
          to={"/schedules/create?date=" + date + (room ? "&ruang=" + room : "")}
        >
          <Plus size={16} />
          Tambah jadwal
        </Link>
      }
    >
      <GridTable
        columns={["Kegiatan", "Ruangan", "Waktu", "Status", "Tindakan"]}
        empty={!rows.length && "Belum ada jadwal akademik pada tanggal ini."}
      >
        {rows.map((s) => (
          <tr key={s.id}>
            <td>{s.title}</td>
            <td>{data.rooms.find((r) => r.id === s.roomId)?.code}</td>
            <td>
              {s.start}–{s.end}
            </td>
            <td>
              <span
                className="cs-badge"
                data-status={s.state === "cancelled" ? "cancelled" : "approved"}
              >
                {s.state === "cancelled" ? "Dibatalkan" : "Terjadwal"}
              </span>
            </td>
            <td>
              <div className="mg-actions">
                {s.state !== "cancelled" && (
                  <button
                    className="mg-icon-btn"
                    aria-label={"Batalkan " + s.title}
                    title="Batalkan jadwal"
                    onClick={() => change(s, "cancelled")}
                  >
                    <Ban size={16} />
                  </button>
                )}
                <RowActions
                  name={s.title}
                  edit={
                    s.state !== "cancelled" &&
                    "/schedules/" + s.id + "/edit?date=" + date
                  }
                  onRemove={() => change(s, "deleted")}
                />
              </div>
            </td>
          </tr>
        ))}
      </GridTable>
    </Panel>
  );
}

export function ScheduleForm({ bookings }) {
  const data = useCatalog(),
    navigate = useNavigate();
  const { id } = useParams();
  const [params] = useSearchParams();
  const date =
    params.get("date") ||
    id?.match(/^class-(\d{4}-\d{2}-\d{2})-/)?.[1] ||
    dateKey();
  const existing =
    data.schedules.find((s) => s.id === id) ||
    schedulesForDay(date).find((s) => s.id === id);
  const [busy, setBusy] = useState(false);
  if (id && (!existing || ["cancelled", "deleted"].includes(existing.state)))
    return <PageHeading title="Jadwal tidak tersedia" />;
  const title = id ? "Ubah jadwal" : "Tambah jadwal";
  async function submit(e) {
    e.preventDefault();
    const event = Object.fromEntries(new FormData(e.currentTarget));
    event.title = event.title.trim();
    if (!event.title || event.start >= event.end)
      return notify(
        "Isi kegiatan dan pilih jam selesai setelah jam mulai.",
        "error",
      );
    event.id = id || crypto.randomUUID();
    setBusy(true);
    const ok = await data.save((current) => {
      if (
        !current.rooms.some(
          (r) => r.id === event.roomId && r.status === "available",
        )
      )
        throw Error("Ruangan tidak tersedia.");
      const other = [
        ...schedulesForDay(event.date, current.schedules),
        ...bookings.filter((b) =>
          ["pending", "approved", "checked_in"].includes(b.status),
        ),
      ];
      if (
        other.some(
          (s) =>
            s.id !== id &&
            s.roomId === event.roomId &&
            s.date === event.date &&
            s.start < event.end &&
            event.start < s.end,
        )
      )
        throw Error("Waktu berbenturan dengan jadwal atau peminjaman.");
      return replaceEvent(current, event);
    }, "Jadwal disimpan.");
    setBusy(false);
    if (ok) navigate("/jadwal?date=" + event.date);
  }
  return (
    <>
      <PageHeading title={title} />
      <div className="mg-editor">
        <Panel title="Kegiatan akademik">
          <form onSubmit={submit} className="mg-form">
            <div className="mg-fields">
              <Field label="Nama kegiatan">
                <input
                  className="cs-form-control"
                  name="title"
                  required
                  maxLength="150"
                  defaultValue={existing?.title}
                />
              </Field>
              <Field label="Ruangan">
                <select
                  className="cs-form-control"
                  name="roomId"
                  required
                  defaultValue={existing?.roomId || params.get("ruang") || ""}
                >
                  <option value="">Pilih ruangan</option>
                  {data.rooms
                    .filter((r) => r.status === "available")
                    .map((r) => (
                      <option key={r.id} value={r.id}>
                        {r.code} · {r.name}
                      </option>
                    ))}
                </select>
              </Field>
              <Field label="Tanggal">
                <input
                  className="cs-form-control"
                  name="date"
                  type="date"
                  required
                  defaultValue={existing?.date || date}
                />
              </Field>
              {["start", "end"].map((key, i) => (
                <Field
                  key={key}
                  label={i ? "Jam selesai (WIB)" : "Jam mulai (WIB)"}
                >
                  <input
                    className="cs-form-control"
                    name={key}
                    type="time"
                    required
                    defaultValue={existing?.[key]}
                  />
                </Field>
              ))}
            </div>
            <footer className="mg-form-footer">
              <Link
                className="cs-btn cs-btn-secondary"
                to={"/jadwal?date=" + date}
              >
                Batal
              </Link>
              <button disabled={busy} className="cs-btn cs-btn-primary">
                <Save size={16} />
                Simpan jadwal
              </button>
            </footer>
          </form>
        </Panel>
      </div>
    </>
  );
}
