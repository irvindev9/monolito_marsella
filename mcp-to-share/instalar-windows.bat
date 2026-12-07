@echo off
chcp 65001 >nul
cd /d "%~dp0"

echo === Instalador MCP Contabilidad Marsella ===
echo.

where node >nul 2>&1
if errorlevel 1 (
    echo [ERROR] No se encontro Node.js instalado en esta PC.
    echo Descarga e instala la version LTS desde: https://nodejs.org/
    echo Despues vuelve a ejecutar este archivo.
    echo.
    pause
    exit /b 1
)

echo [1/2] Instalando dependencias del conector MCP...
call npm install --omit=dev
if errorlevel 1 (
    echo.
    echo [ERROR] Fallo la instalacion de dependencias. Verifica tu conexion a internet.
    pause
    exit /b 1
)

echo.
echo [2/2] Configurando Claude Desktop / Antigravity...
node setup.mjs
if errorlevel 1 (
    echo.
    echo [ERROR] No se pudo completar la configuracion automatica.
    pause
    exit /b 1
)

echo.
pause
