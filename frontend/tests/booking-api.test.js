import test from "node:test";
import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { createHash, randomBytes } from "node:crypto";
import { DatabaseSync } from "node:sqlite";
import { onRequest } from "../functions/api/[[path]].js";

test("pengajuan dan persetujuan terpisah; QR pemilik berhasil satu kali setelah Seyven mengonfirmasi", async t => {
  const sql = new DatabaseSync(":memory:");
  t.after(() => sql.close());
  sql.exec(readFileSync(new URL("../migrations/0001_booking.sql",import.meta.url),"utf8"));
  const db = {
    prepare(query) {
      const stmt = sql.prepare(query);
      function bound(args) {
        return {
          bind: (...values) => bound(values),
          first: () => stmt.get(...args),
          all: () => ({results:stmt.all(...args)}),
          run: () => ({meta:stmt.run(...args)}),
        };
      }
      return bound([]);
    },
  };
  const tokens = {};
  for (const role of ["mahasiswa","dosen","admin"]) {
    tokens[role] = randomBytes(32).toString("hex");
    sql.prepare("INSERT INTO accounts VALUES(?,?,?,?,?,?,1)").run(role,role+"@test.invalid",role,role,"test","test");
    sql.prepare("INSERT INTO sessions VALUES(?,?,?)").run(createHash("sha256").update(tokens[role]).digest("hex"),role,Date.parse("2100-01-01"));
  }
  sql.exec("INSERT INTO rooms VALUES('LAB','LAB','Lab',10,'available',123,'qr-test'); INSERT INTO documents VALUES('doc','mahasiswa','surat.pdf',0)");
  const origin = "https://campus.test";
  const env = { DB:db, SEYVEN_DOOR_KEYS:JSON.stringify({123:"test-only"}) };
  const post = (role,path,body) => onRequest({env,request:new Request(origin+"/api/"+path,{method:"POST",
    headers:{Origin:origin,Cookie:"__Host-campus_session="+tokens[role]},body:JSON.stringify(body)})});
  const id = "CS-TEST", date = "2099-01-05";
  const item = {id, roomId:"LAB", title:"Uji", participants:1, date, endDate:date, start:"10:00", end:"11:00", status:"pending", contactId:"123", contactName:"Penguji",contactPhone:"08123456789",documents:[{key:"doc",name:"surat.pdf"}]};
  assert.equal((await post("mahasiswa","bookings",{id,item,version:0})).status,200);
  assert.equal((await post("dosen","bookings",{id,item:{status:"approved"},version:1})).status,403);
  assert.equal((await post("admin","bookings",{id,item:{status:"approved"},version:1})).status,200);
  const revokedId = "CS-REVOKED";
  const revoked = { ...item, id:revokedId, start:"11:00", end:"12:00" };
  const rejectItem = { status:"rejected", rejectionReason:"Ruangan dipakai untuk ujian." };
  assert.equal((await post("mahasiswa","bookings",{id:revokedId,item:revoked,version:0})).status,200);
  assert.equal((await post("admin","bookings",{id:revokedId,item:{status:"approved"},version:1})).status,200);
  const revoke = (role, item, version) => post(role,"bookings",{id:revokedId,item,version});
  assert.equal((await revoke("mahasiswa",rejectItem,2)).status,403);
  assert.equal((await revoke("admin",{status:"rejected",rejectionReason:" "},2)).status,400);
  assert.equal((await revoke("admin",rejectItem,1)).status,409);
  assert.equal((await revoke("admin",rejectItem,2)).status,200);
  const decision = sql.prepare("SELECT status,data FROM bookings WHERE id=?").get(revokedId);
  assert.equal(decision.status,"rejected");
  assert.equal(JSON.parse(decision.data).rejectionReason,rejectItem.rejectionReason);
  assert.ok(JSON.parse(decision.data).approvedAt);
  const scan = {id,qr:"qr-test"};
  assert.equal((await post("mahasiswa","scan",scan)).status,403);
  let now = Date.parse(date+"T10:00:00+07:00");
  t.mock.method(Date,"now",() => now);
  assert.equal((await post("dosen","scan",scan)).status,404);
  assert.equal((await post("mahasiswa","scan",{id,qr:"ruang-lain"})).status,403);
  const relay = t.mock.method(globalThis,"fetch",async (url,opts) => {
    assert.equal(url,"https://seyven-demo.pages.dev/api/doors/123/unlock");
    assert.equal(opts.headers["X-API-Key"],"test-only");
    assert.equal(opts.redirect,"manual");
    return Response.json({id:123,locked:false,remainingMs:5000});
  });
  now = Date.parse(date+"T11:00:00+07:00");
  assert.equal((await post("mahasiswa","scan",{id:revokedId,qr:"qr-test"})).status,403);
  assert.equal(relay.mock.callCount(),0);
  now = Date.parse(date+"T10:00:00+07:00");
  assert.equal((await post("mahasiswa","scan",scan)).status,200);
  assert.equal((await post("admin","bookings",{id,item:rejectItem,version:3})).status,403);
  assert.equal((await post("mahasiswa","scan",scan)).status,403);
  assert.equal((await post("mahasiswa","scan",{id,checkout:true})).status,200);
  assert.equal(relay.mock.callCount(),1);
  assert.equal(sql.prepare("SELECT status FROM bookings WHERE id=?").get(id).status,"completed");
});
