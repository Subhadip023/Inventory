import '../css/app.css';
import 'flowbite';


import { createInertiaApp } from '@inertiajs/react';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createRoot } from 'react-dom/client';
import { createTheme, ThemeProvider } from 'flowbite-react';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

// Narrower table cells than the library's px-6, so wide tables fit on a laptop.
const theme = createTheme({
    table: { head: { cell: { base: 'px-3' } }, body: { cell: { base: 'px-3' } } },
});

createInertiaApp({
    title: (title) => `${title} - ${appName}`,
    resolve: (name) =>
        resolvePageComponent(
            `./Pages/${name}.jsx`,
            import.meta.glob('./Pages/**/*.jsx'),
        ),
    setup({ el, App, props }) {
        const root = createRoot(el);

        root.render(
            <ThemeProvider theme={theme}>
                <App {...props} />
            </ThemeProvider>,
        );
    },
    progress: {
        color: 'primary',
    },
});
