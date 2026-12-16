import { hasRecurringSchedule } from "./campus.js";

export const accountRoleLabels = {
  superadmin: "Super Admin",
  admin: "Admin",
  mahasiswa: "Mahasiswa",
  dosen: "Dosen",
};

export function accountRole(account) {
  return Object.hasOwn(accountRoleLabels, account.role)
    ? account.role
    : account.id === "demo" ? "superadmin" : "mahasiswa";
}

export function isBorrower(account) {
  return ["mahasiswa", "dosen"].includes(accountRole(account));
}

export const resources = {
  buildings: {
    label: "Gedung",
    title: "Manajemen Gedung",
    path: "/buildings",
    columns: ["Nama gedung", "Lantai terpakai", "Ruangan", "Kapasitas"],
  },
  rooms: {
    label: "Ruangan",
    title: "Manajemen Ruangan",
    path: "/rooms/manage",
    columns: ["Ruangan", "Gedung", "Fakultas", "Kapasitas", "Status"],
  },
  faculties: {
    label: "Fakultas",
    title: "Manajemen Fakultas",
    path: "/admin/faculties",
    columns: ["Fakultas", "Program studi", "Ruangan"],
  },
  users: {
    label: "Pengguna",
    title: "Pengguna",
    path: "/admin/users",
    columns: ["Pengguna", "Peran", "Status"],
  },
};

export function saveRecord(
  data,
  kind,
  id,
  fields,
  newId = crypto.randomUUID(),
) {
  const rows = data[kind];
  const current = rows.find((row) => row.id === id);
  if (id && !current) throw Error("Data sudah dihapus. Muat ulang daftar.");
  const normalized = Object.fromEntries(
    Object.entries(fields).map(([key, value]) => [
      key,
      typeof value === "string" ? value.trim() : value,
    ]),
  );
  if (!normalized.name) throw Error("Nama wajib diisi.");
  const uniqueField = {
    buildings: "name",
    rooms: "code",
    faculties: "code",
    users: "email",
  }[kind];
  const value = normalized[uniqueField];
  if (!value) throw Error("Lengkapi kolom yang wajib diisi.");
  if (
    rows.some(
      (row) =>
        row.id !== id && row[uniqueField].toLowerCase() === value.toLowerCase(),
    )
  )
    throw Error("Nama, kode, atau email tersebut sudah digunakan.");
  if (kind === "rooms") {
    if (
      !data.buildings.some((b) => b.id === fields.buildingId) ||
      !data.faculties.some((f) => f.id === fields.facultyId)
    )
      throw Error("Pilih gedung dan fakultas yang terdaftar.");
    if (!Number.isSafeInteger(fields.capacity) || fields.capacity < 1)
      throw Error("Kapasitas minimal satu orang.");
  }
  const record = { ...current, ...normalized, id: id || newId };
  if (kind === "rooms" && !current) record.token = crypto.randomUUID();
  return {
    ...data,
    [kind]: current
      ? rows.map((row) => (row.id === id ? record : row))
      : [...rows, record],
  };
}

export function removeRecord(data, kind, id, bookings, operations) {
  if (kind === "buildings" && data.rooms.some((room) => room.buildingId === id))
    throw Error(
      "Gedung masih memiliki ruangan. Pindahkan ruangannya terlebih dahulu.",
    );
  if (
    kind === "faculties" &&
    [...data.rooms, ...data.programs].some((item) => item.facultyId === id)
  )
    throw Error("Fakultas masih memiliki ruangan atau program studi.");
  if (kind === "rooms") {
    const references = [
      ...bookings,
      ...data.schedules.filter((s) => s.state !== "deleted"),
      ...operations.visits,
      ...operations.readings,
      ...operations.pcs,
      ...operations.tickets,
    ];
    if (hasRecurringSchedule(id))
      throw Error("Ruangan masih memiliki jadwal akademik berulang.");
    if (references.some((row) => row.roomId === id))
      throw Error(
        "Ruangan masih memiliki jadwal, peminjaman, atau riwayat operasional.",
      );
  }
  return { ...data, [kind]: data[kind].filter((row) => row.id !== id) };
}

export async function passwordHash(password, salt) {
  const enc = new TextEncoder();
  const key = await crypto.subtle.importKey(
    "raw",
    enc.encode(password),
    "PBKDF2",
    false,
    ["deriveBits"],
  );
  const hash = await crypto.subtle.deriveBits(
    {
      name: "PBKDF2",
      salt: enc.encode(salt),
      iterations: 210000,
      hash: "SHA-256",
    },
    key,
    256,
  );
  return Array.from(new Uint8Array(hash), (n) =>
    n.toString(16).padStart(2, "0"),
  ).join("");
}

export function ownsBooking(booking, account) {
  return booking.requesterId
    ? booking.requesterId === account.id
    : account.id === "demo" &&
        (!booking.requester || booking.requester === "Super Admin");
}
