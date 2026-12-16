import test from "node:test";
import assert from "node:assert/strict";
import { attachDoorEvidence } from "../functions-support/door-evidence.js";
import { bookingAttendance, periodUtilization, hour } from "../src/operations.js";

const day = "2026-12-16", start = Date.parse(day+"T06:00:00+07:00");
const room = {id:"TULT-0805",status:"available"};
function audit(events) {
  return { withSession: () => ({prepare: () => ({bind: () => ({all: async () => ({results:events})})})}) };
}
const event = (type, ms, door = 6) => ({scan_ref:"scan-1",door_id:door,event:type,occurred_ms:start+ms});
const visit = { date:day,scanRef:"scan-1",doorId:6,checkedInAt:start };
test("20 diajukan, peserta unik dan ghost dihitung terpisah setiap hari", () => {
  const booking = {id:"b",requesterId:"owner",date:day,start:"06:00",status:"approved",participants:20,
    participantVisits:["a","a","b"].map(accountId=>({accountId,date:day,checkedInAt:start}))};
  function report(doorEvidence) {
    const checkIns = [{...visit,doorEvidence}];
    return bookingAttendance([{...booking,checkIns}],day,day,start+hour)[0];
  }
  assert.equal(report("opened").present,3);
  assert.equal(report("attendance").present,3);
  assert.equal(report("ghost").present,2);
  assert.equal(report("ghost").ghost,true);
  assert.equal(report("unknown").ghost,false);
  assert.equal(report("unknown").unverified,true);
  assert.equal(report("waiting").expected,20);
  assert.equal(bookingAttendance([booking],day,day,start-1).length,0);
});
async function verify(events, delta, change = {}) {
  const v = {...visit,...change};
  await attachDoorEvidence([{checkIns:[v]}],audit(events),start+delta);
  return v.doorEvidence;
}
test("ghost booking menunggu jendela unlock dan memeriksa log scan dan pintu yang sama",async () => {
  const unlock = event("unlock",0);
  assert.equal(await verify([unlock],4999),"waiting");
  assert.equal(await verify([unlock],5000),"ghost");
  assert.equal(await verify([unlock,event("handle_open",3200)],6000),"opened");
  assert.equal(await verify([unlock,event("handle_open",3200,7)],6000),"ghost");
  assert.equal(await verify([unlock,event("handle_open",3200)],6000,{checkedOutAt:start+2000}),"ghost");
  assert.equal(await verify([],7000),"unknown");
});
test("durasi booking meliputi check-in pertama sampai checkout terakhir dan mengecualikan ghost",() => {
  const b = {id:"valid",roomId:room.id,date:day,start:"06:00",end:"12:00",checkIns:[
    {...visit,doorEvidence:"opened",checkedOutAt:start+hour},
    {...visit,checkedInAt:start+2*hour,doorEvidence:"opened",checkedOutAt:start+3*hour},
  ]};
  const ghost = {...b,id:"ghost",checkIns:[{...visit,checkedInAt:start+5*hour,doorEvidence:"ghost"}]};
  const stats = periodUtilization(room,[],[b,ghost],day,day,start+10*hour,[]);
  assert.equal(stats.actual,3);
  assert.equal(stats.operatingActual,2);
  assert.equal(stats.sessions.length,2);
  assert.equal(stats.sessions.find(s=>s.evidence==="opened").end,start+3*hour);
  assert.equal(periodUtilization(room,[],[ghost],day,day,start+10*hour,[]).actual,0);
  assert.equal(periodUtilization(room,[],[{...b,checkIns:[{...visit,doorEvidence:"opened"}]}],day,day,start+hour,[]).actual,1);
});
