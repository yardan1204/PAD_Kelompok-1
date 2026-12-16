// Run from frontend after applying the D1 migration. Credentials stay outside the checkout.
import { readFileSync, writeFileSync } from "node:fs";
import { resolve } from "node:path";
import { DatabaseSync } from "node:sqlite";
import { randomBytes, pbkdf2Sync } from "node:crypto";
import { spawnSync } from "node:child_process";
import { rooms } from "../src/campus.js";
import { addRoleAccounts } from "../src/roleAccounts.js";

const { CLOUDFLARE_ACCOUNT_ID: account, CLOUDFLARE_API_TOKEN: token, SEYVEN_DATABASE_ID: seyvenDB,
  CAMPUS_CREDENTIAL_FILE: credentialsFile, WRANGLER_JS: wrangler } = process.env;
if (![account,token,seyvenDB,credentialsFile,wrangler].every(Boolean)) throw Error("Konfigurasi provisioning belum lengkap.");
const config = JSON.parse(readFileSync("wrangler.json","utf8"));
const campusDB = config.d1_databases[0].database_id;
async function query(db, sql, params = []) {
  const res = await fetch("https://api.cloudflare.com/client/v4/accounts/" + account + "/d1/database/" + db + "/query", {
    method:"POST", headers:{Authorization:"Bearer " + token,"Content-Type":"application/json"}, body:JSON.stringify({sql,params}),
  });
  const body = await res.json();
  if (!res.ok || !body.success || !body.result[0].success) throw Error("Permintaan D1 gagal (" + res.status + ").");
  return body.result[0].results;
}
const catalog = new Map(rooms.map(room => [room.code.toUpperCase(),room]));
const local = new DatabaseSync(resolve("../database/database.sqlite"),{readOnly:true});
for (const r of local.prepare("SELECT id,code,name,capacity,status FROM rooms").all()) {
  const existing = catalog.get(r.code.toUpperCase());
  catalog.set(r.code.toUpperCase(), { ...(existing || {...r,id:r.code}), campusNumericId:r.id });
}
local.close();
const keys = {};
for (const room of catalog.values()) {
  let [door] = await query(seyvenDB,"SELECT id,apiKey FROM doors WHERE code=?",[room.code]);
  if (!door) {
    await query(seyvenDB,"INSERT INTO doors(id,code,name,custom) VALUES(coalesce(?,100000000 + abs(random() % 900000000)),?,?,?) ON CONFLICT(code) DO NOTHING",
      [room.campusNumericId ?? null,room.code,room.name,room.campusNumericId ? 0 : 1]);
    [door] = await query(seyvenDB,"SELECT id,apiKey FROM doors WHERE code=?",[room.code]);
  }
  if (!door?.apiKey) throw Error("Periksa key yang dicabut untuk " + room.code);
  keys[door.id] = door.apiKey;
  await query(campusDB,"INSERT INTO rooms(id,code,name,capacity,status,door_id) VALUES(?,?,?,?,?,?) ON CONFLICT(id) DO UPDATE SET code=excluded.code,name=excluded.name,capacity=excluded.capacity,status=excluded.status,door_id=excluded.door_id",
    [room.id,room.code,room.name,room.capacity,room.status,door.id]);
}
const secret = spawnSync(process.execPath,[wrangler,"pages","secret","put","SEYVEN_DOOR_KEYS","--project-name",config.name],{
  input:JSON.stringify(keys),stdio:["pipe","pipe","pipe"],encoding:"utf8",
});
if (secret.status !== 0) throw Error("Penyimpanan secret Pages gagal.");
const users = addRoleAccounts({users:[{id:"demo",name:"Super Admin",role:"superadmin",email:"superadmin@campus.test"}]}).users;
for (const user of users) {
  if ((await query(campusDB,"SELECT id FROM accounts WHERE id=?",[user.id])).length) continue;
  const password = randomBytes(18).toString("base64url");
  const salt = randomBytes(16).toString("hex");
  const hash = pbkdf2Sync(password,salt,100000,32,"sha256").toString("hex");
  writeFileSync(credentialsFile, [user.role,user.email,password].join("\t") + "\n", {flag:"a",mode:0o600});
  await query(campusDB,"INSERT INTO accounts(id,email,name,role,salt,digest) VALUES(?,?,?,?,?,?)",[user.id,user.email,user.name,user.role,salt,hash]);
}
console.log("Pasangan pintu terverifikasi:",Object.keys(keys).length,"· akun:",users.length);
