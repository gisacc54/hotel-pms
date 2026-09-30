import { Head, useForm } from '@inertiajs/react';
import FormFooter from '../../Components/FormFooter';
import PageHeader from '../../Components/PageHeader';
import AdminLayout from '../../Layouts/AdminLayout';
import { useT } from '../../lib/i18n';
import RatePlanForm, { occupancyRows } from './Form';

export default function RatePlansCreate({ defaults, ...options }) {
    const t = useT();
    const initialType = options.roomTypes.find((type) => type.value === String(defaults.room_type_id ?? '')) ?? (options.roomTypes.length === 1 ? options.roomTypes[0] : null);
    const { data, setData, post, processing, errors } = useForm({
        room_type_id: initialType?.value ?? '',
        name: '',
        code: '',
        meal_plan: 'room_only',
        cancellation_policy_id: '',
        price_source: 'own',
        base_price: '',
        weekend_price: '',
        pricing_mode: 'per_room',
        primary_adults: String(initialType?.max_adults ?? ''),
        occupancy_options: occupancyRows(initialType?.max_adults ?? 1),
        parent_rate_plan_id: '',
        derived_adjust_type: 'percent',
        derived_adjust_value: '',
        inherits_restrictions: true,
        default_min_stay: '1',
        default_max_stay: '',
        default_closed_to_arrival: false,
        default_closed_to_departure: false,
        default_stop_sell: false,
        sell_on_channels: true,
        sort_order: '0',
        is_active: true,
    });

    const submit = (e) => {
        e.preventDefault();
        post('/admin/rate-plans');
    };

    return (
        <form onSubmit={submit} noValidate>
            <Head title={t('ui.rate_plans.new')} />
            <PageHeader title={t('ui.rate_plans.new')} status={t('ui.rate_plans.create_status')} subtitle={options.roomTypes.length === 0 ? t('ui.rate_plans.no_room_types') : undefined} />
            <RatePlanForm
                data={data}
                setData={setData}
                errors={errors}
                options={options}
                footer={<FormFooter cancelHref="/admin/rate-plans" processing={processing} submitLabel={t('ui.rate_plans.save')} />}
            />
        </form>
    );
}

RatePlansCreate.layout = (page) => <AdminLayout>{page}</AdminLayout>;
