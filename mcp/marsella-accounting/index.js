import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { StdioServerTransport } from '@modelcontextprotocol/sdk/server/stdio.js';
import { z } from 'zod';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const __dirname = path.dirname(fileURLToPath(import.meta.url));
const AUTH_FILE = path.join(__dirname, '.auth.json');
const API_URL = (process.env.MARSELLA_API_URL || 'https://versallesmarsella.com').replace(/\/+$/, '');

function readAuth() {
  try {
    return JSON.parse(fs.readFileSync(AUTH_FILE, 'utf8'));
  } catch {
    return {};
  }
}

function writeAuth(data) {
  fs.writeFileSync(AUTH_FILE, JSON.stringify(data, null, 2), { mode: 0o600 });
}

function clearAuth() {
  try {
    fs.unlinkSync(AUTH_FILE);
  } catch {
    // Ignore if already absent
  }
}

function textResult(payload, isError = false) {
  return {
    content: [
      {
        type: 'text',
        text: typeof payload === 'string' ? payload : JSON.stringify(payload, null, 2),
      },
    ],
    ...(isError ? { isError: true } : {}),
  };
}

async function rawFetch(method, apiPath, body = null, token = null) {
  const headers = {
    Accept: 'application/json',
    'Content-Type': 'application/json',
  };
  if (token) {
    headers.Authorization = `Bearer ${token}`;
  }

  const res = await fetch(`${API_URL}${apiPath}`, {
    method,
    headers,
    body: body ? JSON.stringify(body) : undefined,
  });

  const text = await res.text();
  let json = null;
  try {
    json = text ? JSON.parse(text) : null;
  } catch {
    json = { raw: text };
  }

  return { ok: res.ok, status: res.status, data: json };
}

async function resolveAuthToken() {
  const auth = readAuth();
  if (auth.token) return auth.token;

  if (auth.pending_device_code) {
    const pollRes = await rawFetch('POST', '/api/mcp/auth/poll', {
      device_code: auth.pending_device_code,
    });
    if (pollRes.ok && pollRes.data?.status === 'approved' && pollRes.data?.token) {
      writeAuth({
        api_url: API_URL,
        token: pollRes.data.token,
        user: pollRes.data.user,
      });
      return pollRes.data.token;
    }
  }

  return null;
}

async function apiRequest(method, apiPath, body = null) {
  const token = await resolveAuthToken();
  if (!token) {
    throw new Error('NO_AUTH: No hay sesión activa. Ejecuta marsella_auth_login para iniciar sesión como administrador en el sitio.');
  }

  const res = await rawFetch(method, apiPath, body, token);
  if (res.status === 401 || res.status === 403) {
    clearAuth();
    throw new Error('AUTH_EXPIRED: Tu sesión expiró o no tiene permisos de administrador. Ejecuta marsella_auth_login nuevamente.');
  }

  if (!res.ok) {
    const detail = res.data?.message || JSON.stringify(res.data);
    throw new Error(`API_ERROR (${res.status}): ${detail}`);
  }

  return res.data;
}

const server = new McpServer(
  {
    name: 'marsella-accounting',
    version: '1.0.0',
  },
  {
    instructions: [
      'Contexto de contabilidad de Marsella Etapa 1:',
      '- La comunidad usa BeResident para automatización de accesos y recaudación de la cuota mensual de mantenimiento ($500 MXN). La plataforma también gestiona reservas del salón/terraza ($300 MXN por fecha, máximo 3 fechas).',
      '- Retiros de BeResident (ej. "Ret. bR" / "AUTORIDAD EN PROYECTOS S.A. DE C.V."): category_name = "BeResident", normalized_concept = "Retiro cuotas BeResident".',
      '- Transferencias de vecinos de $500 MXN: son pagos de la cuota mensual de mantenimiento hechos por transferencia -> category_name = "BeResident", normalized_concept = "Pago mantenimiento por transferencia".',
      '- Transferencias de vecinos de $300, $600 o $900 MXN: son pagos de reserva del salón/terraza (1, 2 o 3 fechas; límite actual de 3 fechas) -> category_name = "Terraza", normalized_concept = "Pago reserva terraza" (indicando 2 o 3 fechas cuando aplique).',
      '- Privacidad: conservar la referencia original del banco en original_concept, pero omitir nombres de vecinos, domicilios y referencias bancarias en normalized_concept.',
    ].join('\n'),
  },
);

server.tool(
  'marsella_auth_login',
  'Inicia el flujo de inicio de sesión en el sitio web para autorizar al MCP como administrador.',
  {},
  async () => {
    const res = await rawFetch('POST', '/api/mcp/auth/start', {});
    if (!res.ok) {
      return textResult(`No se pudo iniciar la autenticación (${res.status}): ${JSON.stringify(res.data)}`, true);
    }

    writeAuth({
      api_url: API_URL,
      pending_device_code: res.data.device_code,
      user_code: res.data.user_code,
    });

    return textResult({
      message: 'Abre el siguiente enlace en tu navegador, inicia sesión como Administrador si es necesario y haz clic en "Autorizar acceso MCP". Luego avísame para verificar.',
      verification_url: res.data.verification_url,
      user_code: res.data.user_code,
      expires_in_seconds: res.data.expires_in,
    });
  },
);

server.tool(
  'marsella_auth_status',
  'Verifica si la autorización del navegador fue completada y confirma la sesión de administrador activa.',
  {},
  async () => {
    const token = await resolveAuthToken();
    if (!token) {
      const auth = readAuth();
      if (auth.pending_device_code) {
        return textResult({
          authenticated: false,
          status: 'pending',
          message: 'La autorización sigue pendiente. Abre el enlace de verificación y haz clic en "Autorizar acceso MCP".',
        });
      }
      return textResult({
        authenticated: false,
        status: 'logged_out',
        message: 'No hay sesión activa. Ejecuta marsella_auth_login.',
      });
    }

    const meRes = await rawFetch('GET', '/api/mcp/auth/me', null, token);
    if (!meRes.ok) {
      clearAuth();
      return textResult({
        authenticated: false,
        status: 'invalid',
        message: 'El token guardado ya no es válido. Ejecuta marsella_auth_login nuevamente.',
      });
    }

    return textResult({
      authenticated: true,
      api_url: API_URL,
      user: meRes.data.user,
    });
  },
);

server.tool(
  'marsella_auth_logout',
  'Cierra la sesión local guardada del MCP de contabilidad.',
  {},
  async () => {
    clearAuth();
    return textResult({ message: 'Sesión local de MCP cerrada correctamente.' });
  },
);

server.tool(
  'marsella_list_categories',
  'Lista los tipos (categorías) contables existentes para clasificar movimientos.',
  {},
  async () => {
    try {
      const data = await apiRequest('GET', '/api/accounting/categories');
      return textResult(data);
    } catch (err) {
      return textResult(err.message, true);
    }
  },
);

server.tool(
  'marsella_create_category',
  'Crea un nuevo tipo (categoría) contable cuando no exista uno adecuado.',
  {
    name: z.string().min(1).max(100).describe('Nombre del nuevo tipo, ej. Seguridad'),
  },
  async ({ name }) => {
    try {
      const data = await apiRequest('POST', '/api/accounting/categories', { name });
      return textResult(data);
    } catch (err) {
      return textResult(err.message, true);
    }
  },
);

server.tool(
  'marsella_list_statements',
  'Lista los estados de cuenta mensuales registrados y su estado (draft/published).',
  {},
  async () => {
    try {
      const data = await apiRequest('GET', '/api/accounting/statements');
      return textResult(data);
    } catch (err) {
      return textResult(err.message, true);
    }
  },
);

server.tool(
  'marsella_get_statement',
  'Obtiene el detalle completo de un mes (movimientos y desglose por tipo).',
  {
    period: z.string().regex(/^\d{4}-\d{2}$/).describe('Periodo en formato YYYY-MM, ej. 2026-11'),
  },
  async ({ period }) => {
    try {
      const data = await apiRequest('GET', `/api/accounting/statements/${period}`);
      return textResult(data);
    } catch (err) {
      return textResult(err.message, true);
    }
  },
);

server.tool(
  'marsella_save_statement_draft',
  'Sube o actualiza un estado de cuenta mensual clasificado como versión preliminar (draft) para revisión del administrador. Reglas de ingresos de vecinos: $500 = mantenimiento (BeResident / "Pago mantenimiento por transferencia"); $300, $600 o $900 = reserva de terraza de 1, 2 o 3 fechas (Terraza / "Pago reserva terraza").',
  {
    period: z.string().regex(/^\d{4}-\d{2}$/).describe('Periodo en formato YYYY-MM, ej. 2026-11'),
    initial_balance: z.number().describe('Saldo inicial del periodo'),
    overwrite: z.boolean().optional().describe('Permite reemplazar un periodo ya publicado volviéndolo a preliminar'),
    movements: z.array(
      z.object({
        movement_date: z.string().regex(/^\d{4}-\d{2}-\d{2}$/).describe('Fecha en formato YYYY-MM-DD'),
        type: z.enum(['income', 'expense']).describe('Dirección del movimiento'),
        category_name: z.string().min(1).max(100).describe('Nombre exacto de un tipo existente'),
        original_concept: z.string().nullable().optional().describe('Referencia original tal como viene en el PDF'),
        normalized_concept: z.string().min(1).max(255).describe('Concepto limpio y legible para mostrar cuando se desbloquee'),
        amount: z.number().positive().describe('Monto positivo del movimiento'),
        is_unlocked: z.boolean().optional().describe('Por defecto false (oculto para residentes hasta que el admin lo desbloquee)'),
      }),
    ),
  },
  async (args) => {
    try {
      const data = await apiRequest('POST', '/api/accounting/statements/import', args);
      return textResult(data);
    } catch (err) {
      return textResult(err.message, true);
    }
  },
);

const transport = new StdioServerTransport();
await server.connect(transport);
