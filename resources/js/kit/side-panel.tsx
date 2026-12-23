import { useEffect, useId, useRef, type ReactNode } from 'react';
import { Icon } from './icon';

interface Props {
    title: string;
    open: boolean;
    onClose: () => void;
    children: ReactNode;
    footer?: ReactNode;
}

/** Details beside the list. On a phone it fills the screen. Escape closes it and focus goes back. */
export function SidePanel({ title, open, onClose, children, footer }: Props) {
    const panel = useRef<HTMLDialogElement>(null);
    const heading = useId();

    useEffect(() => {
        const element = panel.current;
        if (!element) return;
        if (open && !element.open) element.showModal();
        if (!open && element.open) element.close();
    }, [open]);

    return (
        <dialog
            ref={panel}
            aria-labelledby={heading}
            onClose={onClose}
            className="m-0 ml-auto h-dvh max-h-none w-full max-w-none bg-white p-0 text-ink backdrop:bg-ink/50 sm:max-w-[420px]"
        >
            <div className="flex h-full flex-col">
                <header className="flex items-center justify-between gap-3 border-b border-line px-5 py-3">
                    <h2 id={heading} className="text-xl font-bold">
                        {title}
                    </h2>
                    <button type="button" onClick={onClose} className="grid size-11 place-items-center rounded-[10px] hover:bg-soft">
                        <Icon name="close" />
                        <span className="sr-only">Close</span>
                    </button>
                </header>
                <div className="grow overflow-y-auto px-5 py-4">{children}</div>
                {footer && <footer className="flex flex-wrap gap-2 border-t border-line px-5 py-3">{footer}</footer>}
            </div>
        </dialog>
    );
}
