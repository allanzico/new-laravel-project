import inertia from '@inertiajs/vite';
import { wayfinder } from '@laravel/vite-plugin-wayfinder';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { defineConfig, lazyPlugins } from 'vite-plus';

export default defineConfig({
    plugins: lazyPlugins(() => [
        laravel({input:['resources/css/app.css','resources/js/app.tsx'],refresh:true}),
        inertia(),
        react(),
        tailwindcss(),
        wayfinder({formVariants:true}),
    ]),
    server: {watch:{ignored:['**/vendor/**','**/node_modules/**']}},
});
