<?php

use App\Actions\Inventario\ImportProductosExcelAction;
use App\Actions\Inventario\ImportServiciosExcelAction;
use App\Enums\RolUsuario;
use App\Enums\TipoMovimientoStock;
use App\Models\CatalogoServicio;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use App\Services\SimpleXlsxService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;

uses(RefreshDatabase::class);

/**
 * @param  list<string>  $headers
 * @param  list<list<string|int|float|null>>  $rows
 */
function makeUploadedXlsx(array $headers, array $rows, string $filename = 'import.xlsx'): UploadedFile
{
    $service = app(SimpleXlsxService::class);
    $binary = $service->generate([
        [
            'name' => 'Datos',
            'headers' => $headers,
            'rows' => $rows,
        ],
    ]);

    $tmpPath = tempnam(sys_get_temp_dir(), 'test_xlsx_');
    file_put_contents($tmpPath, $binary);

    return new UploadedFile(
        $tmpPath,
        $filename,
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        null,
        true
    );
}

test('admin can download valid excel templates for products and services', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $prodResponse = $this->actingAs($admin)->get(route('productos.import.template'));
    $prodResponse->assertOk();
    $prodResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmpProd = tempnam(sys_get_temp_dir(), 'tpl_prod_');
    file_put_contents($tmpProd, $prodResponse->getContent());
    $parsedProd = app(SimpleXlsxService::class)->readFirstSheet($tmpProd);
    @unlink($tmpProd);

    expect($parsedProd['headers'])->toBe(ImportProductosExcelAction::TEMPLATE_HEADERS);
    expect(count($parsedProd['rows']))->toBeGreaterThanOrEqual(1);

    $srvResponse = $this->actingAs($admin)->get(route('servicios.import.template'));
    $srvResponse->assertOk();
    $srvResponse->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

    $tmpSrv = tempnam(sys_get_temp_dir(), 'tpl_srv_');
    file_put_contents($tmpSrv, $srvResponse->getContent());
    $parsedSrv = app(SimpleXlsxService::class)->readFirstSheet($tmpSrv);
    @unlink($tmpSrv);

    expect($parsedSrv['headers'])->toBe(ImportServiciosExcelAction::TEMPLATE_HEADERS);
    expect(count($parsedSrv['rows']))->toBeGreaterThanOrEqual(1);
});

test('unauthorized role cannot download template or import excel', function () {
    $tenant = Tenant::factory()->create();
    $cajero = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Cajero,
    ]);

    $this->actingAs($cajero)
        ->get(route('productos.import.template'))
        ->assertForbidden();

    $file = makeUploadedXlsx(ImportProductosExcelAction::TEMPLATE_HEADERS, [
        ['Cubierta Test', 'SKU-01', '', '', '', '', 100000, 150000, 10, 4, 2, 'SI'],
    ]);

    $this->actingAs($cajero)
        ->post(route('productos.import'), ['archivo' => $file])
        ->assertForbidden();
});

test('admin can import products from a valid xlsx file with auto-created catalogs and initial kardex', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $proveedor = Proveedor::factory()->create([
        'tenant_id' => $tenant->id,
        'razon_social' => 'Importadora Sur S.A.',
        'ruc' => '80044556-2',
    ]);

    $file = makeUploadedXlsx(ImportProductosExcelAction::TEMPLATE_HEADERS, [
        [
            'Neumático Dunlop 205/55 R16',
            'DUN-2055516',
            'Cubiertas Importadas',
            'Dunlop',
            'Importadora Sur S.A.',
            '205/55 R16',
            '450.000',
            '680.000',
            10,
            12,
            4,
            'SI',
        ],
        [
            'Válvula Cromada Deportiva',
            'VAL-CROM-01',
            'Accesorios',
            '',
            '80044556-2',
            '',
            8000,
            18000,
            5,
            0,
            10,
            'NO',
        ],
    ]);

    $response = $this->actingAs($admin)->post(route('productos.import'), [
        'archivo' => $file,
    ]);

    $response->assertRedirect();
    $response->assertSessionHas('success');
    $response->assertSessionHasNoErrors();

    $this->assertDatabaseHas('productos', [
        'tenant_id' => $tenant->id,
        'codigo_sku' => 'DUN-2055516',
        'nombre' => 'Neumático Dunlop 205/55 R16',
        'proveedor_habitual_id' => $proveedor->id,
        'medida_cubierta' => '205/55 R16',
        'costo_unitario_actual' => 450000,
        'precio_venta_sugerido' => 680000,
        'tasa_iva' => 10,
        'stock_actual' => 12,
        'stock_minimo' => 4,
        'activo' => true,
    ]);

    $this->assertDatabaseHas('productos', [
        'tenant_id' => $tenant->id,
        'codigo_sku' => 'VAL-CROM-01',
        'proveedor_habitual_id' => $proveedor->id,
        'tasa_iva' => 5,
        'stock_actual' => 0,
        'activo' => false,
    ]);

    $productoConStock = Producto::where('tenant_id', $tenant->id)->where('codigo_sku', 'DUN-2055516')->firstOrFail();
    expect(MovimientoStock::where('producto_id', $productoConStock->id)->where('tipo', TipoMovimientoStock::AjustePositivo)->count())->toBe(1);
});

test('products import rejects wrong format or row errors atomically without partial writes', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    // 1. Subir plantilla de servicios en productos
    $wrongTemplate = makeUploadedXlsx(ImportServiciosExcelAction::TEMPLATE_HEADERS, [
        ['Alineación', 'SRV-1', 'Servicios', '', 150000, 20000, 10, 40, 'SI'],
    ]);

    $this->actingAs($admin)
        ->post(route('productos.import'), ['archivo' => $wrongTemplate])
        ->assertSessionHasErrors('archivo')
        ->assertSessionHas('importErrors');

    // 2. Archivo con fila válida y fila con errores (IVA inválido, proveedor inexistente, precio negativo)
    $fileWithErrors = makeUploadedXlsx(ImportProductosExcelAction::TEMPLATE_HEADERS, [
        ['Producto Válido', 'SKU-OK-1', 'Cubiertas', 'Pirelli', '', '', 100000, 200000, 10, 5, 2, 'SI'],
        ['Producto Con Errores', 'SKU-ERR-1', '', '', 'Proveedor Fantasma', '', 100000, -50, 15, 2, 1, 'MAYBE'],
    ]);

    $this->actingAs($admin)
        ->post(route('productos.import'), ['archivo' => $fileWithErrors])
        ->assertSessionHasErrors('archivo')
        ->assertSessionHas('importErrors');

    // Atomicidad: el producto válido de la fila 2 tampoco debe haberse guardado
    $this->assertDatabaseCount('productos', 0);
});

test('products import can update existing records by sku without overwriting stock', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $existing = Producto::factory()->create([
        'tenant_id' => $tenant->id,
        'codigo_sku' => 'SKU-EXIST-1',
        'nombre' => 'Nombre Viejo',
        'precio_venta_sugerido' => 500000,
        'stock_actual' => 25,
    ]);

    $file = makeUploadedXlsx(ImportProductosExcelAction::TEMPLATE_HEADERS, [
        ['Nombre Actualizado', 'SKU-EXIST-1', '', '', '', '', 400000, 620000, 10, 999, 5, 'SI'],
    ]);

    // Sin marcar actualizar_existentes debe rechazar
    $this->actingAs($admin)
        ->post(route('productos.import'), [
            'archivo' => $file,
            'actualizar_existentes' => false,
        ])
        ->assertSessionHasErrors('archivo');

    // Con actualizar_existentes = true debe actualizar precio/nombre preservando stock_actual = 25
    $file2 = makeUploadedXlsx(ImportProductosExcelAction::TEMPLATE_HEADERS, [
        ['Nombre Actualizado', 'SKU-EXIST-1', '', '', '', '', 400000, 620000, 10, 999, 5, 'SI'],
    ]);

    $this->actingAs($admin)
        ->post(route('productos.import'), [
            'archivo' => $file2,
            'actualizar_existentes' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $existing->refresh();
    expect($existing->nombre)->toBe('Nombre Actualizado');
    expect((float) $existing->precio_venta_sugerido)->toBe(620000.0);
    expect((float) $existing->stock_actual)->toBe(25.0);
});

test('admin can import and update services from xlsx with strict validation and tenant isolation', function () {
    $tenantA = Tenant::factory()->create();
    $tenantB = Tenant::factory()->create();
    $adminB = User::factory()->create([
        'tenant_id' => $tenantB->id,
        'rol' => RolUsuario::Admin,
    ]);

    // Servicio con mismo código y nombre en Tenant A no debe colisionar con Tenant B
    CatalogoServicio::factory()->create([
        'tenant_id' => $tenantA->id,
        'codigo' => 'SRV-ALIN-99',
        'nombre' => 'Alineación 3D Premium',
        'precio_base' => 100000,
    ]);

    $file = makeUploadedXlsx(ImportServiciosExcelAction::TEMPLATE_HEADERS, [
        ['Alineación 3D Premium', 'SRV-ALIN-99', 'Alineación y Balanceo', 'Servicio completo', '190.000', '30.000', 10, 50, 'SI'],
        ['Desinfección de Cabina', 'SRV-CAB-01', 'Estética', 'Ozono', 80000, 15000, 10, 30, 'NO'],
    ]);

    $this->actingAs($adminB)
        ->post(route('servicios.import'), ['archivo' => $file])
        ->assertRedirect()
        ->assertSessionHas('success')
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('catalogo_servicios', [
        'tenant_id' => $tenantB->id,
        'codigo' => 'SRV-ALIN-99',
        'nombre' => 'Alineación 3D Premium',
        'precio_base' => 190000,
        'costo_operativo_estimado' => 30000,
        'duracion_estimada_min' => 50,
        'activo' => true,
    ]);

    $this->assertDatabaseHas('catalogo_servicios', [
        'tenant_id' => $tenantB->id,
        'codigo' => 'SRV-CAB-01',
        'activo' => false,
    ]);

    // Actualizar servicio existente en Tenant B
    $updateFile = makeUploadedXlsx(ImportServiciosExcelAction::TEMPLATE_HEADERS, [
        ['Alineación 3D Premium', 'SRV-ALIN-99', 'Alineación y Balanceo', 'Actualizado', 210000, 35000, 10, 60, 'SI'],
    ]);

    $this->actingAs($adminB)
        ->post(route('servicios.import'), [
            'archivo' => $updateFile,
            'actualizar_existentes' => true,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    $this->assertDatabaseHas('catalogo_servicios', [
        'tenant_id' => $tenantB->id,
        'codigo' => 'SRV-ALIN-99',
        'precio_base' => 210000,
        'duracion_estimada_min' => 60,
    ]);

    // Tenant A permanece intacto
    $this->assertDatabaseHas('catalogo_servicios', [
        'tenant_id' => $tenantA->id,
        'codigo' => 'SRV-ALIN-99',
        'precio_base' => 100000,
    ]);
});

test('non xlsx files are rejected by validation', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $fakeTxt = UploadedFile::fake()->create('productos.txt', 10, 'text/plain');

    $this->actingAs($admin)
        ->post(route('productos.import'), ['archivo' => $fakeTxt])
        ->assertSessionHasErrors('archivo');

    $this->actingAs($admin)
        ->post(route('servicios.import'), ['archivo' => $fakeTxt])
        ->assertSessionHasErrors('archivo');
});


test('services import allows multiple services with the same name', function () {
    $tenant = Tenant::factory()->create();
    $admin = User::factory()->create([
        'tenant_id' => $tenant->id,
        'rol' => RolUsuario::Admin,
    ]);

    $file = makeUploadedXlsx(ImportServiciosExcelAction::TEMPLATE_HEADERS, [
        ['Servicio Gomería', '', 'Gomería', 'Auto', 30000, 10000, 10, 20, 'SI'],
        ['Servicio Gomería', '', 'Gomería', 'Camioneta', 50000, 15000, 10, 30, 'SI'],
        ['Servicio Gomería', 'SRV-GOM-CAM', 'Gomería', 'Camión', 80000, 25000, 10, 45, 'SI'],
    ]);

    $this->actingAs($admin)
        ->post(route('servicios.import'), ['archivo' => $file])
        ->assertRedirect()
        ->assertSessionHas('success')
        ->assertSessionHasNoErrors();

    expect(CatalogoServicio::where('tenant_id', $tenant->id)->where('nombre', 'Servicio Gomería')->count())->toBe(3);
});