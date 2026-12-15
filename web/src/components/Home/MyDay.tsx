// The login's own day: punches, urgent tasks, own requests with their step, notices, announcements, quick links.
// Own data only (api/v1/cockpit.php → ck_myday → hm_payload).
import {
  BellOutlined,
  CheckCircleOutlined,
  ClockCircleOutlined,
  FileTextOutlined,
  LoginOutlined,
  LogoutOutlined,
  NotificationOutlined,
  ThunderboltOutlined,
} from '@ant-design/icons';
import { ProCard } from '@ant-design/pro-components';
import { Badge, Button, Empty, List, Progress, Space, Tag, Typography, theme } from 'antd';
import dayjs from 'dayjs';
import type { MyDay } from '@/services/api';
import { site } from '@/services/site';

const cap = { fontSize: 12, letterSpacing: 0.5, textTransform: 'uppercase' as const };
const WHY: Record<string, { color: string; text: string }> = {
  late: { color: 'error', text: 'Late' },
  today: { color: 'warning', text: 'Today' },
  tomorrow: { color: 'processing', text: 'Tomorrow' },
  high: { color: 'magenta', text: 'High' },
};

/** Punch status: In / Out times and the button for the next punch. */
export function PunchCard({ punch, compact }: { punch: MyDay['punch']; compact?: boolean }) {
  const { token } = theme.useToken();
  if (!punch) return null;
  const done = !!punch.out;
  const time = (label: string, v: string | null, icon: React.ReactNode) => (
    <div>
      <Typography.Text type="secondary" style={{ fontSize: 12 }}>
        {icon} {label}
      </Typography.Text>
      <div style={{ fontSize: compact ? 20 : 28, fontWeight: 600 }}>{v ?? '—'}</div>
    </div>
  );
  return (
    <ProCard
      variant="outlined"
      title={<span style={cap}>Today</span>}
      extra={<Badge status={done ? 'default' : punch.in ? 'processing' : 'warning'} text={done ? 'Day done' : punch.in ? 'At work' : 'Not punched in'} />}
      style={{ height: '100%' }}
    >
      <div style={{ display: 'flex', gap: 32, alignItems: 'flex-end', flexWrap: 'wrap' }}>
        {time('In', punch.in, <LoginOutlined />)}
        {time('Out', punch.out, <LogoutOutlined />)}
        <div style={{ flex: 1 }} />
        <Button type="primary" href={site('modules/attendance/punch.php')} icon={<ClockCircleOutlined />}>
          {punch.next === 'out' ? 'Punch out' : 'Punch in'}
        </Button>
      </div>
      {!compact && (
        <Typography.Text type="secondary" style={{ fontSize: 12, display: 'block', marginTop: 8, color: token.colorTextTertiary }}>
          {punch.count} punch{punch.count === 1 ? '' : 'es'} today
        </Typography.Text>
      )}
    </ProCard>
  );
}

export function TasksCard({ tasks }: { tasks: MyDay['tasks'] }) {
  return (
    <ProCard
      variant="outlined"
      title={<span style={cap}>Urgent tasks</span>}
      extra={<a href={site('modules/tasks/index.php')}>All tasks</a>}
      style={{ height: '100%' }}
    >
      {tasks.length ? (
        <List
          size="small"
          dataSource={tasks}
          renderItem={(t) => (
            <List.Item extra={<Tag color={WHY[t.why]?.color}>{WHY[t.why]?.text ?? t.why}</Tag>}>
              <a href={site('modules/tasks/index.php')} style={{ color: 'inherit' }}>
                {t.title}
              </a>
              {t.due && (
                <Typography.Text type="secondary" style={{ fontSize: 12, marginLeft: 8 }}>
                  {dayjs(t.due).format('DD MMM')}
                </Typography.Text>
              )}
            </List.Item>
          )}
        />
      ) : (
        <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="Nothing urgent" />
      )}
    </ProCard>
  );
}

export function RequestsCard({ requests, open }: { requests: MyDay['requests']; open: number }) {
  const { token } = theme.useToken();
  return (
    <ProCard
      variant="outlined"
      title={
        <Space size={6}>
          <span style={cap}>My requests</span>
          {open > 0 && <Badge count={open} color={token.colorPrimary} />}
        </Space>
      }
      style={{ height: '100%' }}
    >
      {requests.length ? (
        <Space orientation="vertical" size={14} style={{ width: '100%' }}>
          {requests.map((r) => (
            <a key={r.id} href={site(r.link)} style={{ color: 'inherit', display: 'block' }}>
              <div>
                <b>{r.kind}</b> {r.what && <Typography.Text type="secondary">· {r.what}</Typography.Text>}
              </div>
              <div style={{ display: 'flex', alignItems: 'center', gap: 8, marginTop: 2 }}>
                <Badge status={r.state === 'done' ? 'success' : r.state === 'stopped' ? 'default' : 'processing'} />
                <Typography.Text type="secondary" style={{ fontSize: 12, flex: 1 }}>
                  {r.line}
                  {r.state === 'open' && r.steps.length > 1 && ` · step ${r.step + 1} of ${r.steps.length}`}
                </Typography.Text>
                {r.steps.length > 1 && (
                  <Progress
                    steps={r.steps.length}
                    size={[14, 6]}
                    percent={r.state === 'done' ? 100 : Math.round((100 * r.step) / (r.steps.length - 1))}
                    showInfo={false}
                    strokeColor={r.state === 'stopped' ? token.colorTextQuaternary : token.colorPrimary}
                  />
                )}
              </div>
            </a>
          ))}
        </Space>
      ) : (
        <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="No requests in the last 30 days" />
      )}
    </ProCard>
  );
}

export function NewsCard({ posts, notices }: { posts: MyDay['posts']; notices: number }) {
  return (
    <ProCard variant="outlined" title={<span style={cap}>Announcements</span>} style={{ height: '100%' }}>
      {notices > 0 && (
        <a href={site('modules/notify/index.php')} style={{ display: 'block', marginBottom: 8 }}>
          <BellOutlined /> {notices} unread notice{notices === 1 ? '' : 's'}
        </a>
      )}
      {posts.length ? (
        <List
          size="small"
          dataSource={posts}
          renderItem={(p) => (
            <List.Item>
              <a href={site('modules/board/index.php')} style={{ color: 'inherit' }}>
                <NotificationOutlined style={{ opacity: 0.6, marginRight: 6 }} />
                {p.title}
              </a>
              <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                {dayjs(p.at).format('DD MMM')}
              </Typography.Text>
            </List.Item>
          )}
        />
      ) : (
        notices === 0 && <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description="Nothing new" />
      )}
    </ProCard>
  );
}

export function QuickLinks({ links }: { links: MyDay['links'] }) {
  if (!links.length) return null;
  return (
    <ProCard variant="outlined" title={<span style={cap}>Quick actions</span>}>
      <Space wrap>
        {links.map((l) => (
          <Button key={l.link} href={site(l.link)} icon={l.label.startsWith('Punch') ? <ClockCircleOutlined /> : l.label.includes('leave') ? <CheckCircleOutlined /> : l.label.includes('claim') ? <FileTextOutlined /> : <ThunderboltOutlined />}>
            {l.label}
          </Button>
        ))}
      </Space>
    </ProCard>
  );
}

/** The whole My day screen. */
export default function MyDayView({ day, extra }: { day: MyDay; extra?: React.ReactNode }) {
  return (
    <Space orientation="vertical" size={16} style={{ width: '100%' }}>
      <div style={{ display: 'grid', gridTemplateColumns: 'repeat(auto-fit, minmax(300px, 1fr))', gap: 16 }}>
        {day.punch && <PunchCard punch={day.punch} />}
        <TasksCard tasks={day.tasks} />
        <RequestsCard requests={day.requests} open={day.open} />
        <NewsCard posts={day.posts} notices={day.notices} />
        {extra}
      </div>
      <QuickLinks links={day.links} />
    </Space>
  );
}
