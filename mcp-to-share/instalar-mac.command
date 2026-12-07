#!/bin/bash
set -e
cd "$(dirname "$0")"
export PATH="/opt/homebrew/bin:/usr/local/bin:$PATH"

echo "=== Instalador MCP Contabilidad Marsella ==="
echo ""

if ! command -v node >/dev/null 2>&1; then
  echo "[ERROR] No se encontró Node.js instalado en esta Mac."
  echo "Descarga e instala la versión LTS desde: https://nodejs.org/"
  echo "Después vuelve a ejecutar este archivo."
  echo ""
  read -r -p "Presiona Enter para cerrar esta ventana..."
  exit 1
fi

echo "[1/2] Instalando dependencias del conector MCP..."
npm install --omit=dev

echo ""
echo "[2/2] Configurando Claude Desktop / Antigravity..."
node setup.mjs

echo ""
read -r -p "Presiona Enter para cerrar esta ventana..."
