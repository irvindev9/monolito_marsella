# Conector MCP de Contabilidad — Marsella Etapa 1

Esta carpeta contiene todo lo necesario para conectar **Claude Desktop** o **Antigravity** con la plataforma de contabilidad de `https://versallesmarsella.com` y subir estados de cuenta bancarios preliminares desde PDF.

## 1. Requisitos previos

1. **Cuenta de Administrador** activa en [https://versallesmarsella.com](https://versallesmarsella.com).
2. **Node.js (versión LTS)** instalado en tu computadora: descárgalo desde [https://nodejs.org](https://nodejs.org) (instalador normal, siguiente/siguiente).
3. Tener instalado **Claude Desktop** o **Antigravity**.

> **Nota sobre ChatGPT:** Actualmente ChatGPT solo permite conectores MCP remotos alojados en HTTPS (no conectores locales en tu computadora como este). Para usar este conector, utiliza **Claude Desktop** o **Antigravity**.

---

## 2. Instalación rápida (3 pasos)

> **Importante:** Antes de instalar, copia esta carpeta a una ubicación fija donde no la vayas a borrar ni mover (por ejemplo: `Documentos\marsella-mcp` en Windows o `~/Documents/marsella-mcp` en Mac). Si la mueves después, tendrás que volver a ejecutar el instalador.

### En Windows
1. Abre la carpeta y haz doble clic en **`instalar-windows.bat`**.
2. Espera a que instale las dependencias y configure automáticamente Claude Desktop y/o Antigravity.
3. **Cierra por completo** tu aplicación (en Windows revisa que no quede en el ícono oculto junto al reloj) y vuélvela a abrir.

### En Mac
1. Abre la carpeta y haz **clic derecho -> Abrir** sobre **`instalar-mac.command`** (si macOS muestra aviso de seguridad, confirma **Abrir**; también puedes abrir Terminal en esa carpeta y ejecutar `bash instalar-mac.command`).
2. Espera a que termine la instalación y configuración automática.
3. **Cierra por completo** (`Cmd + Q`) Claude Desktop o Antigravity y vuélvelo a abrir.

---

## 3. Primer uso y autorización

La primera vez que uses el conector debes autorizar tu cuenta de administrador:

1. En un chat nuevo pídele al asistente:
   > *"Inicia sesión en el MCP de Marsella"* (ejecutará `marsella_auth_login`).
2. Abre el enlace que te muestre el asistente (`https://versallesmarsella.com/admin/mcp-authorize?code=...`), inicia sesión con tu cuenta de **Administrador** y haz clic en **Autorizar acceso MCP**.
3. Regresa al chat y avísale al asistente para que verifique la sesión (`marsella_auth_status`).
4. A partir de ese momento ya puedes adjuntar el PDF del estado de cuenta bancario y pedirle:
   > *"Sube la contabilidad a Marsella de este estado de cuenta"*.

*(Cada administrador revisa y aprueba después el estado de cuenta preliminar desde el panel de administración en `https://versallesmarsella.com/admin`.)*

---

## 4. Actualizar el conector MCP desde el chat

Cuando haya nuevas reglas de clasificación o mejoras en el conector, no necesitas volver a descargar el ZIP:

1. Al consultar tu sesión o estados de cuenta, el conector revisará automáticamente si hay una actualización disponible.
2. También puedes pedirle directamente al asistente en el chat:
   > *"Verifica si hay una nueva versión del MCP de Marsella y actualízalo"* (`marsella_check_update` / `marsella_self_update`).
3. Cuando termine, **cierra por completo** y vuelve a abrir Claude Desktop o Antigravity para que cargue la nueva versión (tu sesión `.auth.json` se conserva intacta).

---

## 5. Configuración manual (solo si el instalador no detecta tu app)

Si el instalador te indica que no encontró tu carpeta de configuración, agrega esta sección en el archivo correspondiente (reemplazando la ruta hacia `index.js` donde guardaste esta carpeta):

- **Claude Desktop (Windows):** `%APPDATA%\Claude\claude_desktop_config.json`
- **Claude Desktop (Mac):** `~/Library/Application Support/Claude/claude_desktop_config.json`
- **Antigravity (Windows y Mac):** `~/.gemini/config/mcp_config.json`

```json
{
  "mcpServers": {
    "marsella-accounting": {
      "command": "node",
      "args": ["/RUTA/COMPLETA/A/marsella-mcp/index.js"],
      "env": {
        "MARSELLA_API_URL": "https://versallesmarsella.com"
      }
    }
  }
}
```

---

## 6. Privacidad y seguridad

- Al iniciar sesión se creará un archivo oculto `.auth.json` dentro de esta misma carpeta con tu token personal de administrador.
- **No compartas tu archivo `.auth.json` ni la carpeta `node_modules`**. Para compartir este conector con otro miembro del comité, comparte la carpeta limpia original (sin `.auth.json`).
