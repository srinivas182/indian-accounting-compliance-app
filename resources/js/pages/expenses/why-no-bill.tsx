import { Choice, Field } from '../../kit';

const usual = ['The shop gave no bill', 'Auto, taxi or parking', 'The bill is lost'];

/** Three usual reasons, or the person's own words. */
export function WhyNoBill({ value, onChange, error }: { value: string; onChange: (value: string) => void; error?: string }) {
    const other = value !== '' && !usual.includes(value);

    return (
        <div className="space-y-3">
            <Choice label="Why?" options={[...usual.map((words) => ({ value: words, label: words })), { value: 'other', label: 'Something else' }]} value={other ? 'other' : value || null} onChange={(chosen) => onChange(chosen === 'other' ? ' ' : chosen)} error={other ? undefined : error} />
            {other && <Field label="In your words" value={value.trimStart()} onChange={(event) => onChange(event.target.value || ' ')} error={error} />}
        </div>
    );
}
