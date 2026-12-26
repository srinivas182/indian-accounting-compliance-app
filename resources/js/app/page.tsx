import { Head, router, usePage } from '@inertiajs/react';
import { useCallback, useEffect, useState, type ReactNode } from 'react';
import { Button, LinkAsButton, Message, Shell, Toast, type MenuItem } from '../kit';
import { AskMe } from './ask-me';

interface SharedProps {
    [key: string]: unknown;
    done?: string;
    undo?: string;
    shell: {
        company: { id: string; name: string };
        hasMore: boolean;
        person: string;
        role: string;
        can: string[];
        preview: boolean;
        notices: number;
        planNote: string | null;
        menu: MenuItem[];
    };
}

/** The open company and what this person may do in it. The server checks everything again. */
export function useCompany() {
    const { shell } = usePage<SharedProps>().props;
    return {
        ...shell.company,
        url: (path = '') => `/c/${shell.company.id}${path}`,
        may: (ability: string) => shell.can.includes(ability),
        person: shell.person,
        preview: shell.preview,
    };
}

function useOnline() {
    const [online, setOnline] = useState(true);
    useEffect(() => {
        const update = () => setOnline(navigator.onLine);
        window.addEventListener('online', update);
        window.addEventListener('offline', update);
        return () => {
            window.removeEventListener('online', update);
            window.removeEventListener('offline', update);
        };
    }, []);
    return online;
}

interface Props {
    title: string;
    note?: ReactNode;
    action?: ReactNode;
    children: ReactNode;
}

/** Every page inside a company: the frame, the heading, one main action, and messages. */
export function Page({ title, note, action, children }: Props) {
    const page = usePage<SharedProps>();
    const { shell, done, undo } = page.props;
    const [seen, setSeen] = useState<SharedProps | null>(null);
    const [toast, setToast] = useState<{ text: string; undo?: string } | null>(null);
    const online = useOnline();
    const hide = useCallback(() => setToast(null), []);
    const path = page.url.split('?')[0] ?? '';

    // A new visit brings new props, also when the words are the same as before.
    if (page.props !== seen) {
        setSeen(page.props);
        if (done) setToast({ text: done, undo });
    }

    const current = shell.menu.filter((item) => path === item.href || path.startsWith(`${item.href}/`)).sort((a, b) => b.href.length - a.href.length)[0];

    return (
        <Shell company={shell.company.name} switchHref={shell.hasMore ? '/home' : undefined} person={shell.person} personRole={shell.role} personHref={`/c/${shell.company.id}/you`} menu={shell.menu} current={current?.href ?? ''}>
            <Head title={title} />
            <div className="mx-auto max-w-6xl space-y-5 pb-20">
                {shell.preview && (
                    <Message
                        title={`You are seeing this as ${shell.person}`}
                        action={<Button onClick={() => router.post(`/c/${shell.company.id}/people/preview/stop`)}>Stop preview</Button>}
                    >
                        Nothing can be changed while you look.
                    </Message>
                )}
                {shell.planNote && !page.url.includes('/plan') && (
                    <Message look="warn" title="Your plan" action={<LinkAsButton href={`/c/${shell.company.id}/plan`}>See plans</LinkAsButton>}>
                        {shell.planNote}
                    </Message>
                )}
                {!online && (
                    <Message look="offline" title="You are offline">
                        What you typed is still here. Save it when you are back.
                    </Message>
                )}
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <h1 className="text-3xl font-bold">{title}</h1>
                        {note && <p className="text-muted">{note}</p>}
                    </div>
                    {!shell.preview && action}
                </div>
                {children}
            </div>
            {!shell.preview && <AskMe company={shell.company.id} waiting={shell.notices} />}
            <Toast
                text={toast?.text ?? null}
                onDone={hide}
                onUndo={
                    toast?.undo
                        ? () => {
                              const url = toast.undo;
                              hide();
                              if (url) router.post(url);
                          }
                        : undefined
                }
            />
        </Shell>
    );
}
