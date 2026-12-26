import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App, { APP_VERSION } from './App.vue';
import { useThemeStore } from './stores/themeStore';
import '../css/app.css';

console.info(`Intelligent AI Camera Hub ${APP_VERSION}`);

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
useThemeStore(pinia).init();
app.mount('#app');
// cb 213900
// version 214100
// cache-buster-214300
// Build timestamp: 1791885074
