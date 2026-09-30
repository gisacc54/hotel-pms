import { Head, router, useForm } from '@inertiajs/react';
import { Trash2 } from 'lucide-react';
import Button from '../../Components/Button';
import ConfirmDialog from '../../Components/ConfirmDialog';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import RatePlanForm, { occupancyRows } from './Form';

const str = (value) => (value === null || value === undefined ? '' : String(value));

export default function RatePlansEdit({ plan, seasonPrices, deleteBlockedReason, ...options }) {
    const t = useT();
    const { data, setData, put, processing, errors } = useForm({
        name: plan.name ?? '',
        code: plan.code ?? '',
        meal_plan: plan.meal_plan,
        cancellation_policy_id: str(plan.cancellation_policy_id),
        price_source: plan.price_source,
        base_price: str(plan.base_price),
        weekend_price: str(plan.weekend_price),
        pricing_mode: plan.pricing_mode,
        primary_adults: str(plan.primary_adults ?? plan.room_type.max_adults),
        occupancy_options: occupancyRows(plan.room_type.max_adults, plan.occupancy_options),
        parent_rate_plan_id: str(plan.parent_rate_plan_id),
        derived_adjust_type: plan.derived_adjust_type ?? 'percent',
        derived_adjust_value: str(plan.derived_adjust_value),
        inherits_restrictions: Boolean(plan.inherits_restrictions),
        default_min_stay: str(plan.default_min_stay),
        default_max_stay: str(plan.default_max_stay),
        default_closed_to_arrival: Boolean(plan.default_closed_to_arrival),
        default_closed_to_departure: Boolean(plan.default_closed_to_departure),
        default_stop_sell: Boolean(plan.default_stop_sell),
        sell_on_channels: Boolean(plan.sell_on_channels),
        sort_order: str(plan.sort_order),
        is_active: Boolean(plan.is_active),
        room_type_id: String(plan.room_type_id),
    });

    const submit = (e) => {
        e.preventDefault();
        put(`/admin/rate-plans/${plan.id}`);
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={plan.name} />
            <PageHeader
                title={plan.name}
                status={t('ui.rate_plans.edit_status')}
                subtitle={deleteBlockedReason ?? undefined}
                primaryAction={
                    deleteBlockedReason ? null : (
                        <ConfirmDialog
                            title={t('ui.rate_plans.delete.title')}
                            message={t('ui.rate_plans.delete.message', { name: plan.name })}
                            confirmLabel={t('ui.actions.yes_delete')}
                            onConfirm={() => router.delete(`/admin/rate-plans/${plan.id}`)}
                            trigger={
                                <Button variant="danger">
                                    <Trash2 size={15} strokeWidth={1.8} /> {t('ui.actions.delete')}
                                </Button>
                            }
                        />
                    )
                }
            />
            <RatePlanForm
                data={data}
                setData={setData}
                errors={errors}
                options={options}
                plan={plan}
                seasonPrices={seasonPrices}
                footer={<FormFooter cancelHref="/admin/rate-plans" processing={processing} submitLabel={t('ui.actions.save_changes')} />}
            />
        </form>
    );
}

RatePlansEdit.layout = (page) => <AdminLayout>{page}</AdminLayout>;
