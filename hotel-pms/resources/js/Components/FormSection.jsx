/**
 * A numbered form section (`.form-section` header + `.form-body` field grid), used inside a
 * `.card.form-card`.
 */
export default function FormSection({ num, title, description, children }) {
    return (
        <>
            <header className="form-section">
                <div className="form-section-num">{num}</div>
                <div>
                    <h3>{title}</h3>
                    {description ? <p>{description}</p> : null}
                </div>
            </header>
            <div className="form-body">{children}</div>
        </>
    );
}
