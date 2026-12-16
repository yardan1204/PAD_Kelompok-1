import { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { addDays, displayDate, isSunday, roomTypeLabel } from "./campus";
import { dailyOccupancy, rangeOccupancy, semesterOccupancy, slotTimes, weekStarts } from "./occupancy";

const percent = value => value.toLocaleString("id-ID", { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + "%";
const shortBuilding = { tult: "TULT", ku2: "Cacuk", manuf: "Mangudu" };
function Rate({ value }) {
  const level = value >= 80 ? "peak" : value >= 60 ? "high" : value >= 40 ? "mid" : "low";
  return <td data-level={level}>{percent(value)}</td>;
}

function Weekly({ rooms, schedules, bookings }) {
  const rows = useMemo(() => semesterOccupancy(rooms, schedules, bookings), [rooms, schedules, bookings]);
  return <>
    <div className="occ-scroll" role="region" tabIndex={0} aria-label="Tabel okupansi 16 minggu">
      <table className="occ-table"><thead><tr>
        {["Ruangan", "Tipe", "Kapasitas", "Komputer"].map(label => <th key={label}>{label}</th>)}
        {weekStarts.map((start, i) => <th key={start} title={displayDate(start) + " – " + displayDate(addDays(start, 5))}>Minggu {i + 1}</th>)}
        <th>Rata-rata</th><th>Maksimum</th><th>Max Shift</th>
      </tr></thead><tbody>{rows.map(({ room, rates, average, peak, maxShifts }) =>
        <tr key={room.id}><th scope="row">{room.name} ({room.code})</th><td>{roomTypeLabel(room.type)}</td><td>{room.capacity ?? "—"}</td><td>{room.facilityCounts?.Komputer ?? "—"}</td>
          {rates.map((value, i) => <Rate key={i} value={value} />)}<Rate value={average} /><Rate value={peak} /><td>{maxShifts}</td></tr>
      )}</tbody></table>
    </div>
  </>;
}

function PeriodTable({ rooms, schedules, bookings, period }) {
  const rows = useMemo(() => rangeOccupancy(rooms, schedules, bookings, period.from, period.to), [rooms, schedules, bookings, period]);
  return <div className="occ-scroll" role="region" tabIndex={0} aria-label="Okupansi periode pilihan">
    <table className="occ-table"><thead><tr>
      {["Ruangan","Kegiatan","Slot terpakai","Total slot","Okupansi"].map(label => <th key={label} scope="col">{label}</th>)}
    </tr></thead><tbody>
      {rows.map(({room,shifts,used,capacity}) => <tr key={room.id}>
        <th scope="row"><Link to={"/jadwal?" + new URLSearchParams({date:period.from,ruang:room.id})}>{room.name} ({room.code})</Link></th>
        <td>{shifts}</td><td>{used}</td><td>{capacity}</td>{capacity ? <Rate value={100 * used / capacity} /> : <td>—</td>}
      </tr>)}
    </tbody></table>
  </div>;
}

export function RoomOccupancy({ buildings, rooms, schedules, bookings, day, setDay }) {
  const [weekly, setWeekly] = useState(false);
  const [editing, setEditing] = useState(false);
  const [period, setPeriod] = useState(null);
  const [draft, setDraft] = useState({from:day, to:day});
  const data = useMemo(() => dailyOccupancy(day, schedules, bookings), [day, schedules, bookings]);
  const groups = buildings.map(building => ({
    building, members: rooms.filter(room => room.buildingId === building.id),
  })).filter(group => group.members.length);
  const ordered = groups.flatMap(group => group.members);
  if (!ordered.length) return <p className="mg-empty">Belum ada ruangan.</p>;
  const used = ordered.reduce((sum, room) => sum + (data.get(room.id)?.slots.size ?? 0), 0);
  const dailyRate = 100 * used / (ordered.length * slotTimes.length);
  return <div className="occ">
    <div className="occ-tools">
      <div className="occ-switch" role="group" aria-label="Tampilan okupansi">
        <button aria-pressed={!weekly} onClick={() => setWeekly(false)}>Penggunaan Harian</button>
        <button aria-pressed={weekly} onClick={() => setWeekly(true)}>Okupansi</button>
      </div>
      {weekly ? <div className="occ-period">
        <strong>{period ? "Periode pilihan" : "Semester ganjil 2026/2027"}</strong>
        <span>{period ? displayDate(period.from) + " – " + displayDate(period.to) : "14 September 2026 – 2 Januari 2027"}</span>
      </div> : <>
        <label className="occ-date">Tanggal
          <input type="date" value={day} onChange={e => e.target.value && setDay(e.target.value)} />
        </label>
        <div className="occ-summary" aria-live="polite">
          <span>Okupansi harian</span><strong>{isSunday(day) ? "Tutup" : percent(dailyRate)}</strong>
        </div>
      </>}
      {weekly && <div className="occ-range-buttons">
        <button type="button" className="cs-btn cs-btn-secondary cs-btn-sm" aria-expanded={editing}
          onClick={() => { setDraft(period || {from:day,to:day}); setEditing(!editing); }}>Pilih rentang tanggal</button>
        {period && <button type="button" className="cs-link" onClick={() => { setPeriod(null); setEditing(false); }}>Kembali ke semester</button>}
      </div>}
    </div>
    {weekly ? <>
      {editing && <form className="occ-range-form" onSubmit={e => {
        e.preventDefault();
        if (draft.from && draft.to >= draft.from) { setPeriod({...draft}); setEditing(false); }
      }}>
        <label className="occ-date">Dari tanggal<input type="date" required value={draft.from}
          onChange={e => setDraft({...draft,from:e.target.value})} /></label>
        <label className="occ-date">Sampai tanggal<input type="date" required min={draft.from} value={draft.to}
          onChange={e => setDraft({...draft,to:e.target.value})} /></label>
        <button className="cs-btn cs-btn-primary cs-btn-sm">Terapkan</button>
      </form>}
      <p className="occ-note">Sumber: Jadwal Ruangan. Okupansi menghitung kelas dan peminjaman disetujui, berlangsung, atau selesai. Setiap Senin–Sabtu memiliki 31 slot setengah jam (06:00–21:30 WIB).</p>
      {period ? <PeriodTable rooms={ordered} schedules={schedules} bookings={bookings} period={period} />
        : <Weekly rooms={ordered} schedules={schedules} bookings={bookings} />}
    </> : <>
      <div className="occ-scroll" role="region" tabIndex={0} aria-label="Jadwal pemakaian ruangan harian">
        <table className="occ-table"><thead><tr><th rowSpan={2}>Waktu WIB</th>
          {groups.map(({ building, members }) => <th scope="colgroup" colSpan={members.length} key={building.id}>{shortBuilding[building.id] || building.name}</th>)}
        </tr><tr>{ordered.map(room => <th scope="col" key={room.id}><Link to={"/ruangan/" + room.id} title={room.code}>{room.name}</Link></th>)}</tr></thead>
          <tbody>{slotTimes.map(time => <tr key={time}><th scope="row">{time}</th>{ordered.map(room => {
            const usage = data.get(room.id);
            const titles = usage?.slots.get(time);
            const notes = isSunday(day) ? ["Libur"] : usage?.notes.get(time);
            return <td data-busy={titles ? true : undefined} key={room.id}>{[...(titles || []), ...(notes || [])].join(" · ")}</td>;
          })}</tr>)}</tbody></table>
      </div>
    </>}
  </div>;
}
