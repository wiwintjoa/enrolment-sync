import { defineConfig } from 'vite';
import react from '@vitejs/plugin-react';

// The dev server proxies /api to the PHP backend so the UI needs no CORS and no
// hard-coded host. Override the target with VITE_API_BASE if the API runs elsewhere.
export default defineConfig({
    plugins: [react()],
    server: {
        host: true,
        port: 5173,
        proxy: {
            '/api': {
                target: process.env.VITE_API_BASE ?? 'http://127.0.0.1:8000',
                changeOrigin: true,
            },
        },
    },
});
