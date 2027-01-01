// Sargam Android app. The app is a native shell around the Laravel-served mobile app
// at <server>/app (docs/mobile-app.md): login, session, CSRF and permissions stay on
// the server. The server comes from SARGAM_ENV / SARGAM_SERVER_URL (see environments.js).
const { serverUrl, env } = require('./environments');

const url = serverUrl();
const isDev = env() === 'development';

/** @type {import('@capacitor/cli').CapacitorConfig} */
module.exports = {
  appId: 'in.gov.lbsnaa.sargam',
  appName: 'Sargam',
  // Only the offline page and its assets are bundled; every screen comes from the server.
  webDir: 'www',
  // Marks the app's requests: the server shows the mobile shell and app chrome only
  // when it sees this (App\Support\SargamApp). Keep it stable: the session is bound
  // to the User-Agent.
  appendUserAgent: 'SargamApp',
  loggingBehavior: isDev ? 'debug' : 'none',
  backgroundColor: '#ffffff',
  server: {
    // Deliberate: the app loads the server's /app (decision recorded in docs/mobile-audit.md §11).
    url: url + '/app',
    // Plain HTTP only for a development server on the local network.
    cleartext: isDev && url.startsWith('http://'),
    errorPath: 'offline.html',
  },
  android: {
    allowMixedContent: false,
    webContentsDebuggingEnabled: isDev,
  },
  plugins: {
    SplashScreen: {
      // Pages hide it as soon as they render; this is only the cap if one never does.
      launchAutoHide: true,
      launchShowDuration: 3000,
      backgroundColor: '#ffffff',
      showSpinner: false,
    },
    PushNotifications: {
      // Android shows nothing for a push that arrives while the app is open unless "alert" is set.
      presentationOptions: ['sound', 'alert'],
    },
    SystemBars: {
      // Pages with viewport-fit=cover (the app shell) draw edge to edge and read the
      // injected --safe-area-inset-* variables; other pages are padded natively.
      insetsHandling: 'css',
      // Follows the phone's dark mode, as the pages do (MainActivity darkens them).
      style: 'DEFAULT',
    },
  },
};
