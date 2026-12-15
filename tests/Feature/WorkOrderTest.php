<?php

use App\Enums\CargoEmpleado;
use App\Enums\EstadoFacturacion;
use App\Enums\EstadoOperativoOrden;
use App\Enums\EstadoSesionCaja;
use App\Enums\RolUsuario;
use App\Enums\TipoCliente;
use App\Enums\TipoItem;
use App\Enums\TipoMarca;
use App\Enums\TipoMovimientoStock;
use App\Models\ArchivoAdjunto;
use App\Models\Caja;
use App\Models\CatalogoServicio;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Marca;
use App\Models\MovimientoStock;
use App\Models\Orden;
use App\Models\OrdenTrabajo;
use App\Models\Producto;
use App\Models\SesionCaja;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

test('guests are redirected to login when accessing workshop routes', function () {
    $this->get(route('taller.index'))->assertRedirect(route('login'));
    $this->get(route('taller.create'))->assertRedirect(route('login'));
});

test('user can view workshop index and create page with tenant isolation', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
    ]);

    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
    ]);

    // Index view
    $responseIndex = $this->actingAs($user)->get(route('taller.index'));
    $responseIndex->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Taller/Index')
            ->has('ordenes.data', 1)
            ->where('ordenes.data.0.numero_orden', $orden->numero_orden)
            ->has('stats')
        );

    // Create view
    $responseCreate = $this->actingAs($user)->get(route('taller.create'));
    $responseCreate->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Taller/Create')
            ->has('clientes')
            ->has('vehiculos')
            ->has('tecnicos')
            ->has('productos')
            ->has('servicios')
        );
});

test('user can create a work order for vehicle reception', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'kilometraje_actual' => 80000,
    ]);
    $tecnico = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'cargo' => CargoEmpleado::Alineador->value,
    ]);

    $payload = [
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'tecnico_principal_id' => $tecnico->id,
        'kilometraje_ingreso' => 85200,
        'diagnostico_ingreso' => 'Desviación hacia la derecha a 90 km/h y desgaste irregular interno en cubierta delantera derecha.',
        'observaciones' => 'Vehículo recepcionado con rueda de auxilio desinflada.',
    ];

    $response = $this->actingAs($user)->post(route('taller.store'), $payload);

    $orden = Orden::where('tenant_id', $tenant->id)->first();
    expect($orden)->not->toBeNull();
    $response->assertRedirect(route('taller.show', $orden->id));

    expect($orden->origen->value)->toBe('taller');
    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::EnProceso->value);
    expect($orden->cliente_id)->toBe($cliente->id);
    expect($orden->vehiculo_id)->toBe($vehiculo->id);
    expect($orden->numero_orden)->toStartWith('OT-');

    $ot = $orden->ordenTrabajo;
    expect($ot)->not->toBeNull();
    expect($ot->kilometraje_ingreso)->toBe(85200);
    expect($ot->tecnico_principal_id)->toBe($tecnico->id);

    // Mileage updated on vehicle
    $vehiculo->refresh();
    expect($vehiculo->kilometraje_actual)->toBe(85200);
});

test('user can create a work order specifying only vehiculo_id and leaving all other fields null', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'kilometraje_actual' => 50000,
    ]);

    $response = $this->actingAs($user)->post(route('taller.store'), [
        'vehiculo_id' => $vehiculo->id,
    ]);

    $response->assertSessionHasNoErrors();
    $orden = Orden::where('tenant_id', $tenant->id)->first();
    expect($orden)->not->toBeNull();
    $response->assertRedirect(route('taller.show', $orden->id));

    expect($orden->vehiculo_id)->toBe($vehiculo->id);
    expect($orden->cliente_id)->toBe($cliente->id);
    expect($orden->ordenTrabajo)->not->toBeNull();
    expect($orden->ordenTrabajo->kilometraje_ingreso)->toBe(50000);
    expect($orden->ordenTrabajo->tecnico_principal_id)->toBeNull();
    expect($orden->ordenTrabajo->diagnostico_ingreso)->toBeNull();
});

test('user can create a work order with initial items loaded during reception', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'kilometraje_actual' => 60000,
    ]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Láser 3D',
        'precio_base' => 150000,
        'tasa_iva' => 10,
    ]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta 195/65 R15',
        'costo_unitario_actual' => 300000,
        'precio_venta_sugerido' => 450000,
        'tasa_iva' => 10,
        'stock_actual' => 8,
    ]);

    $payload = [
        'vehiculo_id' => $vehiculo->id,
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'producto_id' => null,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 150000,
            ],
            [
                'tipo_item' => 'producto',
                'catalogo_servicio_id' => null,
                'producto_id' => $producto->id,
                'cantidad' => 2,
                'precio_unitario_con_iva' => 450000,
            ],
        ],
    ];

    $response = $this->actingAs($user)->post(route('taller.store'), $payload);
    $response->assertSessionHasNoErrors();

    $orden = Orden::where('tenant_id', $tenant->id)->with('items')->first();
    expect($orden)->not->toBeNull();
    $response->assertRedirect(route('taller.show', $orden->id));

    expect($orden->items)->toHaveCount(2);
    expect((float) $orden->total_general)->toBe(1050000.0);
    expect((float) $orden->saldo_pendiente)->toBe(1050000.0);
    expect((float) $orden->subtotal_bruto)->toBe(1050000.0);
    expect((float) $orden->total_iva_10)->toBe(95454.54);
});

test('user can add, update and remove unified items with automated VAT and historical costs', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);
    $tecnico = Empleado::factory()->create(['tenant_id' => $tenant->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Goodyear Assurance 185/65 R15',
        'costo_unitario_actual' => 320000,
        'precio_venta_sugerido' => 440000,
        'tasa_iva' => 10,
        'stock_actual' => 10,
    ]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Láser 3D Tren Delantero',
        'costo_operativo_estimado' => 15000,
        'precio_base' => 110000,
        'tasa_iva' => 10,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
    ]);

    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
    ]);

    // 1. Add Service Item
    $resService = $this->actingAs($user)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => $servicio->id,
        'tecnico_ejecutor_id' => $tecnico->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 110000,
        'descuento_monto' => 0,
    ]);
    $resService->assertSessionHasNoErrors();

    // 2. Add Product Item
    $resProduct = $this->actingAs($user)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 2,
        'precio_unitario_con_iva' => 440000,
        'descuento_monto' => 10000, // 430000 net each
    ]);
    $resProduct->assertSessionHasNoErrors();

    $orden->refresh();
    expect($orden->items)->toHaveCount(2);

    $serviceItem = $orden->items->where('tipo_item', TipoItem::Servicio)->first();
    expect((float) $serviceItem->costo_unitario_historico)->toBe(15000.0);
    expect((float) $serviceItem->precio_final_unitario)->toBe(110000.0);
    expect((float) $serviceItem->subtotal_bruto)->toBe(110000.0);
    expect((float) $serviceItem->subtotal_iva)->toBe(10000.0); // 110.000 / 11 = 10.000
    expect((float) $serviceItem->subtotal_neto_sin_iva)->toBe(100000.0);

    $productItem = $orden->items->where('tipo_item', TipoItem::Producto)->first();
    expect((float) $productItem->costo_unitario_historico)->toBe(320000.0);
    expect((float) $productItem->cantidad)->toBe(2.0);
    expect((float) $productItem->precio_final_unitario)->toBe(430000.0);
    expect((float) $productItem->subtotal_bruto)->toBe(860000.0); // 2 * 430.000 = 860.000

    // Order Totals
    // Subtotal Bruto without discount: (1 * 110.000) + (2 * 440.000) = 990.000
    // Descuento total: 2 * 10.000 = 20.000
    // Total General: 110.000 + 860.000 = 970.000
    expect((float) $orden->subtotal_bruto)->toBe(990000.0);
    expect((float) $orden->descuento_total)->toBe(20000.0);
    expect((float) $orden->total_general)->toBe(970000.0);
    expect((float) $orden->saldo_pendiente)->toBe(970000.0);

    // 3. Update Item (change quantity of service to 2)
    $this->actingAs($user)->put(route('taller.items.update', ['orden' => $orden->id, 'item' => $serviceItem->id]), [
        'cantidad' => 2,
    ])->assertSessionHasNoErrors();

    $serviceItem->refresh();
    expect((float) $serviceItem->cantidad)->toBe(2.0);
    expect((float) $serviceItem->subtotal_bruto)->toBe(220000.0);

    // 4. Remove Item
    $this->actingAs($user)->delete(route('taller.items.destroy', ['orden' => $orden->id, 'item' => $serviceItem->id]))
        ->assertSessionHasNoErrors();

    $orden->refresh();
    expect($orden->items)->toHaveCount(1);
    expect((float) $orden->total_general)->toBe(860000.0);
});

test('user can upload, categorize and delete evidence photos across 3 stages', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
    ]);

    $ot = OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
    ]);

    // 1. Upload photo to 'ingreso'
    $fileIngreso = UploadedFile::fake()->create('tablero_odometro.jpg', 200, 'image/jpeg');
    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => $fileIngreso,
        'categoria_archivo' => 'ingreso',
    ])->assertSessionHasNoErrors();

    // 2. Upload photo to 'proceso'
    $fileProceso = UploadedFile::fake()->create('pantalla_alineadora_3d.jpg', 250, 'image/jpeg');
    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => $fileProceso,
        'categoria_archivo' => 'proceso',
    ])->assertSessionHasNoErrors();

    // 3. Upload photo to 'egreso'
    $fileEgreso = UploadedFile::fake()->create('cubiertas_instaladas.jpg', 300, 'image/jpeg');
    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => $fileEgreso,
        'categoria_archivo' => 'egreso',
    ])->assertSessionHasNoErrors();

    $ot->refresh();
    expect($ot->archivos)->toHaveCount(3);
    expect($ot->fotosIngreso)->toHaveCount(1);
    expect($ot->fotosProceso)->toHaveCount(1);
    expect($ot->fotosEgreso)->toHaveCount(1);

    $fotoIngreso = $ot->fotosIngreso->first();
    Storage::disk('public')->assertExists($fotoIngreso->ruta_storage);
    expect($fotoIngreso->url)->toContain('/storage/');

    // 4. Delete photo
    $this->actingAs($user)->delete(route('taller.fotos.destroy', ['orden' => $orden->id, 'archivo' => $fotoIngreso->id]))
        ->assertSessionHasNoErrors();

    Storage::disk('public')->assertMissing($fotoIngreso->ruta_storage);
    expect(ArchivoAdjunto::find($fotoIngreso->id))->toBeNull();
});

test('milestone fase 4: crear una orden de trabajo, adjuntar 4 fotos, imputar 1 alineacion + 2 cubiertas, completarla y verificar el descuento inmediato de stock fisico', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Transportes & Logística del Este S.A.',
        'ruc_ci' => '80045678-9',
    ]);
    $vehiculo = Vehiculo::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'AAB123',
        'modelo' => 'Toyota Hilux 4x4',
        'kilometraje_actual' => 110000,
    ]);
    $tecnico = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre_completo' => 'Juan Ramón Alvarenga',
        'cargo' => CargoEmpleado::Alineador->value,
    ]);

    // 1 Cubierta con stock inicial = 12 unidades
    $cubierta = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Cubierta Bridgestone Dueler A/T 265/70 R16',
        'medida_cubierta' => '265/70 R16',
        'stock_actual' => 12.0,
        'costo_unitario_actual' => 850000,
        'precio_venta_sugerido' => 1150000,
        'tasa_iva' => 10,
    ]);

    // 1 Servicio de Alineación
    $alineacion = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación Computarizada 3D Camioneta',
        'precio_base' => 180000,
        'costo_operativo_estimado' => 20000,
        'tasa_iva' => 10,
    ]);

    // PASO 1: Crear la orden de trabajo (recepción de vehículo a 112.500 km)
    $createResponse = $this->actingAs($user)->post(route('taller.store'), [
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'tecnico_principal_id' => $tecnico->id,
        'kilometraje_ingreso' => 112500,
        'diagnostico_ingreso' => 'Desgaste severo en cubiertas delanteras y volante tirando a la banquina.',
        'observaciones' => 'Se sugiere rotación y alineación completa.',
    ]);

    $orden = Orden::where('tenant_id', $tenant->id)->first();
    expect($orden)->not->toBeNull();
    $createResponse->assertRedirect(route('taller.show', $orden->id));
    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::EnProceso->value);

    // PASO 2: Adjuntar 4 fotos de evidencia (2 ingreso, 1 proceso, 1 egreso)
    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => UploadedFile::fake()->create('ingreso_odometro.jpg', 200, 'image/jpeg'),
        'categoria_archivo' => 'ingreso',
    ])->assertSessionHasNoErrors();

    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => UploadedFile::fake()->create('ingreso_desgaste_cubiertas.jpg', 200, 'image/jpeg'),
        'categoria_archivo' => 'ingreso',
    ])->assertSessionHasNoErrors();

    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => UploadedFile::fake()->create('proceso_pantalla_alineadora.jpg', 250, 'image/jpeg'),
        'categoria_archivo' => 'proceso',
    ])->assertSessionHasNoErrors();

    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => UploadedFile::fake()->create('egreso_cubiertas_nuevas.jpg', 300, 'image/jpeg'),
        'categoria_archivo' => 'egreso',
    ])->assertSessionHasNoErrors();

    $ot = $orden->ordenTrabajo;
    $ot->refresh();
    expect($ot->archivos)->toHaveCount(4);
    expect($ot->fotosIngreso)->toHaveCount(2);
    expect($ot->fotosProceso)->toHaveCount(1);
    expect($ot->fotosEgreso)->toHaveCount(1);

    // PASO 3: Imputar 1 alineación + 2 cubiertas
    // 1 Alineación
    $this->actingAs($user)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'servicio',
        'catalogo_servicio_id' => $alineacion->id,
        'tecnico_ejecutor_id' => $tecnico->id,
        'cantidad' => 1,
        'precio_unitario_con_iva' => 180000,
        'descuento_monto' => 0,
    ])->assertSessionHasNoErrors();

    // 2 Cubiertas Bridgestone
    $this->actingAs($user)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'producto',
        'producto_id' => $cubierta->id,
        'cantidad' => 2,
        'precio_unitario_con_iva' => 1150000,
        'descuento_monto' => 0,
    ])->assertSessionHasNoErrors();

    $orden->refresh();
    expect($orden->items)->toHaveCount(2);
    // Total general = 180.000 + (2 * 1.150.000) = 2.480.000 Gs.
    expect((float) $orden->total_general)->toBe(2480000.0);

    // Verificar que ANTES de finalizar, el stock sigue intacto en 12 unidades
    $cubierta->refresh();
    expect((float) $cubierta->stock_actual)->toBe(12.0);

    // PASO 4: Completar la orden de trabajo (pasa a caja)
    $completeResponse = $this->actingAs($user)->post(route('taller.complete', $orden->id), [
        'trabajo_realizado' => 'Montaje de 2 cubiertas nuevas con balanceo dinámico y alineación 3D delantera.',
        'proximo_servicio_km' => 122500,
        'proximo_servicio_fecha' => now()->addMonths(6)->toDateString(),
        'valores_alineacion' => [
            'convergencia_del' => '+0.05°',
            'camber_del' => '-0.15°',
            'caster_del' => '+2.30°',
            'alineacion_tras' => '0.00°',
        ],
    ]);

    $completeResponse->assertRedirect(route('taller.show', $orden->id));
    $completeResponse->assertSessionHas('success');

    $orden->refresh();
    $ot->refresh();

    // Verificar pase a caja y estado operativo
    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::FinalizadaTaller->value);
    expect($ot->fecha_finalizacion)->not->toBeNull();
    expect($ot->proximo_servicio_km)->toBe(122500);
    expect($ot->valores_alineacion['convergencia_del'])->toBe('+0.05°');

    // PASO 5: VERIFICAR EL DESCUENTO INMEDIATO DE STOCK FÍSICO EN KARDEX
    $cubierta->refresh();
    // 12.0 - 2.0 = 10.0
    expect((float) $cubierta->stock_actual)->toBe(10.0);

    // Constatar movimiento en Kardex
    $movimientoKardex = MovimientoStock::where('producto_id', $cubierta->id)
        ->where('origen_type', Orden::class)
        ->where('origen_id', $orden->id)
        ->first();

    expect($movimientoKardex)->not->toBeNull();
    expect($movimientoKardex->tipo)->toBe(TipoMovimientoStock::EgresoTaller);
    expect((float) $movimientoKardex->cantidad)->toBe(2.0);
    expect((float) $movimientoKardex->stock_resultante)->toBe(10.0);
    expect((float) $movimientoKardex->costo_unitario_momento)->toBe(850000.0);
});

test('user can cancel an order in workshop and reverse stock if already finalized', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $producto = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'stock_actual' => 5.0,
        'costo_unitario_actual' => 200000,
        'precio_venta_sugerido' => 300000,
        'tasa_iva' => 10,
    ]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
    ]);

    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
    ]);

    // Add item
    $this->actingAs($user)->post(route('taller.items.store', $orden->id), [
        'tipo_item' => 'producto',
        'producto_id' => $producto->id,
        'cantidad' => 2,
    ]);

    // Finalize order (deducts 2 from 5 => 3)
    $this->actingAs($user)->post(route('taller.complete', $orden->id), [
        'trabajo_realizado' => 'Instalación de productos',
    ]);

    $producto->refresh();
    expect((float) $producto->stock_actual)->toBe(3.0);

    // Cancel order -> must restore 2 to stock (3 + 2 = 5)
    $this->actingAs($user)->post(route('taller.cancel', $orden->id), [
        'motivo' => 'Vehículo retirado sin conformidad por desperfecto ajeno.',
    ])->assertSessionHasNoErrors();

    $orden->refresh();
    $producto->refresh();

    expect($orden->estado_operativo->value)->toBe(EstadoOperativoOrden::Anulada->value);
    expect($orden->anulacion_motivo)->toBe('Vehículo retirado sin conformidad por desperfecto ajeno.');
    expect((float) $producto->stock_actual)->toBe(5.0);

    $reversalKardex = MovimientoStock::where('producto_id', $producto->id)
        ->where('tipo', TipoMovimientoStock::AnulacionVenta)
        ->first();

    expect($reversalKardex)->not->toBeNull();
    expect((float) $reversalKardex->stock_resultante)->toBe(5.0);
});

test('authorized user can quickly register new client and new vehicle in one step', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::JefeTaller,
    ]);
    $marca = Marca::create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Toyota',
        'tipo' => TipoMarca::Vehiculo,
    ]);

    $response = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
        'nombre_razon_social' => 'Carlos Benítez',
        'ruc_ci' => '3456789-0',
        'telefono' => '0981223344',
        'patente' => 'ABC 123',
        'marca_id' => $marca->id,
        'modelo' => 'Corolla Cross',
        'color' => 'Plateado',
        'anio' => 2023,
        'kilometraje_actual' => 45000,
        'medida_cubierta_habitual' => '225/50 R18',
    ]);

    $response->assertCreated();
    $response->assertJson([
        'success' => true,
        'cliente' => [
            'nombre_razon_social' => 'Carlos Benítez',
            'ruc_ci' => '3456789-0',
            'telefono' => '0981223344',
        ],
        'vehiculo' => [
            'patente' => 'ABC123',
            'modelo' => 'Corolla Cross',
            'color' => 'Plateado',
            'anio' => 2023,
            'kilometraje_actual' => 45000,
            'medida_cubierta_habitual' => '225/50 R18',
        ],
    ]);

    $this->assertDatabaseHas('clientes', [
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Carlos Benítez',
        'ruc_ci' => '3456789-0',
    ]);

    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenant->id,
        'patente' => 'ABC123',
        'modelo' => 'Corolla Cross',
        'marca_id' => $marca->id,
    ]);
});

test('authorized user can quickly register new vehicle for existing client', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Vendedor,
    ]);
    $cliente = Cliente::create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Agroganadera del Norte S.A.',
        'ruc_ci' => '80055443-2',
    ]);

    $response = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
        'cliente_id' => $cliente->id,
        'patente' => 'AGR 001',
        'modelo' => 'Hilux Revo',
        'color' => 'Blanco',
        'kilometraje_actual' => 110000,
    ]);

    $response->assertCreated();
    $response->assertJson([
        'success' => true,
        'cliente' => [
            'id' => $cliente->id,
            'nombre_razon_social' => 'Agroganadera del Norte S.A.',
        ],
        'vehiculo' => [
            'patente' => 'AGR001',
            'modelo' => 'Hilux Revo',
            'cliente_id' => $cliente->id,
        ],
    ]);

    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'AGR001',
        'modelo' => 'Hilux Revo',
    ]);
});

test('quick registration fails when plate already exists in same tenant', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    Vehiculo::create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'patente' => 'DUP123',
        'modelo' => 'Golf GTI',
    ]);

    $response = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
        'nombre_razon_social' => 'Otro Cliente',
        'patente' => 'dup-123',
        'modelo' => 'Golf Nuevo',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['patente']);
});

test('roles admin, jefe_taller, cajero and vendedor can use quick registration while lectura is forbidden', function () {
    $tenant = Tenant::factory()->create();

    $rolesAllowed = [
        RolUsuario::Admin,
        RolUsuario::JefeTaller,
        RolUsuario::Cajero,
        RolUsuario::Vendedor,
    ];

    foreach ($rolesAllowed as $index => $rol) {
        $user = User::factory()->create([
            'tenant_id' => $tenant->id,
            'rol' => $rol,
        ]);

        $response = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
            'nombre_razon_social' => "Cliente Rol {$rol->value}",
            'patente' => "ROL00{$index}",
            'modelo' => 'Modelo Prueba',
        ]);

        $response->assertCreated();
    }

    $userLectura = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Lectura,
    ]);

    $responseLectura = $this->actingAs($userLectura)->postJson(route('taller.registro-rapido'), [
        'nombre_razon_social' => 'Cliente Bloqueado',
        'patente' => 'BLK001',
        'modelo' => 'Bloqueado',
    ]);

    $responseLectura->assertForbidden();
});

test('quick registration isolates tenants and prevents cross tenant client linking', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();

    $userA = User::factory()->create(['tenant_id' => $tenantA->id]);
    $clienteB = Cliente::create([
        'tenant_id' => $tenantB->id,
        'nombre_razon_social' => 'Cliente de Empresa B',
        'ruc_ci' => '888888-8',
    ]);

    $response = $this->actingAs($userA)->postJson(route('taller.registro-rapido'), [
        'cliente_id' => $clienteB->id,
        'patente' => 'ISO001',
        'modelo' => 'Intento Aislado',
    ]);

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['cliente_id']);
});

test('quick registration can link an external mechanic and enforces tenant isolation on mecanico_id', function () {
    $tenant = Tenant::factory()->create();
    $otherTenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::JefeTaller]);

    $mecanico = Cliente::create([
        'tenant_id' => $tenant->id,
        'nombre_razon_social' => 'Taller Mecánico El Rayo',
        'tipo_cliente' => TipoCliente::TallerMecanico,
        'telefono' => '0981 555666',
    ]);

    $mecanicoOtroTenant = Cliente::create([
        'tenant_id' => $otherTenant->id,
        'nombre_razon_social' => 'Taller Externo Otro Tenant',
        'tipo_cliente' => TipoCliente::TallerMecanico,
    ]);

    $this->actingAs($user)->get(route('taller.create'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Taller/Create')
            ->has('mecanicos', 1)
            ->where('mecanicos.0.id', $mecanico->id)
        );

    $response = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
        'nombre_razon_social' => 'María Gómez',
        'patente' => 'MEC 777',
        'modelo' => 'Tucson',
        'mecanico_id' => $mecanico->id,
        'mecanico_nombre' => 'Ramón Valdés',
        'mecanico_telefono' => '0981 889900',
    ]);

    $response->assertCreated();
    $response->assertJson([
        'success' => true,
        'vehiculo' => [
            'patente' => 'MEC777',
            'mecanico_id' => $mecanico->id,
            'mecanico_nombre' => 'Ramón Valdés',
            'mecanico_telefono' => '0981 889900',
            'mecanico' => [
                'id' => $mecanico->id,
                'nombre_razon_social' => 'Taller Mecánico El Rayo',
            ],
        ],
    ]);

    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenant->id,
        'patente' => 'MEC777',
        'mecanico_id' => $mecanico->id,
        'mecanico_nombre' => 'Ramón Valdés',
        'mecanico_telefono' => '0981 889900',
    ]);

    $crossTenantResponse = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
        'nombre_razon_social' => 'Cliente Aislado',
        'patente' => 'MEC 888',
        'modelo' => 'Sportage',
        'mecanico_id' => $mecanicoOtroTenant->id,
    ]);

    $crossTenantResponse->assertUnprocessable();
    $crossTenantResponse->assertJsonValidationErrors(['mecanico_id']);
});

test('quick registration allows creating a vehicle without client and without mechanic', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::JefeTaller]);

    $response = $this->actingAs($user)->postJson(route('taller.registro-rapido'), [
        'patente' => 'SIN 001',
        'modelo' => 'Hilux 4x4',
    ]);

    $response->assertCreated();
    $response->assertJson([
        'success' => true,
        'cliente' => null,
        'vehiculo' => [
            'patente' => 'SIN001',
            'modelo' => 'Hilux 4x4',
            'cliente_id' => null,
            'mecanico_id' => null,
        ],
    ]);

    $this->assertDatabaseHas('vehiculos', [
        'tenant_id' => $tenant->id,
        'patente' => 'SIN001',
        'modelo' => 'Hilux 4x4',
        'cliente_id' => null,
        'mecanico_id' => null,
    ]);
    expect(Cliente::where('tenant_id', $tenant->id)->count())->toBe(0);
});

test('user can register a work order with reception checklist and vehicle inspection report', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $payload = [
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'kilometraje_ingreso' => 84200,
        'diagnostico_ingreso' => 'Revisión y cambio de cubiertas',
        'observaciones' => 'Vehículo ingresado para revisión completa',
        'checklist_recepcion' => [
            'nivel_combustible' => '1/2',
            'rueda_auxilio' => true,
            'llave_cruz' => true,
            'gato_hidraulico' => true,
            'tuerca_seguridad' => false,
            'documentos_vehiculo' => true,
            'antena' => true,
            'taza_rueda' => true,
            'luces_funcionando' => true,
            'rayones_abolladuras' => 'Rayón leve en puerta delantera derecha',
            'observaciones_recepcion' => 'Rueda de auxilio calibrada a 32 PSI',
        ],
    ];

    $response = $this->actingAs($user)->post(route('taller.store'), $payload);

    $orden = Orden::where('tenant_id', $tenant->id)->first();
    expect($orden)->not->toBeNull();
    $response->assertRedirect(route('taller.show', $orden->id));

    $ot = $orden->ordenTrabajo;
    expect($ot)->not->toBeNull();
    expect($ot->checklist_recepcion)->toBeArray();
    expect($ot->checklist_recepcion['nivel_combustible'])->toBe('1/2');
    expect($ot->checklist_recepcion['rueda_auxilio'])->toBeTrue();
    expect($ot->checklist_recepcion['tuerca_seguridad'])->toBeFalse();
    expect($ot->checklist_recepcion['rayones_abolladuras'])->toBe('Rayón leve en puerta delantera derecha');
});

test('reception checklist is rendered in work order show and printable voucher', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
    ]);

    OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
        'checklist_recepcion' => [
            'nivel_combustible' => 'lleno',
            'rueda_auxilio' => true,
            'llave_cruz' => true,
            'gato_hidraulico' => true,
            'tuerca_seguridad' => true,
            'rayones_abolladuras' => 'Sin detalles',
        ],
    ]);

    $showResp = $this->actingAs($user)->get(route('taller.show', $orden->id));
    $showResp->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Taller/Show')
            ->where('orden.orden_trabajo.checklist_recepcion.nivel_combustible', 'lleno')
            ->where('orden.orden_trabajo.checklist_recepcion.rueda_auxilio', true)
        );

    $printResp = $this->actingAs($user)->get(route('taller.print', $orden->id));
    $printResp->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Taller/Print')
            ->where('orden.orden_trabajo.checklist_recepcion.nivel_combustible', 'lleno')
        );
});

test('checklist_recepcion is optional and defaults to null when omitted or explicitly passed as null', function () {
    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    // Case 1: explicitly passed as null
    $resp1 = $this->actingAs($user)->post(route('taller.store'), [
        'vehiculo_id' => $vehiculo->id,
        'checklist_recepcion' => null,
    ]);
    $resp1->assertSessionHasNoErrors();
    $orden1 = Orden::where('tenant_id', $tenant->id)->latest('id')->first();
    expect($orden1->ordenTrabajo->checklist_recepcion)->toBeNull();

    // Case 2: omitted completely from payload
    $resp2 = $this->actingAs($user)->post(route('taller.store'), [
        'vehiculo_id' => $vehiculo->id,
    ]);
    $resp2->assertSessionHasNoErrors();
    $orden2 = Orden::where('tenant_id', $tenant->id)->latest('id')->first();
    expect($orden2->ordenTrabajo->checklist_recepcion)->toBeNull();
});

test('work order photo upload resizes large images and converts them to compact webp', function () {
    Storage::fake('public');

    $tenant = Tenant::factory()->create();
    $user = User::factory()->create(['tenant_id' => $tenant->id]);
    $cliente = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $cliente->id]);

    $orden = Orden::factory()->create([
        'tenant_id' => $tenant->id,
        'cliente_id' => $cliente->id,
        'vehiculo_id' => $vehiculo->id,
        'origen' => 'taller',
        'estado_operativo' => EstadoOperativoOrden::EnProceso,
    ]);

    $ot = OrdenTrabajo::factory()->create([
        'tenant_id' => $tenant->id,
        'orden_id' => $orden->id,
        'vehiculo_id' => $vehiculo->id,
    ]);

    $largeImage = UploadedFile::fake()->image('foto_camara.png', 2400, 1800);

    $this->actingAs($user)->post(route('taller.fotos.store', $orden->id), [
        'foto' => $largeImage,
        'categoria_archivo' => 'ingreso',
    ])->assertSessionHasNoErrors();

    $archivo = $ot->fotosIngreso()->first();
    expect($archivo)->not->toBeNull();
    expect($archivo->mime_type)->toBe('image/webp');
    expect($archivo->ruta_storage)->toEndWith('.webp');
    Storage::disk('public')->assertExists($archivo->ruta_storage);

    $storedContents = Storage::disk('public')->get($archivo->ruta_storage);
    $dimensions = getimagesizefromstring($storedContents);

    expect($dimensions)->not->toBeFalse();
    expect($dimensions[0])->toBe(1280);
    expect($dimensions[1])->toBe(960);
    expect($archivo->peso_bytes)->toBe(strlen($storedContents));
});

test('quick service creates an executed work order without vehicle and notifies until completed', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $caja = Caja::factory()->create(['tenant_id' => $tenant->id]);
    $sesion = SesionCaja::factory()->create([
        'tenant_id' => $tenant->id,
        'caja_id' => $caja->id,
        'cajero_user_id' => $admin->id,
        'estado' => EstadoSesionCaja::Abierta,
    ]);

    $servicio = CatalogoServicio::factory()->create([
        'tenant_id' => $tenant->id,
        'nombre' => 'Alineación 3D Rápida',
        'precio_base' => 120000,
    ]);

    $tecnico = Empleado::factory()->create([
        'tenant_id' => $tenant->id,
        'cargo' => CargoEmpleado::Alineador,
        'activo' => true,
    ]);

    // 1. Crear venta rápida solo con ítems (sin vehículo, sin cliente específico, sin técnico)
    $this->actingAs($admin)->post(route('caja.quick-service'), [
        'sesion_caja_id' => $sesion->id,
        'items' => [
            [
                'tipo_item' => 'servicio',
                'catalogo_servicio_id' => $servicio->id,
                'cantidad' => 1,
                'precio_unitario_con_iva' => 120000,
            ],
        ],
        'metodos_pago' => [
            ['metodo_pago' => 'efectivo', 'monto' => 120000],
        ],
    ])->assertSessionHasNoErrors();

    $orden = Orden::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
    expect($orden->numero_orden)->toStartWith('OT-');
    expect($orden->origen->value)->toBe('taller');
    expect($orden->estado_operativo)->toBe(EstadoOperativoOrden::Completada);
    expect($orden->vehiculo_id)->toBeNull();
    expect($orden->ordenTrabajo)->not->toBeNull();
    expect($orden->ordenTrabajo->vehiculo_id)->toBeNull();
    expect($orden->ordenTrabajo->requiere_completar_ficha)->toBeTrue();

    // Debe aparecer en /taller y en la notificación compartida
    $this->actingAs($admin)->get(route('taller.index', ['pendientes_ficha' => 1]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('ordenes.data', 1)
            ->where('ordenes.data.0.id', $orden->id)
            ->where('ordenesPendientesFicha.count', 1)
        );

    // 2. Completar ficha asignando vehículo, cliente real, técnico principal y técnico por ítem
    $clienteReal = Cliente::factory()->create(['tenant_id' => $tenant->id, 'ruc_ci' => '4567890-1']);
    $vehiculo = Vehiculo::factory()->create(['tenant_id' => $tenant->id, 'cliente_id' => $clienteReal->id]);
    $itemServicio = $orden->items()->firstOrFail();

    $this->actingAs($admin)->put(route('taller.ficha.update', $orden->id), [
        'vehiculo_id' => $vehiculo->id,
        'cliente_id' => $clienteReal->id,
        'tecnico_principal_id' => $tecnico->id,
        'kilometraje_ingreso' => 98500,
        'trabajo_realizado' => 'Alineación completa delantera',
        'item_tecnicos' => [
            ['id' => $itemServicio->id, 'tecnico_ejecutor_id' => $tecnico->id],
        ],
    ])->assertSessionHasNoErrors();

    $orden->refresh();
    $orden->load(['ordenTrabajo', 'items', 'imputaciones.cobro']);
    expect($orden->vehiculo_id)->toBe($vehiculo->id);
    expect($orden->cliente_id)->toBe($clienteReal->id);
    expect($orden->ordenTrabajo->vehiculo_id)->toBe($vehiculo->id);
    expect($orden->ordenTrabajo->tecnico_principal_id)->toBe($tecnico->id);
    expect($orden->ordenTrabajo->requiere_completar_ficha)->toBeFalse();
    expect($orden->items->first()->tecnico_ejecutor_id)->toBe($tecnico->id);
    expect($orden->imputaciones->first()->cobro->cliente_id)->toBe($clienteReal->id);

    // Notificación debe desaparecer
    $this->actingAs($admin)->get(route('taller.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('ordenesPendientesFicha', null));
});

test('work order without vehicle can be marked complete without assigning a vehicle and invoiced client cannot be changed', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create(['tenant_id' => $tenant->id, 'rol' => RolUsuario::Admin]);
    $clienteA = Cliente::factory()->create(['tenant_id' => $tenant->id]);
    $clienteB = Cliente::factory()->create(['tenant_id' => $tenant->id]);

    // Crear OT estándar sin vehículo
    $this->actingAs($admin)->post(route('taller.store'), [
        'cliente_id' => $clienteA->id,
        'vehiculo_id' => null,
        'diagnostico_ingreso' => 'Venta de cubierta suelta para llevar',
    ])->assertSessionHasNoErrors();

    $orden = Orden::where('tenant_id', $tenant->id)->latest('id')->firstOrFail();
    expect($orden->vehiculo_id)->toBeNull();
    expect($orden->ordenTrabajo->requiere_completar_ficha)->toBeTrue();

    // Marcar ficha completa sin asignar vehículo
    $this->actingAs($admin)->put(route('taller.ficha.update', $orden->id), [
        'marcar_ficha_completa' => true,
    ])->assertSessionHasNoErrors();

    expect($orden->ordenTrabajo->fresh()->requiere_completar_ficha)->toBeFalse();

    // Si la orden ya está acumulada o facturada, no permite cambiar cliente
    $orden->update(['estado_facturacion' => EstadoFacturacion::FacturadoTotal]);

    $response = $this->actingAs($admin)->put(route('taller.ficha.update', $orden->id), [
        'cliente_id' => $clienteB->id,
    ]);
    $response->assertSessionHasErrors('cliente_id');
    expect($orden->fresh()->cliente_id)->toBe($clienteA->id);
});
