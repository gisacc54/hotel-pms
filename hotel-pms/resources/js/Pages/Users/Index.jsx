import { Head, router } from '@inertiajs/react';
import { KeyRound, Pencil, Plus, UserCheck, UserX, Users } from 'lucide-react';
import Button from '../../Components/Button';
import DataTable from '../../Components/DataTable';
import FilterPopover from '../../Components/FilterPopover';
import PageHeader from '../../Components/PageHeader';
import RowMenu from '../../Components/RowMenu';
import StatusBadge from '../../Components/StatusBadge';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import { useFormat } from '../../lib/useFormat';

export function userActions(t, user) {
    const items = [{ key: 'edit', label: t('ui.actions.edit'), icon: Pencil, href: `/admin/users/${user.id}/edit` }];

    if (user.status !== 'inactive') {
        items.push({
            key: 'password-link',
            label: t('ui.users.password_link.action'),
            icon: KeyRound,
            confirm: {
                title: t('ui.users.password_link.title'),
                message: t('ui.users.password_link.message', { name: user.name }),
                confirmLabel: t('ui.users.password_link.confirm'),
                confirmVariant: 'primary',
            },
            onConfirm: () => router.post(`/admin/users/${user.id}/password-link`, {}, { preserveScroll: true }),
        });
    }

    if (user.status === 'inactive') {
        items.push({
            key: 'reactivate',
            label: t('ui.users.reactivate.action'),
            icon: UserCheck,
            confirm: {
                title: t('ui.users.reactivate.title'),
                message: t('ui.users.reactivate.message', { name: user.name }),
                confirmLabel: t('ui.users.reactivate.confirm'),
                confirmVariant: 'primary',
            },
            onConfirm: () => router.patch(`/admin/users/${user.id}/reactivate`, {}, { preserveScroll: true }),
        });
    } else if (user.can_deactivate) {
        items.push({
            key: 'deactivate',
            label: t('ui.users.deactivate.action'),
            icon: UserX,
            danger: true,
            confirm: {
                title: t('ui.users.deactivate.title'),
                message: t('ui.users.deactivate.message', { name: user.name }),
                confirmLabel: t('ui.users.deactivate.confirm'),
            },
            onConfirm: () => router.patch(`/admin/users/${user.id}/deactivate`, {}, { preserveScroll: true }),
        });
    }

    return items;
}

export default function UsersIndex({ users, filters, perPage, roleOptions, statusOptions }) {
    const t = useT();
    const fmt = useFormat();

    const columns = [
        {
            key: 'name',
            label: t('ui.users.fields.name'),
            sortable: true,
            render: (row) => (
                <div className="id-cell-text">
                    <div className="id-cell-name">
                        {row.name} {row.is_self ? <span className="muted">({t('ui.users.you')})</span> : null}
                    </div>
                    <div className="id-cell-sub">{row.email}</div>
                </div>
            ),
        },
        {
            key: 'roles',
            label: t('ui.users.fields.roles'),
            render: (row) => (
                <span style={{ display: 'inline-flex', gap: 4, flexWrap: 'wrap' }}>
                    {row.roles.map((role) => (
                        <StatusBadge key={role.value} value={role.value} map="role" label={role.label} />
                    ))}
                </span>
            ),
        },
        { key: 'status', label: t('ui.users.fields.status'), render: (row) => <StatusBadge value={row.status} map="user_status" /> },
        {
            key: 'last_login_at',
            label: t('ui.users.fields.last_login_at'),
            sortable: true,
            render: (row) => (row.last_login_at ? fmt.dateTime(row.last_login_at) : t('ui.users.never')),
        },
    ];

    const filterFields = [
        { name: 'role', label: t('ui.users.fields.role'), placeholder: t('ui.users.filters.any_role'), options: roleOptions },
        { name: 'status', label: t('ui.users.fields.status'), placeholder: t('ui.users.filters.any_status'), options: statusOptions },
    ];

    return (
        <>
            <Head title={t('ui.users.title')} />
            <PageHeader
                title={t('ui.users.title')}
                eyebrow={t.choice('ui.users.count', users.total, { count: fmt.number(users.total) })}
                subtitle={t('ui.users.subtitle')}
                primaryAction={
                    <Button href="/admin/users/create">
                        <Plus size={15} strokeWidth={1.8} /> {t('ui.users.new')}
                    </Button>
                }
            />
            <DataTable
                title={t('ui.users.table_title')}
                columns={columns}
                rows={users.data}
                paginator={users}
                baseUrl="/admin/users"
                query={filters}
                perPage={perPage}
                searchPlaceholder={t('ui.users.search')}
                recordLabel={t('ui.users.record_label')}
                emptyMessage={t('ui.users.empty')}
                emptyIcon={Users}
                filterControl={<FilterPopover baseUrl="/admin/users" values={filters} fields={filterFields} />}
                rowActions={(row) => <RowMenu title={row.name} subtitle={row.email} items={userActions(t, row)} />}
            />
        </>
    );
}

UsersIndex.layout = (page) => <AdminLayout>{page}</AdminLayout>;
