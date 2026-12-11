import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { MenuPlacementField } from './MenuPlacementField';
import { readOptions } from './placement';

const SELECTOR = '.masilia-menu-placement';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

function json(value: string | undefined): unknown {
    try {
        return JSON.parse(value ?? '{}');
    } catch {
        return {};
    }
}

/** What the input holds goes back to it, and the edit page is told (it listens to its inputs to know that the content was changed). */
function write(input: HTMLInputElement, value: string): void {
    input.value = value;
    input.dispatchEvent(new Event('input', { bubbles: true }));
    input.dispatchEvent(new Event('change', { bubbles: true }));
}

/**
 * Ibexa loads the React DOM client API as the global `ReactDOMClient` (react-dom-load); the `react-dom` default export has no
 * `createRoot` under React 19. The page hands over the menus on offer (`data-options`) and the id of the input that holds the value.
 */
function mount(): void {
    const client = (window as unknown as { ReactDOMClient?: ReactDomClient }).ReactDOMClient;
    if (client === undefined) {
        return;
    }

    document.querySelectorAll<HTMLElement>(SELECTOR).forEach((container) => {
        const input = document.getElementById(container.dataset.input ?? '');
        if (!(input instanceof HTMLInputElement) || container.dataset.ready === '1') {
            return;
        }
        container.dataset.ready = '1';

        client.createRoot(container).render(
            <StrictMode>
                <MenuPlacementField options={readOptions(json(container.dataset.options))} menuUrl={container.dataset.menuUrl ?? '/api/masilia/menus/0/placement'} onChange={(value) => write(input, value)} />
            </StrictMode>,
        );
    });
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
