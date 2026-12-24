import { useForm } from '@inertiajs/react';
import { useId } from 'react';
import { useCompany } from '../../app/page';

interface Props {
    /** Where the file goes. Without it, new bills are added. */
    to?: string;
    label?: string;
    look?: 'main' | 'plain';
}

/** One tap: the phone offers the camera or its files, and sending starts at once. */
export function AddBills({ to, label = 'Add a bill', look = 'main' }: Props) {
    const company = useCompany();
    const id = useId();
    const form = useForm<{ files: File[]; file: File | null }>({ files: [], file: null });
    const error = Object.values(form.errors)[0];
    const percent = form.progress?.percentage;

    function send(files: File[]) {
        if (files.length === 0) return;
        form.transform(() => (to ? { file: files[0] } : { files }) as never);
        form.post(company.url(to ?? '/bills'), { forceFormData: true, preserveScroll: true });
    }

    return (
        <div>
            <label
                className={`inline-flex min-h-11 cursor-pointer items-center justify-center rounded-[10px] border px-4 font-semibold has-focus-visible:outline-3 has-focus-visible:outline-offset-2 has-focus-visible:outline-focus ${look === 'main' ? 'border-brand bg-brand text-white hover:bg-brand-dark' : 'border-edge bg-white text-ink hover:bg-soft'}`}
            >
                <input
                    id={id}
                    type="file"
                    accept="image/jpeg,image/png,image/webp,application/pdf"
                    multiple={!to}
                    disabled={form.processing}
                    onChange={(event) => {
                        send([...(event.target.files ?? [])]);
                        event.target.value = '';
                    }}
                    className="sr-only"
                />
                {form.processing ? `Sending ${percent ? `${percent}%` : ''}` : label}
            </label>
            <p role="alert" className="mt-1 max-w-72 rounded-md bg-white font-semibold text-bad empty:hidden">
                {error}
            </p>
        </div>
    );
}
