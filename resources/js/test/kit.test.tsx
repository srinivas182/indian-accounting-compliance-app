import { cleanup, render, screen } from '@testing-library/react';
import userEvent from '@testing-library/user-event';
import { useState } from 'react';
import { afterEach, expect, it, vi } from 'vitest';
import { Button, Choice, CodeField, Field, Switch, Toast } from '../kit';

afterEach(cleanup);

it('stops a second press while busy', async () => {
    const press = vi.fn();
    render(<Button busy onClick={press}>Saving</Button>);
    await userEvent.click(screen.getByRole('button'));
    expect(press).not.toHaveBeenCalled();
});

it('joins the error to its text box', () => {
    render(<Field label="GST number" error="Check the last character." />);
    const box = screen.getByLabelText('GST number');
    expect(box.getAttribute('aria-invalid')).toBe('true');
    expect(document.getElementById(box.getAttribute('aria-describedby') ?? '')?.textContent).toBe('Check the last character.');
});

it('accepts a pasted code with spaces and keeps only six digits', async () => {
    function Page() {
        const [code, setCode] = useState('');
        return <CodeField label="Code" value={code} onChange={setCode} />;
    }
    render(<Page />);
    await userEvent.click(screen.getByLabelText('Code'));
    await userEvent.paste('482 916 77');
    expect((screen.getByLabelText('Code') as HTMLInputElement).value).toBe('482916');
});

it('picks one choice', async () => {
    const pick = vi.fn();
    render(<Choice label="How was it paid?" value={null} onChange={pick} options={[{ value: 'mine', label: 'My own money' }, { value: 'company', label: 'Company card' }]} />);
    await userEvent.click(screen.getByLabelText('My own money'));
    expect(pick).toHaveBeenCalledWith('mine');
});

it('tells if a switch is on', async () => {
    const change = vi.fn();
    render(<Switch label="See profit" on={false} onChange={change} />);
    const control = screen.getByRole('switch', { name: /See profit/ });
    expect(control.getAttribute('aria-checked')).toBe('false');
    await userEvent.click(control);
    expect(change).toHaveBeenCalledWith(true);
});

it('offers undo', async () => {
    const undo = vi.fn();
    render(<Toast text="Match confirmed" onUndo={undo} onDone={() => undefined} />);
    await userEvent.click(screen.getByRole('button', { name: 'Undo' }));
    expect(undo).toHaveBeenCalled();
});
