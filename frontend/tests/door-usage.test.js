import test from "node:test";
import assert from "node:assert/strict";
import { attachDoorEvidence } from "../functions-support/door-evidence.js";
import { periodUtilization, hour } from "../src/operations.js";

const day = "2026-12-16", start = Date.parse(day+"T06:00:00+07:00");
const room = {id:"TULT-0805",status:"available"};
function audit(events) {
  return { withSession: () => ({prepare: () => ({bind: () => ({all: async () => ({results:events})})})}) };
}
const event = (type, ms, door = 6) => ({scan_ref:"scan-1",door_id:door,event:type,occurred_ms:start+ms});
const visit = { date:day,scanRef:"scan-1",doorId:6,checkedInAt:start };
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
