import { useState, useSyncExternalStore } from 'react';
import { Button, Card, Icon } from '../kit';
import { keep, kept } from './keep';

interface InstallPrompt extends Event {
    prompt: () => Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

let ready: InstallPrompt | null = null;
let installed = false;
const watchers = new Set<() => void>();
const changed = () => watchers.forEach((tell) => tell());

/** Chrome says once, early, that it can install the app. Call this before the first page is shown. */
export function watchInstall(): void {
    window.addEventListener('beforeinstallprompt', (event) => {
        event.preventDefault();
        ready = event as InstallPrompt;
        changed();
    });
    window.addEventListener('appinstalled', () => {
        ready = null;
        installed = true;
        changed();
    });
    if (import.meta.env.PROD && 'serviceWorker' in navigator) void navigator.serviceWorker.register('/sw.js').catch(() => undefined);
}

function useInstall() {
    const can = useSyncExternalStore(
        (tell) => {
            watchers.add(tell);
            return () => watchers.delete(tell);
        },
        () => ready !== null,
    );
    const isApp = installed || window.matchMedia('(display-mode: standalone)').matches || (navigator as { standalone?: boolean }).standalone === true;
    const isApple = /iPhone|iPad|iPod/.test(navigator.userAgent) || (navigator.userAgent.includes('Macintosh') && navigator.maxTouchPoints > 1);

    async function install() {
        const asked = ready;
        ready = null;
        await asked?.prompt();
        changed();
    }

    return { can, isApp, isApple, isPhone: navigator.maxTouchPoints > 0 && Math.min(screen.width, screen.height) < 820, install };
}

function Steps({ isApple, isPhone }: { isApple: boolean; isPhone: boolean }) {
    const steps = isApple
        ? ['Open this page in Safari and tap the Share button.', 'Choose “Add to Home Screen”, then Add.', 'Open PakkaBill from the home screen and sign in once.']
        : isPhone
          ? ['Open this page in Chrome and tap the menu with three dots.', 'Choose “Add to home screen” or “Install app”.', 'Open PakkaBill from the home screen.']
          : ['Open this page in Chrome or Edge.', 'Press the install sign at the end of the address bar.', 'Open PakkaBill from your desktop.'];

    return (
        <ol className="space-y-2">
            {steps.map((step, place) => (
                <li key={step} className="flex gap-3">
                    <span aria-hidden="true" className="grid size-7 shrink-0 place-items-center rounded-full bg-marigold font-bold text-ink">
                        {place + 1}
                    </span>
                    {step}
                </li>
            ))}
        </ol>
    );
}

/** On the home page of a phone, until the person adds the app or says no. */
export function InstallCard() {
    const { can, isApp, isApple, isPhone, install } = useInstall();
    const [no, setNo] = useState(() => kept('install') === 'no');
    const [help, setHelp] = useState(false);

    if (isApp || no || !isPhone) return null;

    return (
        <section aria-labelledby="install" className="rounded-2xl bg-marigold-soft p-4">
            <div className="flex gap-3">
                <span className="grid size-11 shrink-0 place-items-center rounded-xl bg-marigold">
                    <Icon name="phone" />
                </span>
                <div>
                    <h2 id="install" className="text-lg font-bold">
                        Put PakkaBill on your phone
                    </h2>
                    <p>It opens like an app, and you stay signed in.</p>
                </div>
            </div>
            {help && (
                <div className="mt-3">
                    <Steps isApple={isApple} isPhone />
                </div>
            )}
            <div className="mt-3 flex flex-wrap gap-2">
                {!help && <Button onClick={() => (can ? void install() : setHelp(true))}>Add to home screen</Button>}
                <Button
                    onClick={() => {
                        keep('install', 'no');
                        setNo(true);
                    }}
                >
                    {help ? 'Done' : 'Not now'}
                </Button>
            </div>
        </section>
    );
}

/** Always on the page "You", also after "Not now". */
export function InstallHelp() {
    const { can, isApp, isApple, isPhone, install } = useInstall();

    return (
        <Card title="Use it like an app">
            {isApp ? (
                <p>PakkaBill is on this device. You stay signed in while you use it.</p>
            ) : can ? (
                <Button onClick={() => void install()}>
                    <Icon name="phone" />
                    {isPhone ? 'Add to home screen' : 'Install on this computer'}
                </Button>
            ) : (
                <Steps isApple={isApple} isPhone={isPhone} />
            )}
            <p className="mt-4 text-muted">Lost your phone? Open this page on another device and press Sign out beside the lost one.</p>
        </Card>
    );
}
