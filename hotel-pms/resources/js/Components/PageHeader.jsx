/**
 * Page header. Eyebrow is either a brand stats pill (`eyebrow`, with an optional
 * muted note `eyebrowMuted`) or an amber status chip (`status`, used on
 * create/edit). All buttons — including Back/Cancel — go in `primaryAction`
 * (the right-hand group), per the design.
 */
export default function PageHeader({ title, subtitle, eyebrow, eyebrowMuted, status, primaryAction }) {
    return (
        <div className="page-head">
            <div className="page-head-l">
                {status ? (
                    <div className="eyebrow">
                        <span className="status-chip">
                            <span className="status-dot" />
                            {status}
                        </span>
                    </div>
                ) : eyebrow ? (
                    <div className="eyebrow">
                        <span className="region-pill">{eyebrow}</span>
                        {eyebrowMuted ? <span className="muted">{eyebrowMuted}</span> : null}
                    </div>
                ) : null}
                <h1>{title}</h1>
                {subtitle ? <p className="page-sub">{subtitle}</p> : null}
            </div>
            {primaryAction ? <div className="page-head-r">{primaryAction}</div> : null}
        </div>
    );
}
