interface Props {
    label: string;
    on: boolean;
    onChange: (on: boolean) => void;
}

export function Check({ label, on, onChange }: Props) {
    return (
        <label className="flex min-h-11 cursor-pointer items-center gap-3">
            <input type="checkbox" checked={on} onChange={(event) => onChange(event.target.checked)} className="size-6 shrink-0 accent-brand" />
            <span>{label}</span>
        </label>
    );
}
