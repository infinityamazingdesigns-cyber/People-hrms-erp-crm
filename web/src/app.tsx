// WorkNest HR web shell: Ant Design Pro layout around the signed-in login's own menu (module_menu() on the server).
import {
  AppstoreOutlined,
  LogoutOutlined,
  MoonOutlined,
  RollbackOutlined,
  SunOutlined,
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
import { ErrorBoundary, OfflineBanner } from '@/components';
import HeaderDropdown from '@/components/HeaderDropdown';
import { fetchMe, type Me, site } from '@/services/site';

dayjs.extend(relativeTime);
dayjs.locale('en');

type Dark = boolean;
const THEME_KEY = 'wn-theme'; // shared with the classic shell (assets/shell.js): 'dark' | 'light' | unset

function readDark(): Dark {
  try {
    const t = localStorage.getItem(THEME_KEY);
    if (t) return t === 'dark';
  } catch {}
  return window.matchMedia?.('(prefers-color-scheme: dark)').matches ?? false;
}

export type InitialState = { me?: Me; dark: Dark };

export async function getInitialState(): Promise<InitialState> {
  const me = await fetchMe();
  if (me) document.title = me.org.name || 'WorkNest HR';
  return { me, dark: readDark() };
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
  const dark = !!st?.dark;
  const toggleDark = () => {
    const nx = !dark;
    try {
      localStorage.setItem(THEME_KEY, nx ? 'dark' : 'light');
    } catch {}
    setInitialState((s) => ({ ...(s as InitialState), dark: nx }));
  };
  return {
    title: me?.org.name || 'WorkNest HR',
    logo: me?.org.logo || false,
    navTheme: dark ? 'realDark' : 'light',
    colorPrimary: me?.org.primary,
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
      <Tooltip key="theme" title={dark ? 'Light' : 'Dark'}>
        <Button type="text" icon={dark ? <SunOutlined /> : <MoonOutlined />} aria-label="Light or dark" onClick={toggleDark} />
      </Tooltip>,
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
          token: me ? (dark ? { colorPrimary: me.org.primary } : { colorPrimary: me.org.primary, colorLink: me.org.primary }) : {},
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
