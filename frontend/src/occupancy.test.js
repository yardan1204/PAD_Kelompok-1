import test from "node:test";
import assert from "node:assert/strict";
import { dailyOccupancy, rangeOccupancy, semesterOccupancy } from "./occupancy.js";

test("slot harian menggabungkan jadwal tumpang tindih dan mengecualikan pengajuan pending", () => {
  const date = "2026-12-16";
  const booking = {date:"2026-12-15",endDate:date, start:"09:45",end:"10:15",roomId:"TULT-0805",title:"Kegiatan",status:"approved"};
  const day = dailyOccupancy(date,[],[booking,{...booking, status:"pending",title:"Pending"}]);
  const room = day.get(booking.roomId);
  assert.equal(room.slots.size,16);
  assert.deepEqual([...room.slots.get("09:30")],["SI-50-13","Kegiatan"]);
});
test("rentang inklusif menghitung slot jadwal, pekan parsial, dan hari Minggu", () => {
  const room = {id:"Lab"};
  const booking = {roomId:room.id,date:"2027-02-05",endDate:"2027-02-08",start:"21:00",end:"21:30",title:"Kelas",status:"approved"};
  const pending = {...booking,status:"pending",start:"09:00",end:"10:00"};
  const source = [booking, pending, {...booking,status:"rejected"}, {...booking,status:"completed"}];
  const [row] = rangeOccupancy([room],[],source,"2027-02-06","2027-02-08");
  assert.equal(row.capacity,62);
  assert.equal(row.used,2);
  assert.equal(row.shifts,4);
  const day = dailyOccupancy("2027-02-06",[],source).get(room.id);
  assert.equal(day.slots.size,1);
  assert.deepEqual([...day.notes.get("09:30")],["Menunggu persetujuan"]);
  const [sunday] = rangeOccupancy([room],[],source,"2027-02-07","2027-02-07");
  assert.equal(sunday.capacity,0);
  assert.equal(sunday.used,0);
});
test("minggu pertama R1 sesuai jadwal sumber, 68 dari 186 slot", () => {
  const [row] = semesterOccupancy([{id:"TULT-0805"}],[],[]);
  assert.equal(row.rates.length,16);
  assert.equal(row.rates[0].toFixed(2),"36.56");
  assert.equal(row.rates[1].toFixed(2),"20.97");
});
