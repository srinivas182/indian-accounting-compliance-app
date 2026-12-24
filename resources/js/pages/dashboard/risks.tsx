import { useState } from 'react';
import { useCompany } from '../../app/page';
import { Button, Card, LinkAsButton, Tag, type TagLook } from '../../kit';
import { rupees } from '../../lib/money';

export interface Risk {
    id: string;
    level: 'high' | 'medium' | 'low';
    title: string;
    detail: string;
    paise: number | null;
    button: string;
    path: string;
}

const levels: Record<Risk['level'], { look: TagLook; words: string }> = {
    high: { look: 'bad', words: 'High' },
    medium: { look: 'warn', words: 'Medium' },
    low: { look: 'quiet', words: 'Low' },
};

/** Three at a time, so the page is read in ten seconds. */
export function Risks({ risks }: { risks: Risk[] }) {
    const company = useCompany();
    const [all, setAll] = useState(false);

    if (risks.length === 0) {
        return (
            <Card title="Risks and actions">
                <p>Nothing needs you now. Well done.</p>
            </Card>
        );
    }

    return (
        <Card title="Risks and actions" action={risks.length > 3 && <Button onClick={() => setAll(!all)}>{all ? 'Show fewer' : `See all ${risks.length}`}</Button>}>
            <ul className="divide-y divide-line">
                {(all ? risks : risks.slice(0, 3)).map((risk) => (
                    <li key={risk.id} className="flex flex-wrap items-center gap-x-4 gap-y-2 py-3">
                        <div className="min-w-60 grow basis-0">
                            <p className="flex flex-wrap items-center gap-2">
                                <Tag look={levels[risk.level].look}>{levels[risk.level].words}</Tag>
                                <span className="text-lg font-semibold">{risk.title}</span>
                            </p>
                            <p className="text-muted">{risk.detail}</p>
                        </div>
                        <div className="flex w-full items-center justify-between gap-4 sm:w-auto">
                            {risk.paise !== null && <span className="text-lg font-bold tabular-nums">{rupees(risk.paise)}</span>}
                            <LinkAsButton href={company.url(risk.path)}>{risk.button}</LinkAsButton>
                        </div>
                    </li>
                ))}
            </ul>
        </Card>
    );
}
