// Home of the new look: the cockpit. Health index and scores (HR dashboard rules), number cards with trends
// (Dashboards rules), alerts by level and a plain-English brief — then the login's modules by group.
import {
  BulbOutlined,
  InfoCircleOutlined,
  ReloadOutlined,
  RightOutlined,
} from '@ant-design/icons';
import { PageContainer, ProCard } from '@ant-design/pro-components';
import { Link, useModel } from '@umijs/max';
import {
  Badge,
  Button,
  Empty,
  Input,
  Progress,
  Segmented,
  Skeleton,
  Space,
  Tag,
  Tooltip,
  Typography,
  theme,
} from 'antd';
import { useCallback, useEffect, useMemo, useState } from 'react';
import type { InitialState } from '@/app';
import { LevelRing, Spark } from '@/components/Mini';
import { type Cockpit, getCockpit, type Level } from '@/services/api';
import { site } from '@/services/site';

const PERIODS = [
  { label: 'Today', value: 'today' },
  { label: '7 days', value: '7d' },
  { label: 'Month', value: 'month' },
  { label: 'Quarter', value: 'quarter' },
  { label: 'Year', value: 'fy' },
];
const LEVELS: Level[] = ['high', 'medium', 'low'];
const cap = {
  fontSize: 12,
  letterSpacing: 0.5,
  textTransform: 'uppercase' as const,
};

function greeting(h: number): string {
  if (h < 12) return 'Good morning';
  if (h < 17) return 'Good afternoon';
  return 'Good evening';
}

export default function Home() {
  const { initialState } = useModel('@@initialState');
  const me = (initialState as InitialState | undefined)?.me;
  const { token } = theme.useToken();
  const primary = token.colorPrimary;
  const LEVEL: Record<Level, { color: string; text: string }> = {
    high: { color: token.colorError, text: 'High' },
    medium: { color: token.colorWarning, text: 'Medium' },
    low: { color: token.colorInfo, text: 'Low' },
  };
  const tone = (t: string) =>
    t === 'bad'
      ? token.colorError
      : t === 'warn'
        ? token.colorWarning
        : primary;
  const scoreColor = (s: number) =>
    s >= 80
      ? token.colorSuccess
      : s >= 60
        ? token.colorWarning
        : token.colorError;

  const [period, setPeriod] = useState('month');
  const [data, setData] = useState<Cockpit>();
  const [loading, setLoading] = useState(true);
  const [q, setQ] = useState('');
  const load = useCallback(async (p: string) => {
    setLoading(true);
    try {
      setData(await getCockpit(p));
    } finally {
      setLoading(false);
    }
  }, []);
  useEffect(() => {
    load(period);
  }, [load, period]);

  const groups = useMemo(() => {
    const s = q.trim().toLowerCase();
    return (me?.menu ?? [])
      .map((g) => ({
        ...g,
        items: s
          ? g.items.filter((i) => i.name.toLowerCase().includes(s))
          : g.items,
      }))
      .filter((g) => g.items.length);
  }, [me, q]);

  const open = (link: string) => {
    if (link) window.location.href = site(link);
  };

  return (
    <PageContainer
      title={`${greeting(new Date().getHours())}, ${me?.user.name ?? ''}`}
      subTitle={me?.org.name}
      extra={[
        data?.parts.cards && (
          <Segmented
            key="p"
            size="small"
            value={period}
            onChange={(v) => setPeriod(String(v))}
            options={PERIODS}
          />
        ),
        <Button
          key="r"
          type="text"
          icon={<ReloadOutlined />}
          aria-label="Refresh"
          loading={loading}
          onClick={() => load(period)}
        />,
      ]}
    >
      {loading && !data ? (
        <Skeleton active paragraph={{ rows: 8 }} />
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          {data?.parts.health && data.index !== null && (
            <div style={{ display: 'flex', flexWrap: 'wrap', gap: 16 }}>
              <ProCard
                variant="outlined"
                style={{ flex: '1 1 260px', maxWidth: 420 }}
              >
                <Typography.Text
                  type="secondary"
                  style={{ fontSize: 12, letterSpacing: 1 }}
                >
                  HEALTH INDEX
                </Typography.Text>
                <div
                  style={{
                    display: 'flex',
                    alignItems: 'baseline',
                    gap: 4,
                    margin: '4px 0',
                  }}
                >
                  <span
                    style={{
                      fontSize: 44,
                      fontWeight: 700,
                      lineHeight: 1.1,
                      color: scoreColor(data.index),
                    }}
                  >
                    {data.index}
                  </span>
                  <Typography.Text type="secondary">/100</Typography.Text>
                </div>
                <Progress
                  percent={data.index}
                  showInfo={false}
                  strokeColor={scoreColor(data.index)}
                />
                <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                  Average of the {data.scores.length} scores · worked out by
                  rules
                </Typography.Text>
              </ProCard>
              <div
                style={{
                  flex: '999 1 480px',
                  display: 'grid',
                  gridTemplateColumns: 'repeat(auto-fit, minmax(150px, 1fr))',
                  gap: 16,
                }}
              >
                {data.scores.map((s) => (
                  <ProCard key={s.key} variant="outlined">
                    <Space size={4} style={{ whiteSpace: 'nowrap' }}>
                      <Typography.Text
                        type="secondary"
                        style={{ fontSize: 12 }}
                      >
                        {s.label}
                      </Typography.Text>
                      <Tooltip title={s.how}>
                        <InfoCircleOutlined
                          style={{ fontSize: 11, opacity: 0.5 }}
                          aria-label={`How: ${s.how}`}
                        />
                      </Tooltip>
                    </Space>
                    <div style={{ fontSize: 24, fontWeight: 600 }}>
                      {s.score}
                      <Typography.Text
                        type="secondary"
                        style={{ fontSize: 12 }}
                      >
                        /100
                      </Typography.Text>
                    </div>
                    <Progress
                      percent={s.score}
                      showInfo={false}
                      size="small"
                      strokeColor={scoreColor(s.score)}
                    />
                    <Typography.Paragraph
                      type="secondary"
                      style={{ fontSize: 11, margin: 0 }}
                      ellipsis={{ rows: 2, tooltip: s.how }}
                    >
                      {s.how}
                    </Typography.Paragraph>
                  </ProCard>
                ))}
              </div>
            </div>
          )}

          <ProCard gutter={[16, 16]} wrap ghost>
            {(data?.cards ?? []).map((c) => (
              <ProCard
                key={c.key}
                colSpan={{ xs: 24, sm: 12, lg: 8, xxl: 6 }}
                variant="outlined"
                hoverable={!!c.link}
                onClick={() => open(c.link)}
                style={{ cursor: c.link ? 'pointer' : undefined }}
                title={<span style={cap}>{c.title}</span>}
                extra={c.tone !== 'ok' && <Badge color={tone(c.tone)} />}
              >
                <div
                  style={{
                    fontSize: 26,
                    fontWeight: 600,
                    color: c.tone === 'ok' ? undefined : tone(c.tone),
                  }}
                >
                  {c.value}
                </div>
                <Typography.Paragraph
                  type="secondary"
                  style={{ fontSize: 12, margin: '2px 0 8px' }}
                  ellipsis={{ rows: 2, tooltip: c.sub }}
                >
                  {c.sub}
                </Typography.Paragraph>
                <Spark data={c.bars} color={tone(c.tone)} />
              </ProCard>
            ))}

            <ProCard
              colSpan={{ xs: 24, sm: 12, lg: 8, xxl: 6 }}
              variant="outlined"
              title={<span style={cap}>Alerts</span>}
            >
              {data?.alerts.length ? (
                <>
                  <div
                    style={{ display: 'flex', alignItems: 'center', gap: 16 }}
                  >
                    <LevelRing
                      parts={LEVELS.map((l) => ({
                        value: data.totals[l],
                        color: LEVEL[l].color,
                        label: LEVEL[l].text,
                      }))}
                    />
                    <Space orientation="vertical" size={2}>
                      {LEVELS.map((l) => (
                        <span key={l}>
                          <b style={{ color: LEVEL[l].color, marginRight: 8 }}>
                            {data.totals[l]}
                          </b>
                          {LEVEL[l].text}
                        </span>
                      ))}
                    </Space>
                  </div>
                  <div style={{ marginTop: 12 }}>
                    {data.alerts.slice(0, 6).map((a) => (
                      <a
                        key={a.label}
                        href={site(a.link)}
                        style={{
                          display: 'flex',
                          justifyContent: 'space-between',
                          gap: 8,
                          padding: '4px 0',
                          color: 'inherit',
                        }}
                      >
                        <span>
                          <Badge color={LEVEL[a.level].color} /> {a.label}
                        </span>
                        <Tag variant="filled">{a.count}</Tag>
                      </a>
                    ))}
                  </div>
                </>
              ) : (
                <Empty
                  image={Empty.PRESENTED_IMAGE_SIMPLE}
                  description="Nothing needs you right now"
                />
              )}
            </ProCard>

            <ProCard
              colSpan={{ xs: 24, sm: 12, lg: 8, xxl: 6 }}
              variant="outlined"
              style={{
                background: `${primary}0D`,
                borderColor: `${primary}40`,
              }}
              title={
                <Space size={6}>
                  <BulbOutlined style={{ color: primary }} />
                  <span style={cap}>Today in brief</span>
                </Space>
              }
            >
              <ul style={{ paddingInlineStart: 18, margin: 0 }}>
                {(data?.brief ?? []).map((b) => (
                  <li key={b} style={{ marginBottom: 6 }}>
                    {b}
                  </li>
                ))}
              </ul>
            </ProCard>
          </ProCard>

          <ProCard
            title="Your modules"
            variant="outlined"
            collapsible
            defaultCollapsed={!!data?.cards.length}
            extra={
              <Input.Search
                allowClear
                size="small"
                placeholder="Find a module"
                style={{ width: 200 }}
                onChange={(e) => setQ(e.target.value)}
              />
            }
          >
            {groups.length === 0 ? (
              <Empty description="Nothing to show" />
            ) : (
              <ProCard gutter={[16, 16]} wrap ghost>
                {groups.map((g) => (
                  <ProCard
                    key={g.key}
                    title={g.name}
                    colSpan={{ xs: 24, sm: 12, lg: 8, xxl: 6 }}
                    variant="outlined"
                    size="small"
                  >
                    <Space orientation="vertical" size={4}>
                      {g.items.map((i) =>
                        i.route ? (
                          <Link key={i.key} to={i.route}>
                            {i.name} <RightOutlined style={{ fontSize: 10 }} />
                          </Link>
                        ) : (
                          <Typography.Link
                            key={i.key}
                            href={site(i.href ?? '')}
                          >
                            {i.name}
                          </Typography.Link>
                        ),
                      )}
                    </Space>
                  </ProCard>
                ))}
              </ProCard>
            )}
          </ProCard>
        </Space>
      )}
    </PageContainer>
  );
}
