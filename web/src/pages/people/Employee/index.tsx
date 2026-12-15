// One Employee master record — view, add, edit, change code, switch off / on, team and history.
// Every write goes through the classic page's own rules on the server (emp_check, emp_save, emp_recode, emp_switch).
import { EditOutlined, PoweroffOutlined, SwapOutlined } from '@ant-design/icons';
import {
  ModalForm,
  PageContainer,
  ProCard,
  ProForm,
  ProFormDatePicker,
  ProFormGroup,
  ProFormSelect,
  ProFormText,
  ProTable,
} from '@ant-design/pro-components';
import { history, Link, useModel, useParams } from '@umijs/max';
import { Alert, App, AutoComplete, Button, Empty, List, Result, Skeleton, Space, Tag } from 'antd';
import dayjs from 'dayjs';
import { useCallback, useEffect, useState } from 'react';
import type { InitialState } from '@/app';
import {
  ApiError,
  type EmpFields,
  type EmpRecord,
  type EmpStatus,
  getEmployee,
  recodeEmployee,
  saveEmployee,
  switchEmployee,
} from '@/services/api';

const STATUS_COLOR: Record<EmpStatus, string> = { active: 'success', notice: 'warning', left: 'default', off: 'error' };
const DATE_FIELDS = ['doj', 'confirm_date', 'dob', 'resign_date', 'last_day'] as const;

const match = (input: string, opt?: { value?: string }) => (opt?.value ?? '').toLowerCase().includes(input.toLowerCase());

/** Read-only value inside a ProForm.Item (matches ProForm's readonly look). */
function ReadText({ value }: { value?: string }) {
  return <span>{value || '-'}</span>;
}

/** Form values → the strings the server expects (dates as YYYY-MM-DD, blanks as ''). */
function toServer(v: Record<string, unknown>): Partial<EmpFields> {
  const out: Record<string, unknown> = {};
  for (const [k, val] of Object.entries(v)) {
    if ((DATE_FIELDS as readonly string[]).includes(k)) out[k] = val ? dayjs(val as string).format('YYYY-MM-DD') : '';
    else out[k] = val ?? '';
  }
  return out as Partial<EmpFields>;
}

export default function Employee() {
  const params = useParams<{ id?: string }>();
  const isNew = !params.id;
  const id = isNew ? 0 : Number(params.id);
  const { initialState } = useModel('@@initialState');
  const csrf = (initialState as InitialState | undefined)?.me?.csrf ?? '';
  const preview = !!(initialState as InitialState | undefined)?.me?.user.preview;
  const { message } = App.useApp();
  const [data, setData] = useState<EmpRecord>();
  const [err, setErr] = useState<string>();
  const [editing, setEditing] = useState(isNew);
  const [tab, setTab] = useState('details');

  const load = useCallback(async () => {
    setErr(undefined);
    try {
      setData(await getEmployee(isNew ? 'new' : id));
    } catch (e) {
      setErr((e as Error).message);
    }
  }, [id, isNew]);
  useEffect(() => {
    load();
    setEditing(isNew);
    setTab('details');
  }, [load, isNew]);

  if (err) {
    return (
      <PageContainer title="Employee">
        <Result status="404" title={err} extra={<Link to="/people/employees">Back to all employees</Link>} />
      </PageContainer>
    );
  }
  if (!data) return <PageContainer title="Employee"><Skeleton active paragraph={{ rows: 10 }} /></PageContainer>;

  const r = data.record;
  const o = data.options;
  const canWrite = data.editable && !preview;
  const ro = !editing || !canWrite;
  const initial = r
    ? Object.fromEntries(Object.entries(r).map(([k, v]) => [k, (DATE_FIELDS as readonly string[]).includes(k) && v ? dayjs(v as string) : v === '' ? undefined : v]))
    : {};

  const fail = (e: unknown) => message.error(e instanceof ApiError ? e.message : 'Could not save. Please try again.');

  const form = (
    <ProForm
      key={`${id}-${editing}`}
      layout="vertical"
      readonly={ro}
      initialValues={initial}
      submitter={
        ro
          ? false
          : {
              searchConfig: { submitText: isNew ? 'Add employee' : 'Save changes', resetText: isNew ? 'Clear' : 'Cancel' },
              onReset: () => !isNew && setEditing(false),
            }
      }
      onFinish={async (v) => {
        try {
          const res = await saveEmployee(csrf, toServer(v), isNew ? undefined : id);
          message.success(isNew ? 'Employee added.' : 'Saved.');
          if (isNew) history.push(`/people/employees/${res.id}`);
          else {
            setEditing(false);
            await load();
          }
          return true;
        } catch (e) {
          fail(e);
          return false;
        }
      }}
    >
      <ProFormGroup title="Job">
        <ProFormText name="code" label="Employee code" width="sm" disabled={!isNew} rules={[{ required: isNew }]} fieldProps={{ autoComplete: 'off' }} />
        <ProFormText name="name" label="Full name" width="md" rules={[{ required: true, message: 'Full name is required.' }]} />
        {/* Free text with suggestions, as on the classic page: a new department or designation can be typed. */}
        <ProForm.Item name="department" label="Department" style={{ width: 216 }}>
          {ro ? <ReadText /> : <AutoComplete allowClear options={o.departments.map((d) => ({ value: d }))} filterOption={match} />}
        </ProForm.Item>
        <ProForm.Item name="designation" label="Designation" style={{ width: 216 }}>
          {ro ? <ReadText /> : <AutoComplete allowClear options={o.designations.map((d) => ({ value: d }))} filterOption={match} />}
        </ProForm.Item>
        <ProFormText name="grade" label="Grade" width="xs" />
        <ProFormText name="category" label="Category" width="sm" placeholder="Staff, Worker, Contract…" />
        <ProFormSelect name="branch_id" label="Branch" width="sm" showSearch options={o.branches.map((b) => ({ label: b.name, value: b.id }))} fieldProps={{ allowClear: true }} />
        <ProFormSelect
          name="manager_code"
          label="Reports to"
          width="md"
          showSearch
          options={o.managers.map((m) => ({ label: `${m.name} · ${m.code}`, value: m.code }))}
          fieldProps={{ allowClear: true }}
        />
        <ProFormDatePicker name="doj" label="Date of joining" width="sm" fieldProps={{ format: 'DD MMM YYYY' }} />
        <ProFormDatePicker name="confirm_date" label="Confirmation date" width="sm" fieldProps={{ format: 'DD MMM YYYY' }} />
      </ProFormGroup>
      <ProFormGroup title="Work contact">
        <ProFormText name="work_email" label="Work email" width="md" rules={[{ type: 'email', message: 'Not an email address.' }]} />
        <ProFormText name="work_phone" label="Work phone" width="sm" />
      </ProFormGroup>
      {data.seePersonal && (
        <ProFormGroup title="Personal">
          <ProFormSelect name="gender" label="Gender" width="xs" options={o.genders} fieldProps={{ allowClear: true }} />
          <ProFormDatePicker name="dob" label="Date of birth" width="sm" fieldProps={{ format: 'DD MMM YYYY' }} />
        </ProFormGroup>
      )}
      {!isNew && (
        <ProFormGroup title="Resignation and exit" tooltip="Clear both dates to withdraw a resignation. Leavers stay on record.">
          <ProFormDatePicker name="resign_date" label="Resignation date" width="sm" fieldProps={{ format: 'DD MMM YYYY' }} />
          <ProFormDatePicker name="last_day" label="Last working day" width="sm" fieldProps={{ format: 'DD MMM YYYY' }} />
          <ProFormSelect name="exit_type" label="Exit type" width="sm" options={o.exitTypes} fieldProps={{ allowClear: true }} />
          <ProFormText name="exit_reason" label="Exit reason" width="md" />
        </ProFormGroup>
      )}
    </ProForm>
  );

  if (isNew) {
    return (
      <PageContainer title="New employee" onBack={() => history.push('/people/employees')}>
        <ProCard variant="outlined">{form}</ProCard>
      </PageContainer>
    );
  }

  const actions = canWrite
    ? [
        !editing && data.active && (
          <Button key="edit" type="primary" icon={<EditOutlined />} onClick={() => setEditing(true)}>
            Edit
          </Button>
        ),
        data.active && (
          <ModalForm<{ new_code: string; reason: string }>
            key="recode"
            title="Change employee code"
            width={420}
            trigger={<Button icon={<SwapOutlined />}>Change code</Button>}
            modalProps={{ destroyOnHidden: true }}
            onFinish={async (v) => {
              try {
                await recodeEmployee(csrf, id, v.new_code, v.reason);
                message.success('Code changed. Reporting lines and the linked login follow.');
                await load();
                return true;
              } catch (e) {
                fail(e);
                return false;
              }
            }}
          >
            <ProFormText name="new_code" label="New code" rules={[{ required: true }]} fieldProps={{ autoComplete: 'off' }} />
            <ProFormText name="reason" label="Reason" rules={[{ required: true, message: 'Give a reason for the code change.' }]} />
          </ModalForm>
        ),
        <ModalForm<{ reason?: string }>
          key="switch"
          title={data.active ? 'Switch this record off' : 'Switch this record back on'}
          width={440}
          trigger={
            <Button danger={data.active} icon={<PoweroffOutlined />}>
              {data.active ? 'Switch off' : 'Switch back on'}
            </Button>
          }
          modalProps={{ destroyOnHidden: true }}
          submitter={{ searchConfig: { submitText: data.active ? 'Switch off' : 'Switch back on' }, submitButtonProps: { danger: data.active } }}
          onFinish={async (v) => {
            try {
              await switchEmployee(csrf, id, !data.active, v.reason ?? '');
              message.success('Saved.');
              await load();
              return true;
            } catch (e) {
              fail(e);
              return false;
            }
          }}
        >
          {data.active ? (
            <>
              <Alert
                type="info"
                showIcon
                style={{ marginBottom: 16 }}
                message="Only for a record made by mistake. A leaver gets a last working day instead. Records are never deleted."
              />
              <ProFormText name="reason" label="Why is this record wrong?" rules={[{ required: true, message: 'Give a reason.' }]} />
            </>
          ) : (
            <p>The record comes back on the list and in every picker.</p>
          )}
        </ModalForm>,
      ]
    : [];

  return (
    <PageContainer
      title={r?.name}
      subTitle={r?.code}
      onBack={() => history.push('/people/employees')}
      tags={
        <Space size={4}>
          <Tag color={STATUS_COLOR[data.status ?? 'active']}>{data.statusLabel}</Tag>
          {!data.active && <Tag color="error">Switched off · {data.offReason}</Tag>}
        </Space>
      }
      extra={actions}
      tabList={[
        { key: 'details', tab: 'Details' },
        { key: 'team', tab: `Reports to them (${data.team?.length ?? 0})` },
        { key: 'history', tab: 'History' },
      ]}
      tabActiveKey={tab}
      onTabChange={(k) => setTab(String(k))}
      content={!data.canEdit ? <Alert type="info" showIcon message="You can view the employee master but not change it." /> : undefined}
    >
      <TabBody tab={tab} data={data} form={form} />
    </PageContainer>
  );
}

function TabBody({ tab, data, form }: { tab: string; data: EmpRecord; form: React.ReactNode }) {
  if (tab === 'team') {
    return (
      <ProCard variant="outlined">
        {data.team?.length ? (
          <List
            dataSource={data.team}
            renderItem={(t) => (
              <List.Item>
                <List.Item.Meta
                  title={t.id ? <Link to={`/people/employees/${t.id}`}>{t.name}</Link> : t.name}
                  description={`${t.code} · ${t.designation}`}
                />
              </List.Item>
            )}
          />
        ) : (
          <Empty description="Nobody reports to them." />
        )}
      </ProCard>
    );
  }
  if (tab === 'history') {
    return (
      <ProTable
        rowKey={(h) => `${h.at}-${h.field}-${h.kind}-${h.to}`}
        dataSource={data.history ?? []}
        search={false}
        options={false}
        pagination={{ pageSize: 20 }}
        scroll={{ x: 800 }}
        columns={[
          { title: 'When', dataIndex: 'at', width: 160, render: (_, h) => dayjs(h.at).format('DD MMM YYYY HH:mm') },
          { title: 'Who', dataIndex: 'by', width: 160, render: (_, h) => h.by || '—' },
          { title: 'What', dataIndex: 'field', render: (_, h) => `${h.field} · ${h.kind}` },
          { title: 'From', dataIndex: 'from', render: (_, h) => h.from || '—' },
          { title: 'To', dataIndex: 'to', render: (_, h) => h.to || '—' },
          { title: 'Note', dataIndex: 'note' },
        ]}
        locale={{ emptyText: 'No changes yet.' }}
      />
    );
  }
  return <ProCard variant="outlined">{form}</ProCard>;
}
