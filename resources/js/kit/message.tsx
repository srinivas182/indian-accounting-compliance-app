import type { ReactNode } from 'react';
import { Icon, type IconName } from './icon';

const looks = {
    info: { box: 'bg-brand-soft', icon: 'chat' },
    good: { box: 'bg-good-soft', icon: 'check' },
    warn: { box: 'bg-warn-soft', icon: 'alert' },
    bad: { box: 'bg-bad-soft', icon: 'alert' },
    offline: { box: 'bg-ink text-white', icon: 'offline' },
} as const satisfies Record<string, { box: string; icon: IconName }>;

interface Props {
    look?: keyof typeof looks;
    title: string;
    children?: ReactNode;
    /** One way to fix it. Give one button, not a choice of many. */
    action?: ReactNode;
}

/** Says what happened and gives one way to fix it. */
export function Message({ look = 'info', title, children, action }: Props) {
    return (
        <div role={look === 'bad' ? 'alert' : 'status'} className={`flex gap-3 rounded-2xl p-4 ${looks[look].box}`}>
            <Icon name={looks[look].icon} className="mt-0.5 size-6" />
            <div>
                <p className="text-lg font-bold">{title}</p>
                {children && <div className="mt-0.5">{children}</div>}
                {action && <div className="mt-3">{action}</div>}
            </div>
        </div>
    );
}

/** An empty screen always shows the next step. */
export function Empty({ title, children, action }: Omit<Props, 'look'>) {
    return (
        <div className="rounded-2xl border-2 border-dashed border-edge/50 bg-white p-8 text-center">
            <p className="text-lg font-bold">{title}</p>
            {children && <div className="mt-1 text-muted">{children}</div>}
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
