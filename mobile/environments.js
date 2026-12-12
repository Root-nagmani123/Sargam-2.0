// Which Sargam server the app loads. Set SARGAM_ENV (development | staging | production)
// and the matching server URL in the environment, or in mobile/.env.<SARGAM_ENV>
// (gitignored; see .env.example). Nothing is hard-coded so a build can never point at
// production by accident.
const fs = require('fs');
const path = require('path');

const ENVS = ['development', 'staging', 'production'];

function env() {
  const value = process.env.SARGAM_ENV || 'development';
  if (!ENVS.includes(value)) {
    throw new Error(`SARGAM_ENV must be one of ${ENVS.join(', ')}; got "${value}".`);
  }
  return value;
}

/** KEY=value lines of mobile/.env.<env>, if the file exists. */
function fileVars(name) {
  const file = path.join(__dirname, `.env.${name}`);
  if (!fs.existsSync(file)) return {};
  return Object.fromEntries(
    fs.readFileSync(file, 'utf8').split(/\r?\n/)
      .map((line) => line.match(/^\s*([A-Z_]+)\s*=\s*(.*?)\s*$/))
      .filter(Boolean)
      .map((m) => [m[1], m[2]]),
  );
}

function serverUrl() {
  const name = env();
  const raw = process.env.SARGAM_SERVER_URL || fileVars(name).SARGAM_SERVER_URL;
  if (!raw) {
    throw new Error(`Set SARGAM_SERVER_URL for SARGAM_ENV=${name} (environment or mobile/.env.${name}).`);
  }
  let url;
  try {
    url = new URL(raw);
  } catch (e) {
    throw new Error(`SARGAM_SERVER_URL is not a URL: "${raw}".`);
  }
  if (name !== 'development' && url.protocol !== 'https:') {
    throw new Error(`SARGAM_SERVER_URL must use https for SARGAM_ENV=${name}.`);
  }
  return url.origin + url.pathname.replace(/\/+$/, '');
}

module.exports = { env, serverUrl, ENVS };
