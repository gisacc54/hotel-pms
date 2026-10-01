import { Check } from 'lucide-react';
import { Fragment } from 'react';

/**
 * Step wizard header (after the original template's two-step flow): numbered steps; finished
 * steps can be clicked to go back, later ones cannot be skipped to.
 */
export default function Stepper({ steps, current, onStep }) {
    return (
        <nav className="stepper" aria-label={steps.map((step) => step.label).join(' → ')}>
            {steps.map((step, index) => {
                const done = index < current;
                const active = index === current;

                return (
                    <Fragment key={step.key}>
                        {index > 0 ? <span className="step-line" aria-hidden="true" /> : null}
                        <button
                            type="button"
                            className={`step${active ? ' is-active' : ''}${done ? ' is-done' : ''}`}
                            aria-current={active ? 'step' : undefined}
                            disabled={!done}
                            onClick={() => done && onStep(index)}
                        >
                            <span className="step-num">{done ? <Check size={12} strokeWidth={2.4} /> : index + 1}</span>
                            {step.label}
                        </button>
                    </Fragment>
                );
            })}
        </nav>
    );
}
