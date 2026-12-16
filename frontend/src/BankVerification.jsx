import { useRef, useState } from "react";
import { ClipboardCheck, X } from "lucide-react";
import { bankFields, bankStatus, bankStatusLabels } from "./bankAccounts";
import { useCatalog } from "./Catalog";
import { DataTable } from "./DataTable";
import { PageHeading } from "./Layout";
import { Field } from "./ManagementUI";
import { accountRole, isBorrower, saveRecord } from "./management";

export function BankStatus({ account }) {
  const status = bankStatus(account);
  const colors = {
    verified: "text-success",
    action_required: "text-warning",
    unverified: "text-ink-muted",
  };
  return <span className={colors[status]}>{bankStatusLabels[status]}</span>;
}

const columns = [
  {
    title: "Mahasiswa",
    value: (row) => [row.name, row.nim, row.email].filter(Boolean).join(" "),
  },
  ...bankFields.map(({ key, label }) => ({
    title: label,
    value: (row) => row[key],
  })),
  { title: "Status", value: (row) => bankStatusLabels[bankStatus(row)] },
  { title: "Aksi" },
];

export function BankVerification({ account }) {
  const { users, save } = useCatalog();
  const [filter, setFilter] = useState("");
  const [selected, setSelected] = useState(null);
  const [decision, setDecision] = useState("action_required");
  const [saving, setSaving] = useState(false);
  const dialog = useRef(null);

  const rows = users.filter(
    (user) =>
      accountRole(user) === "mahasiswa" &&
      (!filter || bankStatus(user) === filter),
  );
  const canVerify =
    selected && bankFields.every(({ key }) => selected[key]?.trim());

  function openReview(user) {
    setSelected(user);
    setDecision(
      bankFields.every(({ key }) => user[key]?.trim()) &&
        user.bankVerification !== "action_required"
        ? "verified"
        : "action_required",
    );
    dialog.current.showModal();
  }

  async function submit(event) {
    event.preventDefault();
    if (saving || !selected) return;
    const form = new FormData(event.currentTarget);
    const note = (form.get("note") || "").trim();
    if (decision === "action_required" && !note) {
      const input = event.currentTarget.elements.note;
      input.setCustomValidity("Isi catatan perbaikan.");
      input.reportValidity();
      return;
    }
    setSaving(true);
    const saved = await save((data) => {
      const reviewer = data.users.find((user) => user.id === account.id);
      const current = data.users.find((user) => user.id === selected.id);
      if (!reviewer?.active || isBorrower(reviewer))
        throw new Error("Akses verifikasi tidak tersedia.");
      if (!current || accountRole(current) !== "mahasiswa")
        throw new Error("Data mahasiswa tidak tersedia.");
      if (
        [
          ...bankFields.map(({ key }) => key),
          "bankVerification",
          "bankVerificationNote",
        ].some((key) => current[key] !== selected[key])
      ) {
        throw new Error(
          "Data rekening atau status telah berubah. Buka kembali formulir untuk meninjau data terbaru.",
        );
      }
      if (
        decision === "verified" &&
        (!canVerify || !/^\d+$/.test(current.bankAccountNumber.trim()))
      ) {
        throw new Error(
          "Lengkapi data rekening dengan nomor rekening yang valid sebelum verifikasi.",
        );
      }
      return saveRecord(data, "users", current.id, {
        name: current.name,
        email: current.email,
        bankVerification: decision,
        bankVerificationNote: decision === "action_required" ? note : "",
      });
    }, "Status rekening berhasil disimpan.");
    if (saved) dialog.current?.close();
    setSaving(false);
  }

  return (
    <>
      <PageHeading title="Verifikasi Rekening" />
      <DataTable
        rows={rows}
        columns={columns}
        searchLabel="Cari mahasiswa atau rekening"
        filterKey={filter}
        empty="Tidak ada rekening mahasiswa yang sesuai."
        filters={
          <select
            className="list-filter"
            aria-label="Filter status rekening"
            value={filter}
            onChange={(event) => setFilter(event.target.value)}
          >
            <option value="">Semua status</option>
            {Object.entries(bankStatusLabels).map(([value, label]) => (
              <option key={value} value={value}>
                {label}
              </option>
            ))}
          </select>
        }
        renderRow={(user) => (
          <tr key={user.id}>
            <td>
              <div>
                <strong>{user.name}</strong>
                <small className="block text-ink-muted">
                  {user.nim || user.email}
                </small>
              </div>
            </td>
            {bankFields.map(({ key }) => (
              <td key={key}>{user[key] || "—"}</td>
            ))}
            <td>
              <BankStatus account={user} />
            </td>
            <td>
              <button
                type="button"
                className="cs-btn cs-btn-secondary cs-btn-sm"
                aria-label={"Tinjau rekening " + user.name}
                onClick={() => openReview(user)}
              >
                <ClipboardCheck size={16} aria-hidden="true" /> Tinjau
              </button>
            </td>
          </tr>
        )}
      />
      <dialog
        ref={dialog}
        aria-labelledby="review-title"
        aria-describedby="review-description"
        className="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-xl overflow-auto rounded-2xl border border-border bg-surface p-6 text-ink shadow-xl backdrop:bg-black/45"
        onClose={() => setSelected(null)}
        onCancel={(event) => {
          if (saving) event.preventDefault();
        }}
      >
        {selected && (
          <form className="space-y-5" onSubmit={submit}>
            <header className="flex items-start justify-between gap-3">
              <div>
                <h2 id="review-title" className="text-lg font-semibold">
                  Tinjau Rekening
                </h2>
                <p id="review-description" className="text-sm text-ink-muted">
                  {selected.name} · {selected.nim || selected.email}
                </p>
              </div>
              <button
                type="button"
                className="cs-icon-btn"
                aria-label="Tutup"
                disabled={saving}
                onClick={() => dialog.current.close()}
              >
                <X size={18} />
              </button>
            </header>
            <dl className="grid gap-3 sm:grid-cols-2">
              {bankFields.map(({ key, label }) => (
                <div key={key} className="min-w-0">
                  <dt className="text-sm text-ink-muted">{label}</dt>
                  <dd className="wrap-anywhere">{selected[key] || "—"}</dd>
                </div>
              ))}
            </dl>
            <Field label="Status verifikasi">
              <select
                className="cs-form-control"
                value={decision}
                onChange={(event) => setDecision(event.target.value)}
              >
                <option value="verified" disabled={!canVerify}>
                  Terverifikasi
                </option>
                <option value="action_required">Butuh Tindakan</option>
              </select>
            </Field>
            {decision === "action_required" && (
              <Field label="Catatan perbaikan">
                <textarea
                  className="cs-form-control"
                  name="note"
                  rows={3}
                  maxLength={500}
                  required
                  defaultValue={selected.bankVerificationNote ?? ""}
                  onChange={(event) => event.target.setCustomValidity("")}
                />
              </Field>
            )}
            <footer className="flex justify-end gap-3">
              <button
                type="button"
                className="cs-btn cs-btn-secondary"
                disabled={saving}
                onClick={() => dialog.current.close()}
              >
                Batal
              </button>
              <button className="cs-btn cs-btn-primary" disabled={saving}>
                {saving ? "Menyimpan…" : "Simpan status"}
              </button>
            </footer>
          </form>
        )}
      </dialog>
    </>
  );
}
