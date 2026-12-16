<?php

use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\CatalogoServicioController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\CategoriaGastoController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CompraController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CuentaCorrienteController;
use App\Http\Controllers\CuentaPagarController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\FacturacionController;
use App\Http\Controllers\GastoOperativoController;
use App\Http\Controllers\KardexController;
use App\Http\Controllers\LiquidacionSalarioController;
use App\Http\Controllers\MarcaController;
use App\Http\Controllers\PrecioController;
use App\Http\Controllers\PresupuestoController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VehiculoController;
use App\Http\Controllers\WorkOrderController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store']);
});

Route::middleware(['auth', 'tenant'])->group(function (): void {
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/', DashboardController::class)->name('dashboard');

    // Perfil y Seguridad (Cualquier usuario autenticado)
    Route::get('perfil', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::put('perfil', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('perfil/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');

    // Mutaciones Operativas restringidas exclusivamente a Administradores y Jefatura de Taller
    Route::middleware('role:admin,jefe_taller')->group(function (): void {
        // Catálogos
        Route::post('categorias', [CategoriaController::class, 'store'])->name('categorias.store');
        Route::put('categorias/{categoria}', [CategoriaController::class, 'update'])->name('categorias.update');
        Route::delete('categorias/{categoria}', [CategoriaController::class, 'destroy'])->name('categorias.destroy');

        Route::post('marcas', [MarcaController::class, 'store'])->name('marcas.store');
        Route::put('marcas/{marca}', [MarcaController::class, 'update'])->name('marcas.update');
        Route::delete('marcas/{marca}', [MarcaController::class, 'destroy'])->name('marcas.destroy');

        Route::post('proveedores', [ProveedorController::class, 'store'])->name('proveedores.store');
        Route::put('proveedores/{proveedor}', [ProveedorController::class, 'update'])->name('proveedores.update');
        Route::delete('proveedores/{proveedor}', [ProveedorController::class, 'destroy'])->name('proveedores.destroy');

        // Inventario, Servicios y Kardex
        Route::get('productos/plantilla-excel', [ProductoController::class, 'downloadTemplate'])->name('productos.import.template');
        Route::post('productos/importar-excel', [ProductoController::class, 'importExcel'])->name('productos.import');
        Route::post('productos', [ProductoController::class, 'store'])->name('productos.store');
        Route::put('productos/{producto}', [ProductoController::class, 'update'])->name('productos.update');
        Route::delete('productos/{producto}', [ProductoController::class, 'destroy'])->name('productos.destroy');

        Route::get('servicios/plantilla-excel', [CatalogoServicioController::class, 'downloadTemplate'])->name('servicios.import.template');
        Route::post('servicios/importar-excel', [CatalogoServicioController::class, 'importExcel'])->name('servicios.import');
        Route::post('servicios', [CatalogoServicioController::class, 'store'])->name('servicios.store');
        Route::put('servicios/{servicio}', [CatalogoServicioController::class, 'update'])->name('servicios.update');
        Route::delete('servicios/{servicio}', [CatalogoServicioController::class, 'destroy'])->name('servicios.destroy');

        Route::get('compras/create', [CompraController::class, 'create'])->name('compras.create');
        Route::post('compras', [CompraController::class, 'store'])->name('compras.store');
        Route::post('compras/{compra}/anular', [CompraController::class, 'cancel'])->name('compras.cancel')->whereNumber('compra');

        Route::post('kardex/ajustes', [KardexController::class, 'adjust'])->name('kardex.adjust');

        // Cartera y Flota
        Route::post('clientes', [ClienteController::class, 'store'])->name('clientes.store');
        Route::put('clientes/{cliente}', [ClienteController::class, 'update'])->name('clientes.update');
        Route::delete('clientes/{cliente}', [ClienteController::class, 'destroy'])->name('clientes.destroy');

        Route::post('vehiculos', [VehiculoController::class, 'store'])->name('vehiculos.store');
        Route::put('vehiculos/{vehiculo}', [VehiculoController::class, 'update'])->name('vehiculos.update');
        Route::delete('vehiculos/{vehiculo}', [VehiculoController::class, 'destroy'])->name('vehiculos.destroy');
    });

    // Catálogos Generales - Consulta para todos los usuarios autenticados
    Route::get('categorias', [CategoriaController::class, 'index'])->name('categorias.index');
    Route::get('marcas', [MarcaController::class, 'index'])->name('marcas.index');
    Route::get('proveedores', [ProveedorController::class, 'index'])->name('proveedores.index');
    Route::get('proveedores/{proveedor}', [ProveedorController::class, 'show'])->name('proveedores.show')->whereNumber('proveedor');

    // Fase 2: Inventario, Servicios, Compras y Kardex - Consulta para todos los usuarios autenticados
    Route::get('productos', [ProductoController::class, 'index'])->name('productos.index');
    Route::get('precios', [PrecioController::class, 'index'])->name('precios.index');
    Route::post('precios/analizar', [PrecioController::class, 'analyze'])->name('precios.analyze');
    Route::post('precios/actualizar', [PrecioController::class, 'bulkUpdate'])->name('precios.bulk-update');
    Route::post('precios/productos', [PrecioController::class, 'quickStoreProducto'])->name('precios.productos.store');
    Route::get('servicios', [CatalogoServicioController::class, 'index'])->name('servicios.index');
    Route::get('compras', [CompraController::class, 'index'])->name('compras.index');
    Route::get('compras/{compra}', [CompraController::class, 'show'])->name('compras.show')->whereNumber('compra');
    Route::get('kardex', [KardexController::class, 'index'])->name('kardex.index');

    // Fase 3: Cartera y Flota - Consulta para todos los usuarios autenticados
    Route::get('clientes', [ClienteController::class, 'index'])->name('clientes.index');
    Route::get('clientes/{cliente}', [ClienteController::class, 'show'])->name('clientes.show')->whereNumber('cliente');
    Route::get('vehiculos', [VehiculoController::class, 'index'])->name('vehiculos.index');
    Route::get('vehiculos/{vehiculo}', [VehiculoController::class, 'show'])->name('vehiculos.show')->whereNumber('vehiculo');

    // Gestión de Personal y Usuarios (Restringidos a Administradores)
    Route::middleware('role:admin')->group(function (): void {
        Route::resource('empleados', EmpleadoController::class)->except(['create', 'show', 'edit']);
        Route::resource('usuarios', UserController::class)
            ->parameters(['usuarios' => 'usuario'])
            ->except(['create', 'show', 'edit', 'destroy']);
        Route::patch('usuarios/{usuario}/toggle-activo', [UserController::class, 'toggleStatus'])->name('usuarios.toggle-activo');

        // Configuración General, Timbrados DNIT y Cajas Físicas
        Route::get('configuracion', [ConfiguracionController::class, 'index'])->name('configuracion.index');
        Route::put('configuracion/empresa', [ConfiguracionController::class, 'updateEmpresa'])->name('configuracion.empresa.update');
        Route::post('configuracion/timbrados', [ConfiguracionController::class, 'storeTimbrado'])->name('configuracion.timbrados.store');
        Route::put('configuracion/timbrados/{timbrado}', [ConfiguracionController::class, 'updateTimbrado'])->name('configuracion.timbrados.update');
        Route::patch('configuracion/timbrados/{timbrado}/toggle-activo', [ConfiguracionController::class, 'toggleTimbradoActivo'])->name('configuracion.timbrados.toggle-activo');
        Route::patch('configuracion/timbrados/{timbrado}/predeterminado', [ConfiguracionController::class, 'setTimbradoPredeterminado'])->name('configuracion.timbrados.predeterminado');
        Route::post('configuracion/cajas', [ConfiguracionController::class, 'storeCaja'])->name('configuracion.cajas.store');
        Route::put('configuracion/cajas/{caja}', [ConfiguracionController::class, 'updateCaja'])->name('configuracion.cajas.update');
        Route::patch('configuracion/cajas/{caja}/toggle-activa', [ConfiguracionController::class, 'toggleCajaActiva'])->name('configuracion.cajas.toggle-activa');
        Route::delete('configuracion/cajas/{caja}', [ConfiguracionController::class, 'destroyCaja'])->name('configuracion.cajas.destroy');
    });

    // Creación de Órdenes permitida a Admin, Jefe de Taller, Cajero y Vendedor (Excluye Solo Lectura)
    Route::middleware('role:admin,jefe_taller,cajero,vendedor')->group(function (): void {
        Route::get('taller/crear', [WorkOrderController::class, 'create'])->name('taller.create');
        Route::post('taller', [WorkOrderController::class, 'store'])->name('taller.store');
        Route::post('taller/registro-rapido', [WorkOrderController::class, 'quickRegisterClientVehicle'])->name('taller.registro-rapido');
    });

    // Edición de ficha operativa de OT (asignar vehículo, cliente, mecánico, técnico, observaciones)
    Route::middleware('role:admin,jefe_taller,cajero')->group(function (): void {
        Route::put('taller/{orden}/ficha', [WorkOrderController::class, 'updateMetadata'])->name('taller.ficha.update')->whereNumber('orden');
    });

    // Fase 4: Taller y Órdenes de Trabajo (Core Operativo con Multifotos y Voucher Imprimible)
    Route::get('taller', [WorkOrderController::class, 'index'])->name('taller.index');
    Route::get('taller/{orden}', [WorkOrderController::class, 'show'])->name('taller.show')->whereNumber('orden');
    Route::get('taller/{orden}/imprimir', [WorkOrderController::class, 'print'])->name('taller.print')->whereNumber('orden');

    // Modificaciones técnicas en taller restringidas a Jefatura de Taller y Administradores
    Route::middleware('role:admin,jefe_taller')->group(function (): void {
        Route::post('taller/{orden}/items', [WorkOrderController::class, 'addItem'])->name('taller.items.store');
        Route::put('taller/{orden}/items/{item}', [WorkOrderController::class, 'updateItem'])->name('taller.items.update');
        Route::delete('taller/{orden}/items/{item}', [WorkOrderController::class, 'removeItem'])->name('taller.items.destroy');
        Route::post('taller/{orden}/fotos', [WorkOrderController::class, 'uploadPhoto'])->name('taller.fotos.store');
        Route::delete('taller/{orden}/fotos/{archivo}', [WorkOrderController::class, 'deletePhoto'])->name('taller.fotos.destroy');
        Route::post('taller/{orden}/finalizar', [WorkOrderController::class, 'complete'])->name('taller.complete');
        Route::post('taller/{orden}/anular', [WorkOrderController::class, 'cancel'])->name('taller.cancel');
    });

    // Módulo de Presupuestos / Cotizaciones Rápidas
    Route::middleware('role:admin,jefe_taller,cajero,vendedor')->group(function (): void {
        Route::get('presupuestos/crear', [PresupuestoController::class, 'create'])->name('presupuestos.create');
        Route::post('presupuestos', [PresupuestoController::class, 'store'])->name('presupuestos.store');
        Route::get('presupuestos/{presupuesto}/editar', [PresupuestoController::class, 'edit'])->name('presupuestos.edit')->whereNumber('presupuesto');
        Route::put('presupuestos/{presupuesto}', [PresupuestoController::class, 'update'])->name('presupuestos.update')->whereNumber('presupuesto');
        Route::post('presupuestos/{presupuesto}/convertir', [PresupuestoController::class, 'convertToWorkOrder'])->name('presupuestos.convertir')->whereNumber('presupuesto');
        Route::patch('presupuestos/{presupuesto}/estado', [PresupuestoController::class, 'updateStatus'])->name('presupuestos.estado')->whereNumber('presupuesto');
    });

    Route::middleware('role:admin,jefe_taller')->group(function (): void {
        Route::delete('presupuestos/{presupuesto}', [PresupuestoController::class, 'destroy'])->name('presupuestos.destroy')->whereNumber('presupuesto');
    });

    Route::get('presupuestos', [PresupuestoController::class, 'index'])->name('presupuestos.index');
    Route::get('presupuestos/{presupuesto}', [PresupuestoController::class, 'show'])->name('presupuestos.show')->whereNumber('presupuesto');
    Route::get('presupuestos/{presupuesto}/imprimir', [PresupuestoController::class, 'print'])->name('presupuestos.print')->whereNumber('presupuesto');

    // Fase 5: Módulo de Caja, Cobros Diarios y Servicios Rápidos (Cajero y Admin)
    Route::middleware('role:admin,cajero')->group(function (): void {
        Route::get('caja', [CajaController::class, 'index'])->name('caja.index');
        Route::post('caja/apertura', [CajaController::class, 'openSession'])->name('caja.open');
        Route::post('caja/{sesion}/cierre', [CajaController::class, 'closeSession'])->name('caja.close');
        Route::post('caja/cobros', [CajaController::class, 'storePayment'])->name('caja.payments.store');
        Route::post('caja/servicios-rapidos', [CajaController::class, 'quickService'])->name('caja.quick-service');
        Route::post('caja/movimientos', [CajaController::class, 'manualMovement'])->name('caja.movements.store');
        Route::post('caja/ordenes/{orden}/acumular', [CajaController::class, 'accumulateCharge'])->name('caja.orders.accumulate');
        Route::post('caja/ordenes/{orden}/descuento', [CajaController::class, 'applyDiscount'])->name('caja.orders.discount');
        Route::get('caja/cobros/{cobro}/recibo', [CajaController::class, 'receipt'])->name('caja.receipt');
        Route::post('caja/cobros/{cobro}/anular', [CajaController::class, 'cancelSale'])->name('caja.sales.cancel')->whereNumber('cobro');
    });

    // Acciones exclusivas de Administrador en Caja (eliminación sin rastro y corrección de fechas)
    Route::middleware('role:admin')->group(function (): void {
        Route::delete('caja/cobros/{cobro}/eliminar-sin-rastro', [CajaController::class, 'destroySaleWithoutTrace'])
            ->name('caja.sales.destroy-without-trace')
            ->whereNumber('cobro');
        Route::patch('caja/movimientos/{movimiento}/fecha', [CajaController::class, 'updateMovementDate'])
            ->name('caja.movements.update-date')
            ->whereNumber('movimiento');
        Route::patch('caja/cobros/{cobro}/fecha', [CajaController::class, 'updateSaleDate'])
            ->name('caja.sales.update-date')
            ->whereNumber('cobro');
    });

    // Fase 6: Cuentas Corrientes y Facturación Tradicional (Cajero y Admin)
    Route::middleware('role:admin,cajero')->group(function (): void {
        Route::get('facturas', [FacturacionController::class, 'index'])->name('facturas.index');
        Route::get('facturas/proximo-numero', [FacturacionController::class, 'nextNumber'])->name('facturas.next-number');
        Route::post('facturas/consolidar', [FacturacionController::class, 'consolidate'])->name('facturas.consolidar');
        Route::post('facturas/acumular-cliente', [FacturacionController::class, 'accumulateToClient'])->name('facturas.acumular-cliente');
        Route::post('facturas/quitar-acumulacion', [FacturacionController::class, 'removeAccumulation'])->name('facturas.quitar-acumulacion');
        Route::post('facturas/clientes-rapido', [FacturacionController::class, 'quickStoreClient'])->name('facturas.clientes-rapido');
        Route::get('facturas/{factura}', [FacturacionController::class, 'show'])->name('facturas.show');
        Route::get('facturas/{factura}/imprimir', [FacturacionController::class, 'print'])->name('facturas.print');
        Route::post('facturas/{factura}/anular', [FacturacionController::class, 'anular'])->name('facturas.anular');
        Route::post('facturas/{factura}/cobrar', [FacturacionController::class, 'pay'])->name('facturas.pay');
        Route::post('facturas/alerta-fin-mes/test-email', [FacturacionController::class, 'sendTestAlertEmail'])->name('facturas.alerta-fin-mes.test-email');

        Route::get('cuentas-corrientes', [CuentaCorrienteController::class, 'index'])->name('cuentas-corrientes.index');
        Route::get('clientes/{cliente}/cuenta-corriente', [CuentaCorrienteController::class, 'show'])->name('clientes.cuenta-corriente');
    });

    // Cuentas por Pagar a Proveedores (Admin, Jefe de Taller, Cajero)
    Route::middleware('role:admin,jefe_taller,cajero')->group(function (): void {
        Route::get('cuentas-pagar', [CuentaPagarController::class, 'index'])->name('cuentas-pagar.index');
        Route::get('cuentas-pagar/{proveedor}', [CuentaPagarController::class, 'show'])->name('cuentas-pagar.show')->whereNumber('proveedor');
        Route::post('cuentas-pagar/{proveedor}/pagos', [CuentaPagarController::class, 'storePago'])->name('cuentas-pagar.pagos.store')->whereNumber('proveedor');
    });

    // Fase 7: Gastos Operativos (Restringido a Cajero y Administración)
    Route::middleware('role:admin,cajero')->group(function (): void {
        Route::resource('categorias-gasto', CategoriaGastoController::class)
            ->parameters(['categorias-gasto' => 'categoriaGasto'])
            ->except(['create', 'show', 'edit']);
        Route::resource('gastos', GastoOperativoController::class)->except(['create', 'edit']);
        Route::post('gastos/{gasto}/anular', [GastoOperativoController::class, 'anular'])->name('gastos.anular');
    });

    // Liquidación de Salarios estrictamente para Administración
    Route::middleware('role:admin')->group(function (): void {
        Route::get('liquidaciones/comisiones/calcular', [LiquidacionSalarioController::class, 'calculateCommissions'])->name('liquidaciones.comisiones.calcular');
        Route::resource('liquidaciones', LiquidacionSalarioController::class)
            ->parameters(['liquidaciones' => 'liquidacion'])
            ->only(['index', 'store', 'show']);
    });

    // Fase 8: Dashboard, Reportes de Utilidad Real (IVA) y Métricas (Restringido a Administración)
    Route::middleware('role:admin')->group(function (): void {
        Route::post('dashboard/refresh-cache', [DashboardController::class, 'refreshCache'])->name('dashboard.refresh-cache');
        Route::get('reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('reportes/utilidad', [ReporteController::class, 'utilidad'])->name('reportes.utilidad');
        Route::get('reportes/taller', [ReporteController::class, 'taller'])->name('reportes.taller');
        Route::get('reportes/iva', [ReporteController::class, 'iva'])->name('reportes.iva');
        Route::get('reportes/export/ventas', [ReporteController::class, 'exportVentas'])->name('reportes.export.ventas');
        Route::get('reportes/export/iva', [ReporteController::class, 'exportIva'])->name('reportes.export.iva');

        // Fase 9: Auditoría del Sistema
        Route::get('auditorias', [AuditoriaController::class, 'index'])->name('auditorias.index');
    });
});
