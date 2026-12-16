import { lazy, StrictMode, Suspense, useEffect, useState } from "react";
import { createRoot } from "react-dom/client";
import {
  BrowserRouter,
  Link,
  Navigate,
  Route,
  Routes,
  useLocation,
  useNavigate,
  useParams,
  useSearchParams,
} from "react-router-dom";
import {
  Check,
  X,
  Plus,
  ClipboardList,
  Clock3,
  CircleCheck,
  XCircle,
  Pencil,
  Search,
} from "lucide-react";
import {
  checkBooking,
  campusZone,
  dateKey,
  displayDate,
  statusLabels,
  roomTypeLabel,
} from "./campus.js";
import { Layout, Login, PageHeading } from "./Layout";
import { RoomCatalog, RoomDetails } from "./Rooms";
import { BookingAvailability } from "./BookingAvailability";
import { FacilityReports } from "./FacilityReports";
import { Scan } from "./Scan";
import { useOperations } from "./Operations.jsx";
import { ApprovalActions, ApprovalPengajuan } from "./ApprovalPengajuan.jsx";
import { CatalogProvider, useCatalog } from "./Catalog";
import { ResourceList, ResourceForm } from "./Management.jsx";
import { ScheduleForm } from "./AcademicSchedule";
import { AdminDashboard, UtilizationReport } from "./Dashboards";
import { Access, RoomQR, ParticipantQR } from "./RoomQR";
import { Profile } from "./Profile";
import { BorrowerDashboard } from "./BorrowerDashboard";
import { isBorrowerPage, isSuperAdminPage } from "./navigation";
import {
  accountRole,
  isBorrower,
  ownsBooking,
  passwordHash,
  resources,
} from "./management";
import { confirmAction, notify } from "./alerts";
import { evidenceLabels, localTime } from "./operations";
import { Metrics } from "./ManagementUI";
import { storeBookingLetter, readBookingLetter, removeBookingLetter } from "./bookingDocuments.js";
import { DataTable } from "./DataTable";
import { findLoginAccount } from "./roleAccounts.js";
import { api, appUrl, laravelMode, routerBase, serverMode } from "./serverApi.js";
import "./styles.css";

const BookingRoom = lazy(() => import("./BookingRoom"));

const storageKey = "campus-space.bookings.v1";
function loadBookings() {
  try {
    const stored = JSON.parse(localStorage.getItem(storageKey));
    if (Array.isArray(stored)) {
      const demoTitles = new Map([
        ["CS-0101", "Diskusi metode penelitian"],
        ["CS-0102", "Latihan presentasi seminar"],
        ["CS-0103", "Kerja kelompok tugas besar PAD"],
      ]);
      return stored.filter(item => item.editedAt || !demoTitles.has(item.id) || demoTitles.get(item.id) !== item.title);
    }
  } catch {
    // A demo can still run when browser storage is unavailable.
  }
  return [];
}

function App() {
  const catalog = useCatalog();
  const ops = useOperations(catalog);
  const sessionKey = "cs-superadmin-demo-v1";
  const [session, setSession] = useState(
    () =>
      sessionStorage.getItem(sessionKey) || localStorage.getItem(sessionKey),
  );
  const [remoteUser, setRemoteUser] = useState(null);
  const [loading, setLoading] = useState(serverMode);
  const [serviceError, setServiceError] = useState("");
  const localAccount = catalog.users.find(
    (u) => u.id === (session === "1" ? "demo" : session) && u.active,
  );
  const profile = remoteUser && catalog.users.find(u => u.id === remoteUser.id);
  const account = !serverMode ? localAccount : remoteUser && (
    laravelMode ? profile ?? remoteUser : { ...profile, ...remoteUser }
  );
  const [bookings, setBookings] = useState(() => serverMode ? [] : loadBookings());
  const needsDoorLog = serverMode && bookings.some(b => b.checkIns?.some(v =>
    v.scanRef && ["waiting","unknown"].includes(v.doorEvidence)));
  useEffect(() => {
    if (!needsDoorLog) return;
    let closed = false, timer;
    async function syncEvidence() {
      try {
        const data = await api("session");
        if (closed) return;
        const evidence = new Map(data.bookings.flatMap(b => (b.checkIns || [])
          .filter(v => v.scanRef).map(v => [v.scanRef, v])));
        setBookings(current => current.map(b => !b.checkIns ? b : { ...b,
          checkIns: b.checkIns.map(v => {
            const entry = evidence.get(v.scanRef);
            return entry && entry.checkedOutAt === v.checkedOutAt
              ? { ...v, doorEvidence:entry.doorEvidence, handleOpenedAt:entry.handleOpenedAt } : v;
          }),
        }));
      } catch { /* Keep the last observation until the log can be read again. */ }
      finally { if (!closed) timer = setTimeout(syncEvidence,15000); }
    }
    timer = setTimeout(syncEvidence,5500);
    return () => { closed = true; clearTimeout(timer); };
  }, [needsDoorLog, remoteUser?.id]);
  async function refreshSession() {
    const data = await api("session");
    if (laravelMode) catalog.replaceCatalog(data.catalog);
    setRemoteUser(data.user);
    setBookings(data.bookings);
  }
  const location = useLocation();
  const calendarPage = ["/jadwal", "/schedules", "/booking-ruangan", "/dashboard/admin", "/dashboard/utilization"].includes(location.pathname)
    ? location.pathname : "";
  useEffect(() => {
    if (serverMode) {
      const controller = new AbortController();
      let busy = false;
      const refresh = async () => {
        if (busy) return;
        busy = true;
        try {
          const data = await api("session", undefined, { signal:controller.signal });
          if (laravelMode) catalog.replaceCatalog(data.catalog);
          setRemoteUser(data.user);
          setBookings(data.bookings);
          setServiceError("");
        } catch (err) {
          if (controller.signal.aborted) return;
          if (err.status === 401) {
            if (laravelMode) catalog.replaceCatalog(null);
            setRemoteUser(null); setBookings([]); setServiceError("");
          }
          else setServiceError(err.message);
        } finally {
          busy = false;
          if (!controller.signal.aborted) setLoading(false);
        }
      };
      refresh();
      const timer = calendarPage && setInterval(() => { if (!document.hidden) refresh(); },30000);
      window.addEventListener("focus", refresh);
      return () => { controller.abort(); clearInterval(timer); window.removeEventListener("focus", refresh); };
    }
    const sync = (e) => {
      if (!e.key || e.key === storageKey) setBookings(loadBookings());
    };
    window.addEventListener("storage", sync);
    return () => window.removeEventListener("storage", sync);
  }, [calendarPage]);
  async function updateBookings(items, message) {
    try {
      if (serverMode) {
        const previous = new Map(bookings.map(b => [b.id,b]));
        const item = items.find(b => b !== previous.get(b.id));
        const before = item ? previous.get(item.id) : bookings.find(b => !items.some(next => next.id === b.id));
        if (!item && !before) return true;
        const result = await api("bookings", { id:item?.id ?? before.id, item, version:before?.version ?? 0 });
        setBookings(result.bookings);
        if (message) notify(message);
        return true;
      }
      const write = () => {
        const stored = localStorage.getItem(storageKey);
        if (
          stored &&
          JSON.stringify(loadBookings()) !== JSON.stringify(bookings)
        ) {
          setBookings(loadBookings());
          throw Error(
            "Daftar peminjaman telah berubah. Periksa kembali sebelum menyimpan.",
          );
        }
        localStorage.setItem(storageKey, JSON.stringify(items));
        setBookings(items);
      };
      if (navigator.locks) await navigator.locks.request(storageKey, write);
      else write();
      if (message) notify(message);
      return true;
    } catch (error) {
      if (serverMode && error.status === 409) await refreshSession().catch(() => {});
      notify(
        error.name === "Error"
          ? error.message
          : "Perubahan gagal disimpan di browser.",
        "error",
      );
      return false;
    }
  }
  if (loading || serviceError) return <main className="cs-card cs-card-body" aria-live="polite">{serviceError || "Memuat sesi Campus Space…"} {serviceError && <button onClick={() => window.location.reload()}>Coba lagi</button>}</main>;
  if (!account) {
    if (location.pathname !== "/login")
      return (
        <Navigate
          replace
          to="/login"
          state={{ from: location.pathname + location.search }}
        />
      );
    return (
      <Login
        onLogin={async (remember, username, password) => {
          if (serverMode) {
            try { await api("login",{ username,password,remember }); await refreshSession(); }
            catch (error) { notify(error.message,"error"); }
            return;
          }
          const user = findLoginAccount(catalog.users, username);
          const valid =
            user &&
            (user.hash
              ? (await passwordHash(password, user.salt)) === user.hash
              : user.id === "demo" && password === "campus-demo");
          if (!valid)
            return notify("Akun tidak aktif atau data login salah.", "error");
          localStorage.removeItem(sessionKey);
          sessionStorage.removeItem(sessionKey);
          (remember ? localStorage : sessionStorage).setItem(
            sessionKey,
            user.id,
          );
          setSession(user.id);
        }}
      />
    );
  }
  const pathname = location.pathname.toLowerCase().replace(/\/+$/, "");
  if (
    isBorrower(account) &&
    pathname !== "/login" &&
    !isBorrowerPage(pathname)
  ) {
    return <Navigate replace to="/dashboard/peminjam" />;
  }
  if (accountRole(account) === "admin" && isSuperAdminPage(pathname)) {
    return <Navigate replace to="/dashboard/admin" />;
  }
  return (
    <Layout
      bookings={bookings}
      account={account}
      onLogout={async () => {
        if (serverMode) {
          try { await api("logout",{}); } catch (error) { notify(error.message,"error"); return; }
        }
        sessionStorage.removeItem("cs-superadmin-demo-v1");
        localStorage.removeItem("cs-superadmin-demo-v1");
        window.location.replace(appUrl("/login"));
      }}
    >
      <Routes>
        <Route index element={<Navigate replace to="/dashboard" />} />
        <Route
          path="login"
          element={
            <Navigate replace to={location.state?.from || "/dashboard"} />
          }
        />
        <Route path="dashboard" element={<Navigate replace to="/dashboard/admin" />} />
        {["scan", "scan/:token", "kampusku"].map((path) => (
          <Route
            key={path}
            path={path}
            element={
              <Scan
                key={path}
                kampusku={path === "kampusku"}
                bookings={bookings}
                account={account}
                onChange={updateBookings}
                onServerScan={async payload => {
                  const result = await api("scan",payload);
                  setBookings(result.bookings);
                }}
              />
            }
          />
        ))}
        <Route
          path="admin/approval-pengajuan"
          element={<ApprovalPengajuan bookings={bookings} onBookings={updateBookings} slaHours={ops.data.slaHours} />}
        />
        <Route
          path="dashboard/admin"
          element={<AdminDashboard bookings={bookings} title="Dashboard" />}
        />
        <Route
          path="dashboard/peminjam"
          element={
            <BorrowerDashboard
              now={ops.now}
              bookings={bookings.filter((b) => ownsBooking(b, account))}
            />
          }
        />
        <Route
          path="dashboard/utilization"
          element={<UtilizationReport ops={ops} bookings={bookings} />}
        />
        {Object.entries(resources).map(([kind, resource]) => {
          const base = kind === "rooms" ? "/rooms" : resource.path;
          return [
            <Route
              key={kind}
              path={resource.path}
              element={
                <ResourceList
                  key={kind}
                  kind={kind}
                  bookings={bookings}
                  ops={ops}
                />
              }
            />,
            ...["create", ":id/edit"].map((suffix) => (
              <Route
                key={base + suffix}
                path={base + "/" + suffix}
                element={
                  <ResourceForm
                    key={location.pathname}
                    kind={kind}
                    account={account}
                  />
                }
              />
            )),
          ];
        })}
        <Route path="rooms/qr-codes" element={<RoomQR />} />
        <Route path="admin/rbac" element={<Access />} />
        <Route
          path="schedules/create"
          element={<ScheduleForm bookings={bookings} />}
        />
        <Route
          path="schedules/:id/edit"
          element={<ScheduleForm bookings={bookings} />}
        />
        <Route
          path="profil"
          element={<Profile key={account.id} account={account} />}
        />
        <Route
          path="booking-ruangan"
          element={
            <Suspense fallback={null}>
              <BookingRoom bookings={bookings} now={ops.now} />
            </Suspense>
          }
        />
        <Route
          path="booking-studio"
          element={
            <Navigate replace to="/booking-ruangan?type=Studio" />
          }
        />
        <Route path="aduan-fasilitas" element={<FacilityReports ops={ops} account={account} />} />
        <Route
          path="riwayat-booking"
          element={
            <BookingList
              account={account}
              mine
              history
              bookings={bookings.filter((b) => ownsBooking(b, account))}
            />
          }
        />
        <Route
          path="riwayat-booking/:id"
          element={<BookingDetails account={account} bookings={bookings} onChange={updateBookings} history />}
        />
        <Route
          path="bookings/mine"
          element={
            <BookingList
              account={account}
              mine
              bookings={bookings.filter((b) => ownsBooking(b, account))}
            />
          }
        />
        <Route
          path="rooms"
          element={<RoomCatalog bookings={bookings} ops={ops} />}
        />
        <Route
          path="rooms/:roomId"
          element={<RoomDetails bookings={bookings} ops={ops} />}
        />
        <Route
          path="bookings"
          element={<BookingList account={account} bookings={bookings} />}
        />
        <Route
          path="bookings/create"
          element={
            <BookingForm
              account={account}
              slaHours={ops.data.slaHours}
              bookings={bookings}
              onChange={updateBookings}
            />
          }
        />
        <Route
          path="bookings/:id"
          element={
            <BookingDetails
              slaHours={ops.data.slaHours}
              account={account}
              bookings={bookings}
              onChange={updateBookings}
            />
          }
        />
        <Route
          path="bookings/:id/edit"
          element={
            <BookingForm
              account={account}
              bookings={bookings}
              onChange={updateBookings}
              slaHours={ops.data.slaHours}
            />
          }
        />
        <Route
          path="ruangan"
          element={<RoomCatalog bookings={bookings} ops={ops} />}
        />
        <Route
          path="ruangan/:roomId"
          element={<RoomDetails bookings={bookings} ops={ops} />}
        />
        {["jadwal", "schedules"].map(path => (
          <Route key={path} path={path} element={
            <Suspense fallback={null}><BookingRoom bookings={bookings} now={ops.now} readOnly /></Suspense>
          } />
        ))}
        <Route
          path="peminjaman"
          element={<BookingList account={account} bookings={bookings} />}
        />
        <Route
          path="peminjaman/baru"
          element={
            <BookingForm
              account={account}
              slaHours={ops.data.slaHours}
              bookings={bookings}
              onChange={updateBookings}
            />
          }
        />
        <Route
          path="peminjaman/:id"
          element={
            <BookingDetails
              slaHours={ops.data.slaHours}
              account={account}
              bookings={bookings}
              onChange={updateBookings}
            />
          }
        />
        <Route
          path="peminjaman/:id/edit"
          element={
            <BookingForm
              account={account}
              slaHours={ops.data.slaHours}
              bookings={bookings}
              onChange={updateBookings}
            />
          }
        />
        <Route path="*" element={<Missing />} />
      </Routes>
    </Layout>
  );
}
function Status({ status }) {
  return (
    <span className="cs-badge" data-status={status}>
      {statusLabels[status] || status}
    </span>
  );
}
const submissionDate = new Intl.DateTimeFormat("id-ID", {
  timeZone: campusZone, day: "numeric", month: "long", year: "numeric",
});
const submissionTime = new Intl.DateTimeFormat("id-ID", {
  timeZone: campusZone, hour: "2-digit", minute: "2-digit",
});

function formatSubmission(timestamp) {
  return timestamp == null ? "—" : submissionDate.format(timestamp) + ", " + submissionTime.format(timestamp);
}

function BookingList({ bookings, mine = false, history = false, account }) {
  const { knownRooms: rooms } = useCatalog();
  const [params, setParams] = useSearchParams();
  const status = params.get("status") || "";
  const entries = bookings;
  const count = (key) => entries.filter((b) => b.status === key).length;
  const base = history
    ? "/riwayat-booking"
    : mine
      ? "/bookings/mine"
      : "/peminjaman";
  const room = (b) => rooms.find((r) => r.id === b.roomId);
  const historyColumns = [
    { title: "Diajukan", value: (b) => b.submittedAt || 0 },
    { title: "Keperluan", sortable: false, value: (b) => b.title },
    { title: "Ruangan", sortable: false, value: (b) => room(b)?.name ?? b.roomId },
    { title: "Jenis Ruangan", sortable: false, value: (b) => roomTypeLabel(room(b)?.type) ?? "—" },
    { title: "Mulai", sortable: false, value: (b) => b.date + " " + b.start },
    { title: "Selesai", sortable: false, value: (b) => (b.endDate || b.date) + " " + b.end },
    { title: "Status", value: (b) => statusLabels[b.status] },
    { title: "Aksi" },
  ];
  const columns = [
    {
      title: "Ruangan",
      value: (b) => (room(b)?.name || "") + " " + (room(b)?.code || b.roomId),
    },
    { title: "Keperluan", value: (b) => b.title + " " + b.id },
    ...(!mine
      ? [{ title: "Pemohon", value: (b) => b.requester || "Pemohon lama" }]
      : []),
    { title: "Waktu", value: (b) => b.date + " " + b.start },
    { title: "Status", value: (b) => statusLabels[b.status] },
    { title: "Tindakan" },
  ];
  return (
    <>
      <PageHeading
        title={
          history ? "Riwayat Booking" : mine ? "Peminjaman Saya" : "Peminjaman"
        }
      />
      <div className="space-y-5">
        <Metrics
          items={[
            [ClipboardList, "Total pengajuan", entries.length, "brand", base],
            [
              Clock3,
              "Menunggu persetujuan",
              count("pending"),
              "amber",
              base + "?status=pending",
            ],
            [
              CircleCheck,
              "Disetujui",
              count("approved"),
              "green",
              base + "?status=approved",
            ],
            [
              XCircle,
              "Ditolak",
              count("rejected"),
              "red",
              base + "?status=rejected",
            ],
          ]}
        />
        <DataTable
          key={base}
          detailedPagination={history}
          rows={entries.filter((b) => !status || b.status === status)}
          columns={history ? historyColumns : columns}
          filterKey={status}
          searchLabel="Cari peminjaman"
          empty={
            status
              ? "Tidak ada pengajuan dengan status ini."
              : "Belum ada pengajuan peminjaman."
          }
          filters={!history && (
            <select
              className="list-filter"
              aria-label="Filter status"
              value={status}
              onChange={(e) =>
                setParams(e.target.value ? { status: e.target.value } : {})
              }
            >
              <option value="">Semua status</option>
              {Object.keys(statusLabels).map((key) => (
                <option key={key} value={key}>
                  {statusLabels[key]}
                </option>
              ))}
            </select>
          )}
          action={
            <Link className="cs-btn cs-btn-primary" to="/peminjaman/baru">
              <Plus size={16} />
              Ajukan Peminjaman
            </Link>
          }
          renderRow={(b) => history ? (
            <tr key={b.id}>
              <td data-label="Diajukan">{formatSubmission(b.submittedAt)}</td>
              <td data-label="Keperluan">{b.title}</td>
              <td data-label="Ruangan">{room(b)?.name ?? b.roomId}</td>
              <td data-label="Jenis Ruangan">{roomTypeLabel(room(b)?.type) ?? "—"}</td>
              <td data-label="Mulai">{displayDate(b.date)}<small className="block text-ink-muted">{b.start} WIB</small></td>
              <td data-label="Selesai">{displayDate(b.endDate || b.date)}<small className="block text-ink-muted">{b.end} WIB</small></td>
              <td data-label="Status"><span className="booking-history-status" data-status={b.status}>{b.status === "revision" ? "Perlu Revisi" : statusLabels[b.status] ?? b.status}</span></td>
              <td data-label="Aksi"><Link className="cs-btn cs-btn-secondary cs-btn-sm" to={base + "/" + b.id}><Search size={15} aria-hidden="true" />Detail</Link></td>
            </tr>
          ) : (
            <tr key={b.id}>
              <td>
                <div className="mg-identity">
                  <div>
                    <Link to={"/peminjaman/" + b.id}>{room(b)?.name ?? b.roomId}</Link>
                    <small>{room(b)?.code || b.roomId}</small>
                  </div>
                </div>
              </td>
              <td data-label="Keperluan">
                <Link className="cs-link" to={"/peminjaman/" + b.id}>
                  {b.title}
                </Link>
              </td>
              {!mine && (
                <td data-label="Pemohon">{b.requester || "Pemohon lama"}</td>
              )}
              <td data-label="Waktu">
                <div>
                  {displayDate(b.date)}
                  <small className="block text-ink-muted">
                    {b.start}–{b.end} WIB
                  </small>
                </div>
              </td>
              <td data-label="Status">
                <Status status={b.status} />
              </td>
              <td>
                <div className="mg-actions">
                  <Link
                    className="cs-btn cs-btn-secondary cs-btn-sm"
                    to={"/peminjaman/" + b.id}
                  >
                    Detail
                  </Link>
                  {b.status === "pending" && ownsBooking(b, account) && (
                    <Link
                      className="mg-icon-btn"
                      aria-label={"Ubah " + b.title}
                      title="Ubah peminjaman"
                      to={"/peminjaman/" + b.id + "/edit"}
                    >
                      <Pencil size={15} />
                    </Link>
                  )}
                </div>
              </td>
            </tr>
          )}
        />
      </div>
    </>
  );
}
function BackLink({ to, children }) {
  return (
    <Link className="cs-btn cs-btn-secondary" to={to}>
      {children}
    </Link>
  );
}
const documentTypes = ["application/pdf", "image/jpeg", "image/png"];
const practicumLabs = ["ENSYSE", "APK&E", "PROSMAN", "PDEV", "SIMBI", "SIPO", "SISPROMASI", "TEKMI", "PFT", "GTX"];
const practicumProgram = "S1 Teknik Industri";

async function openBookingDocument(doc, download = false) {
  const url = doc.key ? await readBookingLetter(doc.key).then(blob => blob && URL.createObjectURL(blob)) : doc.data;
  if (!url) throw new Error("Dokumen tidak tersedia di browser ini.");
  const link = document.createElement("a");
  link.href = url;
  link.target = "_blank";
  link.rel = "noopener noreferrer";
  if (download) link.download = doc.name;
  link.click();
  if (!doc.key) return;
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

function readBookingDocument(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.onload = () => resolve({ name: file.name, data: reader.result });
    reader.onerror = reject;
    reader.readAsDataURL(file);
  });
}

function BookingForm({ bookings, onChange, slaHours, account }) {
  const { rooms, schedules } = useCatalog();
  const { id } = useParams();
  const [params] = useSearchParams();
  const navigate = useNavigate();
  const existing = bookings.find((item) => item.id === id);
  const borrower = isBorrower(account);
  const [fileNames, setFileNames] = useState([]);
  const [saving, setSaving] = useState(false);
  const [values, setValues] = useState(
    () =>
      existing ?? {
        roomId: params.get("ruang") ?? "",
        title: "",
        date: params.get("date") || dateKey(),
        start: params.get("start") ?? "",
        end: params.get("end") ?? "",
        participants: "",
      },
  );
  const mode = id ? null : params.get("mode");
  const title = id
    ? "Ubah Peminjaman"
    : mode === "studio"
      ? "Pesan Studio"
      : mode === "room"
      ? "Booking Ruangan"
      : "Ajukan Peminjaman";
  const backTo = mode === "studio"
    ? "/booking-studio"
    : mode === "room"
      ? "/booking-ruangan"
      : borrower ? "/riwayat-booking" : "/peminjaman";
  const roomOptions = mode === "studio" ? rooms.filter(room => room.type === "Studio") : rooms;
  const room = roomOptions.find((item) => item.id === values.roomId);
  const practicumChoice = typeof values.practicum === "boolean"
    ? (values.practicum ? "yes" : "no")
    : values.practicum;
  const contactChoice = values.contactChoice ?? (existing ? "other" : "");
  const profileId = account.nim?.trim() ?? "";
  const profilePhone = account.phone?.replace(/[\s()-]/g, "") ?? "";
  const profileContact = contactChoice === "account" ? {
    contactId: /^[0-9]+$/.test(profileId) ? profileId : "",
    contactName: account.name?.trim(),
    contactPhone: /^\+?\d{8,15}$/.test(profilePhone) ? profilePhone : "",
  } : {};
  const contactValue = (field) => profileContact[field] || values[field] || "";
  const setField = (name) => (event) =>
    setValues(old => ({ ...old, [name]: event.target.value }));
  if (id && (!["pending", "revision"].includes(existing?.status) || !ownsBooking(existing, account)))
    return <Missing />;

  async function submit(event) {
    event.preventDefault();
    if (saving) return;
    const files = [...event.currentTarget.elements.documents.files];
    const draft = {
      ...values,
      endDate: values.endDate || values.date,
      title: values.title.trim(),
      participants: Number(values.participants),
    };
    if (borrower) {
      draft.contactId = contactValue("contactId").trim();
      draft.contactName = contactValue("contactName").trim();
      draft.contactPhone = contactValue("contactPhone").trim();
      draft.practicum = practicumChoice === "yes";
      draft.practicumProgram = draft.practicum ? values.practicumProgram : undefined;
      draft.practicumLab = draft.practicum ? values.practicumLab : undefined;
      if (!/^[0-9]+$/.test(draft.contactId) || !draft.contactName || !/^\+?\d{8,15}$/.test(draft.contactPhone)) {
        notify("Lengkapi NIM/NIP, nama lengkap, dan nomor WhatsApp aktif.", "error");
        return;
      }
      if (draft.practicum && (draft.practicumProgram !== practicumProgram || !practicumLabs.includes(draft.practicumLab))) {
        notify("Pilih program studi dan laboratorium praktikum.", "error");
        return;
      }
    }
    const failure = checkBooking(draft, room, bookings, new Date(), schedules);
    if (failure) {
      notify(failure, "error");
      return;
    }
    const previousDocuments = existing?.documents ?? [];
    if (borrower && (files.length > 1 || (!files.length && !previousDocuments.some(doc => doc.key || doc.data?.startsWith("data:application/pdf;"))))) {
      notify("Unggah satu surat peminjaman dalam format PDF.", "error");
      return;
    }
    if (borrower && files.length && (files[0].size > 10 * 1024 * 1024 || !files[0].name.toLowerCase().endsWith(".pdf"))) {
      notify("Pilih satu file PDF dengan ukuran maksimal 10 MB.", "error");
      return;
    }
    if (!borrower && (files.length > 5 || files.some(file => !documentTypes.includes(file.type)) ||
        files.reduce((total, file) => total + file.size, 0) > 1024 * 1024)) {
      notify("Pilih hingga 5 dokumen PDF, JPG, atau PNG dengan ukuran total maksimal 1 MB.", "error");
      return;
    }
    setSaving(true);
    let documents = previousDocuments;
    if (files.length) {
      try {
        documents = serverMode ? await Promise.all(files.map(file => api("documents?name=" + encodeURIComponent(file.name), undefined, { method:"POST", body:file })))
          : borrower ? [await storeBookingLetter(files[0])] : await Promise.all(files.map(readBookingDocument));
      } catch (error) {
        setSaving(false);
        notify(error.message || "Dokumen tidak dapat disimpan di browser ini.", "error");
        return;
      }
    }
    const item = {
      ...draft,
      documents,
      submittedAt: existing ? existing.submittedAt : Date.now(),
      ...(existing && { editedAt: Date.now(), decidedAt: null }),
      slaHours: existing?.slaHours ?? slaHours,
      requester: existing?.requester ?? account.name,
      requesterId: existing?.requesterId ?? account.id,
      id: existing?.id ?? `CS-${crypto.randomUUID().slice(0, 8).toUpperCase()}`,
      status: "pending",
    };
    const saved = await onChange(
      existing
        ? bookings.map((booking) => (booking.id === id ? item : booking))
        : [item, ...bookings],
      existing
        ? "Perubahan peminjaman disimpan."
        : "Pengajuan berhasil dibuat.",
    );
    if (files.length) {
      const unused = saved ? previousDocuments : documents;
      await Promise.allSettled(unused.filter(doc => doc.key).map(doc => removeBookingLetter(doc.key)));
    }
    setSaving(false);
    if (saved) navigate(`${borrower ? "/riwayat-booking" : "/peminjaman"}/${item.id}`);
  }

  return (
    <div className="booking-editor">
      <PageHeading
        title={title}
      >
        {mode !== "room" && (
          <BackLink to={backTo}>
            {mode === "studio" ? "Booking Studio" : borrower ? "Riwayat Booking" : "Peminjaman"}
          </BackLink>
        )}
      </PageHeading>
      <section>
        <form className="cs-card cs-card-body booking-form" onSubmit={submit}>
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Ruang &amp; Peserta</legend>
            <div className="grid gap-5 sm:grid-cols-3">
              <label className="cs-form-label sm:col-span-2">
                Ruangan Lab *
                <select
                  className="cs-form-control"
                  required
                  value={values.roomId}
                  onChange={setField("roomId")}
                >
                  <option value="">— Pilih ruang —</option>
                  {roomOptions.map((r) => (
                    <option
                      key={r.id}
                      value={r.id}
                      disabled={r.status !== "available"}
                    >
                      {r.code} — {r.name}{r.capacity != null && " (kapasitas " + r.capacity + ")"}
                    </option>
                  ))}
                </select>
              </label>
              <label className="cs-form-label">
                Jumlah Peserta *
                <input
                  className="cs-form-control"
                  type="number"
                  min="1"
                  max={room?.capacity}
                  required
                  value={values.participants ?? ""}
                  onChange={setField("participants")}
                />
              </label>
            </div>
          </fieldset>
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Waktu Peminjaman</legend>
            <div className="grid gap-5 sm:grid-cols-2">
              <label className="cs-form-label">
                Tanggal mulai *
                <input
                  className="cs-form-control"
                  type="date"
                  required
                  value={values.date}
                  onChange={setField("date")}
                />
              </label>
              <label className="cs-form-label">
                Tanggal selesai *
                <input className="cs-form-control" type="date" min={values.date} required
                  value={values.endDate || values.date} onChange={setField("endDate")} />
              </label>
              <label className="cs-form-label">
                Jam mulai *
                <input
                  className="cs-form-control"
                  type="time"
                  required
                  value={values.start}
                  onChange={setField("start")}
                />
              </label>
              <label className="cs-form-label">
                Jam selesai *
                <input
                  className="cs-form-control"
                  type="time"
                  required
                  value={values.end}
                  onChange={setField("end")}
                />
              </label>
            </div>
            <BookingAvailability room={room} values={values} bookings={bookings} schedules={schedules}
              onChoose={(start,end) => setValues(old => ({...old,start,end}))} />
          </fieldset>
          {borrower && <>
            <fieldset className="cs-fieldset space-y-3">
              <legend className="cs-legend">Apakah peminjaman untuk praktikum? *</legend>
              <p className="cs-caption">Praktikum termasuk kebutuhan simulasi.</p>
              <div className="booking-options">
                {[["yes", "Ya"], ["no", "Tidak"]].map(([value, label]) => (
                  <label key={value} className="booking-option">
                    <input type="radio" required name="practicum" value={value}
                      checked={practicumChoice === value}
                      onChange={setField("practicum")} />{label}
                  </label>
                ))}
              </div>
              {practicumChoice === "yes" && <div className="grid gap-5 sm:grid-cols-2">
                <label className="cs-form-label">Laboratorium Program Studi *
                  <select className="cs-form-control" required value={values.practicumProgram ?? ""} onChange={setField("practicumProgram")}>
                    <option value="">Pilih program studi</option>
                    <option>{practicumProgram}</option>
                  </select>
                </label>
                <label className="cs-form-label">Laboratorium Praktikum *
                  <select className="cs-form-control" required value={values.practicumLab ?? ""} onChange={setField("practicumLab")}>
                    <option value="">Pilih laboratorium praktikum</option>
                    {practicumLabs.map(lab => <option key={lab}>{lab}</option>)}
                  </select>
                </label>
              </div>}
            </fieldset>
            <fieldset className="cs-fieldset space-y-3">
              <legend className="cs-legend">Penanggung Jawab</legend>
              <p>Apakah penanggung jawab sama dengan informasi akun ini? *</p>
              <div className="booking-options">
                {[["account", "Ya, gunakan informasi akun"], ["other", "Tidak, isi penanggung jawab lain"]].map(([value, label]) => (
                  <label key={value} className="booking-option">
                    <input type="radio" required name="contactChoice" value={value}
                      checked={contactChoice === value} onChange={setField("contactChoice")} />{label}
                  </label>
                ))}
              </div>
              {contactChoice === "account" && <p className="cs-caption">
                Data yang tersedia diambil dari Profil. Lengkapi kolom yang masih kosong.
              </p>}
              {contactChoice && (
              <div className="grid gap-5 sm:grid-cols-3">
                <label className="cs-form-label">NIM/NIP *
                  <input className="cs-form-control" required inputMode="numeric" pattern="[0-9]+" maxLength={30}
                    value={contactValue("contactId")} readOnly={Boolean(profileContact.contactId)} onChange={setField("contactId")} />
                </label>
                <label className="cs-form-label">Nama Lengkap *
                  <input className="cs-form-control" required autoComplete="name" maxLength={120}
                    value={contactValue("contactName")} readOnly={Boolean(profileContact.contactName)} onChange={setField("contactName")} />
                </label>
                <label className="cs-form-label">No. WA aktif *
                  <input className="cs-form-control" required type="tel" autoComplete="tel" maxLength={16}
                    value={contactValue("contactPhone")} readOnly={Boolean(profileContact.contactPhone)} onChange={setField("contactPhone")} />
                </label>
              </div>
              )}
            </fieldset>
          </>}
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Keperluan</legend>
            <label className="cs-form-label">
              Keperluan peminjaman *
              <textarea
                className="cs-form-control"
                required
                rows="3"
                maxLength={120}
                value={values.title}
                onChange={setField("title")}
              />
            </label>
          </fieldset>
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Dokumen pendukung</legend>
            <div className="booking-section-row">
              <p className="cs-form-label">{borrower ? "Surat peminjaman *" : "Lampiran (opsional)"}</p>
              <a className="cs-btn cs-btn-secondary cs-btn-sm" href={import.meta.env.BASE_URL + "documents/template-surat-peminjaman-ruangan.docx"} download>Unduh template Word</a>
            </div>
            <div className="booking-attachment">
              <label className="booking-file-picker cs-btn cs-btn-secondary cs-btn-sm">
                Pilih {borrower ? "surat" : "dokumen"}
                <input className="sr-only" type="file" name="documents" multiple={!borrower}
                  aria-describedby="booking-document-help"
                  accept={borrower ? ".pdf,application/pdf" : ".pdf,.jpg,.jpeg,.png"}
                  onChange={event => setFileNames(Array.from(event.target.files, file => file.name))} />
              </label>
              <span aria-live="polite">{fileNames.length ? fileNames.join(", ") : "Belum ada file dipilih"}</span>
            </div>
            <p id="booking-document-help" className="cs-caption">{borrower
              ? "Isi template surat, simpan sebagai PDF, lalu unggah satu file dengan ukuran maksimal 10 MB."
              : "Pilih hingga 5 file PDF, JPG, atau PNG dengan ukuran total maksimal 1 MB."}</p>
            {borrower && <p className="cs-caption">Setelah mengajukan, hubungi layanan laboratorium melalui <a className="cs-link" href="https://linktr.ee/labfri" target="_blank" rel="noreferrer">informasi layanan Lab FRI</a>.</p>}
            {existing?.documents?.length > 0 && <p className="cs-caption">
              Dokumen tersimpan: {existing.documents.map(doc => doc.name).join(", ")}. Unggahan baru menggantikan dokumen tersebut.
            </p>}
          </fieldset>
          <div className="cs-form-actions booking-form-actions">
            <Link className="cs-btn cs-btn-secondary" to={backTo}>
              Batal
            </Link>
            <button className="cs-btn cs-btn-primary" disabled={saving}>
              {id ? "Simpan perubahan" : "Kirim Pengajuan"}
            </button>
          </div>
        </form>
      </section>
    </div>
  );
}
function BookingDetails({ bookings, onChange, account, slaHours, history = false }) {
  const { knownRooms: rooms } = useCatalog();
  const navigate = useNavigate();
  const { id } = useParams();
  const fromApproval = useLocation().state?.fromApproval && !isBorrower(account);

  const booking = bookings.find((item) => item.id === id);
  if (!booking || ( (history || isBorrower(account)) && !ownsBooking(booking, account)))
    return <Missing />;
  const back = fromApproval ? "/admin/approval-pengajuan" : history || isBorrower(account) ? "/riwayat-booking" : "/peminjaman";
  const bookedRoom = rooms.find(room => room.id === booking.roomId);
  const canReview = !isBorrower(account) && ["pending", "approved"].includes(booking.status);
  const canCancel =
    ownsBooking(booking, account) &&
    ["pending", "revision", "approved"].includes(booking.status) &&
    new Date(`${booking.date}T${booking.start}:00+07:00`) > new Date();
  return (
    <>
      <PageHeading
        title="Detail Peminjaman"
        description={booking.title?.trim() && booking.title.trim() !== "-" ? booking.title : booking.id}
      >
        <BackLink to={back}>
          {fromApproval ? "Approval Pengajuan" : back === "/riwayat-booking" ? "Riwayat Booking" : "Peminjaman"}
        </BackLink>
      </PageHeading>
      <div className="grid gap-6 lg:grid-cols-3">
        <div className="space-y-6 lg:col-span-2">
          <section className="cs-card cs-card-body">
            <div className="mb-5 flex flex-wrap items-center justify-between gap-2">
              <h2 className="text-xl font-extrabold text-ink">
                Tahapan persetujuan
              </h2>
              <Status status={booking.status} />
            </div>
            <ol className="cs-timeline">
              {(booking.status === "cancelled" || booking.status === "rejected"
                ? ["Diajukan", statusLabels[booking.status]]
                : ["Diajukan", "Persetujuan pengelola", "Check-in", "Selesai"]
              ).map((label, i) => {
                const step =
                  booking.status === "completed"
                    ? 4
                    : booking.status === "checked_in"
                      ? 3
                      : booking.status === "approved"
                        ? 2
                        : 1;
                const state =
                  i === 1 && ["cancelled", "rejected", "revision"].includes(booking.status)
                    ? "failed"
                    : i < step
                      ? "done"
                      : i === step
                        ? "current"
                        : "upcoming";
                return (
                  <li
                    className="cs-timeline-step"
                    key={label}
                    data-state={state}
                  >
                    <span className="cs-timeline-marker">
                      {state === "done" ? (
                        <Check size={14} />
                      ) : state === "failed" ? (
                        <X size={14} />
                      ) : (
                        i + 1
                      )}
                    </span>
                    <div>
                      <p className="cs-timeline-label">{label}</p>
                      <p className="text-xs text-ink-muted">
                        {state === "current"
                          ? ({ approved: "Menunggu check-in", checked_in: "Menunggu check-out", pending: "Menunggu keputusan" }[booking.status] || "Menunggu")
                          : state === "upcoming"
                            ? "Belum"
                            : ""}
                      </p>
                    </div>
                  </li>
                );
              })}
            </ol>
            {booking.approvedAt && <p className="cs-caption">Disetujui · {localTime(booking.approvedAt)} WIB</p>}
            {booking.decidedAt && <p className="cs-caption">Keputusan pengelola · {localTime(booking.decidedAt)} WIB</p>}
            {booking.checkIns?.map(v => <p key={v.checkedInAt} className="cs-caption">
              Scan {localTime(v.checkedInAt)} WIB · {evidenceLabels[v.doorEvidence ?? "unknown"]}
              {v.handleOpenedAt && " · " + localTime(v.handleOpenedAt) + " WIB"}
            </p>)}
          </section>
          {(booking.rejectionReason || booking.revisionNote) && <section className="cs-card cs-card-body space-y-3">
            <h2 className="text-xl font-extrabold text-ink">Catatan pengelola</h2>
            <dl className="space-y-3">
              {booking.rejectionReason && <div><dt className="font-semibold">Alasan penolakan</dt><dd className="whitespace-pre-wrap">{booking.rejectionReason}</dd></div>}
              {booking.revisionNote && <div><dt className="font-semibold">Catatan revisi</dt><dd className="whitespace-pre-wrap">{booking.revisionNote}</dd></div>}
            </dl>
          </section>}
          <section className="cs-card cs-card-body space-y-3">
            <h2 className="text-xl font-extrabold text-ink">Dokumen unggahan</h2>
            {booking.documents?.length ? <ul>
              {booking.documents.filter(doc => doc.key || /^data:(application\/pdf|image\/(jpeg|png));base64,/.test(doc.data)).map((doc, index) => <li key={index}>
                <div className="flex flex-wrap items-center gap-3">
                  <span>{doc.name}</span>
                  <button type="button" className="cs-btn cs-btn-secondary cs-btn-sm"
                    onClick={() => openBookingDocument(doc).catch(error => notify(error.message, "error"))}>
                    Lihat dokumen
                  </button>
                  <button type="button" className="cs-link"
                    onClick={() => openBookingDocument(doc, true).catch(error => notify(error.message, "error"))}>Unduh</button>
                </div>
              </li>)}
            </ul> : <p>Belum ada dokumen yang diunggah.</p>}
          </section>
          <section className="cs-card cs-card-body detail">
            <h2 className="text-xl font-extrabold text-ink">Rincian</h2>

            <dl>
              <div>
                <dt>Ruangan</dt>
                <dd>
                  <Link to={`/ruangan/${booking.roomId}`}>
                    {rooms.find((r) => r.id === booking.roomId)?.code ||
                      booking.roomId}
                  </Link>
                </dd>
              </div>
              <div>
                <dt>Jenis ruangan</dt>
                <dd>{roomTypeLabel(bookedRoom?.type) ?? "—"}</dd>
              </div>
              <div>
                <dt>Tanggal pengajuan</dt>
                <dd>{formatSubmission(booking.submittedAt)}</dd>
              </div>
              <div>
                <dt>Tanggal peminjaman</dt>
                <dd>{displayDate(booking.date)}{booking.endDate > booking.date && " – " + displayDate(booking.endDate)}</dd>
              </div>
              <div>
                <dt>Waktu</dt>
                <dd>
                  {booking.start}–{booking.end} WIB
                </dd>
              </div>
              <div>
                <dt>Jumlah peserta</dt>
                <dd>{booking.participants} orang</dd>
              </div>
              <div>
                <dt>Pemohon</dt>
                <dd>{booking.requester ?? "Pemohon lama"}</dd>
              </div>
              {booking.contactName && <>
                <div><dt>Penanggung jawab</dt><dd>{booking.contactName}</dd></div>
                <div><dt>NIM/NIP</dt><dd>{booking.contactId}</dd></div>
                <div><dt>No. WA aktif</dt><dd>{booking.contactPhone}</dd></div>
                <div><dt>Praktikum</dt><dd>{booking.practicum ? booking.practicumProgram + " · " + booking.practicumLab : "Tidak"}</dd></div>
              </>}
              <div>
                <dt>Keperluan</dt>
                <dd>{booking.title}</dd>
              </div>
            </dl>
          </section>
        </div>
        <aside className="space-y-6 self-start">
          {ownsBooking(booking, account) &&
            ["approved", "checked_in"].includes(booking.status) && (
              <section className="cs-card cs-card-body space-y-3">
                <h2 className="text-xl font-extrabold text-ink">
                  Check-in / Check-out
                </h2>
                <Link className="cs-btn cs-btn-primary w-full" to="/scan">
                  Pindai QR
                </Link>
                <ParticipantQR key={booking.id} bookingId={booking.id} localToken={bookedRoom?.token} />
                {!serverMode && <><p className="cs-caption">Kode cadangan</p><code className="cs-code">{booking.id}</code></>}
              </section>
            )}
          <section className="cs-card cs-card-body space-y-3">
            <h2 className="text-xl font-extrabold text-ink">Tindakan</h2>
            {canReview && (
              <ApprovalActions booking={booking} bookings={bookings} onBookings={onChange} slaHours={slaHours} />
            )}
            {["pending", "rejected", "cancelled"].includes(booking.status) && (
              <button
                className="cs-btn cs-btn-secondary"
                onClick={async () => {
                  if (
                    (await confirmAction("Hapus peminjaman?", booking.title)) &&
                    (await onChange(
                      bookings.filter((b) => b.id !== id),
                      "Peminjaman dihapus.",
                    ))
                  ) {
                    await Promise.allSettled((booking.documents ?? [])
                      .filter(doc => doc.key)
                      .map(doc => removeBookingLetter(doc.key)));
                    navigate(back);
                  }
                }}
              >
                Hapus peminjaman
              </button>
            )}
            {!canReview && !canCancel &&
              !["pending", "rejected", "cancelled"].includes(
                booking.status,
              ) && <p>Tidak ada tindakan untuk peminjaman ini.</p>}
            <div className="form-actions">
              {canCancel && ["pending", "revision"].includes(booking.status) && (
                <Link
                  className="cs-btn cs-btn-secondary"
                  to={`/peminjaman/${id}/edit`}
                >
                  Ubah pengajuan
                </Link>
              )}
              {canCancel && (
                <button
                  className="cs-btn cs-btn-danger"
                  onClick={async () => {
                    if (
                      await confirmAction(
                        "Batalkan peminjaman?",
                        booking.title,
                        "Ya, batalkan",
                      )
                    ) {
                      onChange(
                        bookings.map((item) =>
                          item.id === id
                            ? {
                                ...item,
                                status: "cancelled",
                                cancelledAt: Date.now(),
                              }
                            : item,
                        ),
                        "Peminjaman dibatalkan.",
                      );
                    }
                  }}
                >
                  Batalkan peminjaman
                </button>
              )}
            </div>
          </section>
        </aside>
      </div>
    </>
  );
}

function Missing() {
  return (
    <>
      <PageHeading
        title="Halaman tidak ditemukan"
        description="Periksa alamat atau kembali ke beranda."
      />
      <BackLink to="/">Kembali ke beranda</BackLink>
    </>
  );
}

createRoot(document.getElementById("root")).render(
  <StrictMode>
    <BrowserRouter basename={routerBase}>
      <CatalogProvider>
        <App />
      </CatalogProvider>
    </BrowserRouter>
  </StrictMode>,
);
