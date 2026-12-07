// Writes www/env.js: the offline page needs the server URL for its Retry button
// (it cannot reach Capacitor plugins or config). Run before every `cap sync`.
const fs = require('fs');
const path = require('path');
const { env, serverUrl } = require('../environments');

const out = path.join(__dirname, '..', 'www', 'env.js');
fs.writeFileSync(out, `window.SARGAM = ${JSON.stringify({ env: env(), appUrl: serverUrl() + '/app' })};\n`);
console.log(`Wrote ${path.relative(process.cwd(), out)} for SARGAM_ENV=${env()}`);
