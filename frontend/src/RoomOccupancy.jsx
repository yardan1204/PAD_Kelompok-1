import { useMemo, useState } from "react";
import { Link } from "react-router-dom";
import { addDays, displayDate, roomTypeLabel } from "./campus";
import { dailyOccupancy, semesterOccupancy, slotTimes, weekStarts } from "./occupancy";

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

export function RoomOccupancy({ buildings, rooms, schedules, bookings, day, setDay }) {
  const [weekly, setWeekly] = useState(false);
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
        <strong>Semester ganjil 2026/2027</strong>
        <span>14 September 2026 – 2 Januari 2027</span>
      </div> : <>
        <label className="occ-date">Tanggal
          <input type="date" value={day} onChange={e => e.target.value && setDay(e.target.value)} />
        </label>
        <div className="occ-summary" aria-live="polite">
          <span>Okupansi harian</span><strong>{percent(dailyRate)}</strong>
        </div>
      </>}
    </div>
    {weekly ? <>
      <p className="occ-note">Okupansi dihitung dari 186 slot per ruangan per minggu. Max Shift menunjukkan jumlah kegiatan terbanyak dalam satu minggu.</p>
      <Weekly rooms={ordered} schedules={schedules} bookings={bookings} />
    </> : <>
      <div className="occ-scroll" role="region" tabIndex={0} aria-label="Jadwal pemakaian ruangan harian">
        <table className="occ-table"><thead><tr><th rowSpan={2}>Waktu WIB</th>
          {groups.map(({ building, members }) => <th scope="colgroup" colSpan={members.length} key={building.id}>{shortBuilding[building.id] || building.name}</th>)}
        </tr><tr>{ordered.map(room => <th scope="col" key={room.id}><Link to={"/ruangan/" + room.id} title={room.code}>{room.name}</Link></th>)}</tr></thead>
          <tbody>{slotTimes.map(time => <tr key={time}><th scope="row">{time}</th>{ordered.map(room => {
            const titles = data.get(room.id)?.slots.get(time);
            return <td data-busy={titles ? true : undefined} key={room.id}>{titles && [...titles].join(" · ")}</td>;
          })}</tr>)}</tbody></table>
      </div>
    </>}
  </div>;
}
