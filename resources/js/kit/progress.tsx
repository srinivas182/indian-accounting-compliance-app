export function StepProgress({ step, of }: { step: number; of: number }) {
    return (
        <div className="flex items-center gap-1.5">
            {Array.from({ length: of }, (_, index) => (
                <span key={index} aria-hidden="true" className={`h-1.5 w-9 rounded-full ${index < step ? 'bg-brand' : 'bg-[#cfd5e4]'}`} />
            ))}
            <p className="ml-2 text-muted">
                Step {step} of {of}
            </p>
        </div>
    );
}

/** Grey shapes while something loads, so the screen does not jump. */
export function Loading({ lines = 3 }: { lines?: number }) {
    return (
        <div role="status" className="space-y-3">
            <span className="sr-only">Loading</span>
            {Array.from({ length: lines }, (_, index) => (
                <span key={index} aria-hidden="true" className="block h-5 animate-pulse rounded-md bg-line" style={{ width: `${90 - index * 15}%` }} />
            ))}
        </div>
    );
}
