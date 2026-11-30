# Propuestas de Mejora y Nuevas Funcionalidades - Ñande Irũ

Este documento recopila las recomendaciones de optimización, nuevas funcionalidades y oportunidades de mejora para el sistema **Ñande Irũ (Centro Automotriz y Taller)**, orientadas a robustecer el sistema tanto para el entorno de producción como para la defensa de tesis de grado.

---

## 1. Módulos Administrativos y Seguridad (Prioridad Alta)

### 1.1. Módulo de Gestión de Usuarios y Accesos (`Users` CRUD)
* **Estado:** Implementado ✅
* **Situación previa:** Existía la tabla de usuarios, el modelo [`User`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/User.php) y el enum de roles [`RolUsuario`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Enums/RolUsuario.php) (`admin`, `cajero`, `jefe_taller`, `vendedor`, `lectura`), pero no había una interfaz administrativa para crear nuevos usuarios, cambiar contraseñas, activar/desactivar cuentas o vincular usuarios a perfiles de [`Empleado`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Empleado.php).
* **Solución implementada:**
  * [`UserController`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/UserController.php) con CRUD administrativo bajo `role:admin`.
  * Vistas en [`resources/js/pages/Usuarios/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Usuarios/Index.vue) con estadísticas, buscador reactivo, filtros por rol y estado, y modal de alta/edición.
  * Vinculación bidireccional opcional con [`Empleado`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Empleado.php) para comisiones operativas.
  * Pantalla de autoservicio [`resources/js/pages/Perfil/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Perfil/Index.vue) para actualización de datos y cambio seguro de contraseña mediante verificación de `current_password`.
  * Protección contra auto-desactivación y auto-revocación del rol `admin`.

### 1.2. Configuración de Empresa, Timbrado y Facturación Legal (DNIT / SET) *(Implementado ✅)*
* **Situación resuelta:** Anteriormente, `GetNextInvoiceNumberAction` sugería timbrados o números fijos de prueba. No existía administración formal de datos de la empresa, talonarios autorizados por la DNIT ni control de múltiples cajas registradoras físicas.
* **Implementación realizada:**
  * **Configuración de Empresa:** Panel de edición del perfil del [`Tenant`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Tenant.php) (RUC con dígito verificador, nombre de fantasía, dirección legal, teléfono, email, leyenda tributaria y umbrales de alerta).
  * **Talonarios / Timbrados DNIT:** Modelo [`Timbrado`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Timbrado.php) con número de timbrado (8-12 dígitos), establecimiento (3 dígitos), punto de expedición (3 dígitos), vigencia desde/hasta, rangos autorizados (inicial/final), correlativo actual y estado activo/predeterminado por punto.
  * **Alertas automáticas:** Cálculo de vencimiento (<= 30 días o vencido) y de agotamiento de rango (>= 90% o 100% agotado) con banners visibles en el panel de configuración y en la pantalla de facturación de ventas [`resources/js/pages/Facturacion/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Facturacion/Index.vue).
  * **Integración con Facturación:** [`GetNextInvoiceNumberAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Facturacion/GetNextInvoiceNumberAction.php) selecciona el timbrado activo predeterminado del tenant, calcula el correlativo exacto y provee metadatos de alerta. [`ConsolidatePendingInvoiceAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Facturacion/ConsolidatePendingInvoiceAction.php) valida la vigencia legal de fecha y rango antes de emitir, vincula `timbrado_id` a la factura e incrementa el contador de forma atómica.
  * **Administración de Múltiples Cajas:** Modelo [`Caja`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Caja.php) extendido con código identificador (`CAJA-01`), punto de expedición por defecto y protección de integridad referencial (bloqueo seguro de eliminación si existen sesiones históricas).
  * **Interfaz de Usuario:** Pantalla integral [`resources/js/pages/Configuracion/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Configuracion/Index.vue) estructurada en 3 pestañas bajo el sistema de diseño Material-Inspired (`#221BE7`, `#F5F5F5`, bordes sutiles y modales limpios).

### 1.3. Restricción Granular de Escritura (Rol `lectura` y `vendedor`) *(Implementado ✅)*
* **Situación previa:** En [`routes/web.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/routes/web.php), endpoints de mutación (`POST`, `PUT`, `DELETE`) de productos, servicios, compras, kardex, clientes, vehículos y catálogos generales (`categorias`, `marcas`, `proveedores`) estaban abiertos a cualquier usuario autenticado, permitiendo que perfiles de `lectura` o `vendedor` realizaran alteraciones de datos operativos.
* **Solución implementada:**
  * **Defensa en Profundidad (Capas Múltiples de Seguridad):**
    1. **Rutas y Middleware:** En [`routes/web.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/routes/web.php), todas las mutaciones operativas (`categorias`, `marcas`, `proveedores`, `productos`, `servicios`, `compras`, `kardex/ajustes`, `clientes`, `vehiculos`) fueron agrupadas bajo `Route::middleware('role:admin,jefe_taller')`.
    2. **Creación en Taller Operativo:** La creación de órdenes de trabajo (`taller.create`, `taller.store`) fue autorizada para roles comerciales y de servicio (`admin`, `jefe_taller`, `cajero`, `vendedor`), restringiendo de forma estricta al rol `lectura` (`403 Forbidden`).
    3. **Consultas de Solo Lectura Preservadas:** Todos los usuarios autenticados conservan acceso transparente `GET 200` para consultar catálogos, productos, servicios, clientes, vehículos, compras y kardex.
    4. **Políticas de Modelos Eloquent (`Policies`):** Se crearon y registraron [`ProductoPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/ProductoPolicy.php), [`CatalogoServicioPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/CatalogoServicioPolicy.php), [`CategoriaPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/CategoriaPolicy.php), [`MarcaPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/MarcaPolicy.php), [`ProveedorPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/ProveedorPolicy.php), [`ClientePolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/ClientePolicy.php), [`VehiculoPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/VehiculoPolicy.php) y [`CompraPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/CompraPolicy.php).
    5. **Validación en FormRequests:** Se actualizaron las clases de validación (`StoreProductoRequest`, `UpdateProductoRequest`, `StoreClienteRequest`, `UpdateClienteRequest`, `StoreVehiculoRequest`, `StoreCompraRequest`, `AdjustStockRequest`, `StoreWorkOrderRequest`, etc.) para verificar la autorización granular en el método `authorize()`.
    6. **Helpers en Modelo User:** Métodos auxiliares [`isVendedor()`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/User.php#L69-L72), [`isLectura()`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/User.php#L74-L77) y [`canMutateOperationalCatalogs()`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/User.php#L79-L82).
  * **Frontend Reactivo (UI/UX Condicional):**
    * Composable [`resources/js/composables/usePermissions.ts`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/composables/usePermissions.ts) que evalúa el rol del usuario conectado mediante `$page.props.auth.user`.
    * Ocultamiento condicional de botones "Nuevo", "Editar", "Eliminar" y columnas de acciones en pantallas Vue (`Productos/Index.vue`, `Servicios/Index.vue`, `Categorias/Index.vue`, `Marcas/Index.vue`, `Proveedores/Index.vue`, `Clientes/Index.vue`, `Vehiculos/Index.vue` y `Taller/Index.vue`).
  * **Verificación y Pruebas Automatizadas:**
    * Suite de pruebas [`tests/Feature/GranularRolePermissionsTest.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/tests/Feature/GranularRolePermissionsTest.php) que valida integralmente permisos de `lectura`, `vendedor`, `jefe_taller` y `admin`.
    * 100% de tests aprobados (207 tests, 1630 aserciones).

---

## 2. Operatoria de Taller y Experiencia de Usuario (Prioridad Alta)

### 2.1. Registro Rápido (Inline Modal) de Cliente y Vehículo en Nueva Orden *(Implementado ✅)*
* **Situación resuelta:** Para registrar un vehículo nuevo de un cliente nuevo en [`Taller/Create.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Create.vue), el recepcionista debía salir de la pantalla de taller, ir a "Clientes", crearlo, ir a "Vehículos", vincularlo, y luego volver a "Taller", perdiendo el contexto de la recepción de pista.
* **Implementación realizada:**
  * **Acción backend:** [`QuickRegisterClientAndVehicleAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Taller/QuickRegisterClientAndVehicleAction.php) ejecuta la creación transaccional del cliente (o vinculación a cliente existente) y del rodado normalizando la patente, con protección multi-tenant.
  * **Form Request y Seguridad:** [`QuickRegisterClientVehicleRequest`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Requests/Taller/QuickRegisterClientVehicleRequest.php) valida de forma granular patente única por tenant, modelo, marca y campos de cliente, autorizando a roles de recepción (`admin`, `jefe_taller`, `cajero`, `vendedor`) y bloqueando estrictamente al rol `lectura` (`403 Forbidden`).
  * **Endpoint y Rutas Wayfinder:** `POST /taller/registro-rapido` registrado en [`routes/web.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/routes/web.php) y tipado en Wayfinder (`quickRegisterClientVehicle`).
  * **Componente Modal:** [`resources/js/components/taller/QuickClientVehicleModal.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/components/taller/QuickClientVehicleModal.vue) con selector por pestañas (`+ Nuevo Cliente` vs `Cliente Ya Registrado`), normalización reactiva de chapa, selector de marcas vehiculares, campos opcionales (color, año, km, medida de cubierta habitual) y comunicación asíncrona mediante `useHttp` de Inertia v3 sin recarga de página.
  * **Integración en Recepción:** En [`Taller/Create.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Create.vue), botón destacado "+ Alta Rápida Cliente y Vehículo", selección automática inmediata del cliente y vehículo recién creados, precarga de kilometraje al odómetro de ingreso, banner reactivo de confirmación y preservación íntegra de borradores de diagnóstico e ítems ya cargados.
  * **Pruebas Automatizadas:** 5 pruebas en [`tests/Feature/WorkOrderTest.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/tests/Feature/WorkOrderTest.php) validando flujo en 1 paso, asignación a cliente existente, control de patentes duplicadas, permisos por rol y aislamiento estricto de tenant.

### 2.2. Ficha Clínica e Historial por Vehículo (`Vehiculos/Show.vue`) *(Implementado ✅)*
* **Situación resuelta:** Anteriormente el controlador [`VehiculoController`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/VehiculoController.php) solo implementaba listado y modal de creación/edición, sin un expediente centralizado del rodado.
* **Implementación realizada:**
  * **Acción Backend:** [`GetVehiculoHistorialClinicoAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Clientes/GetVehiculoHistorialClinicoAction.php) procesa de forma transaccional y optimizada (sin consultas N+1) la ficha clínica completa, métricas acumuladas, línea de tiempo de órdenes de trabajo, mecánicos intervinientes, productos/cubiertas instaladas, galería de fotos históricas y cálculo de mantenimiento preventivo proyectado.
  * **Inteligencia y Mantenimiento Preventivo:** Estimación de odometría y tasa de rodado diario/mensual según intervalos de visitas. Alertas en semáforo (`al_dia`, `proximo`, `vencido`) según la regla automotriz estándar de fabricantes para gomería y centro automotriz (+10.000 km o 6 meses desde el último servicio para rotación y alineación 3D). Checklist de inspección sugerido y generador de mensaje directo con enlace de apertura en WhatsApp (`https://wa.me/...`).
  * **Ruta y Controlador:** Endpoint `GET /vehiculos/{vehiculo}` (`vehiculos.show`) en [`VehiculoController::show`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/VehiculoController.php), tipado con Wayfinder y protegido con aislamiento multi-tenant y políticas de seguridad.
  * **Interfaz de Usuario:** Pantalla integral [`resources/js/pages/Vehiculos/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Vehiculos/Show.vue) estructurada bajo el sistema de diseño Material-Inspired (`#221BE7`, `#F5F5F5`, bordes sutiles, sin gradientes, con colores sólidos):
    * Emblema estilizado de placa patente oficial paraguaya.
    * 4 tarjetas de KPIs: Visitas a taller, Odómetro registrado/proyectado, Inversión histórica en Guaraníes y Neumáticos instalados.
    * Banner de aviso preventivo con estado visual y cotas de control.
    * 4 pestañas interactivas:
      1. **Línea de Tiempo Clínica:** Historial cronológico con diagnósticos, cotas de alineación 3D registradas, técnicos ejecutores, ítems y fotos por orden con acceso al voucher de impresión.
      2. **Mantenimiento Preventivo & Odómetro:** Análisis de uso y asistente interactivo con editor de mensaje y botón directo a WhatsApp.
      3. **Repuestos y Cubiertas:** Catálogo consolidado de piezas y neumáticos colocados con medidas, marcas y cantidades.
      4. **Galería de Fotos:** Visualizador unificado de fotos de ingreso, proceso y egreso con lightbox modal.
    * Acciones directas: "+ Nueva Orden de Taller" (con preselección automática de vehículo y cliente en [`Taller/Create.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Create.vue)) y "Editar Rodado" modal.
  * **Navegación Unificada:** Placas patentes clickeables hacia la ficha clínica en [`Vehiculos/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Vehiculos/Index.vue), [`Clientes/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Clientes/Show.vue), [`Taller/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Index.vue) y [`Taller/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Show.vue).
  * **Pruebas Automatizadas:** 5 pruebas exhaustivas en [`tests/Feature/VehiculoTest.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/tests/Feature/VehiculoTest.php) (18 tests aprobados en la suite, 100% verde).

### 2.3. Checklist de Recepción e Inspección Inicial *(Implementado ✅)*
* **Situación resuelta:** En la orden de trabajo anteriormente solo se registraban kilometraje, diagnóstico de ingreso y observaciones simples, sin constancia formal del estado exterior ni inventario de herramientas y auxilio del vehículo al ingresar al taller.
* **Implementación realizada:**
  * **Base de datos y modelo:** Columna `checklist_recepcion` (`jsonb`) agregada a la tabla `ordenes_trabajo` mediante migración y casteada como `array` en el modelo [`OrdenTrabajo`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/OrdenTrabajo.php).
  * **Estructura del checklist:**
    * Nivel de combustible (`vacio`, `reserva`, `1/4`, `1/2`, `3/4`, `lleno`) con selector visual reactivo.
    * Inventario de elementos de seguridad y accesorios presentes (rueda de auxilio, llave de cruz, gato hidráulico, tuerca/dado de seguridad, documentos/cédula del rodado, antena, tazas de rueda y funcionamiento de luces/señaleros).
    * Relevamiento de rayones, abolladuras o golpes previos de chapería y pintura.
    * Observaciones específicas de recepción.
  * **Acción y validación:** Actualizado [`StoreWorkOrderRequest`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Requests/Taller/StoreWorkOrderRequest.php) y [`CreateWorkOrderAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Taller/CreateWorkOrderAction.php) para persistir de manera atómica el informe de recepción.
  * **Interfaz de Recepción:** Nuevo bloque estructurado ("3. Checklist de Recepción e Inspección Inicial") en [`Taller/Create.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Create.vue).
  * **Consulta Operativa:** Tarjeta dedicada de checklist e inspección en la vista general [`Taller/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Show.vue) para verificación de los técnicos en box.
  * **Comprobante Legal Imprimible:** Incorporación del reporte con casillas de verificación, nivel de combustible y estado de carrocería en [`Taller/Print.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Taller/Print.vue), garantizando la conformidad y firma del cliente en el voucher de ingreso para evitar reclamos por herramientas faltantes o rayaduras previas.

### 2.4. Módulo de Presupuestos / Cotizaciones *(Implementado ✅)*
* **Situación resuelta:** No existía un módulo para emitir cotizaciones rápidas a clientes que consultaban precios de cubiertas y mano de obra. Al concretarse la venta, el recepcionista debía volver a cargar todos los ítems y precios manualmente en el taller.
* **Implementación realizada:**
  * **Base de datos y modelos:** Tablas `presupuestos` y `presupuesto_items` creadas mediante migración, con modelos Eloquent [`Presupuesto`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Presupuesto.php) y [`PresupuestoItem`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/PresupuestoItem.php), soporte multi-tenant (`BelongsToTenant`), fábricas de prueba (`PresupuestoFactory`, `PresupuestoItemFactory`) y enum [`EstadoPresupuesto`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Enums/EstadoPresupuesto.php) (`borrador`, `emitido`, `aprobado`, `rechazado`, `convertido`, `vencido`).
  * **Cálculo Tributario y Liquidación:** Método `recalculatePresupuestoTotals()` en [`IvaCalculatorService`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Services/IvaCalculatorService.php) que computa automáticamente subtotal bruto, descuentos y liquidación de IVA (10%, 5% y Exentas) según la ley paraguaya.
  * **Acciones Backend:**
    * [`CreatePresupuestoAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Presupuestos/CreatePresupuestoAction.php): Generación de correlativo secuencial por tenant (`COT-YYYYMM-XXXX`), cálculo de validez en días (default 15 días) y persistencia transaccional.
    * [`UpdatePresupuestoAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Presupuestos/UpdatePresupuestoAction.php): Actualización de ítems y condiciones antes de su conversión.
    * [`ConvertPresupuestoToWorkOrderAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Presupuestos/ConvertPresupuestoToWorkOrderAction.php): Transfiere de forma automática todos los ítems, cantidades y precios acordados al taller operativo mediante [`CreateWorkOrderAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Taller/CreateWorkOrderAction.php), vinculando bidireccionalmente la orden creada, estampando fecha/hora y usuario responsable, y cambiando el estado a `convertido`.
  * **Controlador y Seguridad:** [`PresupuestoController`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/PresupuestoController.php) y [`PresupuestoPolicy`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/PresupuestoPolicy.php) bajo FormRequests dedicados (`StorePresupuestoRequest`, `UpdatePresupuestoRequest`, `ConvertPresupuestoRequest`). Autorizado para roles de atención (`admin`, `jefe_taller`, `cajero`, `vendedor`) y bloqueado para `lectura`.
  * **Vistas de Usuario (Material-Inspired UI):**
    * [`Presupuestos/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Presupuestos/Index.vue): 4 tarjetas de KPIs (Emitidas, Aprobadas, Convertidas a OT, Monto mensual), buscador y filtros por estado.
    * [`Presupuestos/Create.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Presupuestos/Create.vue): Selector interactivo para clientes registrados o prospectos ocasionales, constructor reactivo de ítems con validación de stock y desglose de IVA en tiempo real.
    * [`Presupuestos/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Presupuestos/Show.vue): Detalle completo de cotización, semáforo de vencimiento, botón de envío directo a WhatsApp (`https://wa.me/...`) y botón principal **"Convertir en Orden de Trabajo"** con modal de asignación rápida de vehículo, kilometraje y técnico.
    * [`Presupuestos/Edit.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Presupuestos/Edit.vue): Edición de líneas y términos comerciales.
    * [`Presupuestos/Print.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Presupuestos/Print.vue): Comprobante A4 formal con membrete de la empresa, validez de la oferta, discriminación de IVA y bloque para firma de conformidad del cliente.
    * Enlace integrado en la navegación lateral [`AppLayout.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/layouts/AppLayout.vue) bajo "Taller y Operaciones".

### 2.5. Notificaciones Directas vía WhatsApp
* **Propuesta:**
  * Integrar botones con enlace `https://wa.me/595...?text=...` en pantallas clave:
    1. **Taller:** Cuando la orden pasa a `finalizada_taller`, avisar al cliente que su vehículo está listo para retiro junto con el importe a abonar.
    2. **Cuentas Corrientes:** Enviar resumen de extracto y recordatorio de saldo pendiente a clientes corporativos.

---

## 3. Inventario, Compras y Finanzas (Prioridad Media-Alta)

### 3.1. Anulación de Compras con Reversión de Stock *(Implementado ✅)*
* **Situación resuelta:** Anteriormente en [`CompraController`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/CompraController.php) solo existían `index`, `create`, `store` y `show`. Si se cargaba una factura de compra con error de proveedor, precio o cantidad, no se podía anular ni revertir el stock asentado en el Kardex.
* **Implementación realizada:**
  * **Acción Backend:** [`CancelStockPurchaseAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Inventario/CancelStockPurchaseAction.php) que ejecuta de forma atómica y transaccional:
    1. Bloqueo de concurrencia `lockForUpdate()` sobre la compra y ordenación ascendente de IDs de productos para prevenir interbloqueos (*deadlocks*).
    2. Validación previa de existencia y suficiencia de stock físico: verifica que `stock_actual >= cantidad_a_revertir` para todos los productos de la compra (impidiendo anular compras si parte de las mercaderías ya fueron vendidas o consumidas en el taller, lo que generaría inventarios negativos inconsistentes).
    3. Reversión del stock físico en el modelo [`Producto`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Producto.php).
    4. Asiento inmutable en el Kardex ([`MovimientoStock`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/MovimientoStock.php)) con tipo `anulacion_compra` ([`TipoMovimientoStock::AnulacionCompra`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Enums/TipoMovimientoStock.php)), registrando cantidades, costo unitario histórico y stock resultante.
    5. Actualización del estado a `anulada` en [`Compra`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Compra.php), estampando usuario responsable (`anulado_by`), fecha/hora (`anulado_at`), motivo obligatorio (`anulacion_motivo`) y generando evento de auditoría automática mediante el trait `Auditable`.
  * **Seguridad y Políticas:**
    * Form Request [`CancelCompraRequest`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Requests/Inventario/CancelCompraRequest.php) que valida motivo obligatorio (mínimo 3 caracteres, máximo 500) y autoriza exclusivamente a roles con permisos operativos (`admin`, `jefe_taller`), bloqueando con `403 Forbidden` a perfiles de `lectura` o `vendedor`.
    * Política [`CompraPolicy::cancel`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Policies/CompraPolicy.php) y aislamiento estricto multi-tenant (global scope y verificación de tenant).
  * **Interfaz de Usuario (Material-Inspired UI):**
    * En [`Inventario/Compras/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Inventario/Compras/Show.vue): botón "Anular Compra" con modal interactivo que lista los productos y unidades que se descontarán del inventario, aviso legal de impacto en Kardex, campo de justificación y confirmación segura. Banner informativo en compras anuladas con fecha, responsable y motivo.
    * En [`Inventario/Compras/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Inventario/Compras/Index.vue): nuevo filtro selector por estado (Todos, Registradas, Anuladas) y columna con distintivo badge en la grilla.
    * En [`Inventario/Kardex/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Inventario/Kardex/Index.vue): soporte visual para el tipo de movimiento `anulacion_compra` como egreso de inventario.
  * **Pruebas Automatizadas:** 6 nuevas pruebas exhaustivas en [`tests/Feature/CompraTest.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/tests/Feature/CompraTest.php) (10 tests en la suite, 234 tests en toda la aplicación, 100% aprobados).

### 3.2. Cuentas por Pagar a Proveedores *(Implementado ✅)*
* **Situación resuelta:** Anteriormente el modelo [`Compra`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/Compra.php) solo registraba si una adquisición era al contado o crédito, pero no existía seguimiento de fechas de vencimiento de facturas de proveedores, no se calculaba la deuda acumulada con cada distribuidor ni se permitía asentar órdenes de pago (OP) parciales o totales vinculadas opcionalmente a la caja chica del taller.
* **Implementación realizada:**
  * **Base de Datos y Modelos:**
    * Migraciones que agregan a la tabla `compras`: `fecha_vencimiento` (date), `estado_pago` (string: `pendiente`, `parcial`, `pagado`), `monto_pagado` (decimal) y `saldo_pendiente` (decimal), con índices compuestos y retrocompatibilidad garantizada.
    * Migración que agrega a la tabla `proveedores`: `dias_credito_habitual` (entero, default 30 días), `limite_credito` (decimal) y `saldo_pendiente_cache` (decimal con recálculo automático inicial).
    * Nueva tabla y modelo Eloquent [`PagoProveedor`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/PagoProveedor.php) con soporte multi-tenant (`BelongsToTenant`), trait `Auditable`, relaciones con `proveedor`, `compra`, `creator` y `sesionCaja`.
  * **Lógica de Negocio y Acciones:**
    * [`RecordStockPurchaseAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Inventario/RecordStockPurchaseAction.php): Al registrar una compra a crédito, calcula automáticamente la fecha de vencimiento (si no se especifica, suma los días de crédito habitual del proveedor o 30 días), inicializa `saldo_pendiente` igual al total, fija `estado_pago = 'pendiente'` e incrementa atómicamente `proveedor->saldo_pendiente_cache`.
    * [`RecordPagoProveedorAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Inventario/RecordPagoProveedorAction.php):
      1. Permite imputación puntual a una factura específica o imputación libre general distribuida por criterio **FIFO** (a las facturas más antiguas primero).
      2. Genera correlativo formal de comprobante de orden de pago (`OP-YYYYMM-XXXX`).
      3. Actualiza el saldo pendiente y estado de pago de cada compra y decrementa el saldo acumulado en el proveedor.
      4. **Integración con Caja Chica:** Si el método de pago es `efectivo` y se activa `pagar_con_caja`, valida que la sesión de caja abierta ([`SesionCaja`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/SesionCaja.php)) cuente con saldo físico disponible suficiente, debita el efectivo de la sesión y genera automáticamente un asiento inmutable de egreso en [`MovimientoCaja`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Models/MovimientoCaja.php).
    * [`CancelStockPurchaseAction`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Actions/Inventario/CancelStockPurchaseAction.php): Bloqueo estricto de integridad contable que impide anular facturas de compra que ya registren pagos aplicados en Cuentas por Pagar, y revierte el `saldo_pendiente_cache` del proveedor si se anula una compra a crédito sin pagos.
  * **Controlador, Form Requests y Rutas:**
    * [`CuentaPagarController`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/CuentaPagarController.php) con métodos `index`, `show` y `storePago`.
    * Form Request [`StorePagoProveedorRequest`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Requests/Proveedores/StorePagoProveedorRequest.php) que autoriza exclusivamente a roles con gestión financiera y de compras (`admin`, `jefe_taller`, `cajero`).
    * Rutas registradas en [`routes/web.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/routes/web.php) con nombres `cuentas-pagar.index`, `cuentas-pagar.show` y `cuentas-pagar.pagos.store`.
  * **Vistas de Usuario (Material-Inspired UI):**
    * [`Proveedores/CuentasPagarIndex.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Proveedores/CuentasPagarIndex.vue): 4 tarjetas de KPIs (Total Deuda Acumulada, Facturas Vencidas, Vencimientos a 15 días, Pagos del Mes), buscador reactivo con debounce y filtros por saldo y facturas vencidas.
    * [`Proveedores/CuentaPagarShow.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Proveedores/CuentaPagarShow.vue):
      * Cabecera con datos bancarios registrados del proveedor (banco, titular, número de cuenta, tipo y alias/CBU) para facilitar transferencias.
      * 4 tarjetas de métricas con porcentaje de uso de línea de crédito.
      * 3 pestañas: **Facturas Pendientes** (con semáforo de vencimientos `al_dia`, `por_vencer`, `vencida`), **Historial de Pagos Emitidos** (órdenes de pago, método, referencia, auditoría) y **Todas las Compras**.
      * Modal interactivo "Registrar Pago a Proveedor" con selección de factura / FIFO, selector de método de pago ([`MetodoPago`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Enums/MetodoPago.php)), datos bancarios y switch para debitar de la sesión de caja chica activa.
    * Integración fluida en [`Inventario/Compras/Create.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Inventario/Compras/Create.vue) (fecha de vencimiento condicional), [`Inventario/Compras/Show.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Inventario/Compras/Show.vue) (tarjeta de estado de pago y botón directo a Cuenta por Pagar), [`Catalogos/Proveedores/Index.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/pages/Catalogos/Proveedores/Index.vue) (campos de crédito y botón de acceso directo) y navegación lateral en [`AppLayout.vue`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/resources/js/layouts/AppLayout.vue).
  * **Pruebas Automatizadas:** 13 pruebas en [`tests/Feature/CuentaPagarTest.php`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/tests/Feature/CuentaPagarTest.php) (100% de la suite general aprobada: 247 tests, 1933 aserciones).

### 3.3. Sugerencia Automática de Órdenes de Compra por Stock Mínimo
* **Propuesta:**
  * Generar un reporte o asistente de compras que filtre todos los artículos con `stock_actual <= stock_minimo`.
  * Botón para pre-cargar una orden de compra con las cantidades sugeridas y el último costo conocido del proveedor habitual.

---

## 4. Rendimiento y Escalabilidad Técnica (Prioridad Media)

### 4.1. Búsqueda Asíncrona / Paginación en Selectores Grandes
* **Situación actual:** En [`WorkOrderController::create`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/WorkOrderController.php#L95-L110) y [`CajaController::index`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/CajaController.php#L112-L121) se pasan listas completas de clientes, vehículos, productos y servicios a Inertia.
* **Propuesta:**
  * A medida que la base de datos crezca a miles de registros, reemplazar los selects masivos por un componente con búsqueda en tiempo real (debounced) o usar props diferidas/opcionales de Inertia v3 (`Inertia::optional()`).

### 4.2. Exportación a Formato Excel / PDF Formal
* **Situación actual:** [`ReporteController`](file:///home/alexis/Documentos/proyectos-laravel/sistema-tesis-2/sistema/nande-iru/app/Http/Controllers/ReporteController.php) cuenta con exportación CSV de ventas e IVA.
* **Propuesta:**
  * Añadir descarga en PDF formal (o integración con libretas de cálculo XLSX) para los reportes de **Utilidad Neta Real**, **Liquidación de Salarios** y **Libro Ventas IVA (formato Hechauka / DNIT)**.

---

## Matriz de Esfuerzo vs. Impacto

| Propuesta | Impacto | Complejidad | Módulo Afectado |
| :--- | :--- | :--- | :--- |
| **Gestión de Usuarios y Roles (`Users` CRUD)** | Muy Alto | Baja | Administración / Seguridad (Implementado ✅) |
| **Configuración de Timbrado y Talonarios** | Alto | Media | Facturación / Tenant (Implementado ✅) |
| **Restricción Granular de Escritura (Roles)** | Muy Alto | Baja-Media | Seguridad / Permisos (Implementado ✅) |
| **Alta rápida Cliente + Vehículo en Taller** | Muy Alto | Baja-Media | Taller (Implementado ✅) |
| **Ficha e Historial del Vehículo** | Alto | Baja-Media | Clientes / Flota (Implementado ✅) |
| **Checklist de Recepción e Inspección Inicial** | Alto | Baja-Media | Taller (Implementado ✅) |
| **Presupuestos / Cotizaciones** | Medio-Alto | Media | Ventas / Taller (Implementado ✅) |
| **Anulación de Compras y Reversión** | Alto | Media | Inventario / Compras (Implementado ✅) |
| **Notificaciones WhatsApp** | Medio-Alto | Muy Baja | Taller / Caja |
| **Cuentas por Pagar a Proveedores** | Medio-Alto | Media | Finanzas / Proveedores (Implementado ✅) |
