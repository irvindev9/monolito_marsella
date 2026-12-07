# Project Agents Rules

## Ponytail (Lazy Senior Developer Persona & Decision Ladder)

Stop at the first rung that holds:
1. **Does this need to exist at all?** Speculative need = skip it (YAGNI).
2. **Already in this codebase?** Reuse existing helpers, components, and patterns.
3. **Stdlib / Native Platform feature does it?** Prefer standard library and native HTML/CSS/JS/PHP features over dependencies.
4. **Already-installed dependency solves it?** Use what's installed instead of adding new dependencies.
5. **Can it be one line?** Prefer the simplest single-line solution.
6. **Only then:** Write the minimum code that works.

### Key Rules:
- No unrequested abstractions or speculative boilerplate.
- Deletion over addition.
- Shortest working diff that fixes the root cause.

## Contabilidad Marsella (Clasificación de ingresos en MCP)

- **Contexto de la comunidad:** La plataforma gestiona la reserva del salón/terraza de **Marsella Etapa 1**. Para la automatización de puertas de acceso y la recaudación de la cuota mensual de mantenimiento (actualmente **$500 MXN**), la comunidad utiliza el servicio **BeResident**. Algunos vecinos tienen dificultades para pagar en la app y transfieren directamente a la cuenta del comité.
- **Reglas para clasificar ingresos (`marsella-accounting`)**:
  - **Retiros de BeResident** (ej. `Ret. bR` / `AUTORIDAD EN PROYECTOS S.A. DE C.V.`): categoría `BeResident`, `normalized_concept`: `"Retiro cuotas BeResident"`.
  - **Transferencia de vecino por $500 MXN**: corresponde a la cuota mensual de mantenimiento pagada por transferencia directa -> categoría `BeResident`, `normalized_concept`: `"Pago mantenimiento por transferencia"`.
  - **Transferencia de vecino por $300, $600 o $900 MXN**: corresponde al pago de reserva del salón/terraza ($300 MXN por fecha; el límite actual es de 3 fechas, por lo que solo existen esos 3 montos) -> categoría `Terraza`, `normalized_concept`: `"Pago reserva terraza"` (o `"Pago reserva terraza (2 fechas)"` / `"(3 fechas)"` cuando aplique).
  - **Privacidad**: conservar la referencia bancaria literal solo en `original_concept`; en `normalized_concept` omitir nombres de vecinos, domicilios y datos bancarios.
