import React, { StrictMode } from 'react';
import type { ReactNode } from 'react';

import { MenusApp } from './MenusApp';

const ROOT_ID = 'masilia-menus-root';

interface ReactDomClient {
    createRoot: (container: Element) => { render: (node: ReactNode) => void };
}

function json(value: string | undefined): Record<string, unknown> {
    try {
        return JSON.parse(value ?? '{}') as Record<string, unknown>;
    } catch {
        return {};
    }
}

/**
 * Ibexa loads the React DOM client API as the global `ReactDOMClient` (react-dom-load); the `react-dom` default export has no
 * `createRoot` under React 19. The page hands over the addresses, the menu to edit (none for the list) and the configuration of the
 * content browser (built by Twig).
 */
function mount(): void {
    const client = (window as unknown as { ReactDOMClient?: ReactDomClient }).ReactDOMClient;
    const container = document.getElementById(ROOT_ID);
    if (client === undefined || container === null) {
        return;
    }

    const menu = Number.parseInt(container.dataset.menu ?? '', 10);
    client.createRoot(container).render(
        <StrictMode>
            <MenusApp
                apiUrl={container.dataset.api ?? '/api/masilia/menus'}
                editUrl={container.dataset.editUrl ?? '/menus/0'}
                listUrl={container.dataset.listUrl ?? '/menus'}
                menuId={Number.isNaN(menu) ? null : menu}
                udw={{ content: json(container.dataset.udwContent), root: json(container.dataset.udwRoot) }}
            />
        </StrictMode>,
    );
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', mount);
} else {
    mount();
}
