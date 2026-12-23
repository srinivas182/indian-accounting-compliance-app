/** The first letter of a name in a circle. The name is always written beside it. */
export function Avatar({ name }: { name: string }) {
    return (
        <span aria-hidden="true" className="grid size-10 shrink-0 place-items-center rounded-full bg-brand font-bold text-white">
            {name.trim().charAt(0).toUpperCase() || '?'}
        </span>
    );
}
