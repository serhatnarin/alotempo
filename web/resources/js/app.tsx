import { createInertiaApp } from '@inertiajs/react';

void createInertiaApp({
    title: (title) => (title ? `${title} · alotempo` : 'alotempo'),
    strictMode: true,
    progress: { color: '#111111' },
});
