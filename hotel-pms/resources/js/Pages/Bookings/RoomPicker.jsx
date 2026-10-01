import { Field } from '../../Components/Field';
import StatusBadge, { statusLabel } from '../../Components/StatusBadge';
import { useT } from '../../lib/i18n';

export const isReady = (status) => status === 'clean' || status === 'inspected';

/**
 * Choose a physical room for a booked room: free rooms only (from the server), the booked type
 * first and clean rooms first; other types are marked as upgrades. Shows the chosen room's status.
 */
export default function RoomPicker({ choice, value, onChange, error, label }) {
    const t = useT();
    const chosen = choice.options.find((option) => String(option.id) === String(value));
    const sameType = choice.options.filter((option) => option.same_type);
    const otherTypes = choice.options.filter((option) => !option.same_type);
    const text = (option) =>
        [option.number, option.type, statusLabel(t, 'room_status', option.status), option.id === choice.suggested_room_id ? t('ui.stays.suggested') : null].filter(Boolean).join(' · ');

    return (
        <Field label={label ?? t('ui.stays.room')} error={error} hint={choice.options.length === 0 ? t('ui.stays.no_free_rooms') : undefined} required>
            {(id, aria) => (
                <>
                    <select id={id} value={value ?? ''} onChange={(e) => onChange(e.target.value)} {...aria}>
                        <option value="">{t('ui.stays.choose_room')}</option>
                        {sameType.length > 0 ? (
                            <optgroup label={`${choice.room_type.name} (${choice.room_type.code})`}>
                                {sameType.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {text(option)}
                                    </option>
                                ))}
                            </optgroup>
                        ) : null}
                        {otherTypes.length > 0 ? (
                            <optgroup label={t('ui.stays.other_types')}>
                                {otherTypes.map((option) => (
                                    <option key={option.id} value={option.id}>
                                        {text(option)}
                                    </option>
                                ))}
                            </optgroup>
                        ) : null}
                    </select>
                    {chosen ? (
                        <div className="chip-list" style={{ marginTop: 6 }}>
                            <StatusBadge value={chosen.status} map="room_status" />
                            {chosen.same_type ? null : <span className="cell-tag tag-purple">{t('ui.stays.upgrade')}</span>}
                        </div>
                    ) : null}
                </>
            )}
        </Field>
    );
}
