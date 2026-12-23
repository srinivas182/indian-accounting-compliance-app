import { useEffect } from 'react';

interface Props {
    text: string | null;
    onUndo?: () => void;
    onDone: () => void;
}

/** A short "it worked" message with Undo. It waits while someone is using it. */
export function Toast({ text, onUndo, onDone }: Props) {
    useEffect(() => {
        if (!text) return;
        const timer = setTimeout(onDone, 10_000);
        return () => clearTimeout(timer);
    }, [text, onDone]);

    return (
        <div role="status" className="pointer-events-none fixed inset-x-4 bottom-5 z-40 flex justify-center">
            {text && (
                <div className="pointer-events-auto flex items-center gap-4 rounded-xl bg-ink py-1.5 pr-2 pl-5 text-white shadow-xl">
                    <span>{text}</span>
                    {onUndo && (
                        <button type="button" onClick={onUndo} className="min-h-11 rounded-[9px] px-4 font-bold underline underline-offset-4 hover:bg-white/15">
                            Undo
                        </button>
                    )}
                </div>
            )}
        </div>
    );
}
