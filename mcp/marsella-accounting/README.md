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

## Reglas de clasificación de ingresos
- **Retiros de BeResident** (ej. `Ret. bR` / `AUTORIDAD EN PROYECTOS S.A. DE C.V.`): categoría `BeResident`, concepto normalizado `"Retiro cuotas BeResident"`.
- **Transferencia de vecino por $500 MXN**: cuota mensual de mantenimiento pagada por transferencia directa -> categoría `BeResident`, concepto normalizado `"Pago mantenimiento por transferencia"`.
- **Transferencia de vecino por $300, $600 o $900 MXN**: pago de reserva del salón/terraza (1, 2 o 3 fechas; límite actual de 3 fechas) -> categoría `Terraza`, concepto normalizado `"Pago reserva terraza"` (indicando 2 o 3 fechas cuando aplique).
- **Privacidad**: guardar la referencia literal del banco en `original_concept` y omitir nombres, domicilios o datos bancarios en `normalized_concept`.

## Actualización desde el chat
- Con una sesión MCP activa, puedes ejecutar `marsella_check_update` para comparar tu versión local contra `GET /api/mcp/bundle` y `marsella_self_update` para descargar e instalar la última versión preservando `.auth.json`.
- Al consultar `marsella_auth_status` o `marsella_list_statements`, el servidor también revisa una vez por sesión si existe una actualización disponible.
