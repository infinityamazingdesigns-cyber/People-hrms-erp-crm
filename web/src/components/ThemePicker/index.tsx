// Colour theme + light / dark / system for the new look. Saved to the login (api/v1/prefs.php);
// an access preview is read-only, so there the pick stays in this browser for the visit.
import { BgColorsOutlined, CheckOutlined } from '@ant-design/icons';
import { App, Button, Popover, Segmented, Space, Tooltip, Typography } from 'antd';
import { apiPost } from '@/services/api';
import type { HomeStyle, Theme, ThemeMode } from '@/services/site';

type Props = { theme: Theme; csrf: string; preview: boolean; onChange: (t: Theme) => void };

export default function ThemePicker({ theme, csrf, preview, onChange }: Props) {
  const { message } = App.useApp();
  const save = async (pick: { theme?: string; mode?: ThemeMode; home?: HomeStyle }) => {
    const c = theme.choices.find((x) => x.key === (pick.theme ?? theme.key)) ?? theme.choices[0];
    const mode = pick.mode ?? theme.mode;
    const home = pick.home ?? theme.home;
    onChange({ ...theme, key: c.key, primary: c.primary, accent: c.accent, mode, home });
    if (preview) return;
    try {
      // Always the whole pick, so two quick clicks can never leave half of it behind.
      const r = await apiPost<{ ok: boolean; theme: Theme }>('prefs.php', { theme: c.key, mode, home }, csrf);
      onChange(r.theme);
    } catch (e) {
      message.warning((e as Error).message || 'Not saved — it applies to this visit only.');
    }
  };

  const content = (
    <Space orientation="vertical" size={12} style={{ width: 268 }}>
      <Typography.Text type="secondary">Colour</Typography.Text>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(4, 1fr)', gap: 10 }}>
        {theme.choices.map((c) => (
          <Tooltip key={c.key} title={c.label + (c.key === theme.orgDefault ? ' (company default)' : '')}>
            <button
              type="button"
              aria-label={c.label}
              aria-pressed={c.key === theme.key}
              onClick={() => save({ theme: c.key })}
              style={{
                width: 44,
                height: 44,
                borderRadius: 10,
                cursor: 'pointer',
                border: c.key === theme.key ? `2px solid ${c.primary}` : '1px solid rgba(128,128,128,.3)',
                boxShadow: c.key === theme.key ? `0 0 0 2px ${c.primary}33` : undefined,
                background: `linear-gradient(135deg, ${c.primary} 0 62%, ${c.accent} 62% 100%)`,
                color: '#fff',
                display: 'grid',
                placeItems: 'center',
              }}
            >
              {c.key === theme.key && <CheckOutlined />}
            </button>
          </Tooltip>
        ))}
      </div>
      <Typography.Text type="secondary">Mode</Typography.Text>
      <Segmented
        block
        value={theme.mode}
        onChange={(v) => save({ mode: v as ThemeMode })}
        options={[
          { label: 'Light', value: 'light' },
          { label: 'Dark', value: 'dark' },
          { label: 'System', value: 'auto' },
        ]}
      />
      <Typography.Text type="secondary">Home screen</Typography.Text>
      <Segmented
        block
        size="small"
        value={theme.home}
        onChange={(v) => save({ home: v as HomeStyle })}
        options={[
          { label: 'Auto', value: 'auto', title: 'Cockpit for leaders, My day for everyone else' },
          { label: 'Cockpit', value: 'cockpit' },
          { label: 'My day', value: 'myday' },
          { label: 'Simple', value: 'simple', title: 'Just your modules' },
        ]}
      />
      {preview && <Typography.Text type="warning">Access preview: not saved.</Typography.Text>}
    </Space>
  );

  return (
    <Popover content={content} title="Appearance" trigger="click" placement="bottomRight">
      <Button type="text" icon={<BgColorsOutlined />} aria-label="Appearance" />
    </Popover>
  );
}
