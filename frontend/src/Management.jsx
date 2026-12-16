import { roomTypeLabels } from "./campus";
import { laravelMode } from "./serverApi.js";
import { useState } from "react";
import {
  Link,
  useNavigate,
  useParams,
  useSearchParams,
} from "react-router-dom";
import {
  ArrowLeft,
  X,
  BookOpen,
  CircleCheck,
  Wrench,
  Armchair,
  Building2,
  DoorOpen,
  GraduationCap,
  Plus,
  Printer,
  Save,
  Users,
} from "lucide-react";
import { PageHeading } from "./Layout";
import { useCatalog } from "./Catalog";
import { confirmAction, notify } from "./alerts";
import {
  resources,
  removeRecord,
  accountRole,
  accountRoleLabels,
  saveRecord,
  passwordHash,
} from "./management";
import {
  Badge,
  Field,
  GridTable,
  Panel,
  RowActions,
  Metrics,
} from "./ManagementUI";

import { DataTable } from "./DataTable";

const icons = {
  buildings: Building2,
  rooms: DoorOpen,
  faculties: GraduationCap,
  users: Users,
};
const formPath = (kind, id) =>
  (kind === "rooms" ? "/rooms" : resources[kind].path) +
  (id ? "/" + id + "/edit" : "/create");
const lookup = (rows, id) => rows.find((r) => r.id === id)?.name || "—";

export function ResourceList({ kind, bookings, ops }) {
  const data = useCatalog();
  const { label, title, columns } = resources[kind];
  const Icon = icons[kind];
  const members = (id) => data.rooms.filter((r) => r.buildingId === id);
  const seats = (rows) => rows.reduce((sum, r) => sum + r.capacity, 0);
  const floors = (rows) =>
    new Set(rows.map((r) => r.floor).filter(Boolean)).size;
  const faculty = (row) =>
    data.faculties.find((f) => f.id === row.facultyId)?.code;
  const totalRooms = data.rooms.length;
  const available = data.rooms.filter((r) => r.status === "available").length;
  const metrics = {
    buildings: [
      [Building2, "Total gedung", data.buildings.length],
      [DoorOpen, "Total ruangan", totalRooms, "green", "/rooms/manage"],
      [Armchair, "Kapasitas total", seats(data.rooms), "purple"],
    ],
    faculties: [
      [GraduationCap, "Total fakultas", data.faculties.length],
      [BookOpen, "Program studi", data.programs.length, "purple"],
      [DoorOpen, "Ruangan terdaftar", totalRooms, "green", "/rooms/manage"],
    ],
    rooms: [
      [DoorOpen, "Total ruangan", totalRooms],
      [CircleCheck, "Tersedia", available, "green"],
      [Wrench, "Dalam perawatan", totalRooms - available, "amber"],
      [Armchair, "Kapasitas total", seats(data.rooms), "purple"],
    ],
    users: [
      [Users, "Total pengguna", data.users.length],
      [
        CircleCheck,
        "Pengguna aktif",
        data.users.filter((u) => u.active).length,
        "green",
      ],
      [
        Users,
        "Pengguna nonaktif",
        data.users.filter((u) => !u.active).length,
        "amber",
      ],
    ],
  };
  const values = {
    buildings: [
      (r) => r.name,
      (r) => floors(members(r.id)),
      (r) => members(r.id).length,
      (r) => seats(members(r.id)),
    ],
    rooms: [
      (r) => r.name + " " + r.code,
      (r) => lookup(data.buildings, r.buildingId),
      faculty,
      (r) => r.capacity,
      (r) => (r.status === "available" ? "Tersedia" : "Perawatan"),
    ],
    faculties: [
      (r) => r.name + " " + r.code,
      (r) => data.programs.filter((p) => p.facultyId === r.id).length,
      (r) => data.rooms.filter((room) => room.facultyId === r.id).length,
    ],
    users: [
      (r) => r.name + " " + r.email,
      (r) => accountRoleLabels[accountRole(r)],
      (r) => (r.active ? "Aktif" : "Nonaktif"),
    ],
  };
  const [filter, setFilter] = useState("");
  const [params, setParams] = useSearchParams();
  const building = kind === "rooms" ? params.get("building") : null;
  const rows = data[kind]
    .filter((r) => !building || r.buildingId === building)
    .filter(
      (r) => !filter || r.status === filter || String(r.active) === filter,
    );
  async function remove(row) {
    if (await confirmAction("Hapus " + label.toLowerCase() + "?", row.name)) {
      await data.save(
        (current) => removeRecord(current, kind, row.id, bookings, ops.data),
        label + " dihapus.",
      );
    }
  }
  return (
    <>
      <PageHeading title={title}>
        {kind === "rooms" && (
          <Link className="cs-btn cs-btn-secondary" to="/rooms/qr-codes">
            <Printer size={16} />
            Cetak QR Ruangan
          </Link>
        )}
      </PageHeading>
      <div className="space-y-5">
        <Metrics items={metrics[kind]} />
        <DataTable
          filterKey={filter + (building || "")}
          columns={[
            ...columns.map((title, i) => ({ title, value: values[kind][i] })),
            { title: "Tindakan" },
          ]}
          rows={rows}
          initialSort={{ index: 0, desc: false }}
          empty={
            filter
              ? "Tidak ada data dengan status ini."
              : "Belum ada " + label.toLowerCase() + "."
          }
          searchLabel={"Cari " + label.toLowerCase()}
          filters={
            <>
              {building && (
                <button
                  className="cs-btn cs-btn-secondary"
                  onClick={() => setParams({})}
                >
                  {lookup(data.buildings, building)} <X size={14} />
                </button>
              )}
              {["rooms", "users"].includes(kind) && (
                <select
                  className="list-filter"
                  aria-label="Filter status"
                  value={filter}
                  onChange={(e) => setFilter(e.target.value)}
                >
                  <option value="">Semua status</option>
                  {kind === "rooms" ? (
                    <>
                      <option value="available">Tersedia</option>
                      <option value="maintenance">Perawatan</option>
                    </>
                  ) : (
                    <>
                      <option value="true">Aktif</option>
                      <option value="false">Nonaktif</option>
                    </>
                  )}
                </select>
              )}
            </>
          }
          action={
            <Link className="cs-btn cs-btn-primary" to={formPath(kind)}>
              <Plus size={16} />
              Tambah {label}
            </Link>
          }
          renderRow={(row) => (
            <tr key={row.id}>
              <td>
                <div className="mg-identity">
                  <span className="mg-symbol">
                    <Icon size={19} />
                  </span>
                  <div>
                    <Link to={formPath(kind, row.id)}>{row.name}</Link>
                    {(row.code || row.email) && (
                      <small>{row.code || row.email}</small>
                    )}
                  </div>
                </div>
              </td>
              {kind === "buildings" && (
                <>
                  <td data-label="Lantai terpakai">
                    {floors(members(row.id))}
                  </td>
                  <td data-label="Ruangan">
                    <Link
                      className="cs-link"
                      to={"/rooms/manage?building=" + row.id}
                    >
                      {members(row.id).length} ruangan
                    </Link>
                  </td>
                  <td data-label="Kapasitas">{seats(members(row.id))} orang</td>
                </>
              )}
              {kind === "faculties" && (
                <>
                  <td data-label="Program studi">
                    {data.programs.filter((p) => p.facultyId === row.id).length}{" "}
                    prodi
                  </td>
                  <td data-label="Ruangan">
                    {data.rooms.filter((r) => r.facultyId === row.id).length}{" "}
                    ruangan
                  </td>
                </>
              )}
              {kind === "rooms" && (
                <>
                  <td data-label="Gedung">
                    {lookup(data.buildings, row.buildingId)}
                  </td>
                  <td data-label="Fakultas">
                    {data.faculties.find((f) => f.id === row.facultyId)?.code}
                  </td>
                  <td data-label="Kapasitas">{row.capacity} orang</td>
                  <td data-label="Status">
                    <Badge active={row.status === "available"}>
                      {row.status === "available" ? "Tersedia" : "Perawatan"}
                    </Badge>
                  </td>
                </>
              )}
              {kind === "users" && (
                <>
                  <td data-label="Peran">
                    {accountRoleLabels[accountRole(row)]}
                  </td>
                  <td data-label="Status">
                    <Badge active={row.active}>
                      {row.active ? "Aktif" : "Nonaktif"}
                    </Badge>
                  </td>
                </>
              )}
              <td>
                <RowActions
                  name={row.name}
                  edit={formPath(kind, row.id)}
                  onRemove={kind !== "users" ? () => remove(row) : null}
                />
              </td>
            </tr>
          )}
        />
      </div>
    </>
  );
}

function Programs({ facultyId }) {
  const data = useCatalog();
  const programs = data.programs.filter((p) => p.facultyId === facultyId);
  async function add(e) {
    e.preventDefault();
    const form = e.currentTarget;
    const fields = new FormData(form);
    const code = fields.get("code").trim().toUpperCase(),
      name = fields.get("name").trim();
    if (
      await data.save((current) => {
        if (!name || !code) throw Error("Isi kode dan nama program studi.");
        if (!current.faculties.some((f) => f.id === facultyId))
          throw Error("Fakultas sudah dihapus.");
        if (
          current.programs.some(
            (p) => p.facultyId === facultyId && p.code.toUpperCase() === code,
          )
        )
          throw Error("Kode prodi sudah digunakan di fakultas ini.");
        return {
          ...current,
          programs: [
            ...current.programs,
            { id: crypto.randomUUID(), facultyId, code, name },
          ],
        };
      }, "Program studi ditambahkan.")
    )
      form.reset();
  }
  return (
    <Panel title="Program studi">
      <form className="mg-inline-form" onSubmit={add}>
        <Field label="Kode prodi">
          <input
            name="code"
            className="cs-form-control"
            required
            maxLength={30}
          />
        </Field>
        <Field label="Nama program studi">
          <input
            name="name"
            className="cs-form-control"
            required
            maxLength={150}
          />
        </Field>
        <button className="cs-btn cs-btn-secondary">
          <Plus size={16} />
          Tambah prodi
        </button>
      </form>
      <GridTable
        columns={["Kode", "Program studi", "Tindakan"]}
        empty={!programs.length && "Belum ada program studi di fakultas ini."}
      >
        {programs.map((p) => (
          <tr key={p.id}>
            <td>{p.code}</td>
            <td>{p.name}</td>
            <td>
              <RowActions
                name={p.name}
                onRemove={async () => {
                  if (await confirmAction("Hapus program studi?", p.name))
                    await data.save(
                      (current) => ({
                        ...current,
                        programs: current.programs.filter(
                          (item) => item.id !== p.id,
                        ),
                      }),
                      "Program studi dihapus.",
                    );
                }}
              />
            </td>
          </tr>
        ))}
      </GridTable>
    </Panel>
  );
}

async function roomPhoto(file) {
  if (
    !["image/jpeg", "image/png", "image/webp"].includes(file.type) ||
    file.size > 2 * 1024 * 1024
  )
    throw Error("Pilih foto JPG, PNG, atau WebP maksimal 2 MB.");
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve(reader.result);
    reader.onerror = () => reject(Error("Foto tidak dapat dibaca."));
    reader.readAsDataURL(file);
  });
}

export function ResourceForm({ kind, account }) {
  const { id } = useParams();
  const data = useCatalog();
  const navigate = useNavigate();
  const [busy, setBusy] = useState(false);
  const { label, path } = resources[kind];
  const row = data[kind].find((r) => r.id === id);
  if (id && !row)
    return (
      <PageHeading title={label + " tidak ditemukan"}>
        <Link className="cs-link" to={path}>
          Kembali ke daftar
        </Link>
      </PageHeading>
    );
  const title = (id ? "Ubah " : "Tambah ") + label;
  async function submit(e) {
    e.preventDefault();
    if (busy) return;
    setBusy(true);
    const form = new FormData(e.currentTarget);
    const fields = Object.fromEntries(form);
    try {
      if (kind === "rooms") {
        fields.capacity = Number(fields.capacity);
        fields.facilities = form.getAll("facilities");
        fields.photo = fields.photo.size
          ? await roomPhoto(fields.photo)
          : fields.removePhoto
            ? ""
            : row?.photo || "";
        delete fields.removePhoto;
      }
      if (kind === "users") {
        if (fields.password !== fields.confirmation)
          throw Error("Konfirmasi kata sandi tidak cocok.");
        if (fields.password && !laravelMode) {
          fields.salt = crypto.randomUUID();
          fields.hash = await passwordHash(fields.password, fields.salt);
        }
        fields.active = id === account.id || !id || fields.active === "on";
        if (!laravelMode || !fields.password) delete fields.password;
        delete fields.confirmation;
      }
      const recordId = id || crypto.randomUUID();
      if (
        await data.save(
          (current) => saveRecord(current, kind, id, fields, recordId),
          label + " berhasil disimpan.",
        )
      )
        navigate(kind === "faculties" ? formPath(kind, recordId) : path);
    } catch (error) {
      notify(error.message, "error");
    } finally {
      setBusy(false);
    }
  }
  function input(name, text, props = {}) {
    return (
      <Field label={text}>
        <input
          name={name}
          className="cs-form-control"
          defaultValue={row?.[name] ?? ""}
          required
          maxLength={150}
          {...props}
        />
      </Field>
    );
  }
  const select = (name, text, choices, fallback = "") => (
    <Field label={text}>
      <select
        className="cs-form-control"
        name={name}
        defaultValue={row?.[name] ?? fallback}
        required
      >
        <option value="">Pilih {text.toLowerCase()}</option>
        {choices.map(([value, caption]) => (
          <option key={value} value={value}>
            {caption}
          </option>
        ))}
      </select>
    </Field>
  );
  return (
    <>
      <PageHeading title={title} />
      <div className="mg-editor space-y-5">
        <Panel
          title={"Informasi " + label.toLowerCase()}
          tools={
            <Link className="mg-back" to={path}>
              <ArrowLeft size={16} />
              Kembali
            </Link>
          }
        >
          <form className="mg-form" key={kind + (id || "")} onSubmit={submit}>
            <div className="mg-fields">
              {(kind === "rooms" || kind === "faculties") &&
                input("code", "Kode " + label.toLowerCase(), { maxLength: 30 })}
              {input("name", "Nama " + label.toLowerCase(), {
                maxLength: kind === "buildings" ? 100 : 150,
              })}
              {kind === "rooms" && (
                <>
                  {select(
                    "buildingId",
                    "Gedung",
                    data.buildings.map((b) => [b.id, b.name]),
                  )}
                  {select(
                    "facultyId",
                    "Fakultas",
                    data.faculties.map((f) => [f.id, f.name]),
                  )}
                  {select(
                    "type",
                    "Jenis ruangan",
                    Object.entries(roomTypeLabels),
                    "Laboratorium",
                  )}
                  {input("floor", "Lantai", { required: false, maxLength: 30 })}
                  {input("capacity", "Kapasitas", {
                    type: "number",
                    min: 1,
                    step: 1,
                  })}
                  {select(
                    "status",
                    "Status",
                    [
                      ["available", "Tersedia"],
                      ["maintenance", "Perawatan"],
                    ],
                    "available",
                  )}
                  <Field label="Deskripsi" optional>
                    <textarea
                      className="cs-form-control"
                      rows="3"
                      name="description"
                      defaultValue={row?.description}
                    />
                  </Field>
                  <div>
                    <Field label="Foto ruangan" optional>
                      <input
                        type="file"
                        name="photo"
                        className="cs-form-control"
                        accept="image/jpeg,image/png,image/webp"
                      />
                    </Field>
                    {row?.photo && (
                      <label>
                        <input name="removePhoto" type="checkbox" /> Hapus foto
                        saat ini
                      </label>
                    )}
                  </div>
                  <fieldset>
                    <legend className="cs-form-label">Fasilitas</legend>
                    <div className="mg-checks">
                      {["Komputer", "Proyektor", "AC"].map((f) => (
                        <label key={f}>
                          <input
                            type="checkbox"
                            name="facilities"
                            value={f}
                            defaultChecked={row?.facilities.includes(f)}
                          />
                          {f}
                        </label>
                      ))}
                    </div>
                  </fieldset>
                </>
              )}
              {kind === "users" && (
                <>
                  {input("email", "Email", { type: "email", maxLength: 255 })}
                  <Field label="Peran">
                    <select
                      className="cs-form-control"
                      name="role"
                      disabled={id === account.id}
                      defaultValue={row ? accountRole(row) : "admin"}
                    >
                      {Object.entries(accountRoleLabels).map(
                        ([value, label]) => (
                          <option key={value} value={value}>
                            {label}
                          </option>
                        ),
                      )}
                    </select>
                  </Field>
                  {input(
                    "password",
                    id ? "Kata sandi baru (opsional)" : "Kata sandi",
                    {
                      type: "password",
                      minLength: 8,
                      required: !id,
                      autoComplete: "new-password",
                    },
                  )}
                  {input("confirmation", "Konfirmasi kata sandi", {
                    type: "password",
                    required: !id,
                    autoComplete: "new-password",
                  })}
                  {id && (
                    <label className="mg-checks">
                      <input
                        type="checkbox"
                        name="active"
                        defaultChecked={row.active}
                        disabled={id === account.id}
                      />
                      Akun aktif
                    </label>
                  )}
                </>
              )}
            </div>
            <footer className="mg-form-footer">
              <Link to={path} className="cs-btn cs-btn-secondary">
                Batal
              </Link>
              <button disabled={busy} className="cs-btn cs-btn-primary">
                <Save size={16} />
                Simpan {label.toLowerCase()}
              </button>
            </footer>
          </form>
        </Panel>
        {kind === "faculties" && row && <Programs facultyId={id} />}
      </div>
    </>
  );
}
