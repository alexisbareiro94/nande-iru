# Inventario de Esquema de Base de Datos y Diagnóstico Arquitectónico

> **Fuente de análisis:** `/database/schema/pgsql-schema.sql` (PostgreSQL DDL Dump)  
> **Total de tablas analizadas:** 36 tablas (24 de dominio de negocio + 12 de infraestructura / framework Laravel)

---

## 1. Tablas de Dominio de Negocio

### `auditorias`
* **Propósito aparente:** Registro y trazabilidad de eventos y modificaciones sobre entidades del sistema con alcance multi-tenant.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `created_by`: bigint (nullable)
  - `entidad_type`: character varying(255) (NOT NULL)
  - `entidad_id`: bigint (NOT NULL)
  - `modulo`: character varying(255) (nullable)
  - `accion`: character varying(255) (NOT NULL)
  - `descripcion`: text (nullable)
  - `datos_anteriores`: json (nullable)
  - `datos_nuevos`: json (nullable)
  - `ip_address`: character varying(45) (nullable)
  - `user_agent`: character varying(255) (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `created_by` -> `users.id` (ON DELETE SET NULL)
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - `auditorias_entidad_type_entidad_id_index`: B-tree compuesto (`entidad_type`, `entidad_id`) (búsqueda polimórfica)
  - `auditorias_accion_index`: B-tree (`accion`)
  - `auditorias_created_at_index`: B-tree (`created_at`)
  - `auditorias_modulo_index`: B-tree (`modulo`)
* **Observaciones y deudas técnicas visibles:**
  - Uso de tipo `json` en lugar de `jsonb` en PostgreSQL, perdiendo compresión binaria, indexación GIN y eficiencia de consulta.
  - Relación polimórfica sin restricción física de integridad referencial (`entidad_type`, `entidad_id`), riesgo clásico de orfandad si se eliminan filas permanentemente.
  - Falta índice en `tenant_id`, lo que impactará negativamente el filtrado de auditoría por inquilino.
  - Inclusión de `updated_at` en una tabla de auditoría que por definición arquitectónica debería ser inmutable (append-only).

---

### `cajas`
* **Propósito aparente:** Gestión de sesiones de caja de cajeros, control de apertura, arqueo, balance y cierre financiero.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `user_id`: bigint (NOT NULL)
  - `monto_inicial`: integer (NOT NULL)
  - `monto_cierre`: integer (nullable)
  - `saldo_esperado`: integer (nullable)
  - `diferencia`: integer (nullable)
  - `egresos`: integer (nullable)
  - `observaciones`: text (nullable)
  - `fecha_apertura`: timestamp(0) without time zone (NOT NULL)
  - `fecha_cierre`: timestamp(0) without time zone (nullable)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'abierto')
  - `created_by`: bigint (nullable)
  - `updated_by`: bigint (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `created_by` -> `users.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `updated_by` -> `users.id`
  - `user_id` -> `users.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Desnormalización de cálculos: campos como `egresos`, `saldo_esperado` y `diferencia` almacenan valores derivados de movimientos en lugar de calcularse a partir del ledger transaccional (`movimiento_cajas`), con riesgo alto de divergencia contable.
  - Tipo monetario como `integer`: viable únicamente si la moneda es guaraníes (PYG) sin fracciones; no admite centavos ni soporte multimoneda (ej. USD/BRL).
  - Ausencia de índice en `(tenant_id, user_id, estado)` para validar rápidamente la existencia de cajas activas.
  - Falta restricción UNIQUE condicional o lógica para impedir que un usuario tenga múltiples cajas abiertas simultáneamente.
  - Ambigüedad entre `user_id` (cajero responsable de la caja) y `created_by` (creador de la sesión).

---

### `categorias`
* **Propósito aparente:** Clasificación taxonómica y agrupación de productos y repuestos.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (nullable)
  - `nombre`: character varying(255) (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE SET NULL)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Inconsistencia multi-tenant: `tenant_id` es nullable con `ON DELETE SET NULL`, a diferencia de la mayoría de tablas que usan `NOT NULL` con `CASCADE`. Esto introduce categorías globales o huérfanas de forma no explícita.
  - Ausencia de restricción UNIQUE en `(tenant_id, nombre)`, permitiendo categorías duplicadas con el mismo nombre para una misma empresa.
  - Falta índice en `tenant_id`.

---

### `configuraciones`
* **Propósito aparente:** Almacenamiento de parámetros de configuración y variables operativas por tenant.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `key`: character varying(255) (NOT NULL)
  - `valor`: integer (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Limitación severa de tipo: `valor` es de tipo `integer` estricto, impidiendo almacenar valores de texto, booleanos, flotantes o payloads JSON de configuración.
  - Ausencia de restricción `UNIQUE (tenant_id, key)`: permite que un tenant registre múltiples filas con la misma clave de configuración.
  - Falta índice en `(tenant_id, key)`.

---

### `cuotas`
* **Propósito aparente:** Registro y control de vencimiento y amortización de cuotas individuales de ventas a crédito.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `plan_cuota_id`: bigint (NOT NULL)
  - `nro_cuota`: integer (NOT NULL)
  - `monto_cuota`: integer (NOT NULL)
  - `monto_pagado`: integer (NOT NULL)
  - `fecha_vencimiento`: date (NOT NULL)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'pendiente')
  - `fecha_pago`: timestamp(0) without time zone (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `plan_cuota_id` -> `planes_cuotas.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - `tenant_id` desnormalizado: ya se encuentra en la cabecera `planes_cuotas`.
  - Ausencia de restricción `UNIQUE (plan_cuota_id, nro_cuota)`, lo que puede generar números de cuota duplicados en el mismo plan.
  - Ausencia de índices críticos para morosidad y cobranzas: faltan índices en `plan_cuota_id`, `estado` y `fecha_vencimiento`.
  - La FK `plan_cuota_id` no cuenta con `ON DELETE CASCADE`.
  - Desconexión relacional con cobros: `monto_pagado` y `fecha_pago` se actualizan sin asociarse a una clave foránea hacia `pagos`, impidiendo saber con qué transacción de caja se canceló la cuota.

---

### `descuentos`
* **Propósito aparente:** Registro de descuentos aplicados a nivel de venta global o por ítem específico.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `venta_id`: bigint (NOT NULL)
  - `producto_id`: bigint (nullable)
  - `tipo`: character varying(255) (NOT NULL)
  - `valor`: integer (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `producto_id` -> `productos.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `venta_id` -> `ventas.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Triple fuente de verdad sobre descuentos: coexiste esta tabla con `ventas.con_descuento`, `ventas.monto_descuento`, `detalle_ventas.producto_con_descuento` y `detalle_ventas.precio_descuento`.
  - Campo `tipo` ambiguo y sin restricción CHECK (ej. 'porcentaje' vs 'monto_fijo').
  - La FK `venta_id` carece de `ON DELETE CASCADE`.
  - Falta índice en `venta_id` y en `tenant_id`.

---

### `detalle_ventas`
* **Propósito aparente:** Renglones de productos y servicios facturados en una venta comercial.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `venta_id`: bigint (NOT NULL)
  - `producto_id`: bigint (NOT NULL)
  - `caja_id`: bigint (NOT NULL)
  - `cantidad`: integer (NOT NULL)
  - `precio_unitario`: integer (NOT NULL)
  - `producto_con_descuento`: boolean (NOT NULL, DEFAULT false)
  - `precio_descuento`: integer (nullable)
  - `subtotal`: integer (NOT NULL)
  - `total`: integer (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
  - `created_by`: bigint (nullable)
  - `updated_by`: bigint (nullable)
  - `deleted_by`: bigint (nullable)
  - `deleted_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `caja_id` -> `cajas.id`
  - `created_by` -> `users.id`
  - `deleted_by` -> `users.id`
  - `producto_id` -> `productos.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `updated_by` -> `users.id`
  - `venta_id` -> `ventas.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Alto sobreacoplamiento y desnormalización: `caja_id` y `tenant_id` pertenecen a la cabecera `ventas`; replicarlos en cada renglón abre riesgo de divergencia (líneas que apunten a cajas distintas a la cabecera).
  - Redundancia de auditoría por línea: almacena `created_by`, `updated_by`, `deleted_by` y `deleted_at` a nivel de renglón además de existir en `ventas`.
  - Campos calculados almacenados: `subtotal` y `total` son redundantes respecto a `cantidad * precio_unitario`.
  - Ausencia de índices en las FKs principales: no hay índices en `venta_id` ni `producto_id`, lo que degradará severamente los JOINs de facturación y reportes.
  - La FK `venta_id` no cuenta con `ON DELETE CASCADE`.

---

### `distribuidores`
* **Propósito aparente:** Proveedores externos y distribuidores mayoristas de repuestos y mercaderías.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (nullable)
  - `nombre`: character varying(255) (NOT NULL)
  - `ruc`: character varying(255) (nullable)
  - `datos_banco`: character varying(255) (nullable)
  - `celular`: integer (nullable)
  - `direccion`: character varying(255) (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE SET NULL)
* **Índices notables:**
  - `distribuidores_nombre_unique`: UNIQUE (`nombre`)
  - `distribuidores_ruc_unique`: UNIQUE (`ruc`)
* **Observaciones y deudas técnicas visibles:**
  - **Falla crítica multi-tenant:** Los índices UNIQUE sobre `nombre` y `ruc` son globales a nivel de base de datos; impiden que dos talleres/tenants distintos registren al mismo distribuidor o el mismo número de RUC. Deben ser `UNIQUE (tenant_id, ruc)` y `UNIQUE (tenant_id, nombre)`.
  - Tipo `celular` como `integer`: no admite código de país (+595), ceros iniciales (0981...), caracteres de formato ni números de más de 9 dígitos por límite de overflow de 32 bits. Debe ser `varchar`.
  - `tenant_id` nullable con `ON DELETE SET NULL`.

---

### `factura_fotos`
* **Propósito aparente:** Comprobantes fotográficos y digitalización de facturas físicas.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `factura_id`: bigint (NOT NULL)
  - `ruta_foto`: character varying(255) (NOT NULL)
  - `descripcion`: character varying(255) (nullable)
  - `tipo`: character varying(255) (NOT NULL, DEFAULT 'factura')
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `factura_id` -> `facturas.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Falta índice en `factura_id`.
  - Ausencia de `tenant_id` directo (depende enteramente del JOIN con `facturas` para verificar aislamiento de datos).
  - Duplicación de diseño estructural respecto a `servicio_proceso_fotos`; evidencia la falta de un modelo unificado de archivos adjuntos.

---

### `facturas`
* **Propósito aparente:** Registro de comprobantes fiscales emitidos por las ventas bajo formato legal paraguayo (timbrado y numeración legal).
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `venta_id`: bigint (NOT NULL)
  - `timbrado`: integer (NOT NULL)
  - `sucursal`: integer (NOT NULL)
  - `punto_emision`: integer (NOT NULL)
  - `numero`: integer (NOT NULL)
  - `emision`: timestamp(0) without time zone (NOT NULL)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'emitida')
  - `tipo`: character varying(255) (NOT NULL, DEFAULT 'factura')
  - `condicion_venta`: character varying(255) (NOT NULL, DEFAULT 'contado')
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `venta_id` -> `ventas.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Desincronización con `ventas`: en `ventas` existen los campos libres `nro_factura` y `nro_ticket`, mientras aquí se modela formalmente el timbrado y punto de expedición, creando duplicidad y potenciales inconsistencias.
  - Ausencia de restricción UNIQUE fiscal: no existe índice `UNIQUE (timbrado, sucursal, punto_emision, numero)`, permitiendo la emisión duplicada de comprobantes fiscales.
  - Falta índice en `venta_id`.
  - Ausencia de `tenant_id` directo.

---

### `marcas`
* **Propósito aparente:** Catálogo maestro de marcas comerciales de repuestos o insumos.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (nullable)
  - `nombre`: character varying(255) (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE SET NULL)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - `tenant_id` nullable con `ON DELETE SET NULL`.
  - Falta índice UNIQUE compuesto `UNIQUE (tenant_id, nombre)`, permitiendo marcas duplicadas en una misma empresa.
  - Ambigüedad semántica: no está claro si aplica a productos o vehículos (en `vehiculos.marca` se almacena como texto libre sin FK a esta tabla).

---

### `movimiento_cajas`
* **Propósito aparente:** Libro diario de ingresos y egresos de fondos por caja y conceptos varios.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `caja_id`: bigint (NOT NULL)
  - `venta_id`: bigint (nullable)
  - `venta_anulado`: bigint (nullable)
  - `tipo`: character varying(255) (NOT NULL)
  - `concepto`: character varying(255) (NOT NULL)
  - `monto`: integer (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `caja_id` -> `cajas.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `venta_anulado` -> `ventas.id`
  - `venta_id` -> `ventas.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Modelado confuso de anulación: dos columnas FK apuntando a la misma tabla `ventas` (`venta_id` y `venta_anulado`). Debería resolverse mediante una sola columna `venta_id` y un valor semántico en `tipo` o un flag de estado.
  - Solapamiento funcional con `pagos`: no queda claro si una venta genera un registro en `pagos`, en `movimiento_cajas` o en ambos, arriesgando doble contabilización.
  - Sin índices en `caja_id`, `venta_id` ni `tenant_id`.
  - Campo `tipo` sin restricción CHECK (ej. 'ingreso', 'egreso').

---

### `notificaciones`
* **Propósito aparente:** Notificaciones y alertas operativas dirigidas a usuarios de cada tenant.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `titulo`: character varying(255) (NOT NULL)
  - `mensaje`: text (NOT NULL)
  - `is_read`: boolean (NOT NULL, DEFAULT false)
  - `user_id`: bigint (NOT NULL)
  - `color`: character varying(255) (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `user_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Falta índice en `(user_id, is_read)` para la consulta frecuente de alertas no leídas por usuario.
  - Campo `color` acoplado rígidamente a la UI en lugar de usar un enum semántico (`tipo` / `severidad`: info, warning, danger).
  - No aprovecha la arquitectura estándar de notificaciones en base de datos de Laravel.

---

### `omitidos`
* **Propósito aparente:** Lista de exclusión de usuarios en determinados procesos automatizados o reportes.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `user_id`: bigint (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `user_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Tabla mono-campo con propósito funcional opaco y sin documentación explicativa.
  - Ausencia de restricción `UNIQUE (user_id)`.
  - No tiene columna `tenant_id`.

---

### `pago_salarios`
* **Propósito aparente:** Liquidación y registro de pagos de haberes o adelantos de salario a empleados.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `user_id`: bigint (NOT NULL)
  - `movimiento_id`: bigint (NOT NULL)
  - `adelanto`: boolean (NOT NULL)
  - `monto`: integer (NOT NULL)
  - `restante`: integer (NOT NULL)
  - `created_by`: bigint (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `created_by` -> `users.id`
  - `movimiento_id` -> `movimiento_cajas.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `user_id` -> `users.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Campo `restante` desnormalizado: saldo calculado respecto al salario del usuario y adelantos previos, sujeto a errores de consistencia histórica.
  - Ausencia de período de imputación: no existen campos de mes/año o fecha contable a la que corresponde el sueldo.
  - Falta de índices en `user_id`, `movimiento_id` y `tenant_id`.
  - `movimiento_id` sin `ON DELETE CASCADE`.

---

### `pagos`
* **Propósito aparente:** Cobranzas de transacciones comerciales asociadas a una venta y vinculadas a una sesión de caja.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `venta_id`: bigint (NOT NULL)
  - `caja_id`: bigint (NOT NULL)
  - `metodo`: character varying(255) (NOT NULL)
  - `monto`: integer (NOT NULL)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'pendiente')
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `caja_id` -> `cajas.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `venta_id` -> `ventas.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Triangulación redundante: `caja_id` y `tenant_id` ya están definidos en `ventas`.
  - Desconexión con cuotas: cuando una venta es a crédito (`planes_cuotas` / `cuotas`), esta tabla no tiene una FK hacia `cuotas`, imposibilitando rastrear qué cuota amortiza cada cobro.
  - Falta de índices en `venta_id` y `caja_id`.
  - La FK `venta_id` no tiene `ON DELETE CASCADE`.

---

### `planes_cuotas`
* **Propósito aparente:** Cabecera de acuerdos de financiación o planes de cuotas originados por una venta a crédito.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `venta_id`: bigint (NOT NULL)
  - `tipo`: character varying(255) (NOT NULL)
  - `cantidad_cuotas`: integer (NOT NULL)
  - `monto_total`: integer (NOT NULL)
  - `saldo`: integer (NOT NULL)
  - `fecha_inicio`: timestamp(0) without time zone (NOT NULL)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'activo')
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `venta_id` -> `ventas.id`
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Desnormalización: `monto_total` y `saldo` son valores acumulados derivados de las filas en `cuotas`.
  - Falta índice `UNIQUE (venta_id)` si la relación venta-financiamiento es 1:1, o índice simple en `venta_id`.
  - La FK `venta_id` no tiene `ON DELETE CASCADE`.

---

### `productos`
* **Propósito aparente:** Catálogo maestro de repuestos, accesorios, mercaderías y servicios comercializados por el taller.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (nullable)
  - `nombre`: character varying(255) (NOT NULL)
  - `codigo`: character varying(255) (nullable)
  - `tipo`: character varying(255) (NOT NULL, DEFAULT 'producto')
  - `descripcion`: character varying(255) (nullable)
  - `precio_compra`: integer (nullable)
  - `precio_venta`: integer (nullable)
  - `stock`: integer (nullable)
  - `stock_minimo`: integer (nullable)
  - `categoria_id`: bigint (nullable)
  - `marca_id`: bigint (nullable)
  - `distribuidor_id`: bigint (nullable)
  - `imagen`: character varying(255) (nullable)
  - `ventas`: integer (NOT NULL, DEFAULT 0)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
  - `deleted_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `categoria_id` -> `categorias.id`
  - `distribuidor_id` -> `distribuidores.id`
  - `marca_id` -> `marcas.id`
  - `tenant_id` -> `users.id` (ON DELETE SET NULL)
* **Índices notables:**
  - `productos_codigo_unique`: UNIQUE (`codigo`)
  - `productos_imagen_unique`: UNIQUE (`imagen`)
* **Observaciones y deudas técnicas visibles:**
  - **Falla crítica multi-tenant:** `productos_codigo_unique` y `productos_imagen_unique` son únicos globales. Impide que dos inquilinos registren el mismo código de barras universal (EAN-13) o SKU. Además, tener `imagen UNIQUE` falla si múltiples productos no tienen imagen o usan la misma ruta por defecto. Deben ser compuestos con `tenant_id` o removerse.
  - Campo `ventas` (contador acumulado de unidades vendidas): dato desnormalizado con riesgo de concurrencia y desincronización ante anulaciones o devoluciones.
  - Sobrecarga de entidad: campo `tipo` ('producto' vs posibles servicios) mezcla ítems con inventario físico (`stock`, `precio_compra`) con prestaciones de mano de obra donde estos campos son irrelevantes.
  - `tenant_id` nullable con `ON DELETE SET NULL`.
  - Ausencia de índices en las FKs (`categoria_id`, `marca_id`, `distribuidor_id`).

---

### `servicio_proceso_fotos`
* **Propósito aparente:** Fotografías de control y peritaje (ingreso, trabajo, egreso) de vehículos en taller.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `servicio_proceso_id`: bigint (NOT NULL)
  - `ruta_foto`: character varying(255) (NOT NULL)
  - `descripcion`: text (nullable)
  - `tipo`: character varying(255) (NOT NULL, DEFAULT 'ingreso')
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `servicio_proceso_id` -> `servicios_proceso.id` (ON DELETE CASCADE)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Falta índice en `servicio_proceso_id`.
  - Falta `tenant_id` para control de acceso directo sin JOIN a la cabecera.
  - Duplicación de diseño con `factura_fotos`.

---

### `servicios_proceso`
* **Propósito aparente:** Órdenes de trabajo del taller mecánico, vinculando vehículos, mecánicos, clientes y cobro de mano de obra.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `codigo`: character varying(255) (NOT NULL)
  - `tenant_id`: bigint (NOT NULL)
  - `vehiculo_id`: bigint (nullable)
  - `mecanico_id`: bigint (nullable)
  - `cliente_id`: bigint (nullable)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'pendiente')
  - `descripcion`: text (nullable)
  - `observaciones`: text (nullable)
  - `fecha_inicio`: timestamp(0) without time zone (nullable)
  - `fecha_fin`: timestamp(0) without time zone (nullable)
  - `venta_id`: bigint (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
  - `created_by`: bigint (nullable)
  - `updated_by`: bigint (nullable)
* **Claves foráneas salientes:**
  - `cliente_id` -> `users.id` (ON DELETE SET NULL)
  - `created_by` -> `users.id`
  - `mecanico_id` -> `users.id` (ON DELETE SET NULL)
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `updated_by` -> `users.id`
  - `vehiculo_id` -> `vehiculos.id` (ON DELETE SET NULL)
  - `venta_id` -> `ventas.id` (ON DELETE SET NULL)
* **Índices notables:**
  - `servicios_proceso_codigo_unique`: UNIQUE (`codigo`)
  - `servicios_proceso_estado_index`: B-tree (`estado`)
* **Observaciones y deudas técnicas visibles:**
  - **Falla multi-tenant:** `servicios_proceso_codigo_unique` es UNIQUE global; debe ser `UNIQUE (tenant_id, codigo)`.
  - Redundancia de cliente: el vehículo ya apunta a `cliente_id` en la tabla `vehiculos`, abriendo riesgo de conflicto si los clientes no coinciden.
  - Acoplamiento circular con `ventas`: `ventas` tiene `vehiculo_id`, y `servicios_proceso` tiene `venta_id`.
  - Ausencia de tabla de detalle de ítems de la orden: no hay detalle de tareas específicas o repuestos consumidos en el taller antes de la venta.
  - Falta de índices en `tenant_id`, `vehiculo_id`, `mecanico_id`, `cliente_id` y `venta_id`.

---

### `users`
* **Propósito aparente:** Tabla unificada que actúa simultáneamente como inquilino (tenant), cuenta de acceso, personal del taller y cliente comercial.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `name`: character varying(255) (nullable)
  - `tenant_id`: bigint (nullable)
  - `role`: character varying(255) (NOT NULL, DEFAULT 'cliente')
  - `razon_social`: character varying(255) (nullable)
  - `ruc_ci`: character varying(255) (nullable)
  - `telefono`: integer (nullable)
  - `email`: character varying(255) (nullable)
  - `email_verified_at`: timestamp(0) without time zone (nullable)
  - `password`: character varying(255) (nullable)
  - `temp_password`: character varying(255) (nullable)
  - `salario`: integer (nullable)
  - `activo`: boolean (nullable)
  - `en_linea`: boolean (nullable)
  - `ultima_conexion`: timestamp(0) with time zone (nullable)
  - `expires_at`: timestamp(0) without time zone (nullable)
  - `temp_used`: boolean (nullable, DEFAULT false)
  - `is_blocked`: boolean (nullable, DEFAULT false)
  - `empresa`: character varying(255) (nullable)
  - `remember_token`: character varying(100) (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - `users_email_unique`: UNIQUE (`email`)
  - `users_ruc_ci_unique`: UNIQUE (`ruc_ci`)
* **Observaciones y deudas técnicas visibles:**
  - **Antipatrón "God Table" (Tabla Dios):** Mezcla 4 dominios completamente disjuntos: Autenticación de usuarios, Organización Inquilina (`empresa`, `tenant_id` auto-referenciado), Clientes (`razon_social`, `ruc_ci`), y Empleados (`salario`, mecánicos, vendedores).
  - Integridad multi-tenant débil: la auto-referencia `tenant_id -> users.id` provoca que el inquilino raíz tenga `tenant_id = NULL` y los usuarios tengan `tenant_id` apuntando a otro usuario, desdibujando la frontera del Tenant como entidad independiente.
  - **Falla multi-tenant crítica:** Los índices UNIQUE sobre `email` y `ruc_ci` son globales. Impide que un cliente compre en dos talleres distintos con el mismo RUC/CI o correo.
  - Tipo `telefono` como `integer`: no admite números internacionales, ceros a la izquierda y se desborda con más de 9 dígitos.
  - Riesgo de seguridad: almacenamiento de `temp_password`, `temp_used`, `expires_at` en el registro principal de usuario.
  - Hiperacoplamiento extremo: concentra 42 claves foráneas entrantes en todo el sistema.

---

### `vehiculos`
* **Propósito aparente:** Ficha y registro de automóviles ingresados al taller mecánico.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (NOT NULL)
  - `patente`: character varying(10) (NOT NULL)
  - `marca`: character varying(50) (NOT NULL)
  - `modelo`: character varying(100) (NOT NULL)
  - `anio`: integer (nullable)
  - `color`: character varying(30) (nullable)
  - `cliente_id`: bigint (nullable)
  - `mecanico_id`: bigint (nullable)
  - `kilometraje`: integer (nullable)
  - `observaciones`: text (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `cliente_id` -> `users.id`
  - `mecanico_id` -> `users.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
* **Índices notables:**
  - `vehiculos_patente_tenant_id_unique`: UNIQUE (`patente`, `tenant_id`) (Correctamente compuesto con tenant)
  - `vehiculos_patente_index`: B-tree (`patente`)
* **Observaciones y deudas técnicas visibles:**
  - Asignación estática de `mecanico_id`: un vehículo pertenece a un cliente, pero no a un mecánico permanente; la asignación técnica debe residir en la orden de trabajo (`servicios_proceso`).
  - Campo `marca` como texto libre (`varchar(50)`): no reutiliza el catálogo `marcas` ni una tabla específica de marcas automotrices, provocando inconsistencias ortográficas.
  - `kilometraje` estático: se sobreescribe en lugar de registrar una bitácora histórica de kilometraje por servicio.
  - Faltan índices en `cliente_id` y `tenant_id`.

---

### `vendedores_dist`
* **Propósito aparente:** Contactos comerciales y agentes de venta asignados a cada distribuidor mayorista.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tenant_id`: bigint (nullable)
  - `distribuidor_id`: bigint (NOT NULL)
  - `nombre`: character varying(255) (NOT NULL)
  - `telefono`: character varying(255) (nullable)
  - `email`: character varying(255) (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:**
  - `distribuidor_id` -> `distribuidores.id`
  - `tenant_id` -> `users.id` (ON DELETE SET NULL)
* **Índices notables:**
  - Ninguno adicional al PK.
* **Observaciones y deudas técnicas visibles:**
  - Inconsistencia de tipo: `telefono` es `varchar(255)`, mientras que en `distribuidores.celular` y `users.telefono` es `integer`.
  - `tenant_id` nullable con `ON DELETE SET NULL`.
  - Ausencia de índices en `distribuidor_id` y `tenant_id`.

---

### `ventas`
* **Propósito aparente:** Cabecera central de transacciones comerciales, facturación, ventas de taller y mostrador.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `codigo`: character varying(255) (NOT NULL)
  - `tenant_id`: bigint (NOT NULL)
  - `caja_id`: bigint (NOT NULL)
  - `cliente_id`: bigint (NOT NULL)
  - `vendedor_id`: bigint (NOT NULL)
  - `nro_ticket`: character varying(255) (nullable)
  - `nro_factura`: character varying(255) (nullable)
  - `cantidad_productos`: integer (NOT NULL)
  - `forma_pago`: character varying(255) (NOT NULL)
  - `con_descuento`: boolean (NOT NULL, DEFAULT false)
  - `monto_descuento`: integer (nullable)
  - `monto_recibido`: integer (nullable)
  - `subtotal`: integer (NOT NULL)
  - `total`: integer (NOT NULL)
  - `estado`: character varying(255) (NOT NULL, DEFAULT 'completado')
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
  - `created_by`: bigint (nullable)
  - `updated_by`: bigint (nullable)
  - `deleted_by`: bigint (nullable)
  - `deleted_at`: timestamp(0) without time zone (nullable)
  - `vehiculo_id`: bigint (nullable)
* **Claves foráneas salientes:**
  - `caja_id` -> `cajas.id`
  - `cliente_id` -> `users.id`
  - `created_by` -> `users.id`
  - `deleted_by` -> `users.id`
  - `tenant_id` -> `users.id` (ON DELETE CASCADE)
  - `updated_by` -> `users.id`
  - `vehiculo_id` -> `vehiculos.id` (ON DELETE SET NULL)
  - `vendedor_id` -> `users.id`
* **Índices notables:**
  - `ventas_codigo_unique`: UNIQUE (`codigo`)
  - `ventas_nro_factura_unique`: UNIQUE (`nro_factura`)
  - `ventas_nro_ticket_unique`: UNIQUE (`nro_ticket`)
  - `ventas_estado_index`: B-tree (`estado`)
* **Observaciones y deudas técnicas visibles:**
  - **Falla multi-tenant crítica:** `codigo`, `nro_factura` y `nro_ticket` poseen restricciones UNIQUE globales. Generará colisiones fatales cuando dos inquilinos generen tickets o códigos idénticos (ej. 'TICKET-001'). Deben componerse con `tenant_id`.
  - Desnormalización y duplicación: `nro_factura` colisiona conceptualmente con la tabla `facturas`; `forma_pago` y `monto_recibido` duplican funciones de la tabla `pagos`; `cantidad_productos`, `subtotal`, `total` y descuentos replican datos calculados del detalle.
  - Hiperacoplamiento: 8 claves foráneas salientes y 8 claves foráneas entrantes (16 dependencias directas).
  - Sobrecarga de usuarios: 5 columnas apuntando a `users` (`cliente_id`, `vendedor_id`, `created_by`, `updated_by`, `deleted_by`).
  - Ausencia de índices en `tenant_id`, `caja_id`, `cliente_id` y `vendedor_id`.

---

## 2. Tablas Técnicas / Infraestructura del Framework (Laravel)

### `cache`
* **Propósito aparente:** Driver de almacenamiento de caché en base de datos.
* **Columnas y tipos:**
  - `key`: character varying(255) (PK)
  - `value`: text (NOT NULL)
  - `expiration`: integer (NOT NULL)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** PK sobre `key`.
* **Observaciones y deudas técnicas visibles:** Tabla estándar de infraestructura de Laravel; no pertenece al modelo de dominio.

### `cache_locks`
* **Propósito aparente:** Bloqueos atómicos para evitar concurrencia en tareas cacheadas.
* **Columnas y tipos:**
  - `key`: character varying(255) (PK)
  - `owner`: character varying(255) (NOT NULL)
  - `expiration`: integer (NOT NULL)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** PK sobre `key`.
* **Observaciones y deudas técnicas visibles:** Tabla estándar de framework.

### `failed_jobs`
* **Propósito aparente:** Registro y payload de excepciones de trabajos asíncronos en cola fallidos.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `uuid`: character varying(255) (NOT NULL)
  - `connection`: text (NOT NULL)
  - `queue`: text (NOT NULL)
  - `payload`: text (NOT NULL)
  - `exception`: text (NOT NULL)
  - `failed_at`: timestamp(0) without time zone (NOT NULL, DEFAULT CURRENT_TIMESTAMP)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** `failed_jobs_uuid_unique`: UNIQUE (`uuid`).
* **Observaciones y deudas técnicas visibles:** Tabla estándar de colas de Laravel.

### `job_batches`
* **Propósito aparente:** Seguimiento y estado de lotes de trabajos en cola ejecutados en paralelo.
* **Columnas y tipos:**
  - `id`: character varying(255) (PK)
  - `name`: character varying(255) (NOT NULL)
  - `total_jobs`: integer (NOT NULL)
  - `pending_jobs`: integer (NOT NULL)
  - `failed_jobs`: integer (NOT NULL)
  - `failed_job_ids`: text (NOT NULL)
  - `options`: text (nullable)
  - `cancelled_at`: integer (nullable)
  - `created_at`: integer (NOT NULL)
  - `finished_at`: integer (nullable)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** PK sobre `id`.
* **Observaciones y deudas técnicas visibles:** Tabla estándar de colas de Laravel.

### `jobs`
* **Propósito aparente:** Cola de mensajería y procesamiento asíncrono en base de datos.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `queue`: character varying(255) (NOT NULL)
  - `payload`: text (NOT NULL)
  - `attempts`: smallint (NOT NULL)
  - `reserved_at`: integer (nullable)
  - `available_at`: integer (NOT NULL)
  - `created_at`: integer (NOT NULL)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** `jobs_queue_index`: B-tree (`queue`).
* **Observaciones y deudas técnicas visibles:** Tabla estándar de colas de Laravel.

### `migrations`
* **Propósito aparente:** Control de versiones del esquema de base de datos ejecutadas por Artisan.
* **Columnas y tipos:**
  - `id`: integer (PK, auto-increment)
  - `migration`: character varying(255) (NOT NULL)
  - `batch`: integer (NOT NULL)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** PK sobre `id`.
* **Observaciones y deudas técnicas visibles:** Tabla de control del ORM/framework.

### `password_reset_tokens`
* **Propósito aparente:** Tokens temporales para restablecimiento de contraseñas de usuarios.
* **Columnas y tipos:**
  - `email`: character varying(255) (PK)
  - `token`: character varying(255) (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** PK sobre `email`.
* **Observaciones y deudas técnicas visibles:** En esquema multi-tenant con usuarios con el mismo email en diferentes tenants colisionaría con la PK simple sobre `email`.

### `personal_access_tokens`
* **Propósito aparente:** Almacenamiento de tokens API Bearer emitidos por Laravel Sanctum.
* **Columnas y tipos:**
  - `id`: bigint (PK, auto-increment)
  - `tokenable_type`: character varying(255) (NOT NULL)
  - `tokenable_id`: bigint (NOT NULL)
  - `name`: text (NOT NULL)
  - `token`: character varying(64) (NOT NULL)
  - `abilities`: text (nullable)
  - `last_used_at`: timestamp(0) without time zone (nullable)
  - `expires_at`: timestamp(0) without time zone (nullable)
  - `created_at`: timestamp(0) without time zone (nullable)
  - `updated_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:**
  - `personal_access_tokens_token_unique`: UNIQUE (`token`)
  - `personal_access_tokens_tokenable_type_tokenable_id_index`: B-tree (`tokenable_type`, `tokenable_id`)
  - `personal_access_tokens_expires_at_index`: B-tree (`expires_at`)
* **Observaciones y deudas técnicas visibles:** Tabla estándar de Laravel Sanctum.

### `sessions`
* **Propósito aparente:** Almacenamiento de sesiones HTTP del navegador en base de datos.
* **Columnas y tipos:**
  - `id`: character varying(255) (PK)
  - `user_id`: bigint (nullable)
  - `ip_address`: character varying(45) (nullable)
  - `user_agent`: text (nullable)
  - `payload`: text (NOT NULL)
  - `last_activity`: integer (NOT NULL)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:**
  - `sessions_last_activity_index`: B-tree (`last_activity`)
  - `sessions_user_id_index`: B-tree (`user_id`)
* **Observaciones y deudas técnicas visibles:** Tabla estándar de sesiones de Laravel.

### `telescope_entries`
* **Propósito aparente:** Registro maestro de eventos, consultas y excepciones capturados por Laravel Telescope.
* **Columnas y tipos:**
  - `sequence`: bigint (PK, auto-increment)
  - `uuid`: uuid (NOT NULL)
  - `batch_id`: uuid (NOT NULL)
  - `family_hash`: character varying(255) (nullable)
  - `should_display_on_index`: boolean (NOT NULL, DEFAULT true)
  - `type`: character varying(20) (NOT NULL)
  - `content`: text (NOT NULL)
  - `created_at`: timestamp(0) without time zone (nullable)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:**
  - `telescope_entries_uuid_unique`: UNIQUE (`uuid`)
  - `telescope_entries_batch_id_index`: B-tree (`batch_id`)
  - `telescope_entries_created_at_index`: B-tree (`created_at`)
  - `telescope_entries_family_hash_index`: B-tree (`family_hash`)
  - `telescope_entries_type_should_display_on_index_index`: B-tree (`type`, `should_display_on_index`)
* **Observaciones y deudas técnicas visibles:** Monitoreo y depuración técnica; no debe usarse en producción sin pruning frecuente.

### `telescope_entries_tags`
* **Propósito aparente:** Tabla asociativa n:m para etiquetado de entradas en Laravel Telescope.
* **Columnas y tipos:**
  - `entry_uuid`: uuid (PK compuesta, NOT NULL)
  - `tag`: character varying(255) (PK compuesta, NOT NULL)
* **Claves foráneas salientes:**
  - `entry_uuid` -> `telescope_entries.uuid` (ON DELETE CASCADE)
* **Índices notables:**
  - `telescope_entries_tags_tag_index`: B-tree (`tag`)
  - PK compuesta sobre (`entry_uuid`, `tag`)
* **Observaciones y deudas técnicas visibles:** Tabla pivote pura de infraestructura técnica.

### `telescope_monitoring`
* **Propósito aparente:** Lista de tags bajo observación prioritaria en Laravel Telescope.
* **Columnas y tipos:**
  - `tag`: character varying(255) (PK)
* **Claves foráneas salientes:** Ninguna.
* **Índices notables:** PK sobre `tag`.
* **Observaciones y deudas técnicas visibles:** Tabla de configuración interna de Telescope.

---

## 3. Listado de Tablas Intermedias (Pivotes N:M)

Al inspeccionar exhaustivamente las sentencias DDL, se observa un hallazgo de diseño crítico: **el sistema casi carece de tablas pivote N:M puras en el dominio de negocio**. 

Las relaciones N:M naturales fueron forzadas a modelos 1:N rígidos o resueltas con tablas intermedias con estado propio:

1. **`detalle_ventas`** (Intermedia enriquecida):
   - **Asocia:** `ventas` con `productos`.
   - **Naturaleza:** Funciona como la relación N:M entre ventas y productos, pero actúa como entidad débil enriquecida (contiene cantidad, precios históricos, descuentos, auditoría de usuarios y soft deletes).
2. **`descuentos`** (Intermedia condicional):
   - **Asocia:** `ventas` con `productos` (opcional).
   - **Naturaleza:** Tabla puente para asociar promociones o rebajas específicas a una venta o a un producto determinado.
3. **`telescope_entries_tags`** (Pivote pura técnica):
   - **Asocia:** `telescope_entries` con etiquetas de texto (`tag`).
   - **Naturaleza:** Es la **única tabla pivote pura** formal en toda la base de datos (clave primaria compuesta sin columnas de payload).

> **Observación arquitectónica:** Relaciones que comúnmente requieren tablas pivote N:M (tales como `producto_categoria`, `usuario_roles`, `vehiculo_mecanicos` o `servicio_repuestos`) fueron modeladas como claves foráneas 1:N directas (`productos.categoria_id`, `users.role`, `vehiculos.mecanico_id`), lo cual impide que un producto pertenezca a múltiples categorías, que un usuario tenga múltiples roles o que una orden de taller involucre un equipo de varios mecánicos.

---

## 4. Tablas Centrales / de Alto Acoplamiento (Núcleo del Sistema)

A partir del cómputo de claves foráneas entrantes y salientes, se identifican las **5 tablas centrales** con mayor concentración de dependencias de todo el modelo:

```
+-------------------+-----------------+------------------+--------------------+
| Tabla             | FKs Salientes   | FKs Entrantes    | Total Acoplamientos|
+-------------------+-----------------+------------------+--------------------+
| users             | 1               | 42               | 43                 |
| ventas            | 8               | 8                | 16                 |
| cajas             | 4               | 4                | 8                  |
| servicios_proceso | 7               | 1                | 8                  |
| productos         | 4               | 2                | 6                  |
+-------------------+-----------------+------------------+--------------------+
```

### 1. `users` (43 acoplamientos - God Table absoluta)
* **Dependencias:** Recibe 42 claves foráneas de 18 tablas del sistema (`ventas`, `cajas`, `servicios_proceso`, `vehiculos`, `pago_salarios`, `auditorias`, `detalle_ventas`, `productos`, `notificaciones`, etc.).
* **Diagnóstico de acoplamiento:** Es el cuello de botella arquitectónico más crítico del sistema. Sufre el antipatrón *God Table*, acumulando los roles de Organización Tenant (`tenant_id`), Cuenta de Acceso/Autenticación, Clientes B2B/B2C y Empleados (mecánicos, cajeros, vendedores). Cualquier modificación en esta tabla puede provocar efectos colaterales en toda la base de datos.

### 2. `ventas` (16 acoplamientos - Núcleo Transaccional)
* **Dependencias:** 8 FKs salientes (`tenant_id`, `caja_id`, `cliente_id`, `vendedor_id`, `vehiculo_id`, `created_by`, `updated_by`, `deleted_by`) y 8 FKs entrantes (`detalle_ventas`, `pagos`, `facturas`, `planes_cuotas`, `movimiento_cajas` x2, `descuentos`, `servicios_proceso`).
* **Diagnóstico de acoplamiento:** Es el punto de convergencia operativa del negocio. Vincula simultáneamente el flujo comercial, el flujo financiero (`cajas`/`pagos`), el flujo legal (`facturas`), el crédito (`planes_cuotas`) y el taller mecánico (`servicios_proceso` y `vehiculos`).

### 3. `cajas` (8 acoplamientos - Núcleo de Tesorería)
* **Dependencias:** 4 FKs salientes (`tenant_id`, `user_id`, `created_by`, `updated_by`) y 4 FKs entrantes (`ventas`, `detalle_ventas`, `movimiento_cajas`, `pagos`).
* **Diagnóstico de acoplamiento:** Controla la disponibilidad y arqueo de fondos líquidos. Toda transacción comercial o pago de salarios depende de la existencia de una caja abierta, vinculando directamente las operaciones de ventas y contabilidad diaria.

### 4. `servicios_proceso` (8 acoplamientos - Núcleo Operativo del Taller)
* **Dependencias:** 7 FKs salientes (`tenant_id`, `vehiculo_id`, `mecanico_id`, `cliente_id`, `venta_id`, `created_by`, `updated_by`) y 1 FK entrante (`servicio_proceso_fotos`).
* **Diagnóstico de acoplamiento:** Modela el ciclo de vida del trabajo físico en los vehículos. Presenta un acoplamiento circular con `ventas` y `vehiculos`, concentrando la operativa técnica antes de la facturación.

### 5. `productos` (6 acoplamientos - Núcleo de Inventario)
* **Dependencias:** 4 FKs salientes (`tenant_id`, `categoria_id`, `marca_id`, `distribuidor_id`) y 2 FKs entrantes (`detalle_ventas`, `descuentos`).
* **Diagnóstico de acoplamiento:** Es el eje maestro de catálogo y existencias físicas; abastece a los detalles de venta y a las compras de distribuidores.

---

## 5. Principales Deudas Técnicas Globales para la Reingeniería

1. **Aislamiento Multi-Tenancy Defectuoso:**
   - Múltiples restricciones UNIQUE fueron creadas como globales (`distribuidores.ruc`, `distribuidores.nombre`, `productos.codigo`, `productos.imagen`, `servicios_proceso.codigo`, `users.email`, `users.ruc_ci`, `ventas.codigo`, `ventas.nro_factura`, `ventas.nro_ticket`), impidiendo la coexistencia de datos idénticos entre diferentes inquilinos.
   - La auto-referencia en `users.tenant_id` genera inconsistencias de dominio (el tenant raíz es un usuario con `tenant_id = null`).
2. **Ausencia Generalizada de Índices en Claves Foráneas:**
   - La casi totalidad de las columnas `tenant_id`, `venta_id`, `caja_id`, `user_id` y `producto_id` no poseen índices B-tree, lo que obligará al motor de PostgreSQL a realizar *Sequential Scans* masivos al ejecutar JOINs o validar restricciones `ON DELETE CASCADE`.
3. **Manejo Monetario y de Teléfonos:**
   - Los campos monetarios están definidos como `integer` sin soporte de decimales o multidivisa.
   - Los números telefónicos (`users.telefono`, `distribuidores.celular`) están tipificados como `integer`, provocando desbordamiento de enteros (máx 2.147.483.647) y pérdida de prefijos `+` o ceros iniciales.
4. **Duplicación y Desnormalización Sin Mecanismo de Sincronización:**
   - Múltiples tablas replican montos calculados (`ventas.total`, `cajas.saldo_esperado`, `planes_cuotas.saldo`, `pago_salarios.restante`) sin triggers ni garantías transaccionales que aseguren su concordancia con el libro mayor de movimientos.
