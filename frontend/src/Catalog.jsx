import { createContext, useContext, useEffect, useState } from "react";
import { rooms as seedRooms } from "./campus";
import { notify } from "./alerts";
import { addRoleAccounts } from "./roleAccounts.js";

const key = "campus-space.catalog.v1";
import { api, laravelMode } from "./serverApi.js";
const Context = createContext(null);
const emptyCatalog = { rooms:[], archivedRooms:[], buildings:[], faculties:[], programs:[], schedules:[], users:[], tickets:[] };

function catalogChanges(current, next) {
  const changes = [];
  for (const kind of Object.keys(emptyCatalog)) {
    if (current[kind] === next[kind]) continue;
    const before = new Map(current[kind].map(row => [row.id, row]));
    const after = new Map(next[kind].map(row => [row.id, row]));
    for (const id of new Set([...before.keys(), ...after.keys()])) {
      if (before.get(id) !== after.get(id)) {
        changes.push({kind, before:before.get(id) ?? null, after:after.get(id) ?? null});
      }
    }
  }
  return changes;
}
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

function read() {
  const raw = localStorage.getItem(key);
  const previous = raw ? JSON.parse(raw) : null;
  const data = addRoleAccounts(previous ? upgradeRoomCatalog(previous) : initial());
  if (data !== previous) localStorage.setItem(key, JSON.stringify(data));
  return data;
}

export function CatalogProvider({ children }) {
  const [data, setData] = useState(() => laravelMode ? emptyCatalog : read());
  useEffect(() => {
    if (laravelMode) return;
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
      if (laravelMode) {
        const changes = catalogChanges(data,transform(data));
        if (changes.length) {
          const result = await api("catalog",{changes});
          setData({...emptyCatalog,...result.catalog});
        }
      } else if (navigator.locks) await navigator.locks.request(key, apply);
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
        replaceCatalog: catalog => setData({...emptyCatalog,...catalog}),
        save,
      }}
    >
      {children}
    </Context.Provider>
  );
}
export const useCatalog = () => useContext(Context);
