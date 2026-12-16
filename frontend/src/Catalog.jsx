import { createContext, useContext, useEffect, useState } from "react";
import { rooms as seedRooms } from "./campus";
import { notify } from "./alerts";

const key = "campus-space.catalog.v1";
const Context = createContext(null);
const roomCatalogVersion = 4;
const seedBuildings = [
  { id: "tult", name: "Telkom University Landmark Tower (TULT)" },
  { id: "ku2", name: "Grha Wiyata Cacuk Sudarijanto B (KU2)" },
  { id: "manuf", name: "Gedung Mangudu (Gd. Manuf)" },
];
const retiredDemoIds = new Set([
  "TULT-0914",
  "TULT-1005",
  "TULT-1007",
  "TULT-1019",
  "TULT-1106",
  "TULT-1112",
  "TULT-1113",
  "TULT-1114",
]);

const newRoom = (room) => ({
  ...room,
  facultyId: "fri",
  token: crypto.randomUUID(),
});
const normalizedLabel = (value) =>
  (value ?? "").toLowerCase().replace(/[^a-z0-9]/g, "");

function upgradeRoomCatalog(data) {
  if (data.roomCatalogVersion >= roomCatalogVersion) return data;
  if (data.roomCatalogVersion >= 2) {
    const additions = data.roomCatalogVersion === 2
      ? ["MANUF-WAREHOUSE", "TULT-0820"]
      : ["TULT-0820"];
    const missing = seedRooms.filter(seed =>
      additions.includes(seed.id) && !data.rooms.some(room => room.id === seed.id)
    );
    return { ...data, roomCatalogVersion, rooms: [...data.rooms, ...missing.map(newRoom)] };
  }
  const buildings = [...data.buildings];
  for (const building of seedBuildings) {
    if (!buildings.some(({ id }) => id === building.id))
      buildings.push(building);
  }
  const archivedRooms = [...(data.archivedRooms ?? [])];
  const remaining = data.rooms.filter((room) => {
    const name = normalizedLabel(room.name);
    const code = normalizedLabel(room.code);
    const excluded =
      name === "elogb" || code === "elogb" || (name === "elog" && code === "b");
    if (!excluded && !retiredDemoIds.has(room.id)) return true;
    archivedRooms.push({ ...room, archived: true });
    return false;
  });
  const rooms = seedRooms.map((seed) => {
    const index = remaining.findIndex(
      (room) =>
        room.id === seed.id ||
        room.code?.toUpperCase() === seed.code.toUpperCase(),
    );
    if (index === -1) return newRoom(seed);
    const [previous] = remaining.splice(index, 1);
    const facilities = new Set([
      ...(previous.facilities ?? []),
      ...seed.facilities,
    ]);
    const facilityCounts = {
      ...previous.facilityCounts,
      ...seed.facilityCounts,
    };
    if (!seed.facilityCounts.Komputer) {
      facilities.delete("Komputer");
      delete facilityCounts.Komputer;
    }
    return {
      ...previous,
      ...seed,
      id: previous.id,
      status: previous.status ?? seed.status,
      facilities: [...facilities],
      facilityCounts,
    };
  });
  return {
    ...data,
    roomCatalogVersion,
    buildings,
    rooms: [...rooms, ...remaining],
    archivedRooms,
  };
}

function initial() {
  return {
    roomCatalogVersion,
    buildings: seedBuildings,
    faculties: [
      { id: "fri", code: "FRI", name: "Fakultas Rekayasa Industri" },
      { id: "fif", code: "FIF", name: "Fakultas Informatika" },
      { id: "fte", code: "FTE", name: "Fakultas Teknik Elektro" },
    ],
    rooms: seedRooms.map(newRoom),
    archivedRooms: [],
    programs: [],
    schedules: [],
    users: [
      {
        id: "demo",
        name: "Super Admin",
        role: "superadmin",
        email: "superadmin@campus.test",
        active: true,
      },
    ],
  };
}

const demoHashes = {
  "admin": "ff31a61b85ed31b5b38cd594607e000c4db55189248e14f06acd1cbb106ea72c",
  "mahasiswa": "1df2394a7a6549c7a3d1190d260ebc32b89f99e85b39c038d780c989de89990b",
  "dosen": "eff0da480490cd38b36ef8e07e7dfcb3cf438cfba1afe592584663843e28e543"
};

function addRoleAccounts(data) {
  if (data.roleAccountsVersion === 1) return data;
  const users = [...data.users];
  for (const [role, hash] of Object.entries(demoHashes)) {
    const email = role + "@campus.test";
    const id = "demo-" + role;
    if (users.some(user => user.id === id || user.email.toLowerCase() === email)) continue;
    users.push({ id, email, name: role[0].toUpperCase() + role.slice(1) + " Demo",
      role, active: true, salt: "campus-demo-" + role, hash });
  }
  return { ...data, users, roleAccountsVersion: 1 };
}

function read() {
  const raw = localStorage.getItem(key);
  const previous = raw ? JSON.parse(raw) : null;
  const data = addRoleAccounts(previous ? upgradeRoomCatalog(previous) : initial());
  if (data !== previous) localStorage.setItem(key, JSON.stringify(data));
  return data;
}

export function CatalogProvider({ children }) {
  const [data, setData] = useState(read);
  useEffect(() => {
    const sync = (event) => {
      if (!event.key || event.key === key) setData(read());
    };
    window.addEventListener("storage", sync);
    return () => window.removeEventListener("storage", sync);
  }, []);

  async function save(transform, message) {
    try {
      const apply = () => {
        const next = transform(read());
        localStorage.setItem(key, JSON.stringify(next));
        setData(next);
      };
      if (navigator.locks) await navigator.locks.request(key, apply);
      else apply();
      if (message) notify(message);
      return true;
    } catch (error) {
      notify(
        error.name === "QuotaExceededError"
          ? "Penyimpanan penuh. Coba foto dengan ukuran lebih kecil."
          : error.message,
        "error",
      );
      return false;
    }
  }
  return (
    <Context.Provider
      value={{
        ...data,
        knownRooms: [...data.rooms, ...(data.archivedRooms ?? [])],
        save,
      }}
    >
      {children}
    </Context.Provider>
  );
}
export const useCatalog = () => useContext(Context);
