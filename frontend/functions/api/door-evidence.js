// Server-to-server evidence lookup for the Laravel installation, scoped to one mapped door.
const json = (body, status = 200) => Response.json(body, {status, headers:{"Cache-Control":"private, no-store"}});

export async function onRequest({request, env}) {
  if (request.method !== "POST") return json({error:"Metode tidak tersedia."},405);
  const id = Number(request.headers.get("X-Seyven-Door"));
  const key = JSON.parse(env.SEYVEN_DOOR_KEYS || "{}")[id];
  if (!Number.isSafeInteger(id) || id <= 0 || !key || request.headers.get("X-API-Key") !== key)
    return json({error:"Kredensial pintu tidak sesuai."},403);
  const body = await request.json().catch(() => null);
  if (!Array.isArray(body?.refs) || body.refs.length < 1 || body.refs.length > 80 ||
      !body.refs.every(ref => typeof ref === "string" && /^[a-f0-9-]{36}$/i.test(ref)))
    return json({error:"Referensi scan tidak valid."},422);
  if (!env.SEYVEN_LOG) return json({error:"Log belum tersedia."},503);
  const refs = [...new Set(body.refs)];
  const marks = refs.map(() => "?").join(",");
  const primary = env.SEYVEN_LOG.withSession("first-primary");
  const {results} = await primary.prepare(`SELECT scan_ref,event,occurred_ms FROM door_activity
    WHERE door_id=? AND event IN ('unlock','handle_open') AND scan_ref IN (${marks})`).bind(id,...refs).all();
  return json({events:results});
}
