import { defineConfig } from 'vite';
import { resolve } from 'path';

const root = import.meta.dirname;

export default defineConfig({
    resolve: {
        alias: {
            '@shared': resolve(root, '../../_shared'),
            '@shared-types': resolve(root, '../../_shared/types'),
            '@admin-shared': resolve(root, '../../_admin-shared/ts'),
        },
    },
    build: {
        outDir: resolve(root, '..'),
        emptyOutDir: false,
        rollupOptions: {
            input: {
                'admin-app': resolve(root, 'src/js/app.ts'),
                'admin-app-styles': resolve(root, 'src/scss/app.scss'),
            },
            output: {
                entryFileNames: 'js/[name].js',
                chunkFileNames: 'js/[name].js',
                assetFileNames: (assetInfo) => {
                    if (assetInfo.name && assetInfo.name.endsWith('.css')) {
                        return 'css/app.css';
                    }
                    return 'assets/[name][extname]';
                },
            },
        },
        minify: true,
        sourcemap: false,
    },
    css: {
        preprocessorOptions: {
            scss: {
                loadPaths: [resolve(root, '../../_admin-shared/scss')],
            },
        },
    },
});
