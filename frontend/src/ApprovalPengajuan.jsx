import { useState } from "react";
import { Link } from "react-router-dom";
import { useCatalog } from "./Catalog";
import { PageHeading } from "./Layout";
import { DataTable } from "./DataTable";
import { canDecideBooking, checkBooking, displayDate, statusLabels } from "./campus";
import { localTime } from "./operations";
import { askForDecisionNote, notify } from "./alerts";

export function ApprovalActions({ booking, bookings, onBookings, slaHours }) {
  const { rooms, schedules } = useCatalog();
  const [saving, setSaving] = useState(false);

  async function decide(status) {
    if (saving || !canDecideBooking(booking.status, status)) return;
    setSaving(true);
    try {
      let note;
      if (status === "approved") {
        const error = checkBooking(booking, rooms.find(r => r.id === booking.roomId), bookings, new Date(), schedules);
        if (error) throw new Error(error);
      } else {
        const reject = status === "rejected";
        const rejectTitle = booking.status === "approved" ? "Cabut persetujuan dan tolak pengajuan" : "Tolak pengajuan";
        note = await askForDecisionNote(reject ? rejectTitle : "Minta revisi", reject ? "Alasan penolakan" : "Catatan revisi");
        if (!note) return;
      }
      const decision = {
        ...booking, status, decidedAt: Date.now(), slaHours: booking.slaHours ?? slaHours,
        ...(booking.status === "approved" && { approvedAt: booking.decidedAt }),
        ...(status === "rejected" && { rejectionReason: note }),
        ...(status === "revision" && { revisionNote: note }),
      };
      await onBookings(bookings.map(item => item.id === booking.id ? decision : item), "Keputusan tersimpan.");
    } catch (error) {
      notify(error.message, "error");
    } finally {
      setSaving(false);
    }
  }

  return <div className="ops-row">
    {booking.status === "pending" && <>
      <button disabled={saving} className="cs-btn cs-btn-primary cs-btn-sm" onClick={() => decide("approved")}>Setujui</button>
      <button disabled={saving} className="cs-btn cs-btn-secondary cs-btn-sm" onClick={() => decide("revision")}>Minta revisi</button>
    </>}
    <button disabled={saving} className="cs-btn cs-btn-secondary cs-btn-sm" onClick={() => decide("rejected")}>{booking.status === "approved" ? "Cabut persetujuan" : "Tolak"}</button>
  </div>;
}

export function ApprovalPengajuan({ bookings, onBookings, slaHours }) {
  const { knownRooms } = useCatalog();
  const [status, setStatus] = useState("pending");
  const roomCode = b => knownRooms.find(r => r.id === b.roomId)?.code ?? b.roomId;
  const columns = [
    { title: "Diajukan", value: b => b.submittedAt ?? 0 },
    { title: "Pemohon", value: b => b.requester },
    { title: "Keperluan", value: b => b.title },
    { title: "Ruangan", value: roomCode },
    { title: "Jadwal", value: b => b.date + " " + b.start },
    { title: "Status", value: b => statusLabels[b.status] },
    { title: "Tindakan" },
  ];
  return <>
    <PageHeading title="Approval Pengajuan" />
    <DataTable rows={bookings.filter(b => !status || b.status === status)} columns={columns}
      initialSort={{ index: 0, desc: false }} searchLabel="Cari pengajuan" detailedPagination filterKey={status}
      empty={status === "pending" ? "Tidak ada pengajuan yang menunggu persetujuan." : "Tidak ada pengajuan yang cocok."}
      filters={<select className="list-filter" aria-label="Status pengajuan" value={status} onChange={e => setStatus(e.target.value)}>
        <option value="">Semua status</option>
        {Object.entries(statusLabels).map(([key, label]) => <option key={key} value={key}>{label}</option>)}
      </select>}
      renderRow={b => <tr key={b.id}>
        <td data-label="Diajukan">{localTime(b.submittedAt)}</td>
        <td data-label="Pemohon">{b.requester || "—"}</td>
        <td data-label="Keperluan"><Link className="cs-link" state={{ fromApproval: true }} to={"/peminjaman/" + b.id}>{b.title}</Link></td>
        <td data-label="Ruangan">{roomCode(b)}</td>
        <td data-label="Jadwal">{displayDate(b.date)}{b.endDate && b.endDate !== b.date && " – " + displayDate(b.endDate)}<br />{b.start}–{b.end} WIB</td>
        <td data-label="Status"><span className="cs-badge" data-status={b.status}>{statusLabels[b.status]}</span></td>
        <td data-label="Tindakan">{b.status === "pending"
          ? <ApprovalActions booking={b} bookings={bookings} onBookings={onBookings} slaHours={slaHours} />
          : <Link className="cs-link" state={{ fromApproval: true }} to={"/peminjaman/" + b.id}>Lihat detail</Link>}</td>
      </tr>}
    />
  </>;
}
