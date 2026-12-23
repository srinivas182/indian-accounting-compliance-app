interface Props {
    label: string;
    help?: string;
    on: boolean;
    onChange: (on: boolean) => void;
}

export function Switch({ label, help, on, onChange }: Props) {
    return (
        <button type="button" role="switch" aria-checked={on} onClick={() => onChange(!on)} className="flex min-h-14 w-full items-center gap-4 border-b border-line py-2 text-left last:border-0">
            <span className="grow">
                <span className="block font-semibold">{label}</span>
                {help && <span className="block text-muted">{help}</span>}
            </span>
            <span aria-hidden="true" className="w-7 text-right font-semibold text-muted">
                {on ? 'On' : 'Off'}
            </span>
            <span aria-hidden="true" className={`relative h-7 w-12 shrink-0 rounded-full transition-colors ${on ? 'bg-brand' : 'bg-[#7b8296]'}`}>
                <span className={`absolute top-1 size-5 rounded-full bg-white transition-all ${on ? 'left-6' : 'left-1'}`} />
            </span>
        </button>
    );
}
