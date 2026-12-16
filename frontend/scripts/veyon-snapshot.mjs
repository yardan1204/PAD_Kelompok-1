import { readFile, writeFile } from "node:fs/promises";
import { rooms } from "../src/campus.js";

const [inventoryPath, outputPath] = process.argv.slice(2);
if (!inventoryPath || !outputPath)
  throw Error(
    "Penggunaan: node scripts/veyon-snapshot.mjs inventory.local snapshot.json",
  );
const config = JSON.parse(await readFile(inventoryPath, "utf8"));
const gateway = new URL(config.gateway);
if (
  gateway.protocol !== "https:" &&
  !(
    gateway.protocol === "http:" &&
    ["127.0.0.1", "localhost", "[::1]"].includes(gateway.hostname)
  )
)
  throw Error("Gunakan HTTPS untuk gateway di luar localhost.");
if (!process.env.VEYON_KEY_FILE || !process.env.VEYON_KEY_NAME)
  throw Error(
    "Tetapkan VEYON_KEY_FILE dan VEYON_KEY_NAME pada mesin kolektor.",
  );
const keydata = await readFile(process.env.VEYON_KEY_FILE, "utf8");
const known = new Set(rooms.map((r) => r.id)),
  seen = new Set();
if (!Array.isArray(config.rooms) || !config.rooms.length)
  throw Error("Isi daftar ruangan dalam inventaris.");
const roomIds = new Set();
for (const r of config.rooms) {
  if (
    !known.has(r.roomId) ||
    roomIds.has(r.roomId) ||
    !Array.isArray(r.hosts) ||
    !r.hosts.length
  )
    throw Error("Ruangan atau daftar PC tidak valid.");
  roomIds.add(r.roomId);
  for (const host of r.hosts) {
    if (
      typeof host !== "string" ||
      !host.trim() ||
      seen.has(host.toLowerCase())
    )
      throw Error("Nama PC kosong atau duplikat.");
    seen.add(host.toLowerCase());
  }
}
async function countHost(host) {
  const path = "/api/v1/authentication/" + encodeURIComponent(host);
  let uid;
  try {
    const auth = await fetch(new URL(path, gateway), {
      method: "POST",
      redirect: "error",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        method: "0c69b301-81b4-42d6-8fae-128cdd113314",
        credentials: { keyname: process.env.VEYON_KEY_NAME, keydata },
      }),
      signal: AbortSignal.timeout(18000),
    });
    if (!auth.ok) return "unknown";
    uid = (await auth.json())["connection-uid"];
    if (!uid) return "unknown";
    const user = await fetch(new URL("/api/v1/user", gateway), {
      redirect: "error",
      headers: { "Connection-Uid": uid },
      signal: AbortSignal.timeout(8000),
    });
    if (!user.ok) return "unknown";
    const { login } = await user.json();
    return typeof login !== "string"
      ? "unknown"
      : login.trim()
        ? "used"
        : "idle";
  } catch {
    return "unknown";
  } finally {
    if (uid)
      await fetch(new URL(path, gateway), {
        method: "DELETE",
        redirect: "error",
        headers: { "Connection-Uid": uid },
        signal: AbortSignal.timeout(5000),
      }).catch(() => {});
  }
}
const samples = [];
for (const { roomId, hosts } of config.rooms) {
  const counts = { roomId, used: 0, idle: 0, unknown: 0 };
  for (const host of hosts) counts[await countHost(host)]++;
  samples.push(counts);
}
await writeFile(
  outputPath,
  JSON.stringify(
    { source: "veyon", measuredAt: new Date().toISOString(), rooms: samples },
    null,
    2,
  ),
);
console.log("Snapshot selesai untuk " + samples.length + " ruangan.");
