import { Link, router } from '@inertiajs/react';
import { useCallback, useEffect, useRef, useState, type FormEvent } from 'react';
import { Button, Icon, SidePanel, type IconName } from '../kit';
import { languages, useSpeech } from './speech';

interface Choice {
    id: string;
    title: string;
}
interface Answer {
    text: string;
    choices: Choice[];
    url: string | null;
    urlLabel: string | null;
}
interface Notice {
    id: string;
    title: string;
    lines: string[];
    choices: Choice[];
    url: string | null;
    urlLabel: string | null;
    when: string;
}
type Line = { mine: true; text: string } | ({ mine: false } & Answer);

const FILES = 'image/jpeg,image/png,image/webp,application/pdf';
const MOST_FILES = 10;
const CHECK_EVERY = 60_000;

/** Kept while the person moves between pages. A reload starts again. */
const kept = new Map<string, Line[]>();
const plain = (text: string): Answer => ({ text, choices: [], url: null, urlLabel: null });

function call(url: string, method: 'GET' | 'POST', body?: FormData): Promise<Response> {
    const token = /(?:^|; )XSRF-TOKEN=([^;]+)/.exec(document.cookie)?.[1] ?? '';
    return fetch(url, { method, body, headers: { Accept: 'application/json', 'X-XSRF-TOKEN': decodeURIComponent(token) } });
}

async function send(company: string, body: FormData): Promise<Answer> {
    let answer = await call(`/c/${company}/ask`, 'POST', body);
    // The app was open for hours. One look at the server brings a fresh visit, and the same words go again.
    if (answer.status === 419) {
        await call(`/c/${company}/notices`, 'GET');
        answer = await call(`/c/${company}/ask`, 'POST', body);
    }
    if (answer.ok) return (await answer.json()) as Answer;
    if (answer.status === 422) return plain(((await answer.json()) as { message: string }).message);
    if (answer.status === 413) return plain('These files are too large together. Send fewer at once.');
    return plain(answer.status === 429 ? 'That was fast. Wait a minute, then go on.' : 'This did not work. Load the page again and retry.');
}

/** What waits for this person. Asks the server again while the page is in front. */
function useNotices(company: string, count: number) {
    const [notices, setNotices] = useState<Notice[] | null>(null);
    const load = useCallback(
        () =>
            call(`/c/${company}/notices`, 'GET')
                .then(async (answer) => (answer.ok ? setNotices(((await answer.json()) as { notices: Notice[] }).notices) : undefined))
                .catch(() => undefined),
        [company],
    );

    useEffect(() => {
        const look = () => {
            if (document.visibilityState === 'visible') void load();
        };
        const timer = setInterval(look, CHECK_EVERY);
        document.addEventListener('visibilitychange', look);
        return () => {
            clearInterval(timer);
            document.removeEventListener('visibilitychange', look);
        };
    }, [load]);

    async function hide(id: string) {
        setNotices((now) => now?.filter((notice) => notice.id !== id) ?? null);
        await call(`/c/${company}/notices/${id}/hide`, 'POST').catch(() => undefined);
    }

    return { notices: notices ?? [], count: notices?.length ?? count, load, hide };
}

/** The same helper as on WhatsApp: ask about money, type or say a payment, send bills, and decide what waits. */
export function AskMe({ company, waiting = 0 }: { company: string; waiting?: number }) {
    const [open, setOpen] = useState(false);
    const { notices, count, load, hide } = useNotices(company, waiting);

    return (
        <>
            <button
                type="button"
                onClick={() => {
                    setOpen(true);
                    void load();
                }}
                className="fixed right-4 bottom-4 z-30 inline-flex min-h-14 items-center gap-2 rounded-2xl rounded-br-md bg-marigold px-5 text-lg font-bold text-ink shadow-[0_8px_24px_-6px_rgb(33_26_107/0.45)] hover:bg-[#ffc34d] print:hidden"
            >
                <Icon name="chat" className="size-6" />
                Ask me
                {count > 0 && (
                    <span className="grid min-h-7 min-w-7 place-items-center rounded-full bg-night px-1.5 text-base text-white">
                        {count}
                        <span className="sr-only"> for you</span>
                    </span>
                )}
            </button>
            {open && (
                <Chat
                    company={company}
                    notices={notices}
                    reload={load}
                    hide={hide}
                    onClose={() => {
                        setOpen(false);
                        // What was decided here also changes the page behind it.
                        router.reload();
                    }}
                />
            )}
        </>
    );
}

interface ChatProps {
    company: string;
    notices: Notice[];
    reload: () => Promise<void>;
    hide: (id: string) => Promise<void>;
    onClose: () => void;
}

function Chat({ company, notices, reload, hide, onClose }: ChatProps) {
    const [lines, setLines] = useState<Line[]>(kept.get(company) ?? []);
    const [text, setText] = useState('');
    const [busy, setBusy] = useState(false);
    const [taken, setTaken] = useState<string[]>([]);
    const end = useRef<HTMLDivElement>(null);
    const last = useRef<HTMLDivElement>(null);
    const field = useRef<HTMLInputElement>(null);
    const speech = useSpeech(setText);
    const shown = notices.filter((notice) => !taken.includes(notice.id));

    function add(line: Line) {
        const next = [...(kept.get(company) ?? []), line];
        kept.set(company, next);
        setLines(next);
    }

    async function ask(shownText: string, values: Record<string, string | File[]>) {
        speech.stop();
        add({ mine: true, text: shownText });
        setBusy(true);
        const body = new FormData();
        for (const [name, value] of Object.entries(values)) {
            if (typeof value === 'string') body.append(name, value);
            else for (const file of value) body.append(`${name}[]`, file);
        }
        try {
            add({ mine: false, ...(await send(company, body)) });
        } catch {
            add({ mine: false, ...plain('You are offline, or the connection broke. Try again.') });
        }
        setBusy(false);
        void reload();
        field.current?.focus();
    }

    function sendFiles(files: File[]) {
        const first = files[0];
        if (!first) return;
        if (files.length > MOST_FILES) add({ mine: false, ...plain(`Send up to ${MOST_FILES} bills at once.`) });
        else void ask(files.length === 1 ? first.name : `${first.name} and ${files.length - 1} more`, { files });
    }

    const started = useRef(false);
    useEffect(() => {
        if (started.current || kept.has(company)) return;
        started.current = true;
        const body = new FormData();
        body.append('text', 'hi');
        send(company, body)
            .then((answer) => {
                // The person may have typed already. Then hello still comes first, and nothing is lost.
                kept.set(company, [{ mine: false, ...answer }, ...(kept.get(company) ?? [])]);
                setLines(kept.get(company) ?? []);
            })
            .catch(() => undefined);
    }, [company]);

    useEffect(() => {
        // The first look starts at the top, where the things to decide are.
        // A long answer starts at its first line.
        if (lines.length > 1) (busy ? end : last).current?.scrollIntoView({ block: busy ? 'end' : 'start' });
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
            look="night"
            open
            onClose={onClose}
            footer={
                <div className="w-full space-y-2.5">
                    {(speech.listening || speech.problem) && (
                        <div className="rounded-2xl bg-marigold-soft p-3">
                            <p role="status" className="flex items-center gap-2.5 font-semibold">
                                {speech.listening && <span aria-hidden="true" className="size-3 animate-pulse rounded-full bg-bad" />}
                                {speech.listening ? 'Speak now. Check your words, then press Send.' : speech.problem}
                            </p>
                            <label className="mt-2 flex items-center gap-2">
                                Language
                                <select value={speech.language} onChange={(event) => speech.choose(event.target.value)} className="min-h-11 grow rounded-xl border border-edge bg-white px-3">
                                    {languages.map(([code, name]) => (
                                        <option key={code} value={code}>
                                            {name}
                                        </option>
                                    ))}
                                </select>
                            </label>
                            <p className="mt-2 text-sm">Your browser turns speech into words, often through Google or Apple. We get only the words.</p>
                        </div>
                    )}
                    <div className="flex gap-2">
                        {navigator.maxTouchPoints > 0 && <FileButton icon="camera" label="Camera" name="Take a photo of a bill" camera busy={busy} onFiles={sendFiles} />}
                        <FileButton icon="upload" label="Upload" name="Upload bills" busy={busy} onFiles={sendFiles} />
                        <button type="button" onClick={speech.listening ? speech.stop : speech.start} aria-pressed={speech.listening} className={`${action} ${speech.listening ? 'bg-night text-white' : 'bg-brand-soft text-brand-dark hover:bg-[#d9d4ff]'}`}>
                            <Icon name="mic" />
                            {speech.listening ? 'Stop' : 'Speak'}
                        </button>
                    </div>
                    <form onSubmit={submit} className="flex items-center gap-2">
                        <input
                            ref={field}
                            value={text}
                            onChange={(event) => setText(event.target.value)}
                            aria-label="Your question or payment"
                            placeholder="350 to Raju for auto"
                            maxLength={1000}
                            autoComplete="off"
                            className="min-h-12 min-w-0 grow rounded-xl border border-edge px-3.5 text-lg placeholder:text-muted"
                        />
                        <Button type="submit" look="main" busy={busy} className="min-h-12">
                            Send
                        </Button>
                    </form>
                </div>
            }
        >
            {shown.length > 0 && (
                <section aria-labelledby="for-you" className="mb-5">
                    <h3 id="for-you" className="mb-2 text-lg font-bold">
                        For you ({shown.length})
                    </h3>
                    <ul className="space-y-3">
                        {shown.map((notice) => (
                            <li key={notice.id} className="torn rounded-t-2xl bg-white p-4">
                                <div className="flex items-start justify-between gap-2">
                                    <p className="text-lg leading-snug font-bold">{notice.title}</p>
                                    <button type="button" onClick={() => void hide(notice.id)} className="-mt-2 -mr-2 grid size-11 shrink-0 place-items-center rounded-xl text-muted hover:bg-soft hover:text-ink">
                                        <Icon name="close" className="size-4" />
                                        <span className="sr-only">Hide: {notice.title}</span>
                                    </button>
                                </div>
                                {notice.lines.map((line) => (
                                    <p key={line} className="wrap-anywhere">
                                        {line}
                                    </p>
                                ))}
                                <p className="text-sm text-muted">{notice.when}</p>
                                <div className="mt-3 flex flex-wrap items-center gap-2">
                                    {notice.choices.map((choice, place) => (
                                        <Button
                                            key={choice.id}
                                            look={place === 0 ? 'main' : 'plain'}
                                            disabled={busy}
                                            onClick={() => {
                                                setTaken([...taken, notice.id]);
                                                void ask(`${choice.title}: ${notice.title}`, { choice: choice.id });
                                            }}
                                        >
                                            {choice.title}
                                            <span className="sr-only">: {notice.title}</span>
                                        </Button>
                                    ))}
                                    {notice.url && notice.choices.length === 0 && (
                                        <Link href={notice.url} onClick={() => void hide(notice.id)} className="inline-flex min-h-11 items-center rounded-xl border border-edge px-4 font-semibold hover:bg-soft">
                                            {notice.urlLabel}
                                        </Link>
                                    )}
                                </div>
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <div role="log" aria-label="Conversation" aria-live="polite" className="space-y-3">
                {lines.map((line, place) =>
                    line.mine ? (
                        <p key={place} className="ml-auto w-fit max-w-[85%] rounded-2xl rounded-br-md bg-brand px-4 py-2.5 wrap-anywhere text-white">
                            {line.text}
                        </p>
                    ) : (
                        <div key={place} ref={place === lines.length - 1 ? last : undefined} className="w-fit max-w-[92%] scroll-mt-2 space-y-2">
                            <p className="rounded-2xl rounded-bl-md bg-white px-4 py-3 wrap-anywhere whitespace-pre-line">{line.text}</p>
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
                {busy && <p className="w-fit rounded-2xl rounded-bl-md bg-white px-4 py-3 text-muted">One moment</p>}
                <div ref={end} />
            </div>
        </SidePanel>
    );
}

const action = 'inline-flex min-h-12 grow basis-0 cursor-pointer items-center justify-center gap-2 rounded-xl px-2 font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus';

interface FileButtonProps {
    icon: IconName;
    label: string;
    name: string;
    camera?: boolean;
    busy: boolean;
    onFiles: (files: File[]) => void;
}

function FileButton({ icon, label, name, camera = false, busy, onFiles }: FileButtonProps) {
    return (
        <label className={`${action} bg-brand-soft text-brand-dark hover:bg-[#d9d4ff]`}>
            <Icon name={icon} />
            <span aria-hidden="true">{label}</span>
            <input
                type="file"
                aria-label={name}
                accept={camera ? 'image/*' : FILES}
                capture={camera ? 'environment' : undefined}
                multiple={!camera}
                className="sr-only"
                disabled={busy}
                onChange={(event) => {
                    const files = [...(event.target.files ?? [])];
                    event.target.value = '';
                    onFiles(files);
                }}
            />
        </label>
    );
}
