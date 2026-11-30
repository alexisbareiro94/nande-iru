# Plan de Desarrollo Modular — Sistema Ñande Irũ (v2.0)

> **Rubro:** Centro de Alineación, Balanceo, Gomería y Venta de Cubiertas/Accesorios  
> **Stack:** Laravel 13, Inertia.js + Vue 3, PostgreSQL, Redis  
> **Arquitectura:** Modular orientada a Actions, sin DTOs (FormRequests + PHPDoc Array Shapes), Model Concerns y Services puros.

---

## 1. Grafo de Dependencias Lógicas (DAG)

Para evitar el retrabajo, el desarrollo se organiza en **9 Fases estrictamente secuenciales**. Cada fase construye sobre la anterior y entrega un conjunto de funcionalidades testeable de punta a punta:

```mermaid
flowchart TD
    F0["Fase 0: Cimientos, Multi-Tenancy y Login"] --> F1["Fase 1: Catálogos Maestros (Marcas, Categorías, Proveedores)"]
    F1 --> F2["Fase 2: Inventario de Cubiertas y Catálogo de Servicios"]
    F1 --> F3["Fase 3: Clientes y Vehículos"]
    F2 & F3 --> F4["Fase 4: Taller y Órdenes de Trabajo (Core Operativo + Fotos)"]
    F4 --> F5["Fase 5: Módulo de Caja, Cobros y Movimientos Diarios"]
    F4 & F5 --> F6["Fase 6: Facturación Tradicional y Cuentas por Cobrar (Acumulados)"]
    F5 --> F7["Fase 7: Gastos Operativos y Liquidación de Sueldos"]
    F6 & F7 --> F8["Fase 8: Dashboard, Reportes de Utilidad Real (IVA) y Métricas"]
    F8 --> F9["Fase 9: Auditoría, Roles/Permisos y Exportaciones"]
```

---

## 2. Matriz de Cobertura de Modelos por Fase

| Fase | Módulo Funcional | Modelos Eloquent Implementados Cubiertos |
| :---: | :--- | :--- |
| **0** | Cimientos y Autenticación | `Tenant`, `User` |
| **1** | Catálogos Maestros | `Categoria`, `Marca`, `Proveedor`, `ProveedorContacto` |
| **2** | Inventario y Servicios | `Producto`, `CatalogoServicio`, `Compra`, `CompraItem`, `MovimientoStock` |
| **3** | Cartera y Flota | `Cliente`, `Vehiculo`, `Empleado` |
| **4** | Taller y Operaciones | `Orden`, `OrdenTrabajo`, `OrdenItem`, `ArchivoAdjunto` |
| **5** | Caja y Tesorería | `Caja`, `SesionCaja`, `Cobro`, `CobroMetodo`, `CobroImputacion`, `MovimientoCaja` |
| **6** | Cuentas Corrientes y Facturación | `Factura`, `FacturaOrden`, `FacturaItem` |
| **7** | Gastos y Sueldos | `CategoriaGasto`, `GastoOperativo`, `LiquidacionSalario` |
| **8** | Métricas y Utilidad | Consultas agregadas, `IvaCalculatorService`, `ProfitReportService`, Redis |
| **9** | Auditoría y Seguridad | `Auditoria`, Políticas de Autorización y Exportaciones |

---

## 3. Desglose Detallado Fase por Fase

---

### Fase 0: Cimientos, Multi-Tenancy y Autenticación
* **Objetivo:** Disponer del entorno funcional base: sesión atada al inquilino (`tenant_id`), login seguro, aislamiento automático y Layout maestro en Inertia.js + Vue 3.
* **Modelos involucrados:** `Tenant`, `User`.
* **Entregables técnicos:**
  1. **Seeder de arranque:** `DatabaseSeeder` que genera un `Tenant` inicial (empresa/taller) y un `User` administrador con contraseña segura.
  2. **Autenticación Inertia:** Pantalla de Login, Logout y recuperación de credenciales.
  3. **Middleware `EnsureTenantContext`:** Resuelve el inquilino activo e inyecta su contexto en la sesión y consultas.
  4. **Layout Base Vue 3:** Sidebar modular con navegación responsiva, topbar con identificación del taller/cajero y contenedor de alertas flash.
* **Hito de validación:** Iniciar sesión con el usuario admin, visualizar el dashboard en blanco y comprobar que el trait `BelongsToTenant` aísla las consultas por `tenant_id`.

---

### Fase 1: Catálogos Maestros y Proveedores
* **Objetivo:** Cargar la información estática fundamental requerida por el inventario, servicios y vehículos.
* **Modelos involucrados:** `Categoria`, `Marca`, `Proveedor`, `ProveedorContacto`.
* **Entregables técnicos:**
  1. **CRUD Categorías:** Gestión de familias tipificadas (`cubierta`, `accesorio`, `servicio`, `insumo_taller`).
  2. **CRUD Marcas:** Registro de fabricantes (Pirelli, Goodyear, Michelin, Bridgestone, etc.).
  3. **CRUD Proveedores:** Distribuidores mayoristas con RUC, teléfono (`varchar(30)`), datos bancarios (`jsonb`) y contactos comerciales vinculados.
  4. **Componentes Vue 3:** Tablas de listado con filtros reactivos, búsqueda en tiempo real y modales de creación/edición.
* **Hito de validación:** Registrar proveedores con RUC único por tenant y marcas sin colisiones.

---

### Fase 2: Inventario de Cubiertas, Stock y Catálogo de Servicios
* **Objetivo:** Gestionar el catálogo físico de mercaderías (cubiertas por medida, accesorios), la mano de obra del taller y el abastecimiento mediante compras.
* **Modelos involucrados:** `Producto`, `CatalogoServicio`, `Compra`, `CompraItem`, `MovimientoStock`.
* **Entregables técnicos:**
  1. **Catálogo de Servicios:** CRUD de mano de obra (Alineación, Balanceo, Rotación, Parche, Vulcanizado) con precio base, costo estimado y duración.
  2. **Catálogo de Productos:** Alta de cubiertas con medida indexada (`195/65 R15`), stock mínimo, costo actual y precio de venta al público.
  3. **Action `RecordStockPurchaseAction`:** Registro de facturas de compra a distribuidores que incrementa stock, calcula costo promedio/último y asienta la entrada en el kardex inmutable (`movimientos_stock`).
  4. **Kardex de Inventario:** Historial auditable de entradas, salidas y ajustes por producto.
* **Hito de validación:** Registrar la compra de 8 cubiertas a un proveedor, constatar el incremento de stock y la actualización del costo de reposición.

---

### Fase 3: Clientes, Vehículos y Empleados
* **Objetivo:** Administrar la cartera de clientes (particulares y flotas), el parque automotor atendido y el personal del taller.
* **Modelos involucrados:** `Cliente`, `Vehiculo`, `Empleado`.
* **Entregables técnicos:**
  1. **Clientes:** Gestión con flags de `permite_cuenta_corriente`, `limite_credito` y visualización de `saldo_pendiente_cache`.
  2. **Vehículos:** Ficha por chapa/patente normalizada, vinculada a un cliente, con marca, modelo, año, kilometraje actual y `medida_cubierta_habitual`.
  3. **Empleados:** Ficha del personal (alineadores, gomeros, cajeros) con salario base y comisiones.
* **Hito de validación:** Dar de alta un cliente corporativo con 3 camionetas asignadas, validando unicidad de chapa por tenant.

---

### Fase 4: Taller y Órdenes de Trabajo (Core Operativo con Multifotos)
* **Objetivo:** Digitalizar el flujo de trabajo en pista: recepción de vehículos, asignación técnica, carga de servicios/repuestos, evidencias fotográficas ilimitadas y pase a caja.
* **Modelos involucrados:** `Orden`, `OrdenTrabajo`, `OrdenItem`, `ArchivoAdjunto`.
* **Entregables técnicos:**
  1. **Action `CreateWorkOrderAction`:** Recepción del vehículo (kilometraje de ingreso, diagnóstico preliminar, técnico asignado).
  2. **Carga Unificada de Ítems (`orden_items`):** Selector de productos y servicios con congelamiento del costo histórico vigente y cálculo automático de IVA.
  3. **Galería Multifotos (`archivos_adjuntos`):** Subida múltiple de fotografías clasificadas por etapa:
     - `ingreso`: Estado del vehículo, nivel de desgaste de cubiertas, odómetro/tablero.
     - `proceso`: Pantalla de alineadora 3D con ángulos cámber/convergencia, balanceadora.
     - `egreso`: Vehículo terminado y cubiertas nuevas instaladas.
  4. **Action `CompleteWorkOrderAction`:** Finalización del trabajo, descuento automático de stock de cubiertas/insumos en kardex y publicación de la orden en la bandeja de Caja.
* **Hito de validación:** Crear una orden de trabajo, adjuntar 4 fotos, imputar 1 alineación + 2 cubiertas, completarla y verificar el descuento inmediato de stock físico.

---

### Fase 5: Módulo de Caja, Cobros Diarios y Servicios Rápidos
* **Objetivo:** Control financiero de sesiones de caja (aperturas/arqueos/cierres) y cobro unificado de órdenes de taller, ventas de mostrador y servicios rápidos al paso.
* **Modelos involucrados:** `Caja`, `SesionCaja`, `Cobro`, `CobroMetodo`, `CobroImputacion`, `MovimientoCaja`.
* **Entregables técnicos:**
  1. **Control de Sesiones de Caja:** Apertura con fondo inicial, validación de única caja abierta por cajero (`uq_sesion_caja_abierta_por_cajero`) y cierre con arqueo y registro de diferencias.
  2. **Action `CreateQuickServiceAction`:** Carga y cobro inmediato en caja para operaciones rápidas (parches, rotación simple) en un solo paso.
  3. **Action `ProcessCashRegisterPaymentAction`:** Cobro de órdenes finalizadas con soporte de pagos mixtos (efectivo + transferencia/POS), registro del recibo (`cobros`), imputación (`cobro_imputaciones`) y libro mayor (`movimientos_caja`).
* **Hito de validación:** Abrir caja, cobrar una orden con 50% efectivo y 50% transferencia, verificar el balance de caja y cerrar la sesión.

---

### [x] Fase 6: Cuentas Corrientes y Facturación Tradicional (Acumulados) (COMPLETADA)
* **Objetivo:** Permitir el retiro de vehículos sin cobro inmediato (acumulación en cuenta corriente) y liquidar/facturar de forma agrupada a fin de mes.
* **Modelos involucrados:** `Factura`, `FacturaOrden`, `FacturaItem`.
* **Entregables técnicos:**
  1. [x] **Action `AccumulateCustomerChargeAction`:** Pasar orden finalizada a `estado_pago = 'acumulado_cuenta'` e incrementar `clientes.saldo_pendiente_cache`.
  2. [x] **Estado de Cuenta del Cliente:** Vista detallada de consumos pendientes y acumulados por cliente o flota (`/cuentas-corrientes` y `/clientes/{cliente}/cuenta-corriente`).
  3. [x] **Action `ConsolidatePendingInvoiceAction`:** Seleccionar $N$ órdenes acumuladas impagas, generar **1 sola Factura preimpresa** con cálculo de bases imponibles (10%, 5%, Exenta), registrar la relación en `factura_ordenes` y marcar las órdenes como `facturado_total`.
  4. [x] **Cobro diferido:** Recibir el pago de la factura consolidada y distribuir el saldo entre las órdenes agrupadas mediante `ProcessCashRegisterPaymentAction` con imputación por `factura_id`.
  5. [x] **Action `VoidInvoiceAction`:** Anulación de factura emitida con liberación de órdenes vinculadas (`estado_facturacion = 'no_facturado'`).
* **Hito de validación:** Acumular 4 órdenes de un cliente a lo largo de varias semanas, consolidarlas en una sola factura tradicional y cancelarlas con un único cobro en caja. (Verificado en `InvoicingAndCreditAccountTest.php`).

---

### [x] Fase 7: Gastos Operativos y Liquidación de Sueldos (COMPLETADA)
* **Objetivo:** Registrar todos los egresos del negocio para posibilitar el cálculo financiero de utilidad neta real.
* **Modelos involucrados:** `CategoriaGasto`, `GastoOperativo`, `LiquidacionSalario`.
* **Entregables técnicos:**
  1. [x] **Gastos Operativos:** Registro de egresos fijos (alquiler, ANDE/energía, insumos de gomería), vinculando salidas de caja chica a la sesión activa (`movimientos_caja`).
  2. [x] **Liquidación de Salarios:** Registro de sueldos mensuales, adelantos quincenales y comisiones por servicios realizados a gomeros y alineadores.
* **Hito de validación:** Registrar un gasto operativo pagado desde caja chica y constatar el descuento en el saldo esperado del cajero. (Verificado en `ExpensesAndPayrollTest.php`).

---

### [x] Fase 8: Dashboard, Reportes de Utilidad Real e IVA (COMPLETADA)
* **Objetivo:** Generar métricas ejecutivas en tiempo real y balances financieros con rigor fiscal.
* **Servicios / Lógica involucrada:** `ProfitReportService`, `IvaCalculatorService`, Redis Cache.
* **Entregables técnicos:**
  1. [x] **Dashboard Principal:** KPIs del día con caché flexible en Redis (ventas hoy, vehículos en taller, total adeudado en cuentas corrientes, alertas de stock bajo).
  2. [x] **Reporte de Utilidad Real (Filtros por fecha):**
     $$\text{Ingresos} - \text{Costo Histórico de Mercadería (CMV)} - \text{Gastos Operativos} - \text{Sueldos} = \text{Utilidad Neta Real}$$
  3. [x] **Conmutador Con IVA / Sin IVA:** Discriminación de bases imponibles y débito/crédito fiscal.
  4. [x] **Estadísticas de Taller:** Clientes más frecuentes, ranking de servicios y medidas de cubiertas con mayor rotación.
* **Hito de validación:** Generar el reporte mensual y comprobar que el costo de las cubiertas vendidas utilice el costo histórico congelado al momento de cada venta. (Verificado en `ProfitReportAndDashboardTest.php`).

---

### [x] Fase 9: Auditoría, Roles y Exportaciones (COMPLETADA)
* **Objetivo:** Blindar el sistema para producción con trazabilidad inmutable y descargas de documentos.
* **Modelos involucrados:** `Auditoria`, Políticas de Autorización.
* **Entregables técnicos:**
  1. [x] **Visor de Auditoría:** Registro inmutable de eventos (`creacion`, `actualizacion`, `anulacion`, `eliminacion`) con comparativa de cambios en `jsonb` (`valores_anteriores` vs `valores_nuevos`) en `/auditorias` con modal diff y filtros.
  2. [x] **Políticas y Permisos:** Restricción de acceso por rol (`EnsureUserHasRole`, `OrdenPolicy`, `FacturaPolicy`, `AuditoriaPolicy`). Cajeros solo operan caja/facturas/cuentas corrientes; jefes de taller gestionan taller; reportes, auditoría y sueldos restringidos a administración.
  3. [x] **Exportaciones:** Generación de comprobante de orden de trabajo en formato imprimible (`/taller/{orden}/imprimir`), vista oficial de factura legal preimpresa (`/facturas/{factura}/imprimir`), y exportación en streaming de reportes de ventas e IVA a Excel/CSV con UTF-8 BOM (`/reportes/export/ventas` y `/reportes/export/iva`).
* **Hito de validación:** Anular una orden y verificar que quede registrada la auditoría con usuario, IP, motivo y timestamp. (Verificado en `AuditRolesAndExportsTest.php`).

---

## 4. Reglas de Implementación en Código

1. **Sin DTOs:** La validación se hace con `FormRequest`. Las `Actions` reciben arrays fuertemente tipados con *array shapes* en PHPDoc:
   ```php
   /**
    * @param int $tenantId
    * @param int $userId
    * @param array{
    *     cliente_id: int,
    *     vehiculo_id: int,
    *     kilometraje: int,
    *     items: list<array{tipo: string, id: int, cantidad: float, precio: float}>
    * } $data
    * @return Orden
    */
   ```
2. **Control de Concurrencia:** Toda operación financiera o de stock usa `DB::transaction()` con `lockForUpdate()` en orden ascendente de IDs y `Cache::lock()` en Redis.
3. **Estilo y Calidad:** Control de código obligatorio con `vendor/bin/pint --format agent` y verificación de tipos con `vendor/bin/phpstan analyse` (Nivel 7).
