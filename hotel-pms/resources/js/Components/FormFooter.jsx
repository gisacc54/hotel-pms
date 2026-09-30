import { Check, LoaderCircle, X } from 'lucide-react';
import { useT } from '../lib/i18n';
import Button from './Button';

/**
 * Bottom action bar for forms (`.form-foot`). Rendered as the last child of a
 * `.card.form-card`, inside the page's <form>, so the Save button submits.
 * Without `cancelHref`, Cancel goes back in history and never submits.
 */
export default function FormFooter({ cancelHref, processing, submitLabel, note }) {
    const t = useT();

    return (
        <div className="form-foot">
            <span className="hint">{note ?? t('ui.form.required_note')}</span>
            <div className="form-foot-actions">
                {cancelHref ? (
                    <Button variant="ghost" href={cancelHref}>
                        <X size={15} strokeWidth={1.8} /> {t('ui.actions.cancel')}
                    </Button>
                ) : (
                    <Button variant="ghost" onClick={() => window.history.back()}>
                        <X size={15} strokeWidth={1.8} /> {t('ui.actions.cancel')}
                    </Button>
                )}
                <Button variant="primary" type="submit" disabled={processing} className={processing ? 'is-loading' : ''}>
                    {processing ? <LoaderCircle size={15} className="spin" /> : <Check size={15} strokeWidth={1.8} />}{' '}
                    {submitLabel ?? t('ui.actions.save')}
                </Button>
            </div>
        </div>
    );
}
