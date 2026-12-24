import { Link } from '@inertiajs/react';
import { useEffect, useRef, useState, type FormEvent } from 'react';
import { Button, Icon, SidePanel } from '../kit';

interface Answer {
    text: string;
    choices: { id: string; title: string }[];
    url: string | null;
    urlLabel: string | null;
}
type Line = { mine: true; text: string } | ({ mine: false } & Answer);

/** Kept while the person moves between pages. A reload starts again. */
const kept = new Map<string, Line[]>();

async function send(company: string, body: FormData): Promise<Answer> {
    const token = /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '';
    const answer = await fetch(`/c/${company}/ask`, { method: 'POST', body, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) } });
    if (answer.ok) return (await answer.json()) as Answer;
    const problem = answer.status === 422 ? ((await answer.json()) as { message: string }).message : answer.status === 429 ? 'That was fast. Wait a minute, then go on.' : 'This did not work. Load the page again and retry.';
    return { text: problem, choices: [], url: null, urlLabel: null };
}

/** The same helper as on WhatsApp: ask about money, type a payment, or send a bill. */
export function AskMe({ company }: { company: string }) {
    const [open, setOpen] = useState(false);

    return (
        <>
            <button
                type="button"
                onClick={() => setOpen(true)}
                className="fixed right-4 bottom-4 z-30 inline-flex min-h-13 items-center gap-2 rounded-full bg-brand px-5 font-semibold text-white shadow-lg hover:bg-brand-dark print:hidden"
            >
                <Icon name="chat" />
                Ask me
            </button>
            {open && <Chat company={company} onClose={() => setOpen(false)} />}
        </>
    );
}

function Chat({ company, onClose }: { company: string; onClose: () => void }) {
    const [lines, setLines] = useState<Line[]>(kept.get(company) ?? []);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const end = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLInputElement>(null);

    function add(line: Line) {
        const next = [...(kept.get(company) ?? []), line];
        kept.set(company, next);
        setLines(next);
    }

    async function ask(shown: string | null, values: Record<string, string | File>) {
        if (shown !== null) add({ mine: true, text: shown });
        setBusy(true);
        const body = new FormData();
        for (const [name, value] of Object.entries(values)) body.append(name, value);
        try {
            add({ mine: false, ...(await send(company, body)) });
        } catch {
            add({ mine: false, text: 'You are offline, or the connection broke. Try again.', choices: [], url: null, urlLabel: null });
        }
        setBusy(false);
        field.current?.focus();
    }

    const started = useRef(false);
    useEffect(() => {
        field.current?.focus();
        if (started.current || kept.has(company)) return;
        started.current = true;
        const body = new FormData();
        body.append('text', 'hi');
        send(company, body)
            .then((answer) => {
                kept.set(company, [{ mine: false, ...answer }]);
                setLines(kept.get(company) ?? []);
            })
            .catch(() => undefined);
    }, [company]);

    useEffect(() => {
        // New browsers give something back here, and React must not get it.
        end.current?.scrollIntoView({ block: 'end' });
    }, [lines, busy]);

    function submit(event: FormEvent) {
        event.preventDefault();
        const words = text.trim();
        if (words === '' || busy) return;
        setText('');
        void ask(words, { text: words });
    }

    return (
        <SidePanel
            title="Ask me"
            open
            onClose={onClose}
            footer={
                <form onSubmit={submit} className="flex w-full items-center gap-2">
                    <label className="grid size-12 shrink-0 cursor-pointer place-items-center rounded-[10px] border border-edge hover:bg-soft has-focus-visible:outline-3 has-focus-visible:outline-focus">
                        <Icon name="out" />
                        <span className="sr-only">Send a bill</span>
                        <input
                            type="file"
                            accept="image/jpeg,image/png,image/webp,application/pdf"
                            className="sr-only"
                            disabled={busy}
                            onChange={(event) => {
                                const file = event.target.files?.[0];
                                event.target.value = '';
                                if (file) void ask(file.name, { file });
                            }}
                        />
                    </label>
                    <input
                        ref={field}
                        value={text}
                        onChange={(event) => setText(event.target.value)}
                        aria-label="Your question or payment"
                        placeholder="350 to Raju for auto"
                        maxLength={1000}
                        autoComplete="off"
                        className="min-h-12 min-w-0 grow rounded-[10px] border border-edge px-3 placeholder:text-muted"
                    />
                    <Button type="submit" look="main" busy={busy} className="min-h-12">
                        Send
                    </Button>
                </form>
            }
        >
            <div role="log" aria-label="Conversation" aria-live="polite" className="space-y-3">
                {lines.map((line, place) =>
                    line.mine ? (
                        <p key={place} className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-sm bg-brand px-4 py-2.5 wrap-anywhere text-white">
                            {line.text}
                        </p>
                    ) : (
                        <div key={place} className="w-fit max-w-[92%] space-y-2">
                            <p className="rounded-2xl rounded-bl-sm bg-soft px-4 py-2.5 wrap-anywhere whitespace-pre-line">{line.text}</p>
                            {line.url && (
                                <Link href={line.url} className="inline-flex min-h-11 items-center font-semibold text-brand-dark underline underline-offset-4">
                                    {line.urlLabel}
                                </Link>
                            )}
                            {/* Only the last answer has buttons, so an old one is never pressed by mistake. */}
                            {place === lines.length - 1 && !busy && line.choices.length > 0 && (
                                <div className="flex flex-wrap gap-2">
                                    {line.choices.map((choice) => (
                                        <Button key={choice.id} onClick={() => void ask(choice.title, { choice: choice.id })}>
                                            {choice.title}
                                        </Button>
                                    ))}
                                </div>
                            )}
                        </div>
                    ),
                )}
                {busy && <p className="w-fit rounded-2xl bg-soft px-4 py-2.5 text-muted">One moment</p>}
                <div ref={end} />
            </div>
        </SidePanel>
    );
}
