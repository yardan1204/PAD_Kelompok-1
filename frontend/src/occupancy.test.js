import test from "node:test";
import assert from "node:assert/strict";
import { dailyOccupancy, semesterOccupancy } from "./occupancy.js";

test("slot harian menggabungkan jadwal tumpang tindih dan mengecualikan pengajuan pending", () => {
  const date = "2026-12-16";
  const booking = {date:"2026-12-15",endDate:date, start:"09:45",end:"10:15",roomId:"TULT-0805",title:"Kegiatan",status:"approved"};
  const day = dailyOccupancy(date,[],[booking,{...booking, status:"pending",title:"Pending"}]);
  const room = day.get(booking.roomId);
  assert.equal(room.slots.size,16);
  assert.deepEqual([...room.slots.get("09:30")],["SI-50-13","Kegiatan"]);
});
test("minggu pertama R1 sesuai jadwal sumber, 68 dari 186 slot", () => {
  const [row] = semesterOccupancy([{id:"TULT-0805"}],[],[]);
  assert.equal(row.rates.length,16);
  assert.equal(row.rates[0].toFixed(2),"36.56");
  assert.equal(row.rates[1].toFixed(2),"20.97");
});
