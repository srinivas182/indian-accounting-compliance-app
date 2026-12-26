export interface Paper {
    title: string;
    draft: boolean;
    number: string | null;
    dated: string;
    due: string | null;
    po: string | null;
    reason: string | null;
    notes: string | null;
    seller: { name: string; address: string | null; gstin: string | null; state: string | null };
    buyer: { name: string; address: string | null; gstin: string | null; state: string | null };
    country: string;
    place_of_supply: string;
    lut: string | null;
    against: { number: string; dated: string } | null;
    wording: string | null;
    hasTax: boolean;
    hasCodes: boolean;
    lines: { description: string; sac: string | null; quantity: string; rate: string; gst: string; net: string }[];
    sums: [string, string][];
    total: string;
    words: string;
    inRupees: { rate: string; total: string } | null;
}

/** The invoice as the customer will read it. The PDF is made from the same values. */
export function PaperView({ paper }: { paper: Paper }) {
    return (
        <article className="rounded-2xl border border-line bg-white p-4 shadow-sm sm:p-7">
            <div className="flex flex-wrap justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-xl font-bold">{paper.seller.name}</p>
                    <p className="text-muted">{paper.seller.address}</p>
                    {paper.seller.gstin && <p>GSTIN {paper.seller.gstin}</p>}
                </div>
                <div className="sm:text-right">
                    <h2 className="text-xl font-bold">{paper.title}</h2>
                    <p>{paper.number ?? 'Number comes when final'}</p>
                    <p>{paper.dated}</p>
                    {paper.due && <p className="text-muted">Pay by {paper.due}</p>}
                    {paper.against && <p className="text-muted">Against {paper.against.number}</p>}
                </div>
            </div>
            <div className="mt-5 flex flex-wrap justify-between gap-4">
                <div className="min-w-0">
                    <p className="text-muted">Bill to</p>
                    <p className="font-semibold">{paper.buyer.name}</p>
                    <p>{paper.buyer.address}</p>
                    <p>{paper.buyer.state ?? paper.country}</p>
                    {paper.buyer.gstin && <p>GSTIN {paper.buyer.gstin}</p>}
                </div>
                {paper.seller.gstin && (
                    <div className="sm:text-right">
                        <p className="text-muted">Place of supply</p>
                        <p>{paper.place_of_supply}</p>
                        {paper.lut && <p className="text-muted">LUT {paper.lut}</p>}
                    </div>
                )}
            </div>
            <ul className="mt-5 border-y border-line">
                {paper.lines.map((line, place) => (
                    <li key={place} className="flex flex-wrap justify-between gap-x-6 border-b border-line py-2.5 last:border-0">
                        <span className="min-w-0 break-words">
                            <span className="block font-semibold">{line.description}</span>
                            <span className="text-muted">
                                {line.quantity} × {line.rate}
                                {paper.hasTax && `, GST ${line.gst}`}
                                {line.sac && `, SAC ${line.sac}`}
                            </span>
                        </span>
                        <span className="tabular-nums">{line.net}</span>
                    </li>
                ))}
            </ul>
            <dl className="ml-auto max-w-xs pt-3">
                {paper.sums.map(([name, amount]) => (
                    <div key={name} className="flex justify-between gap-6 py-0.5">
                        <dt className="text-muted">{name}</dt>
                        <dd className="tabular-nums">{amount}</dd>
                    </div>
                ))}
                <div className="mt-1 flex justify-between gap-6 border-t border-ink pt-1.5 text-xl font-bold">
                    <dt>Total</dt>
                    <dd className="tabular-nums">{paper.total}</dd>
                </div>
            </dl>
            <p className="mt-3">{paper.words}</p>
            {paper.inRupees && (
                <p className="text-muted">
                    In rupees: {paper.inRupees.total}, at ₹{paper.inRupees.rate} for 1 unit
                </p>
            )}
            {paper.reason && <p className="mt-2">Reason: {paper.reason}</p>}
            {paper.wording && <p className="mt-3 text-[15px] font-semibold">{paper.wording}</p>}
            {paper.notes && <p className="mt-3">{paper.notes}</p>}
        </article>
    );
}
