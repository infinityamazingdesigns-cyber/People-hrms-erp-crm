// Home of the web app: greeting and the login's own modules by group, as Pro cards.
import { PageContainer, ProCard } from '@ant-design/pro-components';
import { Link, useModel } from '@umijs/max';
import { Empty, Input, Space, Tag, Typography } from 'antd';
import { useMemo, useState } from 'react';
import type { InitialState } from '@/app';
import { site } from '@/services/site';

function greeting(h: number): string {
  if (h < 12) return 'Good morning';
  if (h < 17) return 'Good afternoon';
  return 'Good evening';
}

export default function Home() {
  const { initialState } = useModel('@@initialState');
  const me = (initialState as InitialState | undefined)?.me;
  const [q, setQ] = useState('');
  const groups = useMemo(() => {
    const s = q.trim().toLowerCase();
    return (me?.menu ?? [])
      .map((g) => ({ ...g, items: s ? g.items.filter((i) => i.name.toLowerCase().includes(s)) : g.items }))
      .filter((g) => g.items.length);
  }, [me, q]);

  return (
    <PageContainer
      title={`${greeting(new Date().getHours())}, ${me?.user.name ?? ''}`}
      subTitle={me?.org.name}
      extra={<Input.Search allowClear placeholder="Find a module" style={{ width: 240 }} onChange={(e) => setQ(e.target.value)} />}
      content={
        <Space wrap>
          {me?.user.roles.map((r) => (
            <Tag key={r}>{r}</Tag>
          ))}
        </Space>
      }
    >
      {groups.length === 0 ? (
        <Empty description="Nothing to show" />
      ) : (
        <ProCard gutter={[16, 16]} wrap ghost>
          {groups.map((g) => (
            <ProCard key={g.key} title={g.name} colSpan={{ xs: 24, sm: 12, lg: 8, xxl: 6 }} variant="outlined" hoverable>
              <Space orientation="vertical" size={4}>
                {g.items.map((i) =>
                  i.route ? (
                    <Link key={i.key} to={i.route}>
                      {i.name}
                    </Link>
                  ) : (
                    <Typography.Link key={i.key} href={site(i.href ?? '')}>
                      {i.name}
                    </Typography.Link>
                  ),
                )}
              </Space>
            </ProCard>
          ))}
        </ProCard>
      )}
    </PageContainer>
  );
}
