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
  const scan = {id,qr:"qr-test"};
  assert.equal((await post("mahasiswa","scan",scan)).status,403);
  const now = Date.parse(date+"T10:00:00+07:00");
  t.mock.method(Date,"now",() => now);
  assert.equal((await post("dosen","scan",scan)).status,404);
  assert.equal((await post("mahasiswa","scan",{id,qr:"ruang-lain"})).status,403);
  const relay = t.mock.method(globalThis,"fetch",async (url,opts) => {
    assert.equal(url,"https://seyven-demo.pages.dev/api/doors/123/unlock");
    assert.equal(opts.headers["X-API-Key"],"test-only");
    assert.equal(opts.redirect,"manual");
    return Response.json({id:123,locked:false,remainingMs:5000});
  });
  assert.equal((await post("mahasiswa","scan",scan)).status,200);
  assert.equal((await post("mahasiswa","scan",scan)).status,403);
  assert.equal((await post("mahasiswa","scan",{id,checkout:true})).status,200);
  assert.equal(relay.mock.callCount(),1);
  assert.equal(sql.prepare("SELECT status FROM bookings").get().status,"completed");
});
