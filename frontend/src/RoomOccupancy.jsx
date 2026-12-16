import { Link } from "react-router-dom";
import { bookingIncludesDate, displayDate, schedulesForDay } from "./campus";

const slotTimes = Array.from(
  { length: 32 },
  (_, index) =>
    String(6 + Math.floor(index / 2)).padStart(2, "0") +
    (index % 2 ? ":30" : ":00"),
);

export function RoomOccupancy({ buildings, rooms, schedules, bookings, day }) {
  const statuses = ["approved", "checked_in", "completed"];
  const events = [
    ...schedulesForDay(day, schedules),
    ...bookings.filter(
      (item) => bookingIncludesDate(item, day) && statuses.includes(item.status),
    ).map(item => ({ ...item, date: day })),
  ];
  const groups = buildings
    .map((building) => ({
      building,
      members: rooms.filter((room) => room.buildingId === building.id),
    }))
    .filter(({ members }) => members.length);

  if (!groups.length)
    return <p className="mg-empty">Tidak ada ruangan yang cocok.</p>;

  return groups.map(({ building, members }, index) => (
    <details key={building.id} className="mg-occupancy" open={index === 0}>
      <summary>
        {building.name} · {members.length} ruang
      </summary>
      <div
        className="mg-scroll"
        tabIndex={0}
        role="region"
        aria-label={"Okupansi " + building.name}
      >
        <table className="mg-table">
          <caption className="sr-only">{displayDate(day)}</caption>
          <thead>
            <tr>
              <th scope="col">Waktu WIB</th>
              {members.map((room) => (
                <th scope="col" key={room.id}>
                  <Link className="cs-link" to={"/ruangan/" + room.id}>
                    {room.code}
                  </Link>
                </th>
              ))}
            </tr>
          </thead>
          <tbody>
            {slotTimes.slice(0, -1).map((start, slot) => {
              const end = slotTimes[slot + 1];
              return (
                <tr key={start}>
                  <th scope="row">{start}</th>
                  {members.map((room) => {
                    const used = events.filter(
                      (event) =>
                        event.roomId === room.id &&
                        event.start < end &&
                        event.end > start,
                    );
                    const label =
                      used.map((event) => event.title).join(", ") || "—";
                    return (
                      <td data-used={!!used.length} key={room.id}>
                        {label}
                      </td>
                    );
                  })}
                </tr>
              );
            })}
          </tbody>
        </table>
      </div>
    </details>
  ));
}
