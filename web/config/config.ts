// WorkNest HR web front end — Ant Design Pro v6 (Umi Max). Built into ../app and served by the PHP site at <site>/app/.
// Relative public path + hash history: works at the site root or in any subfolder, with no server rewrite rules.
import { defineConfig } from '@umijs/max';
import routes from './routes';

export default defineConfig({
  hash: true,
  esbuildMinifyIIFE: true,
  publicPath: process.env.NODE_ENV === 'production' ? './' : '/',
  outputPath: '../app',
  history: { type: 'hash' },
  routes,
  title: 'WorkNest HR',
  ignoreMomentLocale: true,
  fastRefresh: true,
  model: {},
  initialState: {},
  layout: {
    locale: false,
    title: 'WorkNest HR',
    layout: 'mix',
    splitMenus: false,
    fixSiderbar: true,
    contentWidth: 'Fluid',
  },
  moment2dayjs: { preset: 'antd', plugins: ['duration', 'relativeTime'] },
  antd: {
    appConfig: {},
    configProvider: { variant: 'filled' },
  },
  // Local development only: `npm run dev` with the PHP site running on :8080 (php -S localhost:8080).
  proxy: {
    '/api/': { target: 'http://localhost:8080', changeOrigin: true },
  },
  mako: false,
});
