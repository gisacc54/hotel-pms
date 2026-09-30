import { Field, Switch } from './Field';
import StatusBadge from './StatusBadge';

/*
 * Form inputs bound to an Inertia useForm() ({ data, setData, errors }). All values stay strings
 * in the form (numbers and money included) and are validated on the server; money is never parsed
 * into a JavaScript number (CLAUDE.md rule 3).
 */

export function TextField({ name, label, data, setData, errors, hint, required = false, full = false, type = 'text', ...rest }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required} full={full}>
            {(id, aria) => <input id={id} type={type} value={data[name] ?? ''} onChange={(e) => setData(name, e.target.value)} {...aria} {...rest} />}
        </Field>
    );
}

export function TextAreaField({ name, label, data, setData, errors, hint, required = false, rows = 3, maxLength = 2000 }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required} full>
            {(id, aria) => (
                <textarea id={id} rows={rows} maxLength={maxLength} value={data[name] ?? ''} onChange={(e) => setData(name, e.target.value)} {...aria} />
            )}
        </Field>
    );
}

export function NumberField({ name, label, data, setData, errors, hint, required = false, full = false, min, max, step = 1 }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required} full={full}>
            {(id, aria) => (
                <input
                    id={id}
                    type="number"
                    inputMode={step === 1 ? 'numeric' : 'decimal'}
                    min={min}
                    max={max}
                    step={step}
                    value={data[name] ?? ''}
                    onChange={(e) => setData(name, e.target.value)}
                    {...aria}
                />
            )}
        </Field>
    );
}

/** A decimal amount typed as text (e.g. "150000" or "85.50"), shown with the currency code. */
export function MoneyField({ name, label, data, setData, errors, currency, hint, required = false, full = false, placeholder }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required} full={full}>
            {(id, aria) => (
                <div className="money-field">
                    <span className="money-field-prefix">{currency}</span>
                    <input
                        id={id}
                        inputMode="decimal"
                        autoComplete="off"
                        value={data[name] ?? ''}
                        placeholder={placeholder}
                        onChange={(e) => setData(name, e.target.value.replace(/[^0-9.]/g, ''))}
                        {...aria}
                    />
                </div>
            )}
        </Field>
    );
}

/** options: [{ value, label }]; `placeholder` adds an empty first option. */
export function SelectField({ name, label, data, setData, errors, options, hint, required = false, full = false, placeholder, disabled = false }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required} full={full}>
            {(id, aria) => (
                <select id={id} value={data[name] ?? ''} disabled={disabled} onChange={(e) => setData(name, e.target.value)} {...aria}>
                    {placeholder !== undefined ? <option value="">{placeholder}</option> : null}
                    {options.map((option) => (
                        <option key={option.value} value={option.value}>
                            {option.label}
                        </option>
                    ))}
                </select>
            )}
        </Field>
    );
}

export function DateField({ name, label, data, setData, errors, hint, required = false, min, max }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} required={required}>
            {(id, aria) => <input id={id} type="date" min={min} max={max} value={data[name] ?? ''} onChange={(e) => setData(name, e.target.value)} {...aria} />}
        </Field>
    );
}

/** A yes/no switch; `badge` shows the active/inactive tag next to it. */
export function SwitchField({ name, label, data, setData, errors, hint, badge = false, full = true }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} full={full}>
            {(id) => (
                <div className="switch-row">
                    <Switch id={id} checked={Boolean(data[name])} onChange={(value) => setData(name, value)} />
                    {badge ? <StatusBadge value={Boolean(data[name])} map="active" /> : null}
                </div>
            )}
        </Field>
    );
}

/** One choice out of a few, each with an optional explanation: options [{ value, label, text }]. */
export function RadioListField({ name, label, data, setData, errors, options, hint, full = true }) {
    return (
        <Field label={label} error={errors[name]} hint={hint} full={full}>
            {() => (
                <div role="radiogroup" className="radio-list">
                    {options.map((option) => (
                        <label key={option.value} className="radio-row">
                            <input type="radio" name={name} value={option.value} checked={data[name] === option.value} onChange={() => setData(name, option.value)} />
                            <span>
                                <b>{option.label}</b>
                                {option.text ? <small>{option.text}</small> : null}
                            </span>
                        </label>
                    ))}
                </div>
            )}
        </Field>
    );
}

/** Several choices as toggle chips; the value is an array. */
export function ChipsField({ name, label, data, setData, errors, options, hint, full = true }) {
    const selected = data[name] ?? [];
    const toggle = (value) => setData(name, selected.includes(value) ? selected.filter((v) => v !== value) : [...selected, value]);

    return (
        <Field label={label} error={errors[name] ?? errors[`${name}.0`]} hint={hint} full={full}>
            {() => (
                <div className="chip-list">
                    {options.map((option) => {
                        const on = selected.includes(option.value);

                        return (
                            <button key={option.value} type="button" className={`chip-toggle${on ? ' is-on' : ''}`} aria-pressed={on} onClick={() => toggle(option.value)}>
                                {option.label}
                            </button>
                        );
                    })}
                </div>
            )}
        </Field>
    );
}
