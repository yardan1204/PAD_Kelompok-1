import { useRef, useState } from "react";
import {
  CircleCheck,
  CircleX,
  CreditCard,
  Fingerprint,
  Pencil,
  X,
} from "lucide-react";
import { useCatalog } from "./Catalog";
import { bankFields } from "./bankAccounts";
import { BankStatus } from "./BankVerification";
import { PageHeading } from "./Layout";
import { Field } from "./ManagementUI";
import { accountRole, accountRoleLabels, saveRecord } from "./management";

const personalFields = [
  { key: "name", label: "Nama lengkap", autoComplete: "name", required: true },
  { key: "nim", label: "NIM", maxLength: 30 },
  {
    key: "phone",
    label: "Nomor Telepon",
    type: "tel",
    autoComplete: "tel",
    maxLength: 30,
  },
  { key: "facultyId", label: "Fakultas" },
];

function DoorAccess({ account }) {
  const methods = [
    ["fingerprint", "Fingerprint", Fingerprint],
    ["accessCard", "Kartu Akses", CreditCard],
  ];
  return (
    <ProfileCard title="Informasi Akses">
      <dl className="grid gap-4 sm:grid-cols-2">
        {methods.map(([key, label, Icon]) => {
          const registered = account.smartDoorAccess?.[key] === true;
          const StatusIcon = registered ? CircleCheck : CircleX;
          return (
            <div
              className="flex items-center gap-3 rounded-xl border border-border p-4"
              key={key}
            >
              <Icon
                size={20}
                className="shrink-0 text-ink-muted"
                aria-hidden="true"
              />
              <div>
                <dt className="text-sm font-medium">{label}</dt>
                <dd className="text-sm text-ink-muted">
                  {registered ? "Terdaftar" : "Tidak Terdaftar"}
                </dd>
              </div>
              <StatusIcon
                size={18}
                className={
                  "ml-auto shrink-0 " +
                  (registered ? "text-success" : "text-danger")
                }
                aria-hidden="true"
              />
            </div>
          );
        })}
      </dl>
    </ProfileCard>
  );
}

function ProfileDetails({ fields, account, columns = "lg:grid-cols-3" }) {
  return (
    <dl className={"grid gap-x-8 gap-y-5 sm:grid-cols-2 " + columns}>
      {fields.map(({ key, label }) => (
        <div key={key} className="min-w-0">
          <dt className="mb-1 text-sm text-ink-muted">{label}</dt>
          <dd className="wrap-anywhere text-sm font-medium text-ink sm:text-base">
            {account[key] || "—"}
          </dd>
        </div>
      ))}
    </dl>
  );
}

function ProfileCard({ title, onEdit, children }) {
  return (
    <section className="space-y-5 rounded-2xl border border-border p-5 sm:p-6">
      <header className="flex items-center justify-between gap-3">
        <h2 className="text-base font-semibold text-ink sm:text-lg">{title}</h2>
        {onEdit && (
          <button
            type="button"
            className="cs-btn cs-btn-secondary cs-btn-sm"
            onClick={onEdit}
            aria-label={"Ubah " + title.toLowerCase()}
          >
            <Pencil size={16} aria-hidden="true" /> Ubah
          </button>
        )}
      </header>
      {children}
    </section>
  );
}

export function Profile({ account }) {
  const { faculties, save } = useCatalog();
  const student = accountRole(account) === "mahasiswa";
  const identifierLabel = student ? "NIM" : "NIP";
  const faculty = faculties.find(({ id }) => id === account.facultyId);
  const dialog = useRef(null);
  const [section, setSection] = useState(null);
  const [saving, setSaving] = useState(false);
  const initials = account.name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((part) => part[0])
    .join("")
    .toUpperCase();
  const sections = {
    personal: {
      title: "Informasi Pribadi",
      fields: personalFields.map(field => field.key === "nim" ? { ...field, label: identifierLabel } : field),
    },
    bank: { title: "Informasi Rekening", fields: bankFields },
  };

  function openEditor(key) {
    setSection(sections[key]);
    dialog.current.showModal();
  }

  async function submit(event) {
    event.preventDefault();
    if (saving) return;
    const fields = Object.fromEntries(new FormData(event.currentTarget));
    setSaving(true);
    const saved = await save((data) => {
      const current = data.users.find(({ id }) => id === account.id);
      if (!current?.active) throw new Error("Akun sudah tidak aktif.");
      if (
        fields.facultyId &&
        !data.faculties.some(({ id }) => id === fields.facultyId)
      ) {
        throw new Error("Fakultas yang dipilih sudah tidak tersedia.");
      }
      const bankEdit = bankFields.some(({ key }) => Object.hasOwn(fields, key));
      if (bankEdit && accountRole(current) !== "mahasiswa")
        throw new Error("Informasi rekening hanya tersedia untuk mahasiswa.");
      const bankChanged = bankFields.some(
        ({ key }) =>
          Object.hasOwn(fields, key) &&
          fields[key].trim() !== (current[key] ?? ""),
      );
      return saveRecord(data, "users", current.id, {
        ...fields,
        ...(bankChanged && {
          bankVerification: "unverified",
          bankVerificationNote: "",
        }),
        name: fields.name ?? current.name,
        email: current.email,
      });
    }, "Profil berhasil disimpan.");
    if (saved) dialog.current.close();
    setSaving(false);
  }

  return (
    <>
      <PageHeading title="Profil" />
      <div className="cs-card space-y-6 rounded-2xl p-5 lg:p-6">
        <ProfileCard
          title="Informasi Pribadi"
          onEdit={() => openEditor("personal")}
        >
          <div className="flex min-w-0 items-center gap-4 sm:gap-6">
            <span
              className="grid size-16 shrink-0 place-items-center rounded-full bg-primary-soft text-xl font-semibold text-primary sm:size-20 sm:text-2xl"
              aria-hidden="true"
            >
              {initials}
            </span>
            <div className="min-w-0 wrap-anywhere">
              <h3 className="text-base font-semibold text-ink sm:text-lg">
                {account.name}
              </h3>
              <p className="text-sm text-ink-muted">{identifierLabel} {account.nim || "—"}</p>
            </div>
          </div>
          <ProfileDetails
            columns="border-t border-border pt-5 text-center lg:grid-cols-4"
            fields={[
              { key: "email", label: "Email" },
              { key: "phone", label: "Nomor Telepon" },
              { key: "facultyName", label: "Fakultas" },
              { key: "roleLabel", label: "Peran" },
            ]}
            account={{
              ...account,
              facultyName: faculty?.name,
              roleLabel: accountRoleLabels[accountRole(account)],
            }}
          />
        </ProfileCard>
        <DoorAccess account={account} />
        {student && (
          <ProfileCard
            title="Informasi Rekening"
            onEdit={() => openEditor("bank")}
          >
            <ProfileDetails
              columns="lg:grid-cols-4"
              fields={[...bankFields, { key: "statusLabel", label: "Status" }]}
              account={{
                ...account,
                statusLabel: <BankStatus account={account} />,
              }}
            />
            {account.bankVerification === "action_required" &&
              account.bankVerificationNote && (
                <div
                  className="rounded-xl border border-warning bg-surface p-4"
                  role="note"
                >
                  <h3 className="text-sm font-semibold text-warning">
                    Catatan perbaikan
                  </h3>
                  <p className="mt-1 whitespace-pre-wrap wrap-anywhere text-sm">
                    {account.bankVerificationNote}
                  </p>
                </div>
              )}
          </ProfileCard>
        )}
      </div>
      <dialog
        ref={dialog}
        aria-labelledby="profile-editor-title"
        className="fixed inset-0 m-auto max-h-[90dvh] w-[calc(100%-2rem)] max-w-xl overflow-auto rounded-2xl border border-border bg-surface p-6 text-ink shadow-xl backdrop:bg-black/45"
        onClose={() => setSection(null)}
        onCancel={(event) => {
          if (saving) event.preventDefault();
        }}
      >
        {section && (
          <form className="space-y-6" onSubmit={submit}>
            <header className="flex items-center justify-between gap-3">
              <h2
                id="profile-editor-title"
                className="text-lg font-semibold sm:text-xl"
              >
                Ubah {section.title}
              </h2>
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
            <div className="grid gap-4 sm:grid-cols-2">
              {section.fields.map(({ key, label, ...attrs }) => (
                <Field key={key} label={label}>
                  {key === "facultyId" ? (
                    <select
                      name={key}
                      className="cs-form-control"
                      defaultValue={faculty?.id ?? ""}
                    >
                      <option value="">Pilih fakultas</option>
                      {faculties.map(({ id, name }) => (
                        <option key={id} value={id}>
                          {name}
                        </option>
                      ))}
                    </select>
                  ) : (
                    <input
                      name={key}
                      className="cs-form-control"
                      defaultValue={account[key] ?? ""}
                      maxLength={120}
                      {...attrs}
                    />
                  )}
                </Field>
              ))}
            </div>
            <footer className="flex flex-wrap justify-end gap-3">
              <button
                type="button"
                className="cs-btn cs-btn-secondary"
                disabled={saving}
                onClick={() => dialog.current.close()}
              >
                Batal
              </button>
              <button className="cs-btn cs-btn-primary" disabled={saving}>
                {saving ? "Menyimpan…" : "Simpan perubahan"}
              </button>
            </footer>
          </form>
        )}
      </dialog>
    </>
  );
}
