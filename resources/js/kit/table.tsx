import type { ReactNode } from 'react';

export interface Column<Row> {
    key: string;
    title: string;
    show: (row: Row) => ReactNode;
    /** The column that names the row. On a phone it is the heading of the card. */
    main?: boolean;
    number?: boolean;
}

interface Props<Row> {
    title: string;
    columns: readonly Column<Row>[];
    rows: readonly Row[];
    rowKey: (row: Row) => string;
    empty: ReactNode;
}

/** A table on a computer. The same table becomes simple cards on a phone. */
export function Table<Row>({ title, columns, rows, rowKey, empty }: Props<Row>) {
    if (rows.length === 0) return <>{empty}</>;

    return (
        <div className="overflow-hidden rounded-xl border border-line bg-white">
            <table className="block w-full border-collapse md:table">
                <caption className="sr-only">{title}</caption>
                <thead className="sr-only md:not-sr-only md:table-header-group">
                    <tr>
                        {columns.map((column) => (
                            <th key={column.key} scope="col" className={`border-b border-line px-4 py-2.5 font-semibold text-muted ${column.number ? 'text-right' : 'text-left'}`}>
                                {column.title}
                            </th>
                        ))}
                    </tr>
                </thead>
                <tbody className="block md:table-row-group">
                    {rows.map((row) => (
                        <tr key={rowKey(row)} className="block border-b border-line px-4 py-3 last:border-0 md:table-row md:p-0">
                            {columns.map((column) => {
                                const Cell = column.main ? 'th' : 'td';
                                return (
                                    <Cell
                                        key={column.key}
                                        scope={column.main ? 'row' : undefined}
                                        className={`flex justify-between gap-4 py-0.5 text-left md:table-cell md:border-b md:border-line md:px-4 md:py-3 md:[tr:last-child_&]:border-0 ${column.main ? 'text-lg font-semibold md:text-base' : ''} ${column.number ? 'font-semibold whitespace-nowrap tabular-nums md:text-right' : 'font-normal'}`}
                                    >
                                        {!column.main && (
                                            <span aria-hidden="true" className="font-normal text-muted md:hidden">
                                                {column.title}
                                            </span>
                                        )}
                                        <span>{column.show(row)}</span>
                                    </Cell>
                                );
                            })}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
