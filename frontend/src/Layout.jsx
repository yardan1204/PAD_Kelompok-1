import { useEffect, useId, useState, useRef } from "react";
import { Link, useLocation } from "react-router-dom";
import {
  Bell,
  LogOut,
  ChevronDown,
  Eye,
  EyeOff,
  LogIn,
  Menu,
  Moon,
  PanelLeft,
  Sun,
  X,
  UserRound,
} from "lucide-react";

import { menuForAccount } from "./navigation";
import { serverMode } from "./serverApi";
import {
  accountRole,
  accountRoleLabels,
  isBorrower,
  ownsBooking,
} from "./management";

function Brand({ login = false }) {
  return (
    <>
      <span className="cs-logo" aria-hidden="true">
        C
      </span>
      <span>
        <span className="cs-sidebar-brand-name">Campus Space</span>
        <span className="cs-sidebar-brand-tagline">
          {login ? "LABORATORIUM TELKOM UNIVERSITY" : "Laboratorium FRI"}
        </span>
      </span>
    </>
  );
}

export function Login({ onLogin }) {
  const [visible, setVisible] = useState(false);
  const [remember, setRemember] = useState(false);
  useEffect(() => {
    document.title = "Login · Campus Space";
    document.documentElement.classList.add("cs-login-document");
    return () => document.documentElement.classList.remove("cs-login-document");
  }, []);
  return (
    <div className="cs-auth cs-login">
      <img
        className="cs-login-photo"
        src={import.meta.env.BASE_URL + "images/tult.jpg"}
        width="5472"
        height="3078"
        alt=""
        fetchPriority="high"
      />
      <main className="cs-auth-main">
        <div className="cs-auth-form relative">
          <div className="cs-mobile-brand">
            <span className="cs-logo" aria-hidden="true">
              C
            </span>
            <span>
              Campus Space
              <span className="cs-sidebar-brand-tagline">
                LABORATORIUM TELKOM UNIVERSITY
              </span>
            </span>
          </div>
          <form
            className="space-y-5 pb-5"
            onSubmit={(event) => {
              event.preventDefault();
              const data = new FormData(event.currentTarget);
              onLogin(
                remember,
                data.get("username").trim(),
                data.get("password"),
              );
            }}
          >
            <header>
              <h1 className="cs-page-title">Sign In</h1>
              <p className="cs-page-description">
                {serverMode ? "Masuk menggunakan username atau email akun Campus Space Anda." : "Masuk ke demo lokal Campus Space."}
              </p>
            </header>
            <div>
              <label className="cs-form-label" htmlFor="username">
                Username atau email
              </label>
              <input
                className="cs-form-control"
                id="username"
                type="text"
                autoCapitalize="none"
                spellCheck={false}
                defaultValue={serverMode ? "" : "superadmin.demo"}
                name="username"
                autoComplete="username"
                required
              />
            </div>
            <div>
              <label className="cs-form-label" htmlFor="password">
                Password
              </label>
              <div className="cs-password-field">
                <input
                  className="cs-form-control"
                  id="password"
                  defaultValue={serverMode ? "" : "campus-demo"}
                  name="password"
                  autoComplete="current-password"
                  required
                  type={visible ? "text" : "password"}
                />
                <button
                  className="cs-password-toggle"
                  type="button"
                  aria-label="Tampilkan password"
                  aria-pressed={visible}
                  onClick={() => setVisible(!visible)}
                >
                  {visible ? <EyeOff size={20} /> : <Eye size={20} />}
                </button>
              </div>
            </div>
            <div className="flex flex-wrap items-center justify-between gap-2 text-sm">
              <label className="flex items-center gap-2">
                <input
                  type="checkbox"
                  checked={remember}
                  onChange={(e) => setRemember(e.target.checked)}
                />
                Remember me
              </label>
            </div>
            <button className="cs-btn cs-btn-primary w-full">
              Login <LogIn className="cs-icon" />
            </button>
          </form>
          {!serverMode && <p className="cs-form-hint absolute top-full mt-2">
            Untuk peran lain, masuk dengan email profil atau alias mahasiswa@campus.test, dosen@campus.test, dan admin@campus.test. Sandi demo campus-demo.
          </p>}
        </div>
      </main>
      <section className="cs-auth-brand" aria-label="Campus Space">
        <div className="cs-sidebar-brand mb-0">
          <Brand login />
        </div>
        <div>
          <p className="cs-auth-headline">Ruang untuk setiap kegiatan.</p>
          <p className="mt-4 max-w-md text-base">
            Periksa jadwal laboratorium dan ajukan peminjaman ruangan. Kode
            akses ruangan nantinya tersedia di aplikasi ini.
          </p>
        </div>
      </section>
    </div>
  );
}

function menuPath(pathname, groups) {
  const links = groups
    .flatMap((group) => [group, ...(group.groups ?? [])])
    .flatMap((group) => group.items)
    .sort((a, b) => b[0].length - a[0].length);
  if (pathname === "/rooms/qr-codes") return "/rooms/manage";
  if (/^\/rooms\/(create$|[^/]+\/edit$)/.test(pathname)) return "/rooms/manage";
  if (
    pathname === "/rooms" ||
    (/^\/rooms\/[^/]+$/.test(pathname) &&
      !["/rooms/qr-codes", "/rooms/manage"].includes(pathname))
  )
    return "/ruangan";
  if (pathname.startsWith("/schedules")) return "/jadwal";
  if (pathname === "/bookings/mine") return "/riwayat-booking";
  if (pathname.startsWith("/bookings")) return "/peminjaman";
  if (pathname === "/kampusku") return "/scan";
  return links.find(
    ([path]) => pathname === path || pathname.startsWith(path + "/"),
  )?.[0];
}

function SidebarGroup({
  group,
  activePath,
  closedGroups,
  compact,
  onToggle,
  onSelect,
}) {
  const GroupIcon = group.icon;
  const open = group.flat || !closedGroups.includes(group.title);
  const active = group.items.some(([path]) => path === activePath);
  const flyout = Boolean(GroupIcon && compact);
  const [flyoutOpen, setFlyoutOpen] = useState(false);
  const trigger = useRef(null);
  const panel = useRef(null);
  const expanded = flyout ? flyoutOpen : open;
  const submenuId = useId();

  function positionFlyout(event) {
    const visible = event.newState === "open";
    setFlyoutOpen(visible);
    if (!visible || !trigger.current || !panel.current) return;
    const anchor = trigger.current.getBoundingClientRect();
    const sidebar = trigger.current.closest("aside").getBoundingClientRect();
    panel.current.style.left = sidebar.right + 8 + "px";
    panel.current.style.top =
      Math.max(
        8,
        Math.min(
          anchor.top,
          window.innerHeight - panel.current.offsetHeight - 8,
        ),
      ) + "px";
  }

  useEffect(() => {
    if (!flyout || !flyoutOpen) return;
    const close = () => panel.current?.hidePopover();
    window.addEventListener("resize", close);
    const sidebar = trigger.current.closest("aside");
    sidebar.addEventListener("scroll", close);
    return () => {
      window.removeEventListener("resize", close);
      sidebar.removeEventListener("scroll", close);
    };
  }, [flyout, flyoutOpen]);

  return (
    <div className={GroupIcon ? "cs-master-group" : "cs-sidebar-group"}>
      {!group.flat && <button
        ref={trigger}
        type="button"
        className={
          GroupIcon ? "cs-sidebar-link cs-master-toggle" : "cs-sidebar-heading"
        }
        title={group.title}
        aria-controls={submenuId}
        aria-expanded={expanded}
        data-active={active || (GroupIcon && expanded)}
        popoverTarget={flyout ? submenuId : undefined}
        onClick={flyout ? undefined : () => onToggle(group.title)}
      >
        {GroupIcon && <GroupIcon className="cs-icon" />}
        <span>{group.title}</span>
        <ChevronDown className="group-chevron" size={16} />
      </button>}
      <div
        key={flyout ? "flyout" : "inline"}
        id={submenuId}
        ref={panel}
        popover={flyout ? "auto" : undefined}
        onToggle={flyout ? positionFlyout : undefined}
        className={
          flyout ? "master-flyout" : GroupIcon ? "master-reveal" : undefined
        }
        data-open={expanded}
        inert={Boolean(GroupIcon && !flyout && !open)}
      >
        {(open || compact) &&
          group.groups?.map((child) => (
            <SidebarGroup
              key={child.title}
              group={child}
              activePath={activePath}
              compact={compact}
              closedGroups={closedGroups}
              onToggle={onToggle}
              onSelect={onSelect}
            />
          ))}
        <ul
          className={GroupIcon ? "master-submenu" : "cs-sidebar-list"}
          hidden={!GroupIcon && !open && !compact}
        >
          {group.items.map(([path, label, Icon]) => (
            <li key={path}>
              <Link
                className="cs-sidebar-link"
                to={path}
                title={label}
                onClick={() => {
                  if (flyout) panel.current?.hidePopover();
                  onSelect();
                }}
                aria-current={path === activePath ? "page" : undefined}
              >
                {!GroupIcon && <Icon className="cs-icon" />}
                <span>{label}</span>
              </Link>
            </li>
          ))}
        </ul>
      </div>
    </div>
  );
}

export function Layout({ children, onLogout, bookings, account }) {
  const [drawer, setDrawer] = useState(false);
  const [collapsed, setCollapsed] = useState(
    () => localStorage.getItem("cs-sidebar") === "collapsed",
  );
  const [closedGroups, setClosedGroups] = useState(() =>
    accountRole(account) === "superadmin"
      ? ["Mahasiswa/Dosen", "Super Admin", "Data Master"]
      : [],
  );
  const [desktop, setDesktop] = useState(
    () => matchMedia("(min-width: 64rem)").matches,
  );
  useEffect(() => {
    const media = matchMedia("(min-width: 64rem)");
    const update = () => setDesktop(media.matches);
    media.addEventListener("change", update);
    return () => media.removeEventListener("change", update);
  }, []);
  const borrower = isBorrower(account);
  const pending = bookings.filter(
    (b) => b.status === "pending" && (!borrower || ownsBooking(b, account)),
  );
  useEffect(() => {
    function closeMenus(event) {
      for (const menu of document.querySelectorAll(".cs-profile-menu[open]")) {
        if (
          !menu.contains(event.target) ||
          event.target.closest("a,button") ||
          event.key === "Escape"
        )
          menu.open = false;
      }
    }
    function shortcuts(event) {
      if (event.key === "Escape") {
        setDrawer(false);
        closeMenus(event);
      }
    }
    function syncTheme(event) {
      if (event.key === "campus-space-theme")
        setDark(event.newValue === "dark");
    }
    window.addEventListener("storage", syncTheme);
    document.addEventListener("keydown", shortcuts);
    document.addEventListener("click", closeMenus);
    return () => {
      window.removeEventListener("storage", syncTheme);
      document.removeEventListener("keydown", shortcuts);
      document.removeEventListener("click", closeMenus);
    };
  }, []);
  useEffect(() => {
    localStorage.setItem("cs-sidebar", collapsed ? "collapsed" : "open");
  }, [collapsed]);
  const [dark, setDark] = useState(
    () => localStorage.getItem("campus-space-theme") === "dark",
  );
  const location = useLocation();
  const groups = menuForAccount(account);
  const activePath = menuPath(location.pathname, groups);
  useEffect(() => {
    document.documentElement.classList.toggle("dark", dark);
    localStorage.setItem("campus-space-theme", dark ? "dark" : "light");
  }, [dark]);
  useEffect(() => {
    setDrawer(false);
    const hasActivePage = (group) =>
      group.items.some(([path]) => path === activePath);
    const groups = menuForAccount(account);
    const parent = groups.find(
      (group) => hasActivePage(group) || group.groups?.some(hasActivePage),
    );
    const activeGroup = parent?.groups?.find(hasActivePage) ?? parent;
    if (parent)
      setClosedGroups((old) =>
        old.filter(
          (title) => title !== parent.title && title !== activeGroup.title,
        ),
      );
    window.scrollTo(0, 0);
    document.title =
      (location.pathname === "/rooms/qr-codes"
        ? "Cetak QR Ruangan"
        : (activeGroup?.items.find(([path]) => path === activePath)?.[1] ??
          "Dashboard")) + " · Campus Space";
  }, [location.pathname, location.search, activePath, account]);
  if (
    window.self !== window.top &&
    new URLSearchParams(location.search).has("preview")
  ) {
    return (
      <main className="cs-content mg-preview-body" inert>
        {children}
      </main>
    );
  }
  return (
    <div className={"cs-shell" + (collapsed ? " is-collapsed" : "")}>
      <aside
        className="cs-sidebar"
        data-open={drawer}
        aria-label="Menu aplikasi"
      >
        <div className="flex items-start justify-between gap-2">
          <Link className="cs-sidebar-brand" to="/dashboard">
            <Brand />
          </Link>
          <button
            className="cs-icon-btn cs-desktop-menu"
            aria-label="Ubah ukuran sidebar"
            aria-expanded={!collapsed}
            onClick={() => setCollapsed(!collapsed)}
          >
            <PanelLeft className="cs-icon" />
          </button>
          <button
            className="cs-icon-btn cs-drawer-toggle"
            data-drawer-close=""
            aria-label="Tutup menu"
            onClick={() => setDrawer(false)}
          >
            <X className="cs-icon" />
          </button>
        </div>
        <nav aria-label="Navigasi utama">
          {groups.map((group) => (
            <SidebarGroup
              key={group.title + (desktop && collapsed ? "-compact" : "")}
              group={group}
              activePath={activePath}
              compact={desktop && collapsed}
              closedGroups={closedGroups}
              onSelect={() => setDrawer(false)}
              onToggle={(title) =>
                setClosedGroups((old) =>
                  old.includes(title)
                    ? old.filter((closed) => closed !== title)
                    : [...old, title],
                )
              }
            />
          ))}
        </nav>
      </aside>
      {drawer && (
        <button
          className="cs-drawer-overlay"
          onClick={() => setDrawer(false)}
          aria-label="Tutup menu"
        />
      )}
      <div className="cs-main-col">
        <header className="cs-topbar">
          <button
            className="cs-icon-btn cs-drawer-toggle"
            aria-label="Buka menu"
            onClick={() => setDrawer(true)}
          >
            <Menu className="cs-icon" />
          </button>
          <Link className="cs-topbar-brand" to="/dashboard">
            Campus Space
          </Link>
          <div className="cs-navbar-tools">
            <details className="cs-profile-menu cs-notices" name="navbar-menu">
              <summary className="cs-nav-control" aria-label="Notifikasi">
                <Bell size={18} />
                {pending.length > 0 && (
                  <span className="notification-count">
                    {pending.length > 9 ? "9+" : pending.length}
                  </span>
                )}
              </summary>
              <div className="cs-profile-panel">
                <strong>Notifikasi</strong>
                {pending.slice(0, 3).map((b) => (
                  <Link
                    key={b.id}
                    className="cs-notice-item"
                    to={"/peminjaman/" + b.id}
                  >
                    {b.title}
                    <span>
                      {b.date} · {b.start}–{b.end} WIB
                    </span>
                  </Link>
                ))}
                {pending.length ? (
                  <Link
                    to={
                      borrower
                        ? "/riwayat-booking?status=pending"
                        : "/admin/approval-pengajuan"
                    }
                    className="cs-link"
                  >
                    {borrower
                      ? "Lihat pengajuan saya"
                      : "Tinjau " + pending.length + " pengajuan"}
                  </Link>
                ) : (
                  <p>Tidak ada pengajuan menunggu.</p>
                )}
              </div>
            </details>
            <button
              className="cs-icon-btn cs-theme-toggle"
              aria-label="Mode gelap"
              aria-pressed={dark}
              onClick={() => setDark(!dark)}
            >
              {dark ? <Sun size={18} /> : <Moon size={18} />}
            </button>
          </div>
          <details
            className="cs-profile-menu cs-account-menu"
            name="navbar-menu"
          >
            <summary aria-label="Menu profil">
              <span className="cs-avatar">
                {account.name
                  .split(/\s+/)
                  .slice(0, 2)
                  .map((word) => word[0])
                  .join("")
                  .toUpperCase()}
              </span>
              <span className="hidden sm:block">
                <span className="cs-user-name">{account.name}</span>
                <span className="cs-user-role">
                  {accountRoleLabels[accountRole(account)]}
                </span>
              </span>
              <ChevronDown className="profile-chevron" />
            </summary>
            <div className="cs-profile-panel">
              <Link className="cs-btn cs-btn-secondary cs-btn-sm" to="/profil">
                <UserRound size={15} />
                Profil
              </Link>
              <button
                className="cs-btn cs-btn-primary cs-btn-sm"
                onClick={onLogout}
              >
                <LogOut size={15} />
                Keluar
              </button>
            </div>
          </details>
        </header>
        <main className="cs-content" id="main-content">
          {children}
        </main>
      </div>
    </div>
  );
}

export function PageHeading({
  title,
  description,
  children,
}) {
  return (
    <header className="page-heading">
      <div className="cs-heading-row">
        <div className="min-w-0">
          <h1 className="cs-page-title">{title}</h1>
        </div>
      </div>
      {(children || description) && (
        <div className="cs-heading-row">
          {description && <p className="cs-page-description">{description}</p>}
          {children && <div className="cs-page-actions">{children}</div>}
        </div>
      )}
    </header>
  );
}
