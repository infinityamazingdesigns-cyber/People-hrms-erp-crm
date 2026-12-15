// Employee master — the list as a ProTable. Same rule, scope and columns as the classic list (emp_list() on the server).
// Records open (and new people are added) in the web app; import and CSV export still use the classic page.
import { DownloadOutlined, ImportOutlined, PlusOutlined } from '@ant-design/icons';
import type { ActionType, ProColumns } from '@ant-design/pro-components';
import { PageContainer, ProTable, StatisticCard } from '@ant-design/pro-components';
import { history, Link } from '@umijs/max';
import { Button, Grid, Tag } from 'antd';
import dayjs from 'dayjs';
import { useRef, useState } from 'react';
import { type EmpFilter, type EmpList, type EmpRow, type EmpStatus, listEmployees } from '@/services/api';
import { site } from '@/services/site';

type Tab = NonNullable<EmpFilter['s']>;
const CLASSIC = 'modules/employees/index.php';
const cmp = (a: string, b: string) => a.localeCompare(b, undefined, { numeric: true, sensitivity: 'base' });
const STATUS_TAG: Record<EmpStatus, { color: string; text: string }> = {
  active: { color: 'success', text: 'On the roll' },
  notice: { color: 'warning', text: 'On notice' },
  left: { color: 'default', text: 'Left' },
  off: { color: 'error', text: 'Switched off' },
};

export default function Employees() {
  const action = useRef<ActionType>(null);
  const [tab, setTab] = useState<Tab>('roll');
  const [meta, setMeta] = useState<Omit<EmpList, 'rows'>>();
  const wide = Grid.useBreakpoint().md ?? true;
  const n = (k: EmpStatus) => meta?.counts[k] ?? 0;

  const columns: ProColumns<EmpRow>[] = [
    { title: 'Find', dataIndex: 'q', hideInTable: true, fieldProps: { placeholder: 'Name, code or designation' } },
    {
      title: 'Code',
      dataIndex: 'code',
      search: false,
      width: 110,
      sorter: (a, b) => cmp(a.code, b.code),
      render: (_, r) => <Link to={`/people/employees/${r.id}`}>{r.code}</Link>,
    },
    {
      title: 'Name',
      dataIndex: 'name',
      search: false,
      sorter: (a, b) => cmp(a.name, b.name),
      defaultSortOrder: 'ascend',
      render: (_, r) => <Link to={`/people/employees/${r.id}`}>{r.name}</Link>,
    },
    { title: 'Designation', dataIndex: 'designation', search: false, sorter: (a, b) => cmp(a.designation, b.designation) },
    {
      title: 'Department',
      dataIndex: 'd',
      valueType: 'select',
      fieldProps: { showSearch: true, options: (meta?.departments ?? []).map((d) => ({ label: d, value: d })) },
      render: (_, r) => r.department,
      sorter: (a, b) => cmp(a.department, b.department),
    },
    {
      title: 'Branch',
      dataIndex: 'b',
      valueType: 'select',
      fieldProps: { showSearch: true, options: (meta?.branches ?? []).map((b) => ({ label: b.name, value: b.id })) },
      render: (_, r) => r.branch,
      sorter: (a, b) => cmp(a.branch, b.branch),
    },
    {
      title: 'Joined',
      dataIndex: 'doj',
      search: false,
      width: 120,
      sorter: (a, b) => cmp(a.doj, b.doj),
      render: (_, r) => (r.doj ? dayjs(r.doj).format('DD MMM YYYY') : ''),
    },
    {
      title: 'Status',
      dataIndex: 'status',
      search: false,
      width: 200,
      render: (_, r) => <Tag color={STATUS_TAG[r.status].color}>{r.status_label}</Tag>,
    },
  ];

  const tile = (key: Tab, title: string, value: number) => (
    <StatisticCard
      key={key}
      hoverable
      onClick={() => setTab(key)}
      style={{ cursor: 'pointer', outline: tab === key ? '2px solid var(--ant-color-primary)' : undefined }}
      statistic={{ title, value }}
    />
  );

  return (
    <PageContainer title="Employee master" subTitle="Everyone in your branches, one record per person">
      <StatisticCard.Group direction={wide ? 'row' : 'column'} style={{ marginBottom: 16 }}>
        {tile('roll', 'On the roll', n('active') + n('notice'))}
        {tile('notice', 'On notice', n('notice'))}
        {tile('left', 'Left', n('left'))}
        {meta?.canEdit && tile('off', 'Switched off', n('off'))}
      </StatisticCard.Group>
      <ProTable<EmpRow, EmpFilter>
        actionRef={action}
        rowKey="id"
        columns={columns}
        params={{ s: tab }}
        request={async (p) => {
          const res = await listEmployees({ q: p.q, b: p.b, d: p.d, s: tab });
          const { rows, ...rest } = res;
          setMeta(rest);
          return { data: rows, success: true, total: rows.length };
        }}
        search={{ labelWidth: 'auto', defaultCollapsed: !wide, searchText: 'Show', resetText: 'Clear' }}
        pagination={{ defaultPageSize: 20, pageSizeOptions: [5, 15, 20, 50, 100], showSizeChanger: true }}
        scroll={{ x: 900 }}
        options={wide ? { density: true, reload: true, setting: true, fullScreen: true } : { density: false, reload: true, setting: false, fullScreen: false }}
        toolbar={{
          menu: {
            type: 'tab',
            activeKey: tab,
            onChange: (k) => setTab(k as Tab),
            items: [
              { key: 'roll', label: 'On the roll' },
              { key: 'notice', label: 'On notice' },
              { key: 'left', label: 'Left' },
              { key: 'all', label: 'Everyone' },
              ...(meta?.canEdit ? [{ key: 'off', label: 'Switched off' }] : []),
            ],
          },
        }}
        toolBarRender={() => [
          meta?.canEdit && (
            <Button key="new" type="primary" icon={<PlusOutlined />} onClick={() => history.push('/people/employees/new')} aria-label="New employee">
              {wide && 'New employee'}
            </Button>
          ),
          meta?.canEdit && (
            <Button key="import" icon={<ImportOutlined />} href={site(`${CLASSIC}?import=1`)} aria-label="Import">
              {wide && 'Import'}
            </Button>
          ),
          <Button key="csv" icon={<DownloadOutlined />} href={site(`${CLASSIC}?csv=1`)} aria-label="Download CSV">
            {wide && 'Download CSV'}
          </Button>,
        ]}
        locale={{ emptyText: meta?.canEdit ? 'Nobody here yet. Add people one by one or import a file.' : 'Nobody here yet.' }}
      />
    </PageContainer>
  );
}
