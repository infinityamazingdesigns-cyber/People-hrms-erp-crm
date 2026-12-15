// Talks to the PHP site. The built app lives at <site>/app/, so the site is one folder up.

export type MenuItem = { key: string; name: string; href?: string; route?: string };
export type MenuGroup = { key: string; name: string; items: MenuItem[] };
export type ThemeMode = 'light' | 'dark' | 'auto';
export type ThemeChoice = { key: string; label: string; primary: string; accent: string };
export type HomeStyle = 'auto' | 'cockpit' | 'myday' | 'simple';
export type Theme = {
  key: string;
  primary: string;
  accent: string;
  mode: ThemeMode;
  orgDefault: string;
  choices: ThemeChoice[];
  home: HomeStyle;
  orgHome: HomeStyle;
};
export type Me = {
  user: { name: string; username: string; roles: string[]; owner: boolean; preview: string | null };
  org: { name: string; logo: string; primary: string; accent: string };
  menu: MenuGroup[];
  theme: Theme;
  csrf: string;
  version: string;
};

const DEV = process.env.NODE_ENV === 'development';

/** Absolute URL of a classic page (site-relative path from the catalog). */
export function site(path: string): string {
  return DEV ? `/${path}` : new URL(`../${path}`, window.location.href).href;
}

/** Signed-in login, menu and organisation look. Sends the browser to sign-in when the session is gone. */
export async function fetchMe(): Promise<Me | undefined> {
  const r = await fetch(site('api/v1/me.php'), { credentials: 'same-origin', headers: { Accept: 'application/json' } });
  if (r.status === 401) {
    window.location.href = site('login.php');
    return undefined;
  }
  // A first sign-in that must change its password is redirected to an HTML page by the site: let the site decide.
  if (!r.ok || !(r.headers.get('content-type') || '').includes('application/json')) {
    window.location.href = site('index.php');
    return undefined;
  }
  return (await r.json()) as Me;
}
