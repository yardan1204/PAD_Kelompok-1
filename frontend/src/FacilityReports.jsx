import { useState } from "react";
import { Plus } from "lucide-react";
import { PageHeading } from "./Layout";
import { DataTable } from "./DataTable";
import { useCatalog } from "./Catalog";
import { buildingLabel } from "./campus";
import { localTime } from "./operations";
import { notify } from "./alerts";

export function FacilityReports({ ops, account }) {
  const { buildings, rooms, knownRooms } = useCatalog();
  const [saving, setSaving] = useState(false);
  const roomsById = new Map(knownRooms.map(room => [room.id, room]));
  const buildingsById = new Map(buildings.map(building => [building.id, buildingLabel(building.name)]));
  const roomLabel = ticket => ticket.roomName ?? roomsById.get(ticket.roomId)?.name ?? ticket.roomId;
  const reportBuilding = ticket =>
    ticket.buildingName ?? buildingsById.get(roomsById.get(ticket.roomId)?.buildingId) ?? "—";
  const reports = ops.data.tickets.filter(ticket => ticket.reporterId === account.id);
  async function submit(event) {
    event.preventDefault();
    if (saving) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    const issue = values.get("issue").trim();
    if (!issue) return notify("Jelaskan kerusakan fasilitas.", "error");
    const room = rooms.find(item => item.id === values.get("room"));
    if (!room) return notify("Pilih ruangan yang tersedia.", "error");
    const ticket = {
      id: crypto.randomUUID(),
      roomId: room.id,
      roomName: room.name,
      buildingName: buildingsById.get(room.buildingId),
      facility: values.get("facility"),
      reporterId: account.id,
      issue,
      time: Date.now(),
      closed: null,
    };
    setSaving(true);
    try {
      const saved = await ops.save(state => ({ ...state, tickets: [ticket, ...state.tickets] }));
      if (!saved) return;
      form.reset();
      notify("Aduan fasilitas berhasil dikirim.");
    } catch {
      notify("Aduan belum tersimpan. Silakan coba lagi.", "error");
    } finally {
      setSaving(false);
    }
  }
  return <>
    <PageHeading title="Aduan Fasilitas" />
    <form id="form-aduan" className="cs-card cs-card-body space-y-4 mb-5 scroll-mt-24" onSubmit={submit}>
      <div className="grid gap-4 sm:grid-cols-2">
        <label className="cs-form-label">Ruangan
          <select name="room" required defaultValue="" className="cs-form-control">
            <option value="" disabled>Pilih ruangan</option>
            {rooms.map(room => <option key={room.id} value={room.id}>{room.name} · {room.code}</option>)}
          </select>
        </label>
        <label className="cs-form-label">Fasilitas
          <select name="facility" required defaultValue="" className="cs-form-control">
            <option value="" disabled>Pilih fasilitas</option>
            {["PC", "Proyektor", "Lainnya"].map(type => <option key={type}>{type}</option>)}
          </select>
        </label>
      </div>
      <label className="cs-form-label">Deskripsi kerusakan
        <textarea className="cs-form-control" name="issue" rows={3} maxLength={1500} required
          placeholder="Contoh: PC nomor 12 tidak menyala." />
      </label>
      <button className="cs-btn cs-btn-primary" disabled={saving}>Kirim aduan</button>
    </form>
    <section className="space-y-4">
      <h2 className="cs-section-title">Riwayat aduan</h2>
      <DataTable
        rows={reports}
        columns={[
          { title: "Diajukan", value: ticket => ticket.time, searchValue: ticket => localTime(ticket.time) },
          { title: "Gedung", value: reportBuilding },
          { title: "Ruangan", value: roomLabel },
          { title: "Fasilitas", value: ticket => ticket.facility },
          { title: "Deskripsi", value: ticket => ticket.issue, sortable: false },
        ]}
        initialSort={{ index: 0, desc: true }}
        detailedPagination
        searchLabel="Cari aduan"
        empty="Belum ada aduan."
        action={
          <a className="cs-btn cs-btn-primary" href="#form-aduan">
            <Plus size={16} aria-hidden="true" />
            Ajukan Aduan
          </a>
        }
        renderRow={ticket => (
          <tr key={ticket.id}>
            <td data-label="Diajukan">{localTime(ticket.time)}</td>
            <td data-label="Gedung">{reportBuilding(ticket)}</td>
            <td data-label="Ruangan">{roomLabel(ticket)}</td>
            <td data-label="Fasilitas">{ticket.facility}</td>
            <td data-label="Deskripsi"><span className="whitespace-pre-wrap break-words">{ticket.issue}</span></td>
          </tr>
        )}
      />
    </section>
  </>;
}

