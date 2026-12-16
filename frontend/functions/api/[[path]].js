import { bookingCheckIns, canDecideBooking, checkBooking, dateKey, withinCheckInWindow } from "../../src/campus.js";
import { accountIdForLogin } from "../../src/loginNames.js";
import { attachDoorEvidence } from "../../functions-support/door-evidence.js";

const json = (body, status = 200, headers = {}) => Response.json(body, {
  status, headers: { "Cache-Control": "private, no-store", ...headers },
});
const reject = (message, status = 400) => { throw json({ error: message }, status); };
const privileged = user => ["admin", "superadmin"].includes(user.role);
const hex = buffer => Array.from(new Uint8Array(buffer), byte => byte.toString(16).padStart(2, "0")).join("");
const enc = new TextEncoder();
const cookie = "__Host-campus_session";
const tokenOf = req => req.headers.get("cookie")?.match(/(?:^|; )__Host-campus_session=([a-f0-9]{64})(?:;|$)/)?.[1] ?? "";
const digestToken = async value => hex(await crypto.subtle.digest("SHA-256", enc.encode(value)));

async function login(request, db) {
  const { username, password, remember } = await request.json();
  if (typeof username !== "string" || typeof password !== "string" || password.length > 256) reject("Data login tidak valid.");
  const now = Date.now();
  const bucket = await digestToken(request.headers.get("CF-Connecting-IP") || "local");
  const limit = await db.prepare("INSERT INTO login_attempts VALUES (?,1,?) ON CONFLICT(bucket) DO UPDATE SET count=CASE WHEN expires < ? THEN 1 ELSE count+1 END, expires=CASE WHEN expires < ? THEN excluded.expires ELSE expires END RETURNING count")
    .bind(bucket, now + 600000, now, now).first();
  if (limit.count > 25) reject("Terlalu banyak percobaan login. Coba kembali dalam 10 menit.", 429);
  const accountId = accountIdForLogin(username);
  const user = accountId
    ? await db.prepare("SELECT * FROM accounts WHERE id=? AND active=1").bind(accountId).first()
    : await db.prepare("SELECT * FROM accounts WHERE email=? AND active=1").bind(username.trim()).first();
  const key = await crypto.subtle.importKey("raw", enc.encode(password), "PBKDF2", false, ["deriveBits"]);
  const hash = hex(await crypto.subtle.deriveBits({ name: "PBKDF2", hash: "SHA-256", iterations: 100000, salt: enc.encode(user?.salt || "unused-campus-account") }, key, 256));
  if (!user || hash !== user.digest) reject("Username, email, atau kata sandi salah.", 401);
  const token = hex(crypto.getRandomValues(new Uint8Array(32)));
  const seconds = remember ? 7 * 86400 : 8 * 3600;
  await db.batch([
    db.prepare("DELETE FROM sessions WHERE expires < ? OR token=?").bind(now, await digestToken(tokenOf(request))),
    db.prepare("INSERT INTO sessions VALUES (?,?,?)").bind(await digestToken(token), user.id, now + seconds * 1000),
    db.prepare("DELETE FROM login_attempts WHERE bucket=? OR expires < ?").bind(bucket, now),
  ]);
  return json({ id: user.id }, 200, { "Set-Cookie": cookie + "=" + token + "; Path=/; Secure; HttpOnly; SameSite=Strict" + (remember ? "; Max-Age=" + seconds : "") });
}

function bookingData(row) {
  return { ...JSON.parse(row.data), id: row.id, requesterId: row.owner, roomId: row.room, status: row.status, version: row.version };
}
async function list(db, user, log) {
  const { results } = await db.prepare("SELECT * FROM bookings ORDER BY rowid DESC").all();
  const participantQuery = "SELECT booking,account AS accountId,date,checkedInAt,checkedOutAt FROM participant_visits";
  const visits = privileged(user) ? await db.prepare(participantQuery).all()
    : await db.prepare(participantQuery + " WHERE account=?").bind(user.id).all();
  const byBooking = new Map();
  for (const visit of visits.results) {
    if (!byBooking.has(visit.booking)) byBooking.set(visit.booking, []);
    byBooking.get(visit.booking).push(visit);
  }
  const visible = results.flatMap(row => {
    const b = bookingData(row);
    b.participantVisits = byBooking.get(row.id) ?? [];
    if (privileged(user) || row.owner === user.id) return [b];
    if (!b.participantVisits.length && !["approved", "pending", "checked_in"].includes(row.status)) return [];
    return [{ id: b.id, roomId: row.room, status: row.status, date: b.date, endDate: b.endDate, start: b.start, end: b.end, title: "Ruangan dipesan", requesterId: "reserved", participantVisits:b.participantVisits }];
  });
  await attachDoorEvidence(visible, log);
  return visible;
}
const conflict = () => reject("Data peminjaman telah berubah atau jadwal bertabrakan. Muat ulang daftar.", 409);
async function bookingMutation(db, user, input) {
  const { id, item, version } = input;
  if (typeof id !== "string" || !/^CS-[A-Z0-9-]{1,48}$/.test(id)) reject("ID pengajuan tidak valid.");
  await db.prepare("UPDATE bookings SET claim=0 WHERE id=? AND claim>0 AND claim<?").bind(id,Date.now()-30000).run();
  const row = await db.prepare("SELECT * FROM bookings WHERE id=?").bind(id).first();
  if ((row?.version ?? 0) !== version || row?.claim) conflict();
  const owner = row?.owner === user.id;
  if (!item) {
    if (!row || (!owner && !privileged(user)) || !["pending","cancelled","rejected"].includes(row.status)) reject("Pengajuan tidak dapat dihapus.", 403);
    const deleted = await db.prepare("DELETE FROM bookings WHERE id=? AND version=? AND claim=0").bind(id,version).run();
    if (!deleted.meta.changes) conflict();
    return;
  }
  const state = item.status;
  let data = row ? JSON.parse(row.data) : {};
  let roomId = row?.room;
  if (state === "pending" && (!row || (owner && ["pending","revision"].includes(row.status)))) {
    const fields = ["title","date","endDate","start","end","participants","contactId","contactName","contactPhone","contactChoice","practicum","practicumProgram","practicumLab","documents","slaHours"];
    const draft = Object.fromEntries(fields.filter(k => item[k] !== undefined).map(k => [k,item[k]]));
    if (typeof draft.title !== "string" || draft.title.length > 1000 || !/^\d{4}-\d\d-\d\d$/.test(draft.date) ||
        !/^\d{4}-\d\d-\d\d$/.test(draft.endDate || draft.date) || ![draft.start,draft.end].every(t => /^([01]\d|2[0-3]):[0-5]\d$/.test(t)) ||
        ![draft.date,draft.endDate || draft.date].every(day => Number.isFinite(Date.parse(day)) && new Date(day).toISOString().slice(0,10) === day) ||
        Date.parse(draft.endDate || draft.date) - Date.parse(draft.date) > 366 * 86400000) reject("Data atau rentang peminjaman tidak valid.");
    if (!Array.isArray(draft.documents) || draft.documents.length > 5) reject("Periksa dokumen pengajuan.");
    if (!privileged(user) && (!/^\d+$/.test(draft.contactId) || !draft.contactName?.trim() || !/^\+?\d{8,15}$/.test(draft.contactPhone) || draft.documents.length !== 1)) reject("Lengkapi penanggung jawab dan surat PDF.");
    for (const doc of draft.documents) {
      if (!doc.key || !await db.prepare("SELECT id FROM documents WHERE id=? AND owner=?").bind(doc.key, user.id).first()) reject("Dokumen pengajuan tidak tersedia.");
    }
    draft.documents = draft.documents.map(doc => ({ key:doc.key, name:String(doc.name).slice(0,200) }));
    data = { ...draft, submittedAt: data.submittedAt || Date.now(), requester: user.name, ...(row && {editedAt:Date.now()}) };
    roomId = item.roomId;
  } else if (privileged(user) && canDecideBooking(row?.status, state)) {
    if (row.status === "approved") data.approvedAt = data.decidedAt;
    data.decidedAt = Date.now();
    if (state !== "approved") {
      const field = state === "revision" ? "revisionNote" : "rejectionReason";
      if (typeof item[field] !== "string" || !item[field].trim()) reject("Isi catatan keputusan.");
      data[field] = item[field].trim().slice(0,1000);
    }
  } else if (!(owner && state === "cancelled" && ["pending","revision","approved"].includes(row.status))) {
    reject("Perubahan status tidak diizinkan.", 403);
  }
  data.lastActor = user.id;
  if (["pending","approved"].includes(state)) {
    const room = await db.prepare("SELECT id,capacity,status FROM rooms WHERE id=?").bind(roomId).first();
    const failure = checkBooking({ ...data, id, roomId }, room, [], new Date());
    if (failure) reject(failure, 409);
  }
  const overlap = "NOT EXISTS (SELECT 1 FROM bookings b WHERE b.id<>? AND b.room=? AND b.status IN ('pending','approved','checked_in') AND json_extract(b.data,'$.date')<=? AND coalesce(json_extract(b.data,'$.endDate'),json_extract(b.data,'$.date'))>=? AND json_extract(b.data,'$.start')<? AND json_extract(b.data,'$.end')>?)";
  const guard = ["pending","approved"].includes(state) ? overlap : "1";
  const args = guard === "1" ? [] : [id,roomId,data.endDate || data.date,data.date,data.end,data.start];
  const query = row
    ? db.prepare("UPDATE bookings SET room=?,status=?,data=?,version=version+1 WHERE id=? AND version=? AND claim=0 AND " + guard).bind(roomId,state,JSON.stringify(data),id,version,...args)
    : db.prepare("INSERT OR IGNORE INTO bookings(id,owner,room,status,data) SELECT ?,?,?,?,? WHERE " + guard).bind(id,user.id,roomId,state,JSON.stringify(data),...args);
  if (!(await query.run()).meta.changes) conflict();
}

async function participantScan(db, user, row, qr, checkout, now) {
  if (checkout) {
    const closed = await db.prepare("UPDATE participant_visits SET checkedOutAt=? WHERE booking=? AND account=? AND checkedOutAt IS NULL").bind(now,row.id,user.id).run();
    if (!closed.meta.changes) conflict();
    return;
  }
  const booking = bookingData(row);
  if (!withinCheckInWindow(booking, now)) reject("Check-in hanya tersedia selama jadwal peminjaman.",403);
  const inserted = await db.prepare(`
    INSERT OR IGNORE INTO participant_visits(booking,account,date,checkedInAt)
    SELECT b.id,?,?,? FROM bookings b JOIN rooms r ON r.id=b.room
    WHERE b.id=? AND b.version=? AND b.status IN ('approved','checked_in') AND r.qr=? AND r.status='available'
    AND NOT EXISTS (SELECT 1 FROM bookings WHERE owner=? AND (status='checked_in' OR claim>?))
  `).bind(user.id,dateKey(new Date(now)),now,row.id,row.version,qr || "",user.id,now-30000).run();
  if (!inserted.meta.changes) reject("Periksa QR, jadwal, dan riwayat kehadiran Anda. Check-in hanya dicatat sekali per hari untuk peminjaman ini.",409);
}

async function scan(db, env, user, { id, qr, checkout, mode }) {
  if (checkout !== true && !["attendance","unlock"].includes(mode)) reject("Pilih Scan biasa atau Scan dan buka kunci.");
  const row = await db.prepare("SELECT * FROM bookings WHERE id=?").bind(id).first();
  if (!row) reject("Peminjaman tidak ditemukan.", 404);
  const now = Date.now();
  if (row.owner !== user.id) {
    if (mode !== "attendance") reject("Hanya peminjam yang dapat membuka kunci.",403);
    return participantScan(db,user,row,qr,checkout === true,now);
  }
  const booking = bookingData(row), visits = bookingCheckIns(booking);
  const data = JSON.parse(row.data);
  data.lastActor = user.id;
  let status;
  if (checkout === true) {
    if (row.status !== "checked_in") conflict();
    data.checkIns = visits.map(v => v.checkedInAt === data.checkedInAt ? { ...v, checkedOutAt:now } : v);
    data.checkedOutAt = now;
    status = dateKey(new Date(now)) >= (data.endDate || data.date) ? "completed" : "approved";
  } else {
    const room = await db.prepare("SELECT door_id FROM rooms WHERE id=? AND qr=? AND status='available'").bind(row.room, qr || "").first();
    if (!room || row.status !== "approved" || !withinCheckInWindow(booking,now)) reject("QR, persetujuan, atau waktu check-in tidak sesuai.", 403);
    const key = mode === "unlock" && JSON.parse(env.SEYVEN_DOOR_KEYS || "{}")[room.door_id];
    if (mode === "unlock" && !key) reject("Pintu ini belum terhubung ke Seyven.", 503);
    await db.prepare("UPDATE bookings SET claim=0 WHERE owner=? AND claim>0 AND claim<?").bind(user.id, now-30000).run();
    const claim = await db.prepare("UPDATE bookings SET claim=? WHERE id=? AND status='approved' AND version=? AND claim<? AND NOT EXISTS (SELECT 1 FROM bookings WHERE owner=? AND id<>? AND (status='checked_in' OR claim>0)) AND NOT EXISTS (SELECT 1 FROM participant_visits WHERE account=? AND checkedOutAt IS NULL)").bind(now,id,row.version,now-30000,user.id,id,user.id).run();
    if (!claim.meta.changes) conflict();
    const visit = {date:dateKey(new Date(now)), checkedInAt:now, mode};
    if (mode === "unlock") {
      const scanRef = crypto.randomUUID();
      await unlockDoor(room.door_id,key,scanRef);
      Object.assign(visit,{scanRef,doorId:room.door_id});
    } else {
      visit.doorEvidence = "attendance";
    }
    data.checkIns = [...visits, visit];
    data.checkedInAt = now;
    data.checkedOutAt = null;
    status = "checked_in";
  }
  const result = await db.prepare("UPDATE bookings SET data=?,status=?,claim=0,version=version+1 WHERE id=? AND version=? AND claim=?").bind(JSON.stringify(data),status,id,row.version,checkout ? 0 : now).run();
  if (!result.meta.changes) conflict();
}

async function unlockDoor(doorId,key,scanRef) {
    let ok = false;
    try {
      const resp = await fetch("https://seyven-demo.pages.dev/api/doors/" + doorId + "/unlock", {
        method:"POST", redirect:"manual", headers:{ "X-API-Key":key, "X-Campus-Scan":scanRef }, signal:AbortSignal.timeout(5000),
      });
      const result = await resp.json();
      ok = resp.ok && result.id === doorId && result.locked === false && result.remainingMs > 0;
    } catch { /* A timeout leaves the claim in place until the unlock pulse expires. */ }
    if (!ok) reject("Seyven belum mengonfirmasi unlock. Coba lagi setelah 30 detik.", 502);
}

async function documentResponse(request, db, user, id) {
  if (request.method === "POST" && !id) {
    const max = 10 * 1024 * 1024;
    if (Number(request.headers.get("content-length")) > max) reject("Dokumen maksimal 10 MB.",413);
    const bytes = new Uint8Array(await request.arrayBuffer());
    if (!bytes.length || bytes.length > max) reject("Ukuran dokumen tidak valid.", 413);
    const pdf = new TextDecoder().decode(bytes.slice(0,5)) === "%PDF-";
    const image = (bytes[0] === 255 && bytes[1] === 216) || (bytes[0] === 137 && bytes[1] === 80);
    if (!pdf && !(privileged(user) && image && bytes.length <= 1048576)) reject("Format dokumen tidak didukung.");
    const key = crypto.randomUUID(), name = (new URL(request.url).searchParams.get("name") || "surat.pdf").slice(0,200);
    const statements = [db.prepare("INSERT INTO documents VALUES (?,?,?,?)").bind(key,user.id,name,Date.now())];
    for (let offset=0; offset < bytes.length; offset+=524288) {
      statements.push(db.prepare("INSERT INTO document_chunks VALUES(?,?,?)").bind(key,offset,bytes.slice(offset,offset+524288).buffer));
    }
    await db.batch(statements);
    return json({ key, name });
  }
  const doc = await db.prepare("SELECT * FROM documents WHERE id=?").bind(id || "").first();
  if (!doc || (doc.owner !== user.id && !privileged(user))) reject("Dokumen tidak ditemukan.",404);
  if (request.method === "DELETE" && doc.owner === user.id) {
    await db.prepare("DELETE FROM documents WHERE id=? AND NOT EXISTS (SELECT 1 FROM bookings,json_each(bookings.data,'$.documents') d WHERE json_extract(d.value,'$.key')=?)").bind(id,id).run();
    return json({ok:true});
  }
  if (request.method !== "GET") reject("Metode tidak tersedia.",405);
  const chunks = await db.prepare("SELECT bytes FROM document_chunks WHERE document=? ORDER BY part").bind(id).raw();
  const parts = chunks.map(([part]) => new Uint8Array(part));
  const type = parts[0][0] === 37 ? "application/pdf" : parts[0][0] === 137 ? "image/png" : "image/jpeg";
  return new Response(new Blob(parts, {type}), { headers:{"Cache-Control":"private, no-store","X-Content-Type-Options":"nosniff","Content-Type":type} });
}

export async function onRequest({ request, env }) {
  try {
    const url = new URL(request.url), path = url.pathname.slice(5);
    if (request.method !== "GET" && request.headers.get("Origin") !== url.origin) reject("Origin tidak sesuai.",403);
    if (!env.DB) reject("Database Campus Space belum terhubung.",503);
    const db = env.DB;
    const post = request.method === "POST";
    if (post && path === "login") return await login(request,db);
    const hash = await digestToken(tokenOf(request));
    const user = await db.prepare("SELECT a.id,a.name,a.email,a.role FROM accounts a JOIN sessions s ON s.account_id=a.id WHERE s.token=? AND s.expires>? AND a.active=1").bind(hash, Date.now()).first();
    if (!user) reject("Silakan masuk kembali.",401);
    if (post && path === "logout") {
      await db.prepare("DELETE FROM sessions WHERE token=?").bind(hash).run();
      return json({ok:true},200,{"Set-Cookie":cookie+"=; Path=/; Secure; HttpOnly; SameSite=Strict; Max-Age=0"});
    }
    if (request.method === "GET" && path === "session") return json({user, bookings:await list(db,user,env.SEYVEN_LOG)});
    if (path.startsWith("documents/") || path === "documents") return await documentResponse(request,db,user,path.split("/")[1]);
    if (post && path === "bookings") await bookingMutation(db,user,await request.json());
    else if (post && path === "scan") await scan(db,env,user,await request.json());
    else if (post && path === "resolve-qr") {
      const {qr} = await request.json();
      const room = await db.prepare("SELECT id FROM rooms WHERE qr=?").bind(qr || "").first();
      if (!room) reject("QR ruangan tidak dikenali.",404);
      return json(room);
    } else if (post && path === "participant-qr") {
      const { id } = await request.json();
      const room = await db.prepare("SELECT r.qr FROM bookings b JOIN rooms r ON r.id=b.room WHERE b.id=? AND b.owner=? AND b.status IN ('approved','checked_in')").bind(id,user.id).first();
      if (!room) reject("QR peserta hanya tersedia untuk peminjam dengan pengajuan disetujui.",403);
      return json(room);
    } else if (path === "room-qr" && privileged(user)) {
      if (post) {
        const { id } = await request.json();
        await db.prepare("UPDATE rooms SET qr=lower(hex(randomblob(24))) WHERE id=?").bind(id).run();
      } else if (request.method !== "GET") reject("Metode tidak tersedia.",405);
      return json((await db.prepare("SELECT id,qr FROM rooms").all()).results);
    } else reject("Layanan tidak ditemukan.",404);
    return json({ bookings:await list(db,user,env.SEYVEN_LOG) });
  } catch (error) {
    return error instanceof Response ? error : json({error:"Layanan Campus Space gagal memproses permintaan."},500);
  }
}
