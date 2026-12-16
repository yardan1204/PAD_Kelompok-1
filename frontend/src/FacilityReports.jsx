import { useState } from "react";
import { PageHeading } from "./Layout";
import { GridTable } from "./ManagementUI";
import { useCatalog } from "./Catalog";
import { localTime } from "./operations";
import { notify } from "./alerts";

export function FacilityReports({ ops, account }) {
  const { rooms, knownRooms } = useCatalog();
  const [saving, setSaving] = useState(false);
  const reports = ops.data.tickets.filter(ticket => ticket.reporterId === account.id);
  async function submit(event) {
    event.preventDefault();
    if (saving) return;
    const form = event.currentTarget;
    const values = new FormData(form);
    const issue = values.get("issue").trim();
    if (!issue) return notify("Jelaskan kerusakan fasilitas.", "error");
    const ticket = {
      id: crypto.randomUUID(),
      roomId: values.get("room"),
      facility: values.get("facility"),
      reporterId: account.id,
      issue,
      time: Date.now(),
      closed: null,
    };
    setSaving(true);
    try {
      await ops.save(state => ({ ...state, tickets: [ticket, ...state.tickets] }));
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
    <form className="cs-card cs-card-body space-y-4 mb-5" onSubmit={submit}>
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
    <section className="cs-card cs-card-body space-y-4">
      <h2 className="cs-section-title">Riwayat aduan</h2>
      <GridTable columns={["Dilaporkan", "Ruangan", "Fasilitas", "Deskripsi", "Status"]} empty={!reports.length && "Belum ada aduan."}>
        {reports.map(ticket => <tr key={ticket.id}>
          <td>{localTime(ticket.time)}</td>
          <td>{knownRooms.find(room => room.id === ticket.roomId)?.code ?? ticket.roomId}</td>
          <td>{ticket.facility}</td><td>{ticket.issue}</td>
          <td>{ticket.closed ? "Selesai" : "Dilaporkan"}</td>
        </tr>)}
      </GridTable>
    </section>
  </>;
}

