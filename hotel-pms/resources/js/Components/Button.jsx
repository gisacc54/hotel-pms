import { Link } from '@inertiajs/react';
import { forwardRef } from 'react';

const VARIANT_CLASS = {
    primary: 'btn btn-primary',
    ghost: 'btn btn-ghost',
    warn: 'btn btn-warn',
    danger: 'btn btn-danger',
};

/**
 * Design-system button. `variant` → .btn class. Renders an Inertia <Link> when
 * `href` is set, an <a> when `external`, otherwise a <button> that defaults to
 * type="button" so it never submits a surrounding form by accident (a caller's
 * `type="submit"` still wins). Forwards its ref (e.g. to focus it).
 */
const Button = forwardRef(function Button({ variant = 'primary', href, external, className = '', children, ...props }, ref) {
    const cls = `${VARIANT_CLASS[variant] ?? VARIANT_CLASS.primary} ${className}`.trim();

    if (href && external) {
        return (
            <a ref={ref} href={href} className={cls} {...props}>
                {children}
            </a>
        );
    }

    if (href) {
        return (
            <Link ref={ref} href={href} className={cls} {...props}>
                {children}
            </Link>
        );
    }

    return (
        <button ref={ref} type="button" className={cls} {...props}>
            {children}
        </button>
    );
});

export default Button;
