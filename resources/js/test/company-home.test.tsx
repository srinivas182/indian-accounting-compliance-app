import { render, screen } from '@testing-library/react';
import { expect, it, vi } from 'vitest';
import CompanyHome from '../pages/company-home';

vi.mock('@inertiajs/react', () => ({ Head: () => null }));

it('shows the company name as the page heading', () => {
    render(<CompanyHome company={{ id: '1', name: 'Sample IT Services' }} />);
    expect(screen.getByRole('heading', { level: 1 }).textContent).toBe('Sample IT Services');
});
