// Writes the build's server into the bundled pages. Run before every `cap sync`.
//  - www/env.js: for www/index.html, the start page of a build without a server.
//  - www/offline.html, from scripts/offline.html: the page Capacitor shows when a page cannot
//    load. Everything it needs is written into it: with a remote server.url, Capacitor serves
//    only the error page itself from the APK and asks the server for its other files, which is
//    exactly what cannot be reached then (WebViewLocalServer: isErrorUrl). A separate env.js
//    and logo left it with no Retry button and no logo.
const fs = require('fs');
const path = require('path');
const { env, serverUrl } = require('../environments');

const www = path.join(__dirname, '..', 'www');
const config = `window.SARGAM = ${JSON.stringify({ env: env(), appUrl: serverUrl() + '/app' })};`;
fs.writeFileSync(path.join(www, 'env.js'), config + '\n');

const logo = 'data:image/png;base64,' + fs.readFileSync(path.join(www, 'sargam-mark.png')).toString('base64');
const template = fs.readFileSync(path.join(__dirname, 'offline.html'), 'utf8');
const page = template
    .replace('<script src="env.js"></script>', `<script>${config.replace(/</g, '\\u003c')}</script>`)
    .replace('src="sargam-mark.png"', `src="${logo}"`);
if (page.includes('env.js') || page.includes('sargam-mark.png')) {
    throw new Error('scripts/offline.html: the env.js or sargam-mark.png reference to inline was not found.');
}
fs.writeFileSync(path.join(www, 'offline.html'), page);
console.log(`Wrote www/env.js and www/offline.html for SARGAM_ENV=${env()}`);
