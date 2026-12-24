/** The score as a number inside a ring. The number says it, the ring only helps. */
export function ScoreRing({ score, size = 132 }: { score: number; size?: number }) {
    const around = 2 * Math.PI * 42;
    const color = score >= 80 ? 'text-good' : score >= 60 ? 'text-[#b45309]' : 'text-bad';

    return (
        <svg viewBox="0 0 100 100" width={size} height={size} role="img" aria-label={`${score} of 100`} className={`shrink-0 ${color}`}>
            <circle cx="50" cy="50" r="42" fill="none" stroke="var(--color-line)" strokeWidth="10" />
            <circle cx="50" cy="50" r="42" fill="none" stroke="currentColor" strokeWidth="10" strokeLinecap="round" strokeDasharray={`${(score / 100) * around} ${around}`} transform="rotate(-90 50 50)" />
            <text x="50" y="51" textAnchor="middle" dominantBaseline="central" className="fill-ink font-bold" fontSize="30">
                {score}
            </text>
        </svg>
    );
}
