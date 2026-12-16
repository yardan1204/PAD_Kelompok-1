import {
  BarChart3,
  Building2,
  BadgeCheck,
  CalendarDays,
  DoorOpen,
  GraduationCap,
  LayoutDashboard,
  ListChecks,
  Database,
  Search,
  ScanLine,
  Wrench,
  ShieldCheck,
  Users,
  UserRound,
} from "lucide-react";

import { accountRole, isBorrower } from "./management";

export const menu = [
  {
    title: "Admin",
    items: [
      ["/dashboard", "Dashboard", LayoutDashboard],
      ["/dashboard/admin", "Dashboard Admin", LayoutDashboard],
      ["/admin/approval-pengajuan", "Approval Pengajuan", ListChecks],
      ["/ruangan", "Jelajahi Ruangan", Search],
      ["/jadwal", "Jadwal Ruangan", CalendarDays],
      ["/dashboard/utilization", "Laporan Utilisasi", BarChart3],
      ["/profil", "Profil", UserRound],
      ["/admin/verifikasi-rekening", "Verifikasi Rekening", BadgeCheck],
    ],
  },
  {
    title: "Mahasiswa/Dosen",
    items: [
      ["/dashboard/peminjam", "Dashboard", LayoutDashboard],
      ["/booking-ruangan", "Booking Ruangan", DoorOpen],
      ["/scan", "Pindai QR", ScanLine],
      ["/riwayat-booking", "Riwayat Booking", ListChecks],
      ["/aduan-fasilitas", "Aduan Fasilitas", Wrench],
      ["/profil", "Profil", UserRound],
    ],
  },
  {
    title: "Data Master",
    icon: Database,
    items: [
      ["/buildings", "Gedung", Building2],
      ["/admin/faculties", "Fakultas", GraduationCap],
      ["/rooms/manage", "Ruangan", DoorOpen],
      ["/admin/users", "Pengguna", Users],
      ["/admin/rbac", "Role dan Hak Akses", ShieldCheck],
    ],
  },
];

const [adminMenu, borrowerMenu, masterMenu] = menu;
const flatAdminMenu = {
  ...adminMenu,
  flat: true,
  items: adminMenu.items.filter(([path]) => path !== "/dashboard")
    .map(item => item[0] === "/dashboard/admin" ? [item[0], "Dashboard", item[2]] : item),
};
const withoutProfile = (group) => ({
  ...group,
  items: group.items.filter(([path]) => path !== "/profil"),
});
const superAdminMenus = [
  withoutProfile(adminMenu),
  withoutProfile(borrowerMenu),
  {
    title: "Super Admin",
    items: [["/profil", "Profil", UserRound]],
    groups: [masterMenu],
  },
];

export function menuForAccount(account) {
  if (isBorrower(account)) return [{ ...borrowerMenu, flat: true }];
  if (accountRole(account) === "admin") return [flatAdminMenu];
  return superAdminMenus;
}

export function isSuperAdminPage(pathname) {
  if (pathname === "/profil" || /^\/scan(?:\/|$)/.test(pathname)) return false;
  if (["/rooms/qr-codes", "/rooms/create", "/booking-studio", "/bookings/mine"].includes(pathname))
    return true;
  if (/^\/rooms\/[^/]+\/edit\/?$/.test(pathname)) return true;
  return [borrowerMenu, masterMenu].some(({ items }) =>
    items.some(
      ([path]) => pathname === path || pathname.startsWith(path + "/"),
    ),
  );
}

export function isBorrowerPage(pathname) {
  if (["/peminjaman/baru", "/bookings/create"].includes(pathname)) return true;
  if (pathname === "/booking-studio" || pathname.startsWith("/riwayat-booking/")) return true;
  if (borrowerMenu.items.some(([path]) => pathname === path)) return true;
  if (
    ["/bookings/mine", "/jadwal", "/schedules", "/kampusku"].includes(pathname)
  )
    return true;
  if (["/rooms/manage", "/rooms/qr-codes", "/rooms/create"].includes(pathname))
    return false;
  return (
    /^\/(?:ruangan|rooms|scan)(?:\/[^/]+)?$/.test(pathname) ||
    /^\/(?:peminjaman|bookings)\/[^/]+(?:\/edit)?$/.test(pathname)
  );
}
