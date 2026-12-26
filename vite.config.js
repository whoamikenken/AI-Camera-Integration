import { defineConfig, loadEnv } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig(({ mode }) => {
    const env = loadEnv(mode, process.cwd(), '');
    const hmrHost = env.VITE_HMR_HOST || 'camera-dev.8gategames.com';
    const origin = env.VITE_ORIGIN || (hmrHost ? `https://${hmrHost}` : null);

    return {
        plugins: [
            laravel({
                input: ['resources/css/app.css', 'resources/js/app.js'],
                refresh: true,
            }),
            vue(),
            tailwindcss(),
        ],
        build: {
            rollupOptions: {
                output: {
                    entryFileNames: `assets/[name]-[hash]-v7.js`,
                    chunkFileNames: `assets/[name]-[hash]-v7.js`,
                    assetFileNames: `assets/[name]-[hash]-v7[extname]`,
                    manualChunks(id) {
                        if (id.includes('node_modules/vue') || id.includes('node_modules/pinia')) {
                            return 'vendor-vue';
                        }
                        if (id.includes('node_modules/laravel-echo') || id.includes('node_modules/pusher-js')) {
                            return 'vendor-realtime';
                        }
                        if (id.includes('node_modules/sweetalert2')) {
                            return 'vendor-sweetalert2';
                        }
                        if (id.includes('node_modules/axios')) {
                            return 'vendor-axios';
                        }
                        if (id.includes('node_modules/lucide-vue-next')) {
                            return 'vendor-icons';
                        }
                        if (id.includes('cameraHqPlayer.js') || id.includes('WebGLRenderer') || id.includes('decoder_worker')) {
                            return 'vendor-charts-player';
                        }
                    }
                }
            }
        },
        server: {
            host: '0.0.0.0',
            port: 5173,
            strictPort: true,
            cors: true,
            ...(origin ? { origin } : {}),
            hmr: {
                host: hmrHost,
                protocol: 'wss',
                clientPort: 443,
                path: '/@vite-hmr',
            },
            watch: {
                ignored: ['**/storage/framework/views/**'],
            },
        },
    };
});
