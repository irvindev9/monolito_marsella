# Marsella Accounting MCP

Servidor MCP para cargar estados de cuenta preliminares y gestionar categorías contables en Monolito Marsella.

## Requisitos
- **Node.js 18+**
- Cuenta de **Administrador** activa en el sitio web.

## Instalación
```bash
cd mcp/marsella-accounting
npm install
```

## Configuración del cliente MCP
Agrega esta entrada en `~/.gemini/config/mcp_config.json` (Antigravity) o en `claude_desktop_config.json` (Claude Desktop), ajustando la ruta absoluta y la URL del sitio:

```json
{
  "mcpServers": {
    "marsella-accounting": {
      "command": "node",
      "args": ["/RUTA/COMPLETA/a/mcp/marsella-accounting/index.js"],
      "env": {
        "MARSELLA_API_URL": "https://versallesmarsella.com"
      }
    }
  }
}
```

## Autorización en el navegador
1. Pide al asistente ejecutar `marsella_auth_login`.
2. Abre el enlace `/admin/mcp-authorize?code=...` en tu navegador e inicia sesión con tu cuenta de **Administrador**.
3. Haz clic en **Autorizar acceso MCP** y confirma en el chat con `marsella_auth_status`.
