Actúa como Arquitecto de Software Principal especializado en Laravel, PostgreSQL y Modelado Financiero/Operativo.

A continuación, te proporciono dos fuentes de información:
1. El inventario estructurado de la base de datos actual (27 tablas con deuda técnica y lógica acoplada).
2. Los requerimientos de negocio, reglas financieras y alcance para la nueva versión del sistema desde cero.

---

### CONTEXTO DEL SISTEMA Y REGLAS DE NEGOCIO

* **Rubro:** Taller especializado en alineación, balanceo y gomería (no mecánica general), con venta de cubiertas y accesorios.
* **Stack tecnológico:** Laravel 13, Inertia.js + Vue 3, PostgreSQL, Redis.
* **Facturación:** NO cuenta con facturación electrónica. Emite comprobantes/facturas tradicionales.
* **Regla crítica de negocio (Cuentas Corrientes / Acumulados):**
  - Un cliente puede registrar múltiples ventas de productos (cubiertas/repuestos) y múltiples órdenes de servicios (alineación, balanceo, parches) a lo largo del tiempo.
  - El sistema debe permitir "acumular" consumos y servicios impagos en la cuenta del cliente para luego poder liquidarlos/facturarlos juntos en una sola factura o comprobante.
* **Caja y Cobros:**
  - Debe soportar cobro unificado: Servicios (que vienen de la orden de trabajo o creados directamente al paso en caja para operaciones rápidas) y Ventas de mostrador.
  - Control de apertura/cierre de caja, ingresos, egresos y movimientos varios.
* **Módulo Financiero y Reportes:**
  - Control de gastos operativos y sueldos.
  - Reporte de utilidad real (Ingresos - Costo de mercadería vendida - Gastos operativos) con filtros de fecha.
  - Reportes con discriminación de IVA (con IVA / sin IVA).
  - Métricas de clientes más recurrentes y servicios/productos más vendidos.

### MÓDULOS DEL SISTEMA OBJETIVO:
1. Dashboard / Inicio (KPIs rápidos)
2. Clientes y Distribuidores (Proveedores)
3. Vehículos (historial por chapa/patente vinculado a clientes)
4. Servicios / Taller (Órdenes de trabajo: alineación, balanceo, rotación, gomería -> envío a Caja al finalizar)
5. Caja (Cobros directos, cobro de órdenes finalizadas, gastos menores, aperturas/cierres)
6. Facturas & Cuentas por Cobrar (Historial, pendientes acumulados por cliente, emisión agrupada)
7. Productos & Stock (Cubiertas con medidas/marcas, accesorios, control de costos y precios)
8. Finanzas & Gastos (Gastos fijos/variables, liquidación/registro de sueldos)
9. Reportes & Utilidad
10. Usuarios, Roles y Auditoría

---

### LO QUE SE ADJUNTA DE LA VERSIÓN ANTERIOR:
esta en la raiz del proyecto, ./inventario_esquema.md

---

### TU TAREA COMO ARQUITECTO (ENTREGABLES REQUERIDOS):

1. **Nuevo Modelo Entidad-Relación (PostgreSQL normalizado):**
   - Propón la lista limpia de tablas, tipos de datos idóneos de PostgreSQL (uuid/bigint, numeric, jsonb si aplica, timestamps) y claves foráneas.
   - Resuelve con especial detalle:
     * La relación polimórfica o unificada para ítems facturables (cómo conviven un servicio y un producto en una misma factura/cobro).
     * El esquema de acumulación (estados: pendiente, facturado, cobrado en caja).
     * El cálculo de utilidad (guardar precio de venta vs. costo histórico al momento de la transacción para no alterar balances pasados).

2. **Arquitectura de Dominio en Laravel 13:**
   - Define la estructura de carpetas (por ejemplo: `app/Domains/...` o `app/Actions/...`).
   - Lista las clases `Actions` clave para las operaciones críticas (ej: `CreateQuickServiceAction`, `ConsolidatePendingInvoiceAction`, `ProcessCashRegisterPaymentAction`).
   - Define el manejo de transacciones de base de datos (`DB::transaction`) para asegurar consistencia entre caja, stock y facturas.

3. **Optimización con Redis y PostgreSQL:**
   - Dónde usar índices compuestos o parciales en PostgreSQL para reportes financieros rápidos.
   - Qué datos cacheados o colas de fondo delegar a Redis (ej: reportes pesados, recálculo de balances de clientes).

Entrega el diseño arquitectónico conceptual y técnico detallado, sin código de vistas ni controladores boilerplate. tambien que vas a cambiar del diseño original (eliminar, modificar, mantener, mover de lugar, agregar nueva tabla, etc), genera un documento markdown en la raiz del proyecto
