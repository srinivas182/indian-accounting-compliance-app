import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type ReactNode } from 'react';
import { Icon, type IconName } from './icon';

export interface MenuItem {
    label: string;
    href: string;
    icon: IconName;
    count?: number;
}

interface Props {
    company: string;
    /** Where to change the company, for people with several. */
    switchHref?: string;
    person: string;
    personRole: string;
    /** The person's own page. */
    personHref?: string;
    menu: readonly MenuItem[];
    current: string;
    children: ReactNode;
}

function Menu({ menu, current, small = false, onPick }: Pick<Props, 'menu' | 'current'> & { small?: boolean; onPick?: () => void }) {
    return (
        <ul className="space-y-0.5">
            {menu.map((item) => (
                <li key={item.href}>
                    <Link
                        href={item.href}
                        onClick={onPick}
                        aria-current={item.href === current ? 'page' : undefined}
                        title={small ? item.label : undefined}
                        className={`flex min-h-11 items-center gap-3 rounded-xl px-3 text-[#d3cff7] hover:bg-white/10 aria-[current=page]:bg-white aria-[current=page]:font-semibold aria-[current=page]:text-night ${small ? 'justify-center px-0' : ''}`}
                    >
                        <Icon name={item.icon} />
                        <span className={small ? 'sr-only' : ''}>{item.label}</span>
                        {item.count ? (
                            <span className={`ml-auto rounded-full bg-marigold px-2 text-sm font-bold text-ink ${small ? 'sr-only' : ''}`}>
                                {item.count}
                                <span className="sr-only"> waiting</span>
                            </span>
                        ) : null}
                    </Link>
                </li>
            ))}
        </ul>
    );
}

/** The frame round every page. The menu button folds the menu on a computer and opens it on a phone. */
export function Shell({ company, switchHref, person, personRole, personHref, menu, current, children }: Props) {
    const [small, setSmall] = useState(false);
    const [open, setOpen] = useState(false);
    const drawer = useRef<HTMLDialogElement>(null);

    useEffect(() => {
        if (open) drawer.current?.showModal();
        else drawer.current?.close();
    }, [open]);

    const who = (
        <div className="border-t border-white/15 px-3 pt-3 text-white">
            {personHref ? (
                <Link href={personHref} onClick={() => setOpen(false)} className="flex min-h-11 items-center font-semibold underline-offset-4 hover:underline">
                    {person}
                </Link>
            ) : (
                <p className="font-semibold">{person}</p>
            )}
            <div className="flex items-center justify-between">
                <p className="text-[#bdb7ee]">{personRole}</p>
                <Link href="/sign-out" method="post" as="button" className="min-h-11 rounded-md px-2 text-[#d3cff7] underline underline-offset-4 hover:text-white">
                    Sign out
                </Link>
            </div>
        </div>
    );

    return (
        <div className="flex min-h-dvh bg-canvas">
            <a href="#content" className="sr-only z-50 rounded-md bg-white p-3 font-semibold focus:not-sr-only focus:fixed focus:top-2 focus:left-2">
                Skip to the page
            </a>
            <nav aria-label="Main menu" className={`sticky top-0 hidden h-dvh shrink-0 flex-col justify-between gap-3 bg-night p-3 lg:flex ${small ? 'w-17' : 'w-58'}`}>
                <p className="px-3 pt-1 pb-1 text-2xl font-extrabold text-white">{small ? 'P' : 'PakkaBill'}</p>
                <div className="min-h-0 grow overflow-y-auto">
                    <Menu menu={menu} current={current} small={small} />
                </div>
                {!small && who}
            </nav>
            <dialog ref={drawer} aria-label="Main menu" onClose={() => setOpen(false)} className="m-0 h-dvh max-h-none w-72 max-w-[85vw] bg-night p-3 text-white backdrop:bg-night/60 lg:hidden">
                <div className="flex h-full flex-col justify-between gap-3">
                    <div className="flex min-h-0 flex-col">
                        <div className="flex items-center justify-between pb-3 pl-3">
                            <p className="text-xl font-extrabold">PakkaBill</p>
                            <button type="button" onClick={() => setOpen(false)} className="grid size-11 place-items-center rounded-[9px] hover:bg-white/10">
                                <Icon name="close" />
                                <span className="sr-only">Close menu</span>
                            </button>
                        </div>
                        <div className="min-h-0 overflow-y-auto">
                            <Menu menu={menu} current={current} onPick={() => setOpen(false)} />
                        </div>
                    </div>
                    {who}
                </div>
            </dialog>
            <div className="min-w-0 grow">
                <header className="sticky top-0 z-20 flex items-center gap-2 bg-canvas/95 px-3 py-2 backdrop-blur-sm sm:px-5">
                    <button type="button" onClick={() => setSmall(!small)} aria-expanded={!small} className="hidden size-11 place-items-center rounded-[9px] hover:bg-white lg:grid">
                        <Icon name="menu" />
                        <span className="sr-only">Menu</span>
                    </button>
                    <button type="button" onClick={() => setOpen(true)} aria-expanded={open} className="grid size-11 place-items-center rounded-[9px] hover:bg-white lg:hidden">
                        <Icon name="menu" />
                        <span className="sr-only">Open menu</span>
                    </button>
                    <p className="font-semibold">{company}</p>
                    {switchHref && (
                        <Link href={switchHref} className="ml-auto inline-flex min-h-11 items-center rounded-[9px] px-3 font-semibold text-brand-dark underline underline-offset-4">
                            Change<span className="sr-only"> company</span>
                        </Link>
                    )}
                </header>
                <main id="content" tabIndex={-1} className="p-4 outline-none sm:p-6">
                    {children}
                </main>
            </div>
        </div>
    );
}
