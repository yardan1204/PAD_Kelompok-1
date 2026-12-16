// Read the primary log after capturing the evaluation time, especially at pulse expiry.
export async function attachDoorEvidence(bookings, log, now = Date.now()) {
  const visits = bookings.flatMap(b => b.checkIns || []).filter(v => v.scanRef);
  if (!visits.length) return;
  const refs = [...new Set(visits.map(v => v.scanRef))];
  const entries = new Map();
  if (log) {
    try {
      const primary = log.withSession("first-primary");
      for (let i = 0; i < refs.length; i += 80) {
        const chunk = refs.slice(i, i + 80);
        const { results } = await primary.prepare(
          "SELECT scan_ref,door_id,event,occurred_ms FROM door_activity WHERE scan_ref IN (" + chunk.map(() => "?").join(",") + ")",
        ).bind(...chunk).all();
        for (const row of results) entries.set(row.scan_ref + "/" + row.door_id + "/" + row.event, row.occurred_ms);
      }
    } catch {
      // Unavailable evidence must not block login or mark anyone as a ghost.
      entries.clear();
    }
  }
  for (const visit of visits) {
    const prefix = visit.scanRef + "/" + visit.doorId + "/";
    const unlock = entries.get(prefix + "unlock");
    const opened = entries.get(prefix + "handle_open");
    const cutoff = Math.min(unlock + 5000, visit.checkedOutAt ?? Infinity);
    if (unlock == null) visit.doorEvidence = "unknown";
    else if (opened != null && opened >= unlock && opened <= cutoff) {
      visit.doorEvidence = "opened";
      visit.handleOpenedAt = opened;
    } else visit.doorEvidence = now < cutoff ? "waiting" : "ghost";
  }
}
