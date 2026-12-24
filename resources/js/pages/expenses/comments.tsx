import { useForm } from '@inertiajs/react';
import { Button, Field } from '../../kit';
import type { Comment } from './types';

export function Comments({ comments, url }: { comments: Comment[]; url?: string }) {
    const form = useForm({ body: '' });
    if (comments.length === 0 && !url) return null;

    return (
        <div className="space-y-3">
            <ul className="space-y-2">
                {comments.map((comment) => (
                    <li key={comment.id} className="rounded-xl bg-soft px-4 py-2.5">
                        <p className="text-muted">
                            <strong className="text-ink">{comment.by}</strong>, {comment.when}
                        </p>
                        <p className="break-words whitespace-pre-wrap">{comment.body}</p>
                    </li>
                ))}
            </ul>
            {url && (
                <form
                    noValidate
                    className="flex flex-wrap items-end gap-2"
                    onSubmit={(event) => {
                        event.preventDefault();
                        form.post(url, { preserveScroll: true, onSuccess: () => form.reset() });
                    }}
                >
                    <Field className="min-w-52 grow" label={comments.length > 0 ? 'Answer' : 'Write a note'} value={form.data.body} onChange={(event) => form.setData('body', event.target.value)} error={form.errors.body} />
                    <Button type="submit" className="min-h-12" busy={form.processing}>
                        Send
                    </Button>
                </form>
            )}
        </div>
    );
}
