const paths = {
    home: 'M3 11l9-8 9 8v9a1 1 0 01-1 1h-5v-7H9v7H4a1 1 0 01-1-1z',
    out: 'M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2zM9 8h6M9 12h6',
    in: 'M6 3h9l4 4v14H6zM10 12h5M10 16h5',
    bank: 'M3 10l9-6 9 6M5 10v8M10 10v8M14 10v8M19 10v8M3 20h18',
    box: 'M3 7l9-4 9 4v10l-9 4-9-4zM3 7l9 4 9-4M12 11v10',
    wallet: 'M4 7a2 2 0 012-2h12v4M4 7v11a2 2 0 002 2h14V9H6a2 2 0 01-2-2zM16 14h.1',
    clock: 'M12 21a9 9 0 100-18 9 9 0 000 18zM12 7v5l3 2',
    calendar: 'M4 6h16v14H4zM4 10h16M8 3v4M16 3v4M9 15l2 2 4-4',
    pay: 'M3 7h18v11H3zM3 11h18M7 15h3',
    chart: 'M4 20h16M7 16v-5M12 16V6M17 16v-8',
    lock: 'M6 11h12v9H6zM8 11V8a4 4 0 018 0v3',
    people: 'M9 11a4 4 0 100-8 4 4 0 000 8zM2 21c0-4 3-6 7-6s7 2 7 6M17 4a4 4 0 010 7M18 15c3 1 4 3 4 6',
    settings: 'M4 7h10M18 7h2M4 17h2M10 17h10M16 9a2 2 0 100-4 2 2 0 000 4zM8 19a2 2 0 100-4 2 2 0 000 4z',
    menu: 'M4 7h16M4 12h16M4 17h16',
    close: 'M5 5l14 14M19 5L5 19',
    check: 'M4 12l5 5L20 6',
    alert: 'M12 3l10 18H2zM12 10v5M12 18v.1',
    offline: 'M3 3l18 18M5 12a10 10 0 014-2M19 12a10 10 0 00-5-2.500M8.500 15.500a5 5 0 017 0M12 19v.1',
    search: 'M11 18a7 7 0 100-14 7 7 0 000 14zM21 21l-5-5',
    camera: 'M4 8h3l2-3h6l2 3h3v11H4zM12 17a3.500 3.500 0 100-7 3.500 3.500 0 000 7z',
    upload: 'M12 16V4M7 9l5-5 5 5M4 15v5h16v-5',
    mic: 'M12 15a3 3 0 003-3V6a3 3 0 00-6 0v6a3 3 0 003 3zM6 11a6 6 0 0012 0M12 17v4',
    phone: 'M7 2h10v20H7zM11 18.500h2',
    send: 'M4 12l16-8-6 16-3-6z',
    chat: 'M4 5h16v11H9l-5 4z',
} as const;

export type IconName = keyof typeof paths;

/** Icons only decorate. The words beside them carry the meaning. */
export function Icon({ name, className = 'size-5' }: { name: IconName; className?: string }) {
    return (
        <svg viewBox="0 0 24 24" aria-hidden="true" className={`shrink-0 ${className}`} fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round">
            <path d={paths[name]} />
        </svg>
    );
}
