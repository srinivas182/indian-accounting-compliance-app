interface Props {
    url: string;
    bill: { name: string; mime: string };
    busy?: boolean;
}

/** The bill beside its details. A PDF shows its first page once it is ready. */
export function BillPicture({ url, bill, busy = false }: Props) {
    const isPdf = bill.mime === 'application/pdf';

    return (
        <figure className="overflow-hidden rounded-2xl border border-line bg-soft">
            {isPdf && busy ? (
                <div className="grid h-64 place-items-center text-muted">Opening the PDF</div>
            ) : (
                <img src={isPdf ? `${url}?preview=1` : url} alt="The bill" className="max-h-[75vh] min-h-40 w-full object-contain" />
            )}
            <figcaption className="flex flex-wrap items-center justify-between gap-2 border-t border-line bg-white px-4 py-1">
                <span className="break-all text-muted">{bill.name}</span>
                <a href={url} target="_blank" rel="noreferrer" className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                    Open full size<span className="sr-only"> in a new tab</span>
                </a>
            </figcaption>
        </figure>
    );
}
