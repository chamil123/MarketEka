import { defineConfig } from 'vitest/config';

// Unit tests of the back office's plain TypeScript (resources/js/lib). Pages are tested from
// Laravel with Inertia's assertions (tests/Feature/BackOffice).
export default defineConfig({
    test: {
        include: ['resources/js/**/*.test.ts'],
        environment: 'node',
    },
});
