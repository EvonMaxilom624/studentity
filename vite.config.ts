import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig({
    plugins: [laravel({ input: ['resources/js/studentity-m0.tsx', 'resources/js/studentity-m1.tsx', 'resources/js/student-demo.tsx', 'resources/js/studentity-development.tsx'], refresh: true }), react()],
});
