import { Link, router, usePage } from '@inertiajs/react';
import {
  Buildings,
  CalendarCheck,
  CalendarDots,
  CaretDown,
  ChartBar,
  ChalkboardTeacher,
  ClockCounterClockwise,
  FileText,
  GearSix,
  IdentificationCard,
  List,
  LockKey,
  QrCode,
  SignOut,
  Student,
  UsersThree,
  X,
} from '@phosphor-icons/react';
import { Fragment, useEffect, useId, useState } from 'react';
import brandLogoHorizontal from '../../images/logo-presensiqr-horizontal.png';
import { SharedPageProps } from '../types/attendance';

interface SubNavItem {
  id: string;
  href: string;
  label: string;
  icon: React.ReactNode;
  isActive: (currentPath: string, activeTarget: string) => boolean;
}

interface NavItem {
  id: string;
  href: string;
  matchPrefix: string[];
  label: string;
  icon: React.ReactNode;
  visible: boolean;
  section: string;
  children?: SubNavItem[];
}

function useNavModel() {
  const { props, url } = usePage<SharedPageProps & { filters?: { target?: string } }>();
  const currentUser = props.auth.user;

  if (!currentUser) {
    return { navItems: [] as NavItem[], roleLabel: '', initials: '', currentPath: url, activeTarget: 'student' };
  }

  const queryString = url.includes('?') ? url.split('?')[1] : '';
  const urlTarget = new URLSearchParams(queryString).get('target');
  const activeTarget = urlTarget ?? props.filters?.target ?? 'student';

  const isAdmin = currentUser.role === 'admin';
  const isPiket = currentUser.role === 'piket';
  const isManager = isAdmin || isPiket;

  const reportSubItems: SubNavItem[] =
    isManager
      ? [
          {
            id: 'reports-teacher',
            href: '/reports/daily?target=teacher',
            label: 'Laporan Guru',
            icon: <ChalkboardTeacher size={16} className="icon-blue" aria-hidden="true" />,
            isActive: (path, target) =>
              path.startsWith('/reports') &&
              path !== '/reports/logs' &&
              path !== '/reports/monthly' &&
              target === 'teacher',
          },
          {
            id: 'reports-student',
            href: '/reports/daily?target=student',
            label: 'Laporan Siswa',
            icon: <Student size={16} className="icon-green" aria-hidden="true" />,
            isActive: (path, target) =>
              path.startsWith('/reports') &&
              path !== '/reports/logs' &&
              path !== '/reports/monthly' &&
              target !== 'teacher',
          },
          {
            id: 'reports-monthly',
            href: '/reports/monthly',
            label: 'Rekap Bulanan',
            icon: <CalendarDots size={16} className="icon-orange" aria-hidden="true" />,
            isActive: (path) => path === '/reports/monthly',
          },
          ...(isAdmin
            ? [
                {
                  id: 'reports-logs',
                  href: '/reports/logs',
                  label: 'Audit Log',
                  icon: <ClockCounterClockwise size={16} className="icon-purple" aria-hidden="true" />,
                  isActive: (path: string) => path === '/reports/logs',
                },
              ]
            : []),
        ]
      : currentUser.role === 'wali_kelas'
        ? [
            {
              id: 'reports-daily-wali',
              href: '/reports/daily',
              label: 'Laporan Harian',
              icon: <FileText size={16} className="icon-blue" aria-hidden="true" />,
              isActive: (path) => path === '/reports/daily' || path === '/reports',
            },
            {
              id: 'reports-monthly-wali',
              href: '/reports/monthly',
              label: 'Rekap Bulanan',
              icon: <CalendarDots size={16} className="icon-orange" aria-hidden="true" />,
              isActive: (path) => path === '/reports/monthly',
            },
          ]
        : [];

  const scheduleSubItem: SubNavItem = {
    id: 'master-schedules',
    href: '/teaching-schedules',
    label: 'Jadwal Mengajar',
    icon: <CalendarCheck size={16} className="icon-pink" aria-hidden="true" />,
    isActive: (path) => path.startsWith('/teaching-schedules'),
  };

  const masterSubItems: SubNavItem[] = isAdmin
    ? [
        {
          id: 'master-students',
          href: '/students',
          label: 'Data Siswa',
          icon: <Student size={16} className="icon-cyan" aria-hidden="true" />,
          isActive: (path) => path.startsWith('/students'),
        },
        {
          id: 'master-teachers',
          href: '/teachers',
          label: 'Data Guru',
          icon: <ChalkboardTeacher size={16} className="icon-teal" aria-hidden="true" />,
          isActive: (path) => path.startsWith('/teachers'),
        },
        {
          id: 'master-classes',
          href: '/classes',
          label: 'Data Kelas',
          icon: <Buildings size={16} className="icon-amber" aria-hidden="true" />,
          isActive: (path) => path.startsWith('/classes'),
        },
        scheduleSubItem,
      ]
    : isPiket
      ? [scheduleSubItem]
      : [];

  const allNavItems: NavItem[] = [
    {
      id: 'dashboard',
      href: '/dashboard',
      matchPrefix: ['/dashboard'],
      label: 'Dashboard',
      icon: <ChartBar size={18} className="icon-blue" aria-hidden="true" />,
      visible: currentUser.role !== 'guru',
      section: 'Menu Utama',
    },
    {
      id: 'guru',
      href: '/guru',
      matchPrefix: ['/guru'],
      label: 'Presensi Saya',
      icon: <ChalkboardTeacher size={18} className="icon-teal" aria-hidden="true" />,
      visible: currentUser.role === 'guru',
      section: 'Menu Utama',
    },
    {
      id: 'kiosk',
      href: '/kiosk',
      matchPrefix: ['/kiosk'],
      label: 'Pemindai QR',
      icon: <QrCode size={18} className="icon-violet" aria-hidden="true" />,
      visible: currentUser.role === 'admin' || currentUser.role === 'piket',
      section: 'Menu Utama',
    },
    {
      id: 'reports',
      href: '/reports/daily',
      matchPrefix: ['/reports'],
      label: currentUser.role === 'wali_kelas' ? 'Laporan & RDM' : 'Laporan',
      icon: <FileText size={18} className="icon-green" aria-hidden="true" />,
      visible: isManager || currentUser.role === 'wali_kelas',
      section: currentUser.role === 'wali_kelas' ? 'Perwalian' : 'Manajemen',
      children: reportSubItems,
    },
    {
      id: 'master',
      href: isAdmin ? '/students' : '/teaching-schedules',
      matchPrefix: isAdmin ? ['/students', '/teachers', '/classes', '/teaching-schedules'] : ['/teaching-schedules'],
      label: 'Data Master',
      icon: <UsersThree size={18} className="icon-amber" aria-hidden="true" />,
      visible: isManager,
      section: 'Manajemen',
      children: masterSubItems,
    },
    {
      id: 'cards',
      href: '/cards',
      matchPrefix: ['/cards'],
      label: 'Kartu QR',
      icon: <IdentificationCard size={18} className="icon-pink" aria-hidden="true" />,
      visible: isAdmin,
      section: 'Manajemen',
    },
    {
      id: 'wali-cards',
      href: '/cards',
      matchPrefix: ['/cards'],
      label: 'Kartu QR Siswa',
      icon: <IdentificationCard size={18} className="icon-pink" aria-hidden="true" />,
      visible: currentUser.role === 'wali_kelas',
      section: 'Perwalian',
    },
    {
      id: 'settings',
      href: '/settings/school',
      matchPrefix: ['/settings', '/attendance-rules', '/holidays', '/academic-years'],
      label: 'Pengaturan',
      icon: <GearSix size={18} className="icon-indigo" aria-hidden="true" />,
      visible: currentUser.role === 'admin',
      section: 'Sistem',
    },
  ];

  const roleLabel =
    currentUser.role === 'admin'
      ? 'Super Admin'
      : currentUser.role === 'piket'
        ? 'Petugas Piket'
        : currentUser.role === 'guru'
          ? 'Guru'
          : 'Wali Kelas';

  const initials = currentUser.name
    .split(' ')
    .slice(0, 2)
    .map((w) => w[0])
    .join('')
    .toUpperCase();

  return {
    navItems: allNavItems.filter((item) => item.visible),
    roleLabel,
    initials,
    currentPath: url.split('?')[0],
    activeTarget,
  };
}

function NavMenuList({
  navItems,
  currentPath,
  activeTarget,
  listClassName,
  onNavigate,
}: {
  navItems: NavItem[];
  currentPath: string;
  activeTarget: string;
  listClassName: string;
  onNavigate?: () => void;
}) {
  const instanceId = useId();
  const [expandedGroups, setExpandedGroups] = useState<Record<string, boolean>>(() => {
    const initial: Record<string, boolean> = {};
    for (const item of navItems) {
      if (item.children && item.children.length > 0 && item.matchPrefix.some((p) => currentPath.startsWith(p))) {
        initial[item.id] = true;
      }
    }
    return initial;
  });

  useEffect(() => {
    setExpandedGroups((prev) => {
      let changed = false;
      const next = { ...prev };
      for (const item of navItems) {
        if (item.children && item.children.length > 0 && item.matchPrefix.some((p) => currentPath.startsWith(p))) {
          if (!next[item.id]) {
            next[item.id] = true;
            changed = true;
          }
        }
      }
      return changed ? next : prev;
    });
  }, [currentPath, navItems]);

  return (
    <ul className={listClassName}>
      {navItems.map((item, index) => {
        const isCurrentGroup = item.matchPrefix.some((prefix) => currentPath.startsWith(prefix));
        const hasChildren = Boolean(item.children && item.children.length > 0);
        const sectionLabel =
          item.section !== navItems[index - 1]?.section ? (
            <li className="nav-section-label" aria-hidden="true">
              {item.section}
            </li>
          ) : null;

        if (hasChildren && item.children) {
          const isExpanded = Boolean(expandedGroups[item.id]);
          const submenuId = `${instanceId}-submenu-${item.id}`;

          return (
            <Fragment key={item.id}>
              {sectionLabel}
              <li>
                <button
                  type="button"
                  className="nav-link"
                  aria-expanded={isExpanded}
                  aria-controls={submenuId}
                  data-active-group={isCurrentGroup ? 'true' : undefined}
                  onClick={() =>
                    setExpandedGroups((prev) => ({
                      ...prev,
                      [item.id]: !prev[item.id],
                    }))
                  }
                >
                  <md-ripple />
                  {item.icon}
                  <span>{item.label}</span>
                  <CaretDown size={15} className="nav-link-chevron" aria-hidden="true" />
                </button>
                <ul id={submenuId} className="nav-submenu-list" hidden={!isExpanded}>
                  {item.children.map((sub) => {
                    const isSubCurrent = sub.isActive(currentPath, activeTarget);
                    return (
                      <li key={sub.id}>
                        <Link
                          href={sub.href}
                          className="nav-link nav-sublink"
                          prefetch
                          cacheFor="30s"
                          aria-current={isSubCurrent ? 'page' : undefined}
                          onClick={onNavigate}
                        >
                          <md-ripple />
                          {sub.icon}
                          <span>{sub.label}</span>
                        </Link>
                      </li>
                    );
                  })}
                </ul>
              </li>
            </Fragment>
          );
        }

        return (
          <Fragment key={item.id}>
            {sectionLabel}
            <li>
              <Link
                href={item.href}
                className="nav-link"
                prefetch
                cacheFor="30s"
                aria-current={isCurrentGroup ? 'page' : undefined}
                onClick={onNavigate}
              >
                <md-ripple />
                {item.icon}
                <span>{item.label}</span>
              </Link>
            </li>
          </Fragment>
        );
      })}
    </ul>
  );
}

export function AppSidebar() {
  const { props } = usePage<SharedPageProps>();
  const currentUser = props.auth.user;
  const { navItems, currentPath, activeTarget } = useNavModel();

  if (!currentUser) return null;

  return (
    <aside className="app-sidebar no-print" aria-label="Sidebar Navigasi">
      <Link
        href={
          currentUser.role === 'piket'
            ? '/kiosk'
            : currentUser.role === 'guru'
              ? '/guru'
              : '/dashboard'
        }
        prefetch
        cacheFor="30s"
        className="sidebar-brand"
      >
        <img
          src={brandLogoHorizontal}
          alt="PresensiQR"
          className="sidebar-brand-logo"
          width={900}
          height={300}
        />
      </Link>

      <nav className="sidebar-nav" aria-label="Navigasi Utama">
        <NavMenuList
          navItems={navItems}
          currentPath={currentPath}
          activeTarget={activeTarget}
          listClassName="sidebar-nav-list"
        />
      </nav>
    </aside>
  );
}

export function AppMobileNav() {
  const { props } = usePage<SharedPageProps>();
  const currentUser = props.auth.user;
  const { navItems, currentPath, activeTarget } = useNavModel();
  const [menuOpen, setMenuOpen] = useState(false);

  useEffect(() => {
    const pop = document.getElementById('mobile-nav-popover');
    if (!pop) return;

    const handleToggle = (event: Event) => {
      const state = (event as Event & { newState?: string }).newState;
      setMenuOpen(state === 'open');
    };

    pop.addEventListener('toggle', handleToggle);
    return () => pop.removeEventListener('toggle', handleToggle);
  }, [currentUser]);

  if (!currentUser) return null;

  const items = [
    {
      id: 'dashboard',
      href: '/dashboard',
      label: 'Dashboard',
      icon: <ChartBar size={22} className="icon-blue" aria-hidden="true" />,
      visible: currentUser.role !== 'guru',
      isActive: () => currentPath === '/dashboard' || currentPath.startsWith('/dashboard/'),
    },
    {
      id: 'guru',
      href: '/guru',
      label: 'Presensi Saya',
      icon: <ChalkboardTeacher size={22} className="icon-teal" aria-hidden="true" />,
      visible: currentUser.role === 'guru',
      isActive: () => currentPath.startsWith('/guru'),
    },
    {
      id: 'kiosk',
      href: '/kiosk',
      label: 'Pemindai QR',
      icon: <QrCode size={22} className="icon-violet" aria-hidden="true" />,
      visible: currentUser.role === 'admin' || currentUser.role === 'piket',
      isActive: () => currentPath.startsWith('/kiosk'),
    },
  ].filter((item) => item.visible);

  return (
    <>
      <nav className="mobile-bottom-nav no-print" aria-label="Menu Utama Seluler">
        {items.map((item) => {
          const active = item.isActive();

          return (
            <Link
              key={item.id}
              href={item.href}
              prefetch
              cacheFor="30s"
              className="mobile-bottom-nav-item"
              aria-label={item.label}
              title={item.label}
              aria-current={active ? 'page' : undefined}
            >
              <md-ripple />
              {item.icon}
              <span className="mobile-bottom-nav-label">{item.label}</span>
            </Link>
          );
        })}

        <button
          type="button"
          className="mobile-bottom-nav-item mobile-bottom-nav-menu"
          aria-controls="mobile-nav-popover"
          aria-expanded={menuOpen}
          aria-label="Menu"
          title="Menu"
          {...({ popoverTarget: 'mobile-nav-popover', popoverTargetAction: 'toggle' } as Record<string, string>)}
        >
          <md-ripple />
          <List size={22} className="icon-teal" aria-hidden="true" />
          <span className="mobile-bottom-nav-label">Menu</span>
        </button>
      </nav>

      <nav
        id="mobile-nav-popover"
        className="mobile-menu-popover"
        aria-label="Menu Navigasi Seluler"
        {...({ popover: 'auto' } as Record<string, string>)}
      >
        <div className="mobile-menu-head">
          <span className="mobile-menu-heading">Menu</span>
          <button
            type="button"
            className="mobile-menu-close"
            aria-label="Tutup menu"
            title="Tutup menu"
            {...({ popoverTarget: 'mobile-nav-popover', popoverTargetAction: 'hide' } as Record<string, string>)}
          >
            <md-ripple />
            <X size={17} weight="bold" aria-hidden="true" />
          </button>
        </div>

        <NavMenuList
          navItems={navItems}
          currentPath={currentPath}
          activeTarget={activeTarget}
          listClassName="mobile-menu-list"
          onNavigate={() => {
            const pop = document.getElementById('mobile-nav-popover') as HTMLElement & {
              hidePopover?: () => void;
            };
            pop?.hidePopover?.();
          }}
        />
      </nav>
    </>
  );
}

export function AppTopbar({
  kioskLocked = false,
  onRequestUnlock,
  topbarSlotRef,
}: {
  kioskLocked?: boolean;
  onRequestUnlock?: () => void;
  topbarSlotRef?: (element: HTMLDivElement | null) => void;
}) {
  const { props, url } = usePage<SharedPageProps>();
  const currentUser = props.auth.user;
  const { roleLabel, initials } = useNavModel();

  if (!currentUser) return null;

  const isKioskPage = url.split('?')[0].startsWith('/kiosk');

  return (
    <header className="topbar no-print">
      <div className="topbar-inner">
        <div className="topbar-left">
          {!kioskLocked ? (
            !isKioskPage && (
              <div className="mobile-brand-trigger">
                <img
                  src={brandLogoHorizontal}
                  alt="PresensiQR"
                  className="mobile-brand-logo"
                  width={900}
                  height={300}
                />
              </div>
            )
          ) : (
            <div className="status-tag" data-tone="warn">
              <LockKey size={15} weight="bold" aria-hidden="true" />
              <span>Mode Pemindai QR Terkunci</span>
            </div>
          )}
        </div>

        <div className="topbar-actions">
          <div className="topbar-kiosk-slot" ref={topbarSlotRef} />
          {kioskLocked ? (
            <button type="button" className="btn btn-primary btn-sm" onClick={onRequestUnlock}>
              <md-ripple />
              <LockKey size={16} aria-hidden="true" />
              <span>Buka Kunci</span>
            </button>
          ) : (
            <>
              <button
                type="button"
                className="account-trigger"
                aria-controls="account-menu-popover"
                aria-label={`Menu akun ${currentUser.name} (${roleLabel})`}
                title={`${currentUser.name} • ${roleLabel}`}
                {...({ popoverTarget: 'account-menu-popover', popoverTargetAction: 'toggle' } as Record<string, string>)}
              >
                <md-ripple />
                <span className="account-trigger-avatar">{initials}</span>
              </button>

              <div
                id="account-menu-popover"
                className="account-popover"
                {...({ popover: 'auto' } as Record<string, string>)}
              >
                <div className="account-popover-header">
                  <span className="account-trigger-avatar account-popover-avatar">{initials}</span>
                  <div style={{ minInlineSize: 0 }}>
                    <div className="user-chip-name">{currentUser.name}</div>
                    <div className="user-chip-role" style={{ overflowWrap: 'anywhere' }}>
                      {currentUser.username}
                    </div>
                    <div className="user-chip-role">{roleLabel}</div>
                  </div>
                </div>
                <md-divider />
                <div style={{ paddingTop: '0.5rem' }}>
                  <button
                    type="button"
                    className="nav-link"
                    onClick={() => {
                      const pop = document.getElementById('account-menu-popover') as HTMLElement & {
                        hidePopover?: () => void;
                      };
                      pop?.hidePopover?.();
                      router.flushAll();
                      router.post('/logout');
                    }}
                  >
                    <md-ripple />
                    <SignOut size={18} className="icon-red" aria-hidden="true" />
                    <span>Keluar</span>
                  </button>
                </div>
              </div>
            </>
          )}
        </div>
      </div>
    </header>
  );
}
