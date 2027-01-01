// Runs the Android Gradle wrapper with the given tasks, on Windows (gradlew.bat) and elsewhere (./gradlew).
const { spawnSync } = require('child_process');
const path = require('path');

const dir = path.join(__dirname, '..', 'android');
const win = process.platform === 'win32';
// Absolute path: cmd.exe may not search the working directory (NoDefaultCurrentDirectoryInExePath).
const wrapper = path.join(dir, win ? 'gradlew.bat' : 'gradlew');
const result = spawnSync(win ? `"${wrapper}"` : wrapper, process.argv.slice(2), { cwd: dir, stdio: 'inherit', shell: win });
process.exit(result.status === null ? 1 : result.status);
