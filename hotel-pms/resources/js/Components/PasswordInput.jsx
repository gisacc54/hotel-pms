import { Eye, EyeOff } from 'lucide-react';
import { useState } from 'react';
import { useT } from '../lib/i18n';

/**
 * Password input with a show/hide toggle (`.pw-field`). Use inside a Field render-prop:
 * `{(id, aria) => <PasswordInput id={id} aria={aria} value=… onChange=… />}`.
 */
export default function PasswordInput({ id, aria = {}, value, onChange, autoComplete = 'current-password', ...rest }) {
    const t = useT();
    const [visible, setVisible] = useState(false);
    const toggleLabel = visible ? t('ui.auth.hide_password') : t('ui.auth.show_password');

    return (
        <div className="pw-field">
            <input
                id={id}
                type={visible ? 'text' : 'password'}
                value={value}
                onChange={onChange}
                autoComplete={autoComplete}
                {...aria}
                {...rest}
            />
            <button type="button" className="pw-toggle" onClick={() => setVisible((v) => !v)} aria-label={toggleLabel} title={toggleLabel}>
                {visible ? <EyeOff size={16} /> : <Eye size={16} />}
            </button>
        </div>
    );
}
