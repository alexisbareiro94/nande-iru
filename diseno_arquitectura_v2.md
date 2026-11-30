# Diseño Arquitectónico y Modelo de Datos v2.0 — Sistema Ñande Irũ

> **Rol:** Arquitecto de Software Principal (Laravel 13 + PostgreSQL 18 + Redis + Vue 3 / Inertia v3)  
> **Rubro:** Centro de Alineación, Balanceo, Gomería y Venta de Cubiertas/Accesorios  
> **Objetivo:** Reingeniería total desde cero eliminando la deuda técnica del esquema v1 (`inventario_esquema.md`) para soportar cuentas corrientes acumulables, cobro unificado en caja, trazabilidad de costos históricos, discriminación de IVA y cálculo de utilidad real.

---

## 0. Matriz de Transformación del Esquema Original (v1 -> v2)

Antes de definir el nuevo modelo, se detalla qué ocurre con cada una de las 24 tablas de negocio del sistema anterior ([`inventario_esquema.md`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/inventario_esquema.md)):

| Tabla Original (v1) | Acción en v2 | Destino / Justificación Arquitectónica |
| :--- | :---: | :--- |
| `users` | **DIVIDIR / REFACTORIZAR** | Se rompe la *God Table* (43 FKs). Se divide en 4 entidades cohesivas: **`tenants`** (empresa/sucursal), **`users`** (solo cuentas de acceso y credenciales), **`clientes`** (cartera comercial y cuenta corriente) y **`empleados`** (mecánicos, gomeros, cajeros, vendedores con ficha salarial). |
| `omitidos` | **ELIMINAR** | Tabla mono-campo huérfana sin propósito de dominio claro. Si se requiere excluir un cliente o empleado de alertas, se resuelve como un atributo booleano o preferencia en su entidad respectiva. |
| `descuentos` | **ELIMINAR (Integrar)** | Eliminada como tabla suelta (causaba triple fuente de verdad). El descuento se normaliza directamente en la línea de ítem (`orden_items`: `descuento_porcentaje`, `descuento_monto`) y el total acumulado en la cabecera (`ordenes`). |
| `factura_fotos` | **FUSIONAR / MOVER** | Se unifica junto con `servicio_proceso_fotos` en una sola tabla polimórfica **`archivos_adjuntos`** (`adjuntable_type`, `adjuntable_id`) con aislamiento por `tenant_id`. |
| `servicio_proceso_fotos` | **FUSIONAR / MOVER** | Fusionada en **`archivos_adjuntos`** (soporta fotos de ingreso/egreso del vehículo, comprobantes de facturas de compra/venta y recibos de gastos). |
| `servicios_proceso` | **MODIFICAR / INTEGRAR** | Evoluciona a **`ordenes_trabajo`** (para la gestión operativa de taller: bahía, kilometraje de ingreso, técnico asignado, diagnóstico) vinculada o integrada a **`ordenes`** (documento comercial/financiero de cargos). |
| `ventas` | **REDISEÑAR A `ordenes`** | Se convierte en **`ordenes`** (Operaciones Comerciales). Unifica tanto *Ventas de Mostrador*, *Servicios Rápidos en Caja* como los cargos generados por una *Orden de Trabajo de Taller*. Permite estado `acumulado_cuenta` para liquidación diferida. |
| `detalle_ventas` | **REDISEÑAR A `orden_items`** | Pasa a **`orden_items`**. Elimina las columnas basura (`caja_id`, `deleted_by`). Incorpora **costo histórico congelado** (`costo_unitario_historico`), **tasa de IVA** (`tasa_iva`) y referencia al catálogo unificado o polimórfico (Producto vs. Servicio). |
| `productos` | **DIVIDIR / ESPECIALIZAR** | Se separa el inventario físico de la mano de obra: **`productos`** (cubiertas con medidas `ancho/perfil/aro`, accesorios, con control de stock y costo promedio/último) y **`catalogo_servicios`** (alineación, balanceo, parches, rotación, sin stock físico y con costo operativo de referencia). |
| `categorias` | **MANTENER Y MEJORAR** | Se mantiene como **`categorias`**, corrigiendo `tenant_id NOT NULL` e índice compuesto `UNIQUE (tenant_id, nombre, tipo)`. |
| `marcas` | **MANTENER Y MEJORAR** | Se mantiene como **`marcas`** (para cubiertas, repuestos y vehículos), con `UNIQUE (tenant_id, nombre)`. |
| `distribuidores` | **MODIFICAR** | Pasa a **`proveedores`**. Se corrige `celular` de `integer` a `varchar(30)` y el índice único pasa a ser por inquilino: `UNIQUE (tenant_id, ruc)`. |
| `vendedores_dist` | **MODIFICAR** | Pasa a **`proveedor_contactos`** con FK `ON DELETE CASCADE` hacia `proveedores`. |
| `vehiculos` | **MODIFICAR** | Se elimina `mecanico_id` fijo (el mecánico pertenece a la orden de trabajo, no al vehículo de por vida). El kilometraje se guarda históricamente en cada visita (`ordenes_trabajo.kilometraje_ingreso`), manteniendo en `vehiculos` el `kilometraje_actual` como referencia rápida. |
| `facturas` | **REDISEÑAR** | Se rediseña para soportar **Facturación Agrupada / Consolidada**. Una factura puede liquidar **1 o N `ordenes`** (vía tabla puente **`factura_ordenes`**) o subconjunto de cargos pendientes del cliente, guardando desglose de IVA (10%, 5%, Exenta). |
| `planes_cuotas` | **MODIFICAR / REEMPLAZAR** | Se integra en el motor de **Cuentas Corrientes y Acuerdos de Pago** (`planes_pago` y `cuotas`), vinculado al saldo del cliente o a una factura consolidada. |
| `cuotas` | **MODIFICAR** | Se añade vínculo relacional con los cobros reales mediante **`pago_imputaciones`**, permitiendo saber exactamente qué recibo de caja pagó total o parcialmente cada cuota. |
| `cajas` | **MODIFICAR** | Pasa a **`sesiones_caja`** (y se agrega catálogo de **`cajas`** físicas/puntos de cobro). Se añade índice único parcial para garantizar solo 1 sesión `abierta` por cajero/caja. |
| `pagos` | **REDISEÑAR A `cobros`** | Pasa a **`cobros`** (cabecera del recibo de ingreso) + **`cobro_metodos`** (permite pago mixto: mitad efectivo, mitad transferencia/POS) + **`cobro_imputaciones`** (qué órdenes, facturas o cuotas está cancelando ese cobro). |
| `movimiento_cajas` | **MODIFICAR** | Pasa a **`movimientos_caja`**. Se elimina la doble FK confusa (`venta_id` / `venta_anulado`). Todo cobro, gasto pagado por caja o retiro/aporte genera un asiento inmutable vinculado a `sesion_caja_id`. |
| `pago_salarios` | **MODIFICAR** | Pasa a **`liquidaciones_salarios`** vinculado a `empleados`, añadiendo `periodo_mes`, `periodo_anio`, `tipo` (sueldo, adelanto, comisión por servicio, bono) y vínculo opcional a `movimientos_caja` o `gastos_operativos`. |
| `auditorias` | **MODIFICAR** | Cambia `json` por `jsonb` con índice GIN e índice compuesto en `(tenant_id, created_at DESC)`. Se elimina `updated_at` (tabla estrictamente *append-only*). |
| `configuraciones` | **MODIFICAR** | Cambia `valor` de `integer` a `jsonb` para permitir configuraciones ricas (datos de timbrado vigente, pie de ticket, tasas por defecto) con `UNIQUE (tenant_id, clave)`. |
| `notificaciones` | **MODIFICAR** | Se alinea o reemplaza con la estructura estándar de Laravel (`notifications` con UUID y `data jsonb`) más índice en `(notifiable_type, notifiable_id, read_at)`. |
| *(Nuevas Tablas)* | **AGREGAR** | **`tenants`**, **`empleados`**, **`clientes`**, **`catalogo_servicios`**, **`compras`** y **`compra_items`** (ingreso de stock de cubiertas y actualización de costo), **`movimientos_stock`** (kardex), **`gastos_operativos`** y **`categorias_gasto`** (para el reporte de utilidad real), **`factura_ordenes`** y **`cobro_imputaciones`**. |

---

## 1. Nuevo Modelo Entidad-Relación (PostgreSQL Normalizado)

### 1.1 Convenciones Globales de PostgreSQL en v2
* **Claves Primarias:** `bigint GENERATED ALWAYS AS IDENTITY` para máximo rendimiento en joins e índices B-Tree, acompañado de `ulid` o `uuid` público cuando se exponga en URLs públicas.
* **Tipos Monetarios:** `numeric(14, 2)` en todo el sistema. Aunque en Paraguay el Guaraní (PYG) suele operar sin centavos en mostrador, `numeric(14, 2)` previene errores de redondeo en cálculos de **IVA incluido (división por 1.10 o 21)**, costos unitarios promedio ponderados y eventuales compras a proveedores en USD.
* **Fechas y Tiempos:** `timestamptz` (`timestamp(0) with time zone`) para trazabilidad exacta de aperturas de caja, cobros y auditoría.
* **Multi-Tenancy:** Toda tabla de dominio incluye `tenant_id bigint NOT NULL REFERENCES tenants(id) ON DELETE CASCADE`, y **toda restricción `UNIQUE` de negocio es compuesta con `tenant_id`**.

---

### 1.2Diagrama Arquitectónico de Entidades Principales (Mermaid)

```mermaid
erDiagram
    TENANTS ||--o{ USERS : "tiene accesos"
    TENANTS ||--o{ EMPLEADOS : "emplea"
    TENANTS ||--o{ CLIENTES : "cartera"
    TENANTS ||--o{ PRODUCTOS : "inventario"
    TENANTS ||--o{ CATALOGO_SERVICIOS : "servicios taller"

    CLIENTES ||--o{ VEHICULOS : "posee"
    CLIENTES ||--o{ ORDENES : "consume / acumula"
    CLIENTES ||--o{ FACTURAS : "se le factura"
    CLIENTES ||--o{ COBROS : "abona"

    VEHICULOS ||--o{ ORDENES_TRABAJO : "ingresa al taller"
    ORDENES ||--o| ORDENES_TRABAJO : "detalle técnico"
    ORDENES ||--|{ ORDEN_ITEMS : "contiene cargos"

    PRODUCTOS ||--o{ ORDEN_ITEMS : "item_type = producto"
    CATALOGO_SERVICIOS ||--o{ ORDEN_ITEMS : "item_type = servicio"

    ORDENES }o--o{ FACTURAS : "factura_ordenes (N:M)"
    COBROS ||--|{ COBRO_METODOS : "efectivo/POS/transf"
    COBROS ||--|{ COBRO_IMPUTACIONES : "cancela ordenes/facturas"
    ORDENES ||--o{ COBRO_IMPUTACIONES : "es saldada por"
    FACTURAS ||--o{ COBRO_IMPUTACIONES : "es saldada por"

    SESIONES_CAJA ||--o{ COBROS : "recauda"
    SESIONES_CAJA ||--o{ MOVIMIENTOS_CAJA : "libro mayor efectivo"
    SESIONES_CAJA ||--o{ GASTOS_OPERATIVOS : "paga gastos"
```

---

### 1.3 Catálogo Detallado de Tablas (DDL Conceptual)

#### A. Núcleo de Organización, Identidad y Actores

1. **`tenants`** (Empresas / Talleres)
   - `id`: `bigint PK`
   - `nombre_comercial`: `varchar(150) NOT NULL`
   - `razon_social`: `varchar(150)`
   - `ruc`: `varchar(30) NOT NULL UNIQUE`
   - `telefono`: `varchar(30)`
   - `direccion`: `text`
   - `configuracion`: `jsonb NOT NULL DEFAULT '{}'` *(timbrado actual, IVA por defecto, moneda, logo)*
   - `activo`: `boolean NOT NULL DEFAULT true`
   - `created_at`, `updated_at`: `timestamptz`

2. **`users`** (Cuentas de Autenticación al Sistema)
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `name`: `varchar(120) NOT NULL`
   - `email`: `varchar(150) NOT NULL`
   - `password`: `varchar(255) NOT NULL`
   - `rol`: `varchar(40) NOT NULL` *(`admin`, `cajero`, `jefe_taller`, `vendedor`, `lectura`)*
   - `activo`: `boolean NOT NULL DEFAULT true`
   - `ultimo_acceso_at`: `timestamptz`
   - `remember_token`: `varchar(100)`
   - `created_at`, `updated_at`: `timestamptz`
   - **Índices:** `UNIQUE (tenant_id, email)`

3. **`empleados`** (Mecánicos, Alineadores, Gomeros, Cajeros, Administrativos)
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `user_id`: `bigint NULL FK -> users.id ON DELETE SET NULL` *(un gomero puede no tener usuario de login)*
   - `nombre_completo`: `varchar(150) NOT NULL`
   - `documento_ci`: `varchar(30) NOT NULL`
   - `telefono`: `varchar(30)`
   - `cargo`: `varchar(50) NOT NULL` *(`alineador`, `gomero`, `cajero`, `vendedor`, `administrativo`)*
   - `modalidad_pago`: `varchar(30) NOT NULL DEFAULT 'mensual'` *(`mensual`, `jornal`, `comision`)*
   - `salario_base`: `numeric(14, 2) NOT NULL DEFAULT 0`
   - `porcentaje_comision`: `numeric(5, 2) NOT NULL DEFAULT 0`
   - `fecha_ingreso`: `date`
   - `activo`: `boolean NOT NULL DEFAULT true`
   - `created_at`, `updated_at`: `timestamptz`
   - **Índices:** `UNIQUE (tenant_id, documento_ci)`

4. **`clientes`** (Clientes Particulares y Flotas Corporativas)
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `nombre_razon_social`: `varchar(180) NOT NULL`
   - `ruc_ci`: `varchar(30)`
   - `telefono`: `varchar(30)`
   - `email`: `varchar(150)`
   - `direccion`: `text`
   - `permite_cuenta_corriente`: `boolean NOT NULL DEFAULT true`
   - `limite_credito`: `numeric(14, 2) NOT NULL DEFAULT 0` *(0 = sin límite o según regla)*
   - `saldo_pendiente_cache`: `numeric(14, 2) NOT NULL DEFAULT 0` *(mantenido transaccionalmente para lectura rápida, reconciliable con `ordenes`)*
   - `notas`: `text`
   - `activo`: `boolean NOT NULL DEFAULT true`
   - `created_at`, `updated_at`, `deleted_at`: `timestamptz`
   - **Índices:** `UNIQUE (tenant_id, ruc_ci) WHERE ruc_ci IS NOT NULL`, `INDEX (tenant_id, nombre_razon_social)`

5. **`vehiculos`** (Parque Automotor de Clientes)
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `cliente_id`: `bigint NOT NULL FK -> clientes.id ON DELETE RESTRICT`
   - `marca_id`: `bigint NULL FK -> marcas.id ON DELETE SET NULL`
   - `patente`: `varchar(15) NOT NULL` *(Chapa normalizada en mayúsculas sin guiones)*
   - `modelo`: `varchar(100) NOT NULL`
   - `anio`: `smallint`
   - `color`: `varchar(40)`
   - `medida_cubierta_habitual`: `varchar(30)` *(ej. `205/55 R16` — muy útil para gomería)*
   - `kilometraje_actual`: `integer`
   - `observaciones`: `text`
   - `created_at`, `updated_at`: `timestamptz`
   - **Índices:** `UNIQUE (tenant_id, patente)`, `INDEX (tenant_id, cliente_id)`

---

#### B. Catálogo de Productos (Cubiertas/Accesorios), Servicios e Inventario

6. **`categorias`** y **`marcas`**
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `nombre`: `varchar(100) NOT NULL`
   - `tipo` *(en categorías)*: `varchar(30) NOT NULL DEFAULT 'producto'` *(`cubierta`, `accesorio`, `insumo_taller`, `servicio`)*
   - **Índices:** `UNIQUE (tenant_id, nombre)`

7. **`proveedores`** (antes `distribuidores`) y **`proveedor_contactos`** (antes `vendedores_dist`)
   - `proveedores`: `id`, `tenant_id`, `razon_social`, `ruc`, `telefono` (`varchar(30)`), `email`, `direccion`, `datos_bancarios` (`jsonb`), `created_at`, `updated_at`. `UNIQUE (tenant_id, ruc)`.
   - `proveedor_contactos`: `id`, `tenant_id`, `proveedor_id FK ON DELETE CASCADE`, `nombre`, `telefono` (`varchar(30)`), `email`, `cargo`.

8. **`productos`** (Artículos inventariables: Cubiertas, Cámaras, Válvulas, Tuercas, Accesorios)
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `categoria_id`: `bigint NULL FK -> categorias.id ON DELETE SET NULL`
   - `marca_id`: `bigint NULL FK -> marcas.id ON DELETE SET NULL`
   - `proveedor_habitual_id`: `bigint NULL FK -> proveedores.id ON DELETE SET NULL`
   - `codigo_sku`: `varchar(60)`
   - `nombre`: `varchar(180) NOT NULL`
   - `medida_cubierta`: `varchar(40)` *(ej. `195/65 R15`, `265/70 R16` — indexado para búsqueda rápida en gomería)*
   - `especificaciones`: `jsonb` *(`{"ancho": 195, "perfil": 65, "aro": 15, "indice_carga": "91", "indice_velocidad": "H"}`)*
   - `costo_unitario_actual`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Costo promedio ponderado o último costo de compra)*
   - `precio_venta_sugerido`: `numeric(14, 2) NOT NULL`
   - `tasa_iva`: `smallint NOT NULL DEFAULT 10` *(Valores: `10`, `5`, `0`)*
   - `stock_actual`: `numeric(12, 2) NOT NULL DEFAULT 0`
   - `stock_minimo`: `numeric(12, 2) NOT NULL DEFAULT 0`
   - `activo`: `boolean NOT NULL DEFAULT true`
   - `created_at`, `updated_at`, `deleted_at`: `timestamptz`
   - **Índices:** `UNIQUE (tenant_id, codigo_sku) WHERE codigo_sku IS NOT NULL`, `INDEX (tenant_id, medida_cubierta)`, `INDEX (tenant_id, categoria_id, marca_id)`

9. **`catalogo_servicios`** (Mano de Obra: Alineación, Balanceo, Rotación, Parche, Vulcanizado, Montaje)
   - `id`: `bigint PK`
   - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
   - `categoria_id`: `bigint NULL FK -> categorias.id ON DELETE SET NULL`
   - `codigo`: `varchar(40)`
   - `nombre`: `varchar(150) NOT NULL`
   - `descripcion`: `text`
   - `precio_base`: `numeric(14, 2) NOT NULL`
   - `costo_operativo_estimado`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Costo de insumos menores como plomos/parches o costo hora-hombre, usado si se desea medir margen de servicios)*
   - `tasa_iva`: `smallint NOT NULL DEFAULT 10` *(`10`, `5`, `0`)*
   - `duracion_estimada_min`: `smallint`
   - `activo`: `boolean NOT NULL DEFAULT true`
   - `created_at`, `updated_at`: `timestamptz`
   - **Índices:** `UNIQUE (tenant_id, codigo) WHERE codigo IS NOT NULL`, `UNIQUE (tenant_id, nombre)`

10. **`compras`** y **`compra_items`** (Abastecimiento de Stock y Costos Reales)
    - `compras`: `id`, `tenant_id`, `proveedor_id`, `nro_factura_compra`, `fecha_compra`, `condicion_compra` (`contado`, `credito`), `subtotal_neto`, `monto_iva`, `total`, `estado` (`registrada`, `anulada`), `created_by`, `created_at`.
    - `compra_items`: `id`, `compra_id FK ON DELETE CASCADE`, `producto_id FK`, `cantidad`, `costo_unitario_compra`, `tasa_iva`, `subtotal`.

11. **`movimientos_stock`** (Kardex Inmutable de Inventario)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `producto_id`: `bigint NOT NULL FK -> productos.id ON DELETE RESTRICT`
    - `tipo`: `varchar(30) NOT NULL` *(`compra`, `venta`, `anulacion_venta`, `ajuste_positivo`, `ajuste_negativo`, `consumo_interno`)*
    - `cantidad`: `numeric(12, 2) NOT NULL` *(positivo o negativo)*
    - `stock_resultante`: `numeric(12, 2) NOT NULL`
    - `costo_unitario_momento`: `numeric(14, 2) NOT NULL`
    - `origen_type`: `varchar(60)` *(ej. `orden`, `compra`, `ajuste`)*
    - `origen_id`: `bigint`
    - `motivo`: `varchar(255)`
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `created_at`: `timestamptz NOT NULL`

---

#### C. Operaciones Comerciales, Taller y Cuentas Corrientes (El Corazón del Negocio)

12. **`ordenes`** (Documento Unificado de Consumo: Venta de Mostrador, Orden de Taller o Servicio Rápido en Caja)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `numero_orden`: `varchar(30) NOT NULL` *(Secuencial por tenant, ej. `OP-2026-000145`)*
    - `cliente_id`: `bigint NOT NULL FK -> clientes.id ON DELETE RESTRICT` *(Para clientes ocasionales sin datos se usa el registro "Cliente Ocasional / Consumidor Final" del tenant)*
    - `vehiculo_id`: `bigint NULL FK -> vehiculos.id ON DELETE SET NULL`
    - `vendedor_id`: `bigint NULL FK -> empleados.id ON DELETE SET NULL`
    - `origen`: `varchar(30) NOT NULL` *(`taller`, `mostrador`, `caja_rapida`)*
    - `fecha_emision`: `timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP`
    - **Estados Operativo, Financiero y de Facturación (Desacoplados para máxima claridad):**
      - `estado_operativo`: `varchar(30) NOT NULL DEFAULT 'completada'` *(`en_proceso`, `finalizada_taller`, `completada`, `anulada`)*
      - `estado_pago`: `varchar(30) NOT NULL DEFAULT 'pendiente'` *(`pendiente`, `acumulado_cuenta`, `parcial`, `pagado`, `anulado`)*
      - `estado_facturacion`: `varchar(30) NOT NULL DEFAULT 'no_facturado'` *(`no_facturado`, `facturado_parcial`, `facturado_total`)*
    - **Totales Monetarios e Impuestos:**
      - `subtotal_bruto`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `descuento_total`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `total_gravado_10`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Base imponible sin IVA al 10%)*
      - `total_iva_10`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Liquidación IVA 10%)*
      - `total_gravado_5`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Base imponible sin IVA al 5%)*
      - `total_iva_5`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Liquidación IVA 5%)*
      - `total_exento`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `total_neto_sin_iva`: `numeric(14, 2) NOT NULL DEFAULT 0` *(`gravado_10 + gravado_5 + exento`)*
      - `total_general`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Monto final a cobrar con IVA incluido)*
      - `costo_total_historico`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Suma de costos históricos de los ítems para cálculo instantáneo de utilidad)*
      - `monto_pagado`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `saldo_pendiente`: `numeric(14, 2) NOT NULL DEFAULT 0` *(`total_general - monto_pagado`)*
    - `observaciones`: `text`
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `anulacion_motivo`: `text`
    - `anulado_by`: `bigint NULL FK -> users.id`
    - `anulado_at`: `timestamptz`
    - `created_at`, `updated_at`: `timestamptz`
    - **Índices:** `UNIQUE (tenant_id, numero_orden)`

13. **`ordenes_trabajo`** (Extensión 1:1 con `ordenes` para metadatos exclusivos de Taller)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `orden_id`: `bigint NOT NULL UNIQUE FK -> ordenes.id ON DELETE CASCADE`
    - `vehiculo_id`: `bigint NOT NULL FK -> vehiculos.id ON DELETE RESTRICT`
    - `tecnico_principal_id`: `bigint NULL FK -> empleados.id ON DELETE SET NULL`
    - `kilometraje_ingreso`: `integer`
    - `proximo_servicio_km`: `integer`
    - `proximo_servicio_fecha`: `date`
    - `diagnostico_ingreso`: `text`
    - `trabajo_realizado`: `text`
    - `valores_alineacion`: `jsonb` *(Opcional: `{"convergencia_del": "...", "camber": "..."}`)*
    - `fecha_ingreso`: `timestamptz NOT NULL`
    - `fecha_finalizacion`: `timestamptz` *(Momento en que pasa a bandeja de Caja)*
    - `created_at`, `updated_at`: `timestamptz`

14. **`orden_items`** (Líneas de Productos y Servicios Unificadas)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `orden_id`: `bigint NOT NULL FK -> ordenes.id ON DELETE CASCADE`
    - `tipo_item`: `varchar(20) NOT NULL` *(`producto`, `servicio`)*
    - `producto_id`: `bigint NULL FK -> productos.id ON DELETE RESTRICT`
    - `catalogo_servicio_id`: `bigint NULL FK -> catalogo_servicios.id ON DELETE RESTRICT`
    - `tecnico_ejecutor_id`: `bigint NULL FK -> empleados.id ON DELETE SET NULL` *(Permite saber qué gomero/alineador hizo este servicio específico para comisiones)*
    - `descripcion_historica`: `varchar(200) NOT NULL` *(Nombre del producto/servicio congelado al momento de la venta)*
    - `cantidad`: `numeric(12, 2) NOT NULL`
    - **Precios, Costos Históricos e Impuestos (Congelados al momento de la transacción):**
      - `precio_unitario_con_iva`: `numeric(14, 2) NOT NULL`
      - `descuento_monto`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `precio_final_unitario`: `numeric(14, 2) NOT NULL`
      - `costo_unitario_historico`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Copiado de `productos.costo_unitario_actual` o `catalogo_servicios.costo_operativo_estimado` al guardar)*
      - `tasa_iva`: `smallint NOT NULL DEFAULT 10` *(`10`, `5`, `0`)*
      - `subtotal_bruto`: `numeric(14, 2) NOT NULL` *(`cantidad * precio_final_unitario`)*
      - `subtotal_iva`: `numeric(14, 2) NOT NULL` *(Si tasa=10: `ROUND(subtotal_bruto / 11, 2)`; si tasa=5: `ROUND(subtotal_bruto / 21, 2)`)*
      - `subtotal_neto_sin_iva`: `numeric(14, 2) NOT NULL` *(`subtotal_bruto - subtotal_iva`)*
      - `costo_total_historico`: `numeric(14, 2) NOT NULL` *(`cantidad * costo_unitario_historico`)*
      - `utilidad_bruta_con_iva`: `numeric(14, 2) NOT NULL` *(`subtotal_bruto - costo_total_historico`)*
      - `utilidad_bruta_sin_iva`: `numeric(14, 2) NOT NULL` *(`subtotal_neto_sin_iva - costo_total_historico`)*
    - `created_at`, `updated_at`: `timestamptz`
    - **Restricción CHECK PostgreSQL:**
      ```sql
      CONSTRAINT chk_orden_items_origen CHECK (
          (tipo_item = 'producto' AND producto_id IS NOT NULL AND catalogo_servicio_id IS NULL) OR
          (tipo_item = 'servicio' AND catalogo_servicio_id IS NOT NULL AND producto_id IS NULL)
      )
      ```

---

#### D. Facturación Tradicional y Consolidación de Cuentas

15. **`facturas`** (Comprobantes Fiscales Tradicionales Impresos / Preimpresos)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `cliente_id`: `bigint NOT NULL FK -> clientes.id ON DELETE RESTRICT`
    - `timbrado`: `varchar(20) NOT NULL`
    - `establecimiento`: `char(3) NOT NULL` *(ej. `001`)*
    - `punto_expedicion`: `char(3) NOT NULL` *(ej. `001`)*
    - `numero_factura`: `char(7) NOT NULL` *(ej. `0004512`)*
    - `nro_completo`: `varchar(20) GENERATED ALWAYS AS (establecimiento || '-' || punto_expedicion || '-' || numero_factura) STORED`
    - `fecha_emision`: `date NOT NULL`
    - `condicion_venta`: `varchar(20) NOT NULL DEFAULT 'contado'` *(`contado`, `credito`)*
    - `razon_social_impresa`: `varchar(180) NOT NULL`
    - `ruc_ci_impreso`: `varchar(30) NOT NULL`
    - `total_gravado_10`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `total_iva_10`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `total_gravado_5`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `total_iva_5`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `total_exento`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `total_iva`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `total_factura`: `numeric(14, 2) NOT NULL`
    - `estado`: `varchar(20) NOT NULL DEFAULT 'emitida'` *(`emitida`, `anulada`)*
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `created_at`, `updated_at`: `timestamptz`
    - **Índices:** `UNIQUE (tenant_id, timbrado, establecimiento, punto_expedicion, numero_factura)`

16. **`factura_ordenes`** (Tabla Pivote de Consolidación: 1 Factura $\leftrightarrow$ N Órdenes Acumuladas)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `factura_id`: `bigint NOT NULL FK -> facturas.id ON DELETE CASCADE`
    - `orden_id`: `bigint NOT NULL FK -> ordenes.id ON DELETE RESTRICT`
    - `monto_facturado`: `numeric(14, 2) NOT NULL`
    - `created_at`: `timestamptz NOT NULL`
    - **Índices:** `UNIQUE (factura_id, orden_id)`, `INDEX (orden_id)`

17. **`factura_items`** (Líneas impresas en el comprobante físico)
    - `id`: `bigint PK`
    - `factura_id`: `bigint NOT NULL FK -> facturas.id ON DELETE CASCADE`
    - `orden_item_id`: `bigint NULL FK -> orden_items.id ON DELETE SET NULL`
    - `descripcion`: `varchar(200) NOT NULL`
    - `cantidad`: `numeric(12, 2) NOT NULL`
    - `precio_unitario`: `numeric(14, 2) NOT NULL`
    - `tasa_iva`: `smallint NOT NULL`
    - `monto_exento`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `monto_gravado_5`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `monto_gravado_10`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `subtotal`: `numeric(14, 2) NOT NULL`

---

#### E. Caja, Cobros e Imputaciones Financieras

18. **`cajas`** y **`sesiones_caja`**
    - `cajas`: `id`, `tenant_id`, `nombre` *(ej. "Caja Principal Mostrador")*, `activa`.
    - `sesiones_caja`:
      - `id`: `bigint PK`
      - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
      - `caja_id`: `bigint NOT NULL FK -> cajas.id ON DELETE RESTRICT`
      - `cajero_user_id`: `bigint NOT NULL FK -> users.id ON DELETE RESTRICT`
      - `fecha_apertura`: `timestamptz NOT NULL`
      - `fecha_cierre`: `timestamptz NULL`
      - `monto_apertura_efectivo`: `numeric(14, 2) NOT NULL`
      - `total_ingresos_efectivo`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `total_ingresos_otros`: `numeric(14, 2) NOT NULL DEFAULT 0` *(Transferencias, POS, QR, Cheques)*
      - `total_egresos_efectivo`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `saldo_esperado_efectivo`: `numeric(14, 2) NOT NULL DEFAULT 0`
      - `saldo_declarado_cierre`: `numeric(14, 2) NULL`
      - `diferencia_arqueo`: `numeric(14, 2) NULL`
      - `estado`: `varchar(20) NOT NULL DEFAULT 'abierta'` *(`abierta`, `cerrada`)*
      - `observaciones`: `text`
      - `created_at`, `updated_at`: `timestamptz`

19. **`cobros`** (Recibos de Ingreso / Cobranza en Caja)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `sesion_caja_id`: `bigint NOT NULL FK -> sesiones_caja.id ON DELETE RESTRICT`
    - `cliente_id`: `bigint NOT NULL FK -> clientes.id ON DELETE RESTRICT`
    - `numero_recibo`: `varchar(30) NOT NULL`
    - `fecha_cobro`: `timestamptz NOT NULL DEFAULT CURRENT_TIMESTAMP`
    - `monto_total_cobrado`: `numeric(14, 2) NOT NULL`
    - `estado`: `varchar(20) NOT NULL DEFAULT 'confirmado'` *(`confirmado`, `anulado`)*
    - `observaciones`: `text`
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `created_at`, `updated_at`: `timestamptz`
    - **Índices:** `UNIQUE (tenant_id, numero_recibo)`

20. **`cobro_metodos`** (Desglose por Medio de Pago de un Cobro)
    - `id`: `bigint PK`
    - `cobro_id`: `bigint NOT NULL FK -> cobros.id ON DELETE CASCADE`
    - `metodo_pago`: `varchar(30) NOT NULL` *(`efectivo`, `transferencia`, `pos_debito`, `pos_credito`, `qr`, `cheque`)*
    - `monto`: `numeric(14, 2) NOT NULL`
    - `referencia_comprobante`: `varchar(100)` *(Nro. de boleta POS o transferencia)*

21. **`cobro_imputaciones`** (Pivote Financiero: Qué deuda cancela cada cobro)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `cobro_id`: `bigint NOT NULL FK -> cobros.id ON DELETE CASCADE`
    - `orden_id`: `bigint NOT NULL FK -> ordenes.id ON DELETE RESTRICT`
    - `factura_id`: `bigint NULL FK -> facturas.id ON DELETE SET NULL`
    - `monto_imputado`: `numeric(14, 2) NOT NULL`
    - `created_at`: `timestamptz NOT NULL`

22. **`movimientos_caja`** (Libro Mayor de Flujo de Caja por Sesión)
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `sesion_caja_id`: `bigint NOT NULL FK -> sesiones_caja.id ON DELETE RESTRICT`
    - `tipo`: `varchar(20) NOT NULL` *(`ingreso`, `egreso`)*
    - `categoria_movimiento`: `varchar(40) NOT NULL` *(`cobro_orden`, `gasto_menor`, `pago_salario`, `aporte_apertura`, `retiro_arqueo`, `reverso_anulacion`)*
    - `metodo_pago`: `varchar(30) NOT NULL`
    - `monto`: `numeric(14, 2) NOT NULL`
    - `concepto`: `varchar(255) NOT NULL`
    - `origen_type`: `varchar(60)` *(`cobro`, `gasto_operativo`, `liquidacion_salario`)*
    - `origen_id`: `bigint`
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `created_at`: `timestamptz NOT NULL`

---

#### F. Finanzas, Gastos Operativos y Sueldos (Para Utilidad Real)

23. **`categorias_gasto`**
    - `id`, `tenant_id`, `nombre` *(ej. Alquiler, ANDE/Energía, Insumos de Gomería, Mantenimiento Máquinas, Impuestos, Viáticos)*, `es_fijo` (`boolean`).

24. **`gastos_operativos`**
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `categoria_gasto_id`: `bigint NOT NULL FK -> categorias_gasto.id ON DELETE RESTRICT`
    - `proveedor_id`: `bigint NULL FK -> proveedores.id ON DELETE SET NULL`
    - `sesion_caja_id`: `bigint NULL FK -> sesiones_caja.id ON DELETE RESTRICT` *(Si fue pagado con efectivo de caja chica/mostrador)*
    - `fecha_gasto`: `date NOT NULL`
    - `nro_comprobante`: `varchar(50)`
    - `descripcion`: `varchar(255) NOT NULL`
    - `tasa_iva`: `smallint NOT NULL DEFAULT 10` *(`10`, `5`, `0`)*
    - `monto_total`: `numeric(14, 2) NOT NULL`
    - `monto_iva_credito`: `numeric(14, 2) NOT NULL DEFAULT 0`
    - `monto_neto_sin_iva`: `numeric(14, 2) NOT NULL`
    - `metodo_pago`: `varchar(30) NOT NULL`
    - `estado`: `varchar(20) NOT NULL DEFAULT 'registrado'` *(`registrado`, `anulado`)*
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `created_at`, `updated_at`: `timestamptz`

25. **`liquidaciones_salarios`**
    - `id`: `bigint PK`
    - `tenant_id`: `bigint NOT NULL FK -> tenants.id ON DELETE CASCADE`
    - `empleado_id`: `bigint NOT NULL FK -> empleados.id ON DELETE RESTRICT`
    - `sesion_caja_id`: `bigint NULL FK -> sesiones_caja.id ON DELETE RESTRICT`
    - `periodo_anio`: `smallint NOT NULL`
    - `periodo_mes`: `smallint NOT NULL`
    - `tipo`: `varchar(30) NOT NULL` *(`adelanto`, `sueldo_mensual`, `comision`, `aguinaldo`, `bono`)*
    - `fecha_pago`: `date NOT NULL`
    - `monto`: `numeric(14, 2) NOT NULL`
    - `metodo_pago`: `varchar(30) NOT NULL`
    - `observaciones`: `text`
    - `created_by`: `bigint NOT NULL FK -> users.id`
    - `created_at`, `updated_at`: `timestamptz`

26. **`auditorias`** y **`archivos_adjuntos`**
    - `auditorias`: `id`, `tenant_id`, `user_id`, `evento`, `auditable_type`, `auditable_id`, `valores_anteriores` (`jsonb`), `valores_nuevos` (`jsonb`), `ip_address`, `user_agent`, `created_at`.
    - `archivos_adjuntos`: `id`, `tenant_id`, `adjuntable_type`, `adjuntable_id`, `categoria_archivo` (`foto_ingreso`, `foto_trabajo`, `factura_escaneada`, `comprobante_gasto`), `ruta_storage`, `nombre_original`, `mime_type`, `peso_bytes`, `created_by`, `created_at`.

---

### 1.4 Resolución Detallada de los 3 Problemas Críticos de Modelado

#### Problema A: Convivencia de Productos y Servicios en una misma Orden/Factura/Cobro
En lugar de tener tablas aisladas que no pueden cobrarse juntas (como ocurría en v1 entre `servicios_proceso` y `ventas`), se implementa el patrón **Orden Comercial Unificada (`ordenes` + `orden_items`) con Polimorfismo Explícito Verificado (`CHECK constraint`)**:
* Cada línea en `orden_items` tiene `tipo_item IN ('producto', 'servicio')` y dos claves foráneas anulables (`producto_id` y `catalogo_servicio_id`) gobernadas por una restricción `CHECK` a nivel de PostgreSQL que exige que exactamente una de las dos esté presente.
* **Ventaja sobre polimorfismo laxo (`itemable_type`, `itemable_id`):** Mantiene **integridad referencial real con Foreign Keys nativas** de PostgreSQL, evita registros huérfanos y permite `JOIN` directos de alta velocidad en reportes.
* **Convergencia en Caja:**
  1. **Desde el Taller:** El mecánico/jefe de taller crea una Orden (`origen = 'taller'`) con su `ordenes_trabajo` asociada. Le carga 2 servicios (*Alineación*, *Balanceo*) y 2 productos (*2 Cubiertas 205/55 R16* + *2 Válvulas*). Al finalizar el trabajo, cambia a `estado_operativo = 'finalizada_taller'` y aparece instantáneamente en la pantalla de **Caja Pendiente**.
  2. **Al paso en Caja (Servicio Rápido):** Un cliente llega por un parche rápido. El cajero crea directamente en Caja una Orden (`origen = 'caja_rapida'`, `estado_operativo = 'completada'`) con el servicio *Parche* y la cobra en el mismo paso.
  3. **Mostrador:** El cliente compra 4 tuercas y un accesorio (`origen = 'mostrador'`).

#### Problema B: Esquema de Acumulación en Cuenta Corriente y Liquidación Agrupada
El ciclo de vida de un consumo separa estrictamente tres dimensiones en la tabla `ordenes`:
1. **`estado_operativo`**: `en_proceso` $\rightarrow$ `finalizada_taller` $\rightarrow$ `completada` | `anulada`.
2. **`estado_pago`**:
   - `pendiente`: Recién finalizada en taller, esperando que el cliente pase por caja.
   - `acumulado_cuenta`: El cliente tiene cuenta corriente habilitada y retira el vehículo firmando conformidad; la orden queda devengada en su cuenta corriente (`saldo_pendiente = total_general`).
   - `parcial`: Se realizó una entrega a cuenta mediante `cobro_imputaciones`, quedando `0 < saldo_pendiente < total_general`.
   - `pagado`: `saldo_pendiente = 0`.
3. **`estado_facturacion`**: `no_facturado` $\rightarrow$ `facturado_parcial` $\rightarrow$ `facturado_total`.

**¿Cómo funciona la Liquidación/Facturación Agrupada a fin de mes?**
* Un cliente corporativo (ej. una distribuidora con 5 camionetas) acumula durante el mes 8 órdenes (`estado_pago = 'acumulado_cuenta'`, `estado_facturacion = 'no_facturado'`).
* Al final del mes, en el módulo **Facturas & Cuentas por Cobrar**, el cajero selecciona las 8 órdenes pendientes del cliente:
  - **Consolidación en 1 Factura:** `ConsolidatePendingInvoiceAction` crea **1 registro en `facturas`**, vincula las 8 órdenes en `factura_ordenes`, copia/agrupa los `orden_items` en `factura_items` y marca las 8 órdenes como `estado_facturacion = 'facturado_total'`.
  - **Cobro Unificado:** Cuando el cliente abona el total (o parte), `ProcessCashRegisterPaymentAction` crea **1 `cobro`** y distribuye el pago en 8 filas de `cobro_imputaciones` (una por cada orden), dejando `saldo_pendiente = 0` y `estado_pago = 'pagado'` en todas ellas.

#### Problema C: Cálculo Exacto de Utilidad Real y Discriminación de IVA
Si el costo de una cubierta sube hoy de 350.000 Gs. a 400.000 Gs., los reportes del mes pasado **jamás deben alterarse**.
* En el instante en que se inserta un `orden_item`, se congela `costo_unitario_historico`:
  - Si es `producto`: toma `productos.costo_unitario_actual` vigente en ese segundo.
  - Si es `servicio`: toma `catalogo_servicios.costo_operativo_estimado` (o `0` si es mano de obra pura).
* **Fórmulas Financieras en PostgreSQL (Con IVA vs. Sin IVA):**
  - En Paraguay los precios al público incluyen IVA. Por cada `orden_item`:
    $$\text{IVA}_{10\%} = \text{ROUND}\left(\frac{\text{Subtotal Bruto}}{11}, 2\right), \quad \text{IVA}_{5\%} = \text{ROUND}\left(\frac{\text{Subtotal Bruto}}{21}, 2\right)$$
    $$\text{Ingreso Neto (Sin IVA)} = \text{Subtotal Bruto} - \text{Subtotal IVA}$$
  - **Utilidad Bruta Comercial (período $[t_1, t_2]$):**
    $$\text{Utilidad Bruta} = \sum \text{Ingresos (Con o Sin IVA)} - \sum \text{Costo Total Histórico de Ítems Vendidos (CMV)}$$
  - **Utilidad Neta Operativa Real (período $[t_1, t_2]$):**
    $$\text{Utilidad Neta Real} = \text{Utilidad Bruta} - \left( \sum \text{Gastos Operativos del Período} + \sum \text{Liquidaciones de Salarios del Período} \right)$$

---

## 2. Arquitectura de Dominio en Laravel 13 (Sin DTOs — Estilo Pragmático Laravel)

Siguiendo las convenciones oficiales de Laravel 13, las directrices de `AGENTS.md` (tipado estático con *array shapes* en PHPDoc, PHP 8.5) y las reglas de `laravel-best-practices`:
* **Se descartan por completo los DTOs:** La validación e integridad de entrada reside exclusivamente en los **`FormRequest`**, pasando a las capas de negocio arrays asociativos fuertemente documentados con *array shapes*.
* **Regla 70 / 30:**
  - **70% del sistema (CRUDs simples):** Directo en el Controlador (`Controller` $\rightarrow$ `Model::create($request->validated())`). Sin capas intermedias innecesarias para clientes, vehículos, categorías, marcas o proveedores.
  - **30% crítico (Transacciones complejas multitabla):** Encapsulado en **`Actions`** dedicadas (`app/Actions/...`).
* **`Services` puros:** Únicamente para cálculos matemáticos/financieros reutilizables y reportes agregados (`IvaCalculatorService`, `ProfitReportService`).
* **`Traits / Concerns` en Modelos:** Para comportamiento transversal reutilizable (`BelongsToTenant`, `Auditable`, `HasAttachments`).

---

### 2.1 Estructura Limpia de Carpetas (Estándar Laravel 13)

```text
app/
├── Actions/
│   ├── Caja/
│   │   ├── OpenCashSessionAction.php
│   │   ├── ProcessCashRegisterPaymentAction.php
│   │   └── CloseCashRegisterAction.php
│   ├── Facturacion/
│   │   ├── ConsolidatePendingInvoiceAction.php
│   │   └── CancelInvoiceAction.php
│   ├── Inventario/
│   │   ├── RecordStockPurchaseAction.php
│   │   ├── RecordStockMovementAction.php
│   │   └── AdjustProductStockAction.php
│   └── Taller/
│       ├── CreateWorkOrderAction.php
│       ├── CreateQuickServiceAction.php
│       ├── CompleteWorkOrderAction.php
│       └── CancelOrderAction.php
├── Enums/
│   ├── EstadoOperativoOrden.php       # Enums nativos en TitleCase (PHP 8.5)
│   ├── EstadoPagoOrden.php
│   ├── EstadoFacturacion.php
│   ├── MetodoPago.php
│   ├── TipoMovimientoStock.php
│   └── TasaIva.php
├── Http/
│   ├── Controllers/                  # CRUDs directos; operaciones complejas delegan en Actions
│   │   ├── CajaController.php
│   │   ├── ClienteController.php     # CRUD directo (FormRequest -> Model)
│   │   ├── FacturaController.php
│   │   ├── OrdenController.php
│   │   ├── ProductoController.php    # CRUD directo
│   │   └── ReporteController.php
│   ├── Middleware/
│   │   ├── EnsureTenantContext.php
│   │   └── EnsureActiveCashSession.php
│   └── Requests/                     # Reemplazan a los DTOs: validan y tipan la entrada
│       ├── Caja/
│       ├── Facturacion/
│       ├── Inventario/
│       └── Taller/
├── Models/
│   ├── Concerns/                     # Traits transversales para Eloquent
│   │   ├── BelongsToTenant.php       # Global scope y auto-asignación de tenant_id
│   │   ├── Auditable.php             # Observador automático a tabla auditorias (jsonb)
│   │   └── HasAttachments.php        # Relación polimórfica a archivos_adjuntos
│   ├── Cliente.php
│   ├── Cobro.php
│   ├── Factura.php
│   ├── Orden.php
│   ├── Producto.php
│   └── ...                           # Modelos limpios con tipos explícitos
├── Services/
│   ├── IvaCalculatorService.php      # Utilidad matemática sin estado (desglose 10%, 5%, Exenta)
│   └── ProfitReportService.php       # Construcción agregada de Utilidad Real (con/sin IVA)
└── Jobs/                             # Procesamiento en cola Redis (exportaciones pesadas, alertas)
```

---

### 2.2 Clases `Actions` Clave (Firmas con Array Shapes en PHPDoc)

Las operaciones complejas reciben arrays validados directamente desde los `FormRequest`, utilizando *array shape type definitions* de acuerdo con las directrices de `AGENTS.md`:

1. **`CreateWorkOrderAction`** (`app/Actions/Taller`)
   - Recibe datos del ingreso (`cliente_id`, `vehiculo_id`, `kilometraje_ingreso`, `diagnostico`, `items`). Crea la `Orden` (`origen = 'taller'`, `estado_operativo = 'en_proceso'`) y la `OrdenTrabajo` en una sola transacción.
2. **`CompleteWorkOrderAction`** (`app/Actions/Taller`)
   - Marca la orden de taller como `finalizada_taller`, descuenta stock físico de cubiertas/insumos llamando a `RecordStockMovementAction` y publica la orden en la bandeja de Caja.
3. **`CreateQuickServiceAction`** (`app/Actions/Taller`)
   - Para servicios rápidos al paso en mostrador/caja (parches, balanceos directos). Crea la `Orden` (`origen = 'caja_rapida'`, `estado_operativo = 'completada'`), inserta `orden_items`, descuenta stock de insumos y ejecuta opcionalmente el cobro inmediato.
4. **`AccumulateCustomerChargeAction`** (`app/Actions/Caja`)
   - Pasa la orden a `estado_pago = 'acumulado_cuenta'`, valida `permite_cuenta_corriente` y el límite de crédito del cliente, e incrementa `clientes.saldo_pendiente_cache`.
5. **`ConsolidatePendingInvoiceAction`** (`app/Actions/Facturacion`)
   - Recibe `cliente_id` y `list<int> $ordenIds`. Consolida en **1 Factura** tradicional los cargos pendientes del cliente, guarda la relación en `factura_ordenes`, calcula los subtotales gravados por tasa de IVA y pasa las órdenes a `facturado_total`.
6. **`ProcessCashRegisterPaymentAction`** (`app/Actions/Caja`)
   - Cobra 1 o N órdenes/facturas acumuladas: valida sesión de caja abierta, registra `Cobro`, desglose por medios de pago (`cobro_metodos`), crea las filas en `cobro_imputaciones`, actualiza saldos de las órdenes y asienta el movimiento en `movimientos_caja`.
7. **`RecordStockPurchaseAction`** (`app/Actions/Inventario`)
   - Registra compras de mercadería a distribuidores, incrementa stock y actualiza el costo unitario de reposición/promedio ponderado.
8. **`CloseCashRegisterAction`** (`app/Actions/Caja`)
   - Compara el saldo esperado contra el monto físico declarado por el cajero, registra la diferencia de arqueo y cierra la sesión de caja.

---

### 2.3 Ejemplo de Implementación Transaccional Limpia (Sin DTOs)

Demostración de cómo se implementa una `Action` crítica en PHP 8.5 / Laravel 13 sin clases DTO intermedias, usando *Constructor Promotion*, *Array Shapes* y control de concurrencia:

```php
namespace App\Actions\Caja;

use App\Models\Cliente;
use App\Models\Cobro;
use App\Models\MovimientoCaja;
use App\Models\Orden;
use App\Models\SesionCaja;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

final readonly class ProcessCashRegisterPaymentAction
{
    /**
     * Procesa el cobro unificado en caja e imputa a órdenes pendientes.
     *
     * @param int $tenantId
     * @param int $userId
     * @param array{
     *     sesion_caja_id: int,
     *     cliente_id: int,
     *     orden_ids: list<int>,
     *     metodos_pago: list<array{
     *         metodo: string,
     *         monto: float|int,
     *         referencia: ?string
     *     }>,
     *     observaciones?: ?string
     * } $data
     * @return Cobro
     */
    public function handle(int $tenantId, int $userId, array $data): Cobro
    {
        $lockKey = "tenant:{$tenantId}:payment_lock:client:{$data['cliente_id']}";

        // Lock atómico en Redis para evitar doble cobro por concurrencia
        return Cache::lock($lockKey, 10)->block(5, function () use ($tenantId, $userId, $data): Cobro {
            return DB::transaction(function () use ($tenantId, $userId, $data): Cobro {
                // 1. Validar y bloquear sesión de caja activa
                $sesion = SesionCaja::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($data['sesion_caja_id'])
                    ->where('estado', 'abierta')
                    ->lockForUpdate()
                    ->firstOrFail();

                // 2. Bloquear cliente
                $cliente = Cliente::query()
                    ->where('tenant_id', $tenantId)
                    ->whereKey($data['cliente_id'])
                    ->lockForUpdate()
                    ->firstOrFail();

                // 3. Bloquear órdenes en orden ascendente (evita deadlocks en PostgreSQL)
                $ordenes = Orden::query()
                    ->where('tenant_id', $tenantId)
                    ->whereIn('id', $data['orden_ids'])
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $montoTotalCobrado = array_sum(array_column($data['metodos_pago'], 'monto'));

                // 4. Crear cabecera de Cobro
                $cobro = Cobro::create([
                    'tenant_id' => $tenantId,
                    'sesion_caja_id' => $sesion->id,
                    'cliente_id' => $cliente->id,
                    'numero_recibo' => 'REC-' . str_pad((string) (Cobro::where('tenant_id', $tenantId)->count() + 1), 6, '0', STR_PAD_LEFT),
                    'fecha_cobro' => now(),
                    'monto_total_cobrado' => $montoTotalCobrado,
                    'estado' => 'confirmado',
                    'observaciones' => $data['observaciones'] ?? null,
                    'created_by' => $userId,
                ]);

                // 5. Registrar métodos de pago
                foreach ($data['metodos_pago'] as $metodo) {
                    $cobro->metodos()->create([
                        'metodo_pago' => $metodo['metodo'],
                        'monto' => $metodo['monto'],
                        'referencia_comprobante' => $metodo['referencia'] ?? null,
                    ]);
                }

                // 6. Imputar saldo a las órdenes (en orden cronológico)
                $montoRestante = $montoTotalCobrado;
                foreach ($ordenes as $orden) {
                    if ($montoRestante <= 0) {
                        break;
                    }

                    $aImputar = min($orden->saldo_pendiente, $montoRestante);

                    $cobro->imputaciones()->create([
                        'tenant_id' => $tenantId,
                        'orden_id' => $orden->id,
                        'monto_imputado' => $aImputar,
                    ]);

                    $orden->monto_pagado += $aImputar;
                    $orden->saldo_pendiente -= $aImputar;
                    $orden->estado_pago = $orden->saldo_pendiente <= 0 ? 'pagado' : 'parcial';
                    $orden->save();

                    $montoRestante -= $aImputar;
                }

                // 7. Actualizar saldo cacheado del cliente y libro mayor de caja
                $cliente->decrement('saldo_pendiente_cache', $montoTotalCobrado);

                MovimientoCaja::create([
                    'tenant_id' => $tenantId,
                    'sesion_caja_id' => $sesion->id,
                    'tipo' => 'ingreso',
                    'categoria_movimiento' => 'cobro_orden',
                    'metodo_pago' => count($data['metodos_pago']) === 1 ? $data['metodos_pago'][0]['metodo'] : 'mixto',
                    'monto' => $montoTotalCobrado,
                    'concepto' => "Cobro {$cobro->numero_recibo} - Cliente: {$cliente->nombre_razon_social}",
                    'origen_type' => 'cobro',
                    'origen_id' => $cobro->id,
                    'created_by' => $userId,
                ]);

                // 8. Invalida tags de caché únicamente después del COMMIT exitoso
                DB::afterCommit(function () use ($tenantId): void {
                    Cache::tags(["tenant:{$tenantId}:dashboard", "tenant:{$tenantId}:finanzas"])->flush();
                });

                return $cobro;
            });
        });
    }
}
```

---

## 3. Optimización con PostgreSQL y Redis

### 3.1 Estrategia de Indexación Avanzada en PostgreSQL

En lugar de índices simples indiscriminados, se diseñan **índices compuestos, parciales (`WHERE`) y cubrientes (`INCLUDE`)** adaptados a las consultas reales del taller y de los reportes financieros:

1. **Índice Parcial para Garantizar Única Caja Abierta por Cajero:**
   ```sql
   CREATE UNIQUE INDEX uq_sesion_caja_abierta_por_cajero
   ON sesiones_caja (tenant_id, cajero_user_id)
   WHERE estado = 'abierta';
   ```
   *Beneficio:* Hace físicamente imposible a nivel de motor de base de datos que un usuario abra dos sesiones de caja simultáneamente.

2. **Índice Parcial para Cuentas por Cobrar / Acumulados por Cliente:**
   ```sql
   CREATE INDEX idx_ordenes_pendientes_cliente
   ON ordenes (tenant_id, cliente_id, fecha_emision ASC)
   INCLUDE (numero_orden, total_general, saldo_pendiente, estado_facturacion)
   WHERE estado_pago IN ('pendiente', 'acumulado_cuenta', 'parcial')
     AND estado_operativo != 'anulada';
   ```
   *Beneficio:* Permite un *Index-Only Scan* ultrarrápido cuando el cajero abre el estado de cuenta de un cliente para liquidar o consolidar consumos acumulados, ignorando el 95% histórico de órdenes ya pagadas.

3. **Índice Parcial para la Bandeja de Taller $\rightarrow$ Caja:**
   ```sql
   CREATE INDEX idx_ordenes_bandeja_caja
   ON ordenes (tenant_id, fecha_emision DESC)
   WHERE estado_operativo = 'finalizada_taller' AND estado_pago = 'pendiente';
   ```
   *Beneficio:* Alimenta la pantalla de Caja en menos de 1 ms mostrando los vehículos cuyos trabajos recién terminaron en el taller.

4. **Índice Cubriente para el Reporte de Utilidad Real e IVA por Rango de Fechas:**
   ```sql
   CREATE INDEX idx_ordenes_reporte_utilidad
   ON ordenes (tenant_id, fecha_emision)
   INCLUDE (total_general, total_neto_sin_iva, total_iva_10, total_iva_5, costo_total_historico)
   WHERE estado_operativo = 'completada';
   ```
   *Beneficio:* El reporte de utilidad entre fechas (`WHERE tenant_id = ? AND fecha_emision BETWEEN ? AND ?`) suma ingresos con IVA, ingresos sin IVA y costos históricos directamente desde el índice (`Index-Only Scan`) sin tocar el heap de la tabla ni hacer `JOIN` con `orden_items`.

5. **Índice Compuesto para Ranking de Productos y Servicios Más Vendidos:**
   ```sql
   CREATE INDEX idx_orden_items_metricas
   ON orden_items (tenant_id, tipo_item, created_at)
   INCLUDE (producto_id, catalogo_servicio_id, cantidad, subtotal_bruto, utilidad_bruta_sin_iva);
   ```

6. **Índice para Gastos Operativos y Sueldos por Período:**
   ```sql
   CREATE INDEX idx_gastos_fecha ON gastos_operativos (tenant_id, fecha_gasto)
   INCLUDE (monto_total, monto_neto_sin_iva, monto_iva_credito)
   WHERE estado = 'registrado';
   ```

---

### 3.2 Arquitectura de Caché, Locks y Colas en Redis

El uso de **Redis** en Laravel 13 se estructura en cuatro capas:

| Caso de Uso en Redis | Primitiva de Laravel 13 | Estrategia de Clave / TTL / Invalidación |
| :--- | :--- | :--- |
| **1. KPIs del Dashboard** *(Ventas del día, órdenes en taller, cuentas por cobrar totales, alertas de stock bajo)* | `Cache::tags([...])->flexible()` | Clave: `tenant:{id}:dashboard:kpis:{fecha}`. Usa `Cache::flexible($key, [60, 300], ...)` (*Stale-While-Revalidate*) e invalidación inmediata vía `Cache::tags(["tenant:{id}:dashboard"])->flush()` dentro de `DB::afterCommit()`. |
| **2. Catálogos Frecuentes en POS/Taller** *(Lista de servicios de alineación/balanceo, marcas y medidas de cubiertas)* | `Cache::tags([...])->remember()` + `Cache::memo()` | Clave: `tenant:{id}:catalogo:servicios`. TTL de 24 h. Se invalida automáticamente al crear/editar un servicio o producto. `Cache::memo()` evita lecturas repetidas a Redis dentro del mismo request. |
| **3. Bloqueos Atómicos de Concurrencia** *(Cobros en caja, emisión de número de factura, cierre de caja)* | `Cache::lock()` | Claves efímeras (`10s` lease): `tenant:{id}:lock:timbrado:{timbrado}` y `tenant:{id}:lock:caja:{sesion_id}`. Garantiza seriabilidad sin bloquear conexiones de PostgreSQL innecesariamente. |
| **4. Colas Asíncronas y Trabajos Pesados** *(Laravel Horizon / Redis Queue)* | `ShouldQueue` + `ShouldBeUnique` | Jobs delegados a Redis: <br>• `GenerateFinancialReportExportJob` (exportación PDF/Excel de utilidad e IVA de períodos largos).<br>• `RecalculateCustomerBalanceJob` (reconciliación preventiva de `saldo_pendiente_cache`).<br>• `ProcessLowStockAlertsJob` (verifica `stock_actual <= stock_minimo` post-venta y emite notificación). |
