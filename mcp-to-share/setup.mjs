import fs from 'node:fs';
import os from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const dryRun = process.argv.includes('--dry-run');
const indexPath = path.resolve(__dirname, 'index.js').replace(/\\/g, '/');

const serverEntry = {
  command: process.platform === 'darwin' ? process.execPath : 'node',
  args: [indexPath],
  env: {
    MARSELLA_API_URL: 'https://versallesmarsella.com',
  },
};

function getTargets() {
  const home = os.homedir();
  const targets = [];

  if (process.platform === 'win32') {
    const appData = process.env.APPDATA || path.join(home, 'AppData', 'Roaming');
    const claudeDir = path.join(appData, 'Claude');
    targets.push({
      name: 'Claude Desktop',
      detectDir: claudeDir,
      configPath: path.join(claudeDir, 'claude_desktop_config.json'),
    });
  } else if (process.platform === 'darwin') {
    const claudeDir = path.join(home, 'Library', 'Application Support', 'Claude');
    targets.push({
      name: 'Claude Desktop',
      detectDir: claudeDir,
      configPath: path.join(claudeDir, 'claude_desktop_config.json'),
    });
  }

  const geminiDir = path.join(home, '.gemini');
  targets.push({
    name: 'Antigravity',
    detectDir: geminiDir,
    configPath: path.join(geminiDir, 'config', 'mcp_config.json'),
  });

  return targets;
}

function configureTarget(target) {
  let config = {};
  const exists = fs.existsSync(target.configPath);

  if (exists) {
    const raw = fs.readFileSync(target.configPath, 'utf8').trim();
    if (raw) {
      try {
        config = JSON.parse(raw);
      } catch {
        console.warn(`[AVISO] No se pudo leer JSON válido en ${target.configPath}. Se omitió para no dañar tu archivo.`);
        return false;
      }
    }
  }

  if (typeof config !== 'object' || config === null || Array.isArray(config)) {
    console.warn(`[AVISO] Formato inesperado en ${target.configPath}. Se omitió para no dañar tu archivo.`);
    return false;
  }

  const nextConfig = {
    ...config,
    mcpServers: {
      ...(typeof config.mcpServers === 'object' && config.mcpServers !== null ? config.mcpServers : {}),
      'marsella-accounting': serverEntry,
    },
  };

  if (dryRun) {
    console.log(`[DRY-RUN] ${target.name}: se configuraría ${target.configPath}`);
    return true;
  }

  fs.mkdirSync(path.dirname(target.configPath), { recursive: true });
  if (exists) {
    fs.copyFileSync(target.configPath, `${target.configPath}.bak`);
  }
  fs.writeFileSync(target.configPath, `${JSON.stringify(nextConfig, null, 2)}\n`, 'utf8');
  console.log(`[OK] ${target.name} configurado en: ${target.configPath}`);
  return true;
}

const detected = getTargets().filter((t) => fs.existsSync(t.detectDir));

if (detected.length === 0) {
  console.log('No se detectó una carpeta de configuración previa de Claude Desktop o Antigravity.');
  console.log('Puedes agregar esta entrada manualmente en la configuración MCP de tu aplicación:\n');
  console.log(JSON.stringify({ mcpServers: { 'marsella-accounting': serverEntry } }, null, 2));
} else {
  let configuredCount = 0;
  for (const target of detected) {
    if (configureTarget(target)) {
      configuredCount += 1;
    }
  }

  if (configuredCount > 0 && !dryRun) {
    console.log('\nListo. Cierra por completo y vuelve a abrir Claude Desktop / Antigravity para cargar el MCP "marsella-accounting".');
  }
}
