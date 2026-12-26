/** Small choices that stay in this browser. A browser may refuse, and nothing breaks then. */
export function kept(name: string): string | null {
    try {
        return localStorage.getItem(name);
    } catch {
        return null;
    }
}

export function keep(name: string, value: string): void {
    try {
        localStorage.setItem(name, value);
    } catch {
        // Private mode. The choice lasts until the page is closed.
    }
}
