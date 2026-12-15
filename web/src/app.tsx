// WorkNest HR web shell: Ant Design Pro layout around the signed-in login's own menu (module_menu() on the server).
import {
  AppstoreOutlined,
  LogoutOutlined,
  RollbackOutlined,
  UserOutlined,
} from '@ant-design/icons';
import type { MenuDataItem } from '@ant-design/pro-components';
import type { RunTimeLayoutConfig } from '@umijs/max';
import { Link } from '@umijs/max';
import { Alert, Button, ConfigProvider, Tooltip, theme as antTheme } from 'antd';
import enUS from 'antd/locale/en_US';
import dayjs from 'dayjs';
import 'dayjs/locale/en';
import relativeTime from 'dayjs/plugin/relativeTime';
import type React from 'react';
import { ErrorBoundary, OfflineBanner, ThemePicker } from '@/components';
import HeaderDropdown from '@/components/HeaderDropdown';
import { fetchMe, type Me, site, type Theme } from '@/services/site';

dayjs.extend(relativeTime);
dayjs.locale('en');

const THEME_KEY = 'wn-theme'; // shared with the classic shell (assets/shell.js): 'dark' | 'light' | unset

const sysDark = () => window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false;
const isDark = (t?: Theme) => (t?.mode === 'auto' || !t ? sysDark() : t.mode === 'dark');

/** A very dark brand colour is lifted towards white in dark mode, so links and tabs stay readable. */
function forDark(hex: string): string {
  const n = Number.parseInt(hex.slice(1), 16);
  const ch = [(n >> 16) & 255, (n >> 8) & 255, n & 255];
  const lum = ch.map((v) => {
    const c = v / 255;
    return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
  });
  const L = 0.2126 * lum[0] + 0.7152 * lum[1] + 0.0722 * lum[2];
  if (L >= 0.12) return hex;
  const mix = L < 0.04 ? 0.55 : 0.35;
  return `#${ch.map((v) => Math.round(v + (255 - v) * mix).toString(16).padStart(2, '0')).join('')}`;
}

export type InitialState = { me?: Me; theme?: Theme };

export async function getInitialState(): Promise<InitialState> {
  const me = await fetchMe();
  if (me) document.title = me.org.name || 'WorkNest HR';
  return { me, theme: me?.theme };
}

/** Server menu → Pro menu. Classic pages keep their href; rebuilt screens use their route. */
function toMenu(me?: Me): MenuDataItem[] {
  const home: MenuDataItem = { path: '/home', name: 'Home', icon: <AppstoreOutlined /> };
  return [
    home,
    ...(me?.menu ?? []).map((g) => ({
      key: `g:${g.key}`,
      path: `/g/${g.key}`,
      name: g.name,
      children: g.items.map((i) =>
        i.route ? { key: i.key, path: i.route, name: i.name } : { key: i.key, path: `/classic/${i.key}`, name: i.name, href: i.href },
      ),
    })),
  ];
}

export const layout: RunTimeLayoutConfig = ({ initialState, setInitialState }) => {
  const st = initialState as InitialState | undefined;
  const me = st?.me;
  const theme = st?.theme;
  const dark = isDark(theme);
  const base = theme?.primary ?? me?.org.primary;
  const primary = base && dark ? forDark(base) : base;
  // The page behind the layout follows the mode too, so long pages never show a white band when scrolled.
  if (typeof document !== 'undefined') {
    document.documentElement.style.colorScheme = dark ? 'dark' : 'light';
    document.body.style.background = dark ? '#000' : '#f5f5f5';
  }
  const setTheme = (t: Theme) => {
    try {
      if (t.mode === 'auto') localStorage.removeItem(THEME_KEY);
      else localStorage.setItem(THEME_KEY, t.mode);
    } catch {}
    setInitialState((s) => ({ ...(s as InitialState), theme: t }));
  };
  return {
    title: me?.org.name || 'WorkNest HR',
    logo: me?.org.logo || false,
    navTheme: dark ? 'realDark' : 'light',
    colorPrimary: primary,
    token: primary
      ? {
          sider: {
            colorTextMenuSelected: primary,
            colorBgMenuItemSelected: `${primary}1F`,
            colorTextMenuItemHover: primary,
          },
          header: { colorTextMenuSelected: primary },
        }
      : undefined,
    menu: { locale: false, params: { v: me?.version }, request: async () => toMenu(me) },
    menuItemRender: (item, dom) => {
      const href = (item as MenuDataItem & { href?: string }).href;
      if (href) return <a href={site(href)}>{dom}</a>;
      return item.path ? <Link to={item.path}>{dom}</Link> : dom;
    },
    actionsRender: () => [
      <Tooltip key="classic" title="Classic view">
        <Button type="text" icon={<RollbackOutlined />} aria-label="Classic view" href={site('index.php')} />
      </Tooltip>,
      theme && me && <ThemePicker key="theme" theme={theme} csrf={me.csrf} preview={!!me.user.preview} onChange={setTheme} />,
    ],
    avatarProps: me
      ? {
          icon: <UserOutlined />,
          title: me.user.name,
          size: 'small',
          render: (_, dom) => (
            <HeaderDropdown
              placement="bottomRight"
              menu={{
                items: [
                  { key: 'account', icon: <UserOutlined />, label: <a href={site('account.php')}>My account</a> },
                  { type: 'divider' },
                  { key: 'logout', icon: <LogoutOutlined />, label: <a href={site('logout.php')}>Sign out</a> },
                ],
              }}
            >
              {dom}
            </HeaderDropdown>
          ),
        }
      : undefined,
    footerRender: () => (
      <div style={{ textAlign: 'center', padding: '16px 0', opacity: 0.6, fontSize: 12 }}>
        {me?.org.name} · WorkNest HR {me?.version}
      </div>
    ),
    childrenRender: (children) => (
      <ConfigProvider
        locale={enUS}
        theme={{
          algorithm: dark ? antTheme.darkAlgorithm : antTheme.defaultAlgorithm,
          token: primary ? { colorPrimary: primary, colorLink: primary } : {},
        }}
      >
        {me?.user.preview && (
          <Alert
            type="warning"
            showIcon
            banner
            message={`Access preview as ${me.user.preview} — read-only. Sign out to end it.`}
          />
        )}
        {children}
      </ConfigProvider>
    ),
    ErrorBoundary,
  };
};

export function rootContainer(container: React.ReactNode) {
  return (
    <ConfigProvider locale={enUS}>
      <OfflineBanner />
      <ErrorBoundary>{container}</ErrorBoundary>
    </ConfigProvider>
  );
}
