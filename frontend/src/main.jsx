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
  isSunday,
  statusLabels,
  addDays,
  roomTypeLabel,
} from "./campus.js";
import { Layout, Login, PageHeading } from "./Layout";
import { RoomCatalog, RoomDetails } from "./Rooms";
import { Schedule } from "./Schedule";
import { FacilityReports } from "./FacilityReports";
import { Scan } from "./Scan";
import { Operations, useOperations } from "./Operations.jsx";
import { CatalogProvider, useCatalog } from "./Catalog";
import { ResourceList, ResourceForm } from "./Management.jsx";
import { ScheduleForm } from "./AcademicSchedule";
import { AdminDashboard, UtilizationReport } from "./Dashboards";
import { Access, RoomQR } from "./RoomQR";
import { Profile } from "./Profile";
import { BankVerification } from "./BankVerification";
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
import { localTime } from "./operations";
import { Metrics } from "./ManagementUI";
import { DataTable } from "./DataTable";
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
  const ops = useOperations();
  const catalog = useCatalog();
  const sessionKey = "cs-superadmin-demo-v1";
  const [session, setSession] = useState(
    () =>
      sessionStorage.getItem(sessionKey) || localStorage.getItem(sessionKey),
  );
  const account = catalog.users.find(
    (u) => u.id === (session === "1" ? "demo" : session) && u.active,
  );
  const [bookings, setBookings] = useState(loadBookings);
  const location = useLocation();
  useEffect(() => {
    const sync = (e) => {
      if (!e.key || e.key === storageKey) setBookings(loadBookings());
    };
    window.addEventListener("storage", sync);
    return () => window.removeEventListener("storage", sync);
  }, []);
  async function updateBookings(items, message) {
    try {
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
      notify(
        error.name === "Error"
          ? error.message
          : "Perubahan gagal disimpan di browser.",
        "error",
      );
      return false;
    }
  }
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
          const user = catalog.users.find(
            (u) =>
              u.active &&
              (u.email.toLowerCase() === username.toLowerCase() ||
                (u.id === "demo" && username === "superadmin.demo")),
          );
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
      onLogout={() => {
        sessionStorage.removeItem("cs-superadmin-demo-v1");
        localStorage.removeItem("cs-superadmin-demo-v1");
        window.location.replace("/login");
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
        <Route
          path="dashboard"
          element={
            <Operations
              ops={ops}
              bookings={bookings}
              onBookings={updateBookings}
            />
          }
        />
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
              />
            }
          />
        ))}
        <Route
          path="dashboard/admin"
          element={<AdminDashboard bookings={bookings} />}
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
          path="admin/verifikasi-rekening"
          element={<BankVerification account={account} />}
        />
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
        <Route path="schedules" element={<Schedule bookings={bookings} />} />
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
        <Route path="jadwal" element={<Schedule bookings={bookings} />} />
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
const bookingHistoryExamples = [
  { id: "DEMO-012", roomId: "TULT-0906", title: "Pengujian aplikasi peminjaman", offset: 3, start: "09:30", end: "11:00", status: "pending" },
  { id: "DEMO-011", roomId: "KU2.02.12", title: "Praktikum pengolahan data", offset: 2, start: "13:00", end: "15:00", status: "approved" },
  { id: "DEMO-010", roomId: "TULT-0913", title: "Persiapan demo prototipe", offset: 1, start: "10:00", end: "11:30", status: "revision" },
  { id: "DEMO-009", roomId: "KU2.02.10", title: "Koordinasi proyek kelompok", offset: -2, start: "14:00", end: "15:00", status: "completed" },
  { id: "DEMO-008", roomId: "MANUF-M1", title: "Simulasi proses produksi", offset: -4, start: "08:30", end: "10:30", status: "rejected" },
  { id: "DEMO-007", roomId: "TULT-0819", title: "Latihan presentasi seminar", offset: -6, start: "13:00", end: "14:30", status: "cancelled" },
  { id: "DEMO-006", roomId: "TULT-0805", title: "Praktikum basis data", offset: 2, start: "08:30", end: "11:30", status: "approved" },
  { id: "DEMO-005", roomId: "KU2.02.09", title: "Latihan analisis data", offset: 4, start: "13:00", end: "15:00", status: "pending" },
  { id: "DEMO-004", roomId: "TULT-0820", title: "Rekaman presentasi kelompok", offset: -1, start: "10:00", end: "11:00", status: "completed" },
  { id: "DEMO-003", roomId: "KU2.02.04", title: "Diskusi proyek akhir", offset: -3, start: "13:30", end: "15:00", status: "completed" },
  { id: "DEMO-002", roomId: "TULT-0807", title: "Simulasi ujian praktikum", offset: -5, start: "09:00", end: "11:00", status: "rejected" },
  { id: "DEMO-001", roomId: "KU2-APKE", title: "Persiapan demonstrasi alat", offset: 6, start: "14:00", end: "16:00", status: "revision" },
];

const submissionDate = new Intl.DateTimeFormat("id-ID", {
  timeZone: campusZone, day: "numeric", month: "long", year: "numeric",
});
const submissionTime = new Intl.DateTimeFormat("id-ID", {
  timeZone: campusZone, hour: "2-digit", minute: "2-digit",
});

function formatSubmission(timestamp) {
  return timestamp == null ? "—" : submissionDate.format(timestamp) + ", " + submissionTime.format(timestamp);
}

function historyExamples() {
  const today = dateKey();
  return bookingHistoryExamples.map(({ offset, ...example }) => ({
    ...example,
    date: addDays(today, offset),
    submittedAt: Date.parse(addDays(today, offset - 7) + "T09:00:00+07:00"),
    rejectionReason: example.status === "rejected" ? "Ruangan diperlukan untuk jadwal ujian." : undefined,
    revisionNote: example.status === "revision" ? "Tambahkan daftar alat yang akan digunakan." : undefined,
    participants: 12,
  }));
}

function BookingList({ bookings, mine = false, history = false, account }) {
  const { knownRooms: rooms } = useCatalog();
  const [params, setParams] = useSearchParams();
  const status = params.get("status") || "";
  const showExamples = history && bookings.length === 0;
  const entries = showExamples ? historyExamples() : bookings;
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
    { title: "Selesai", sortable: false, value: (b) => b.date + " " + b.end },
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
      ? [{ title: "Pemohon", value: (b) => b.requester || "Pemohon demo" }]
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
              <td data-label="Selesai">{displayDate(b.date)}<small className="block text-ink-muted">{b.end} WIB</small></td>
              <td data-label="Status"><span className="booking-history-status" data-status={b.status}>{b.status === "revision" ? "Perlu Revisi" : statusLabels[b.status] ?? b.status}</span></td>
              <td data-label="Aksi"><Link className="cs-btn cs-btn-secondary cs-btn-sm" to={base + "/" + b.id}><Search size={15} aria-hidden="true" />Detail</Link></td>
            </tr>
          ) : (
            <tr key={b.id}>
              <td>
                <div className="mg-identity">
                  <div>
                    {showExamples ? (
                      <span>{room(b)?.name ?? b.roomId}</span>
                    ) : (
                      <Link to={"/peminjaman/" + b.id}>{room(b)?.name}</Link>
                    )}
                    <small>{room(b)?.code || b.roomId}</small>
                  </div>
                </div>
              </td>
              <td data-label="Keperluan">
                {showExamples ? b.title : (
                  <Link className="cs-link" to={"/peminjaman/" + b.id}>
                    {b.title}
                  </Link>
                )}
              </td>
              {!mine && (
                <td data-label="Pemohon">{b.requester || "Pemohon demo"}</td>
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
                {showExamples ? <span className="cs-caption">Contoh</span> : (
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
                )}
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

function openBookingDocument(documentData) {
  const [header, encoded] = documentData.split(",", 2);
  const type = header.slice(5, -7);
  const bytes = Uint8Array.from(atob(encoded), (character) => character.charCodeAt(0));
  const url = URL.createObjectURL(new Blob([bytes], { type }));
  window.open(url, "_blank", "noopener,noreferrer");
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
      ? "Pesan Ruangan"
      : "Ajukan Peminjaman";
  const roomOptions = mode === "studio" ? rooms.filter(room => room.type === "Studio") : rooms;
  const room = roomOptions.find((item) => item.id === values.roomId);
  const setField = (name) => (event) =>
    setValues({ ...values, [name]: event.target.value });
  if (id && (!["pending", "revision"].includes(existing?.status) || !ownsBooking(existing, account)))
    return <Missing />;

  async function submit(event) {
    event.preventDefault();
    const files = [...event.currentTarget.elements.documents.files];
    const draft = {
      ...values,
      title: values.title.trim(),
      participants: Number(values.participants),
    };
    const failure =
      room && isSunday(draft.date)
        ? "Booking ruangan tidak tersedia pada hari Minggu."
        : checkBooking(draft, room, bookings, new Date(), schedules);
    if (failure) {
      notify(failure, "error");
      return;
    }
    if (files.some(file => !documentTypes.includes(file.type)) ||
        files.reduce((total, file) => total + file.size, 0) > 1024 * 1024) {
      notify("Pilih dokumen PDF, JPG, atau PNG dengan ukuran total maksimal 1 MB.", "error");
      return;
    }
    let documents = existing?.documents ?? [];
    if (files.length) {
      try {
        documents = await Promise.all(files.map(readBookingDocument));
      } catch {
        notify("Dokumen tidak dapat dibaca.", "error");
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
        : "Pengajuan demo berhasil dibuat.",
    );
    if (saved) navigate(`/peminjaman/${item.id}`);
  }

  return (
    <>
      <PageHeading
        title={title}
        description="Pengajuan berstatus Menunggu persetujuan sampai diverifikasi pengelola ruang. Kolom bertanda * wajib diisi."
      >
        <BackLink
          to={
            mode === "studio"
              ? "/booking-studio"
              : mode === "room"
                ? "/booking-ruangan"
                : "/peminjaman"
          }
        >
          {mode === "studio"
            ? "Booking Studio"
            : mode === "room"
              ? "Booking Ruangan"
              : "Peminjaman"}
        </BackLink>
      </PageHeading>
      <section className="mg-editor booking-editor">
        <form className="cs-card cs-card-body space-y-6" onSubmit={submit}>
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Data Pemohon</legend>
            <dl className="grid gap-5 sm:grid-cols-2">
              <div>
                <dt className="cs-form-label">Nama Pemohon</dt>
                <dd>
                  {existing
                    ? (existing.requester ?? "Pemohon lama")
                    : account.name}
                </dd>
              </div>
              <div>
                <dt className="cs-form-label">Peran</dt>
                <dd>{existing && !existing.requester ? "—" : "Super Admin"}</dd>
              </div>
            </dl>
            <p className="cs-form-hint mt-2">
              Diambil otomatis dari akun yang sedang login.
            </p>
          </fieldset>
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Ruang &amp; Peserta</legend>
            <div className="grid gap-5 sm:grid-cols-3">
              <label className="cs-form-label sm:col-span-2">
                Ruang / Lab *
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
                  value={values.participants}
                  onChange={setField("participants")}
                />
              </label>
            </div>
          </fieldset>
          <fieldset className="cs-fieldset">
            <legend className="cs-legend">Waktu Peminjaman</legend>
            <div className="grid gap-5 sm:grid-cols-3">
              <label className="cs-form-label">
                Tanggal *
                <input
                  className="cs-form-control"
                  type="date"
                  required
                  value={values.date}
                  onChange={setField("date")}
                />
              </label>
              <label className="cs-form-label">
                Waktu Mulai *
                <input
                  className="cs-form-control"
                  type="time"
                  required
                  value={values.start}
                  onChange={setField("start")}
                />
              </label>
              <label className="cs-form-label">
                Waktu Selesai *
                <input
                  className="cs-form-control"
                  type="time"
                  required
                  value={values.end}
                  onChange={setField("end")}
                />
              </label>
            </div>
          </fieldset>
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
            <label className="cs-form-label">
              Unggah dokumen
              <input className="cs-form-control" type="file" name="documents" multiple accept=".pdf,.jpg,.jpeg,.png" />
            </label>
            <p className="cs-caption">PDF, JPG, atau PNG. Ukuran total maksimal 1 MB.</p>
            {existing?.documents?.length > 0 && <p className="cs-caption">
              Dokumen tersimpan: {existing.documents.map(doc => doc.name).join(", ")}. Unggahan baru menggantikan dokumen tersebut.
            </p>}
          </fieldset>
          <div className="cs-form-actions">
            <Link className="cs-btn cs-btn-ghost" to="/peminjaman">
              Batal
            </Link>
            <button className="cs-btn cs-btn-primary">
              {id ? "Simpan perubahan" : "Kirim Pengajuan"}
            </button>
          </div>
        </form>
      </section>
    </>
  );
}
function BookingDetails({ bookings, onChange, account, history = false }) {
  const { knownRooms: rooms } = useCatalog();
  const navigate = useNavigate();
  const { id } = useParams();

  const stored = bookings.find((item) => item.id === id);
  const example = history && !bookings.some(item => ownsBooking(item, account))
    ? historyExamples().find(item => item.id === id)
    : undefined;
  const booking = stored ?? example;
  if (!booking || (!example && (history || isBorrower(account)) && !ownsBooking(booking, account)))
    return <Missing />;
  const back = history || isBorrower(account) ? "/riwayat-booking" : "/peminjaman";
  const bookedRoom = rooms.find(room => room.id === booking.roomId);
  const canCancel =
    !example && ownsBooking(booking, account) &&
    ["pending", "revision", "approved"].includes(booking.status) &&
    new Date(`${booking.date}T${booking.start}:00+07:00`) > new Date();
  return (
    <>
      <PageHeading
        title="Detail Peminjaman"
        description={booking.title}
      >
        <BackLink to={back}>
          {back === "/riwayat-booking" ? "Riwayat Booking" : "Peminjaman"}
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
                          ? "Sedang berlangsung"
                          : state === "upcoming"
                            ? "Belum"
                            : ""}
                      </p>
                    </div>
                  </li>
                );
              })}
            </ol>
            {booking.decidedAt && <p className="cs-caption">Keputusan pengelola · {localTime(booking.decidedAt)} WIB</p>}
          </section>
          <section className="cs-card cs-card-body space-y-3">
            <h2 className="text-xl font-extrabold text-ink">Catatan pengelola</h2>
            <dl className="space-y-3">
              <div><dt className="font-semibold">Alasan penolakan</dt><dd className="whitespace-pre-wrap">{booking.rejectionReason || "Belum ada alasan penolakan."}</dd></div>
              <div><dt className="font-semibold">Catatan revisi</dt><dd className="whitespace-pre-wrap">{booking.revisionNote || "Belum ada catatan revisi."}</dd></div>
            </dl>
          </section>
          <section className="cs-card cs-card-body space-y-3">
            <h2 className="text-xl font-extrabold text-ink">Dokumen unggahan</h2>
            {booking.documents?.length ? <ul>
              {booking.documents.filter(doc => /^data:(application\/pdf|image\/(jpeg|png));base64,/.test(doc.data)).map((doc, index) => <li key={index}>
                <div className="flex flex-wrap items-center gap-3">
                  <span>{doc.name}</span>
                  <button type="button" className="cs-btn cs-btn-secondary cs-btn-sm" onClick={() => openBookingDocument(doc.data)}>
                    Lihat dokumen
                  </button>
                  <a className="cs-link" href={doc.data} download={doc.name}>Unduh</a>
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
                <dd>{displayDate(booking.date)}</dd>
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
              <div>
                <dt>Keperluan</dt>
                <dd>{booking.title}</dd>
              </div>
            </dl>
          </section>
        </div>
        {!example && <aside className="space-y-6 self-start">
          {ownsBooking(booking, account) &&
            ["approved", "checked_in"].includes(booking.status) && (
              <section className="cs-card cs-card-body space-y-3">
                <h2 className="text-xl font-extrabold text-ink">
                  Check-in / Check-out
                </h2>
                <Link className="cs-btn cs-btn-primary w-full" to="/scan">
                  Pindai QR
                </Link>
                <p className="cs-caption">Kode cadangan</p>
                <code className="cs-code">{booking.id}</code>
              </section>
            )}
          <section className="cs-card cs-card-body space-y-3">
            <h2 className="text-xl font-extrabold text-ink">Tindakan</h2>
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
                  )
                    navigate("/peminjaman");
                }}
              >
                Hapus peminjaman
              </button>
            )}
            {!canCancel &&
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
        </aside>}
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
    <BrowserRouter>
      <CatalogProvider>
        <App />
      </CatalogProvider>
    </BrowserRouter>
  </StrictMode>,
);
