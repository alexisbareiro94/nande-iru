<?php

namespace Database\Seeders;

use App\Enums\CargoEmpleado;
use App\Enums\ModalidadPagoEmpleado;
use App\Enums\RolUsuario;
use App\Enums\TasaIva;
use App\Enums\TipoCategoria;
use App\Enums\TipoCliente;
use App\Enums\TipoMarca;
use App\Enums\TipoMovimientoStock;
use App\Models\Caja;
use App\Models\CatalogoServicio;
use App\Models\Categoria;
use App\Models\CategoriaGasto;
use App\Models\Cliente;
use App\Models\Empleado;
use App\Models\Marca;
use App\Models\MovimientoStock;
use App\Models\Producto;
use App\Models\Proveedor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $tenant = Tenant::firstOrCreate(
            ['ruc' => '80012345-6'],
            [
                'nombre_comercial' => 'Ñande Irũ Centro Automotriz',
                'razon_social' => 'Ñande Irũ Taller y Gomería S.A.',
                'telefono' => '0981 123456',
                'direccion' => 'Avda. Eusebio Ayala km 5, Asunción',
                'configuracion' => ['moneda' => 'PYG', 'tasa_iva_defecto' => 10],
                'activo' => true,
            ]
        );

        User::firstOrCreate(
            ['email' => 'admin@nandeiru.com'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Administrador General',
                'password' => Hash::make('password'),
                'rol' => RolUsuario::Admin,
                'activo' => true,
            ]
        );

        $categorias = [
            ['nombre' => 'Cubiertas Auto y Camioneta', 'tipo' => TipoCategoria::Cubierta->value],
            ['nombre' => 'Cubiertas Camión Pesado', 'tipo' => TipoCategoria::Cubierta->value],
            ['nombre' => 'Accesorios y Válvulas', 'tipo' => TipoCategoria::Accesorio->value],
            ['nombre' => 'Alineación y Balanceo', 'tipo' => TipoCategoria::Servicio->value],
            ['nombre' => 'Gomería y Vulcanizado', 'tipo' => TipoCategoria::Servicio->value],
            ['nombre' => 'Plomos e Insumos de Taller', 'tipo' => TipoCategoria::InsumoTaller->value],
        ];

        foreach ($categorias as $cat) {
            Categoria::firstOrCreate(
                ['tenant_id' => $tenant->id, 'nombre' => $cat['nombre']],
                ['tipo' => $cat['tipo']]
            );
        }

        // Marcas de Cubiertas / Productos
        $marcasCubiertas = [
            'Pirelli',
            'Goodyear',
            'Michelin',
            'Bridgestone',
            'Firestone',
            'Continental',
            'Dunlop',
            'Yokohama',
            'Hankook',
            'Maxxis',
        ];

        foreach ($marcasCubiertas as $nombre) {
            Marca::firstOrCreate(
                ['tenant_id' => $tenant->id, 'nombre' => $nombre],
                ['tipo' => TipoMarca::Producto]
            );
        }

        // Marcas de Vehículos
        $marcasVehiculos = [
            'Toyota',
            'Chevrolet',
            'Ford',
            'Volkswagen',
            'Nissan',
            'Hyundai',
            'Kia',
            'Honda',
            'Fiat',
            'Jeep',
            'Renault',
            'Peugeot',
            'Isuzu',
            'Mitsubishi',
        ];

        foreach ($marcasVehiculos as $nombre) {
            Marca::firstOrCreate(
                ['tenant_id' => $tenant->id, 'nombre' => $nombre],
                ['tipo' => TipoMarca::Vehiculo]
            );
        }

        $distribuidor = Proveedor::firstOrCreate(
            ['tenant_id' => $tenant->id, 'ruc' => '80054321-1'],
            [
                'razon_social' => 'Distribuidora Central de Neumáticos S.R.L.',
                'telefono' => '021 555-1234',
                'email' => 'ventas@centralneumaticos.com.py',
                'direccion' => 'Av. Fernando de la Mora 1230, Asunción',
                'datos_bancarios' => [
                    'banco' => 'Banco Continental',
                    'titular' => 'Distribuidora Central de Neumáticos S.R.L.',
                    'numero_cuenta' => '12-345678-01',
                    'tipo_cuenta' => 'Cuenta Corriente',
                ],
            ]
        );

        $distribuidor->contactos()->firstOrCreate(
            ['email' => 'juan.perez@centralneumaticos.com.py'],
            [
                'tenant_id' => $tenant->id,
                'nombre' => 'Juan Pérez',
                'telefono' => '0981 777888',
                'cargo' => 'Gerente de Cuentas Mayoristas',
            ]
        );

        // Fase 3: Cartera de Clientes, Parque Automotor y Empleados
        $clienteFlota = Cliente::firstOrCreate(
            ['tenant_id' => $tenant->id, 'ruc_ci' => '80099887-2'],
            [
                'nombre_razon_social' => 'Transportes & Logística San Roque S.A.',
                'tipo_cliente' => TipoCliente::Flota,
                'telefono' => '021 680-999',
                'email' => 'flota@sanroque.com.py',
                'direccion' => 'Ruta Transchaco km 14, Mariano Roque Alonso',
                'permite_cuenta_corriente' => true,
                'limite_credito' => 30000000,
                'saldo_pendiente_cache' => 0,
                'notas' => 'Flota corporativa. Contacto de taller: Sr. Mario López (Jefe de Flota).',
                'activo' => true,
            ]
        );

        // Taller Mecánico Externo (trae vehículos de terceros tras trabajos de tren delantero)
        $mecanicoTaller = Cliente::firstOrCreate(
            ['tenant_id' => $tenant->id, 'ruc_ci' => '4567890-1'],
            [
                'nombre_razon_social' => 'Taller Mecánico Don Ramón (Especialista en Tren Delantero)',
                'tipo_cliente' => TipoCliente::TallerMecanico,
                'telefono' => '0981 889900',
                'email' => 'taller.donramon@gmail.com',
                'direccion' => 'Av. San Martín casi Eusebio Ayala, Asunción',
                'permite_cuenta_corriente' => true,
                'limite_credito' => 10000000,
                'saldo_pendiente_cache' => 0,
                'notas' => 'Taller aliado externo. Trae vehículos para alineación y balanceo tras reparación de tren delantero y cremallera.',
                'activo' => true,
            ]
        );

        $marcaToyota = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Toyota')->first()
            ?? Marca::create(['tenant_id' => $tenant->id, 'nombre' => 'Toyota', 'tipo' => TipoMarca::Vehiculo]);
        $marcaFord = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Ford')->first()
            ?? Marca::create(['tenant_id' => $tenant->id, 'nombre' => 'Ford', 'tipo' => TipoMarca::Vehiculo]);
        $marcaIsuzu = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Isuzu')->first()
            ?? Marca::create(['tenant_id' => $tenant->id, 'nombre' => 'Isuzu', 'tipo' => TipoMarca::Vehiculo]);
        $marcaChevrolet = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Chevrolet')->first()
            ?? Marca::create(['tenant_id' => $tenant->id, 'nombre' => 'Chevrolet', 'tipo' => TipoMarca::Vehiculo]);

        Vehiculo::firstOrCreate(
            ['tenant_id' => $tenant->id, 'patente' => 'AA123BC'],
            [
                'cliente_id' => $clienteFlota->id,
                'marca_id' => $marcaToyota->id,
                'modelo' => 'Hilux D/C 4x4 2.8',
                'anio' => 2023,
                'color' => 'Blanco',
                'medida_cubierta_habitual' => '265/65 R17',
                'kilometraje_actual' => 45000,
                'observaciones' => 'Móvil Flota 01 - Zona Chaco',
            ]
        );

        Vehiculo::firstOrCreate(
            ['tenant_id' => $tenant->id, 'patente' => 'AB456CD'],
            [
                'cliente_id' => $clienteFlota->id,
                'marca_id' => $marcaIsuzu->id,
                'modelo' => 'D-Max 3.0 Hi-Power',
                'anio' => 2024,
                'color' => 'Gris Plata',
                'medida_cubierta_habitual' => '255/65 R17',
                'kilometraje_actual' => 28000,
                'observaciones' => 'Móvil Flota 02 - Distribución Capital',
            ]
        );

        Vehiculo::firstOrCreate(
            ['tenant_id' => $tenant->id, 'patente' => 'AC789DE'],
            [
                'cliente_id' => $clienteFlota->id,
                'marca_id' => $marcaFord->id,
                'modelo' => 'Ranger XLS 2.0 Bi-Turbo',
                'anio' => 2023,
                'color' => 'Azul',
                'medida_cubierta_habitual' => '265/65 R17',
                'kilometraje_actual' => 52000,
                'observaciones' => 'Móvil Flota 03 - Rutas Nacionales',
            ]
        );

        // Cliente Particular
        $clienteParticular = Cliente::firstOrCreate(
            ['tenant_id' => $tenant->id, 'ruc_ci' => '3456789'],
            [
                'nombre_razon_social' => 'Carlos Alberto Gómez',
                'tipo_cliente' => TipoCliente::Particular,
                'telefono' => '0981 555-432',
                'email' => 'carlos.gomez@gmail.com',
                'direccion' => 'Barrio Herrera, Asunción',
                'permite_cuenta_corriente' => false,
                'limite_credito' => 0,
                'saldo_pendiente_cache' => 0,
                'activo' => true,
            ]
        );

        // Cliente Ocasional / Consumidor Final (para ventas rápidas de mostrador y pista)
        $clienteOcasional = Cliente::firstOrCreate(
            ['tenant_id' => $tenant->id, 'ruc_ci' => '44444401-7'],
            [
                'nombre_razon_social' => 'Cliente Ocasional / Consumidor Final',
                'tipo_cliente' => TipoCliente::Particular,
                'telefono' => null,
                'email' => null,
                'direccion' => 'Mostrador / Ventas Rápidas',
                'permite_cuenta_corriente' => false,
                'limite_credito' => 0,
                'saldo_pendiente_cache' => 0,
                'activo' => true,
            ]
        );

        Vehiculo::firstOrCreate(
            ['tenant_id' => $tenant->id, 'patente' => 'BNK987'],
            [
                'cliente_id' => $clienteParticular->id,
                'marca_id' => $marcaToyota->id,
                'modelo' => 'Corolla GLI 1.8',
                'anio' => 2018,
                'color' => 'Gris Oscuro',
                'medida_cubierta_habitual' => '205/55 R16',
                'kilometraje_actual' => 98500,
                'observaciones' => 'Uso particular diario',
            ]
        );

        // Vehículo particular traído por Mecánico/Taller para alineación tras tren delantero
        Vehiculo::firstOrCreate(
            ['tenant_id' => $tenant->id, 'patente' => 'HJK321'],
            [
                'cliente_id' => $clienteParticular->id,
                'mecanico_id' => $mecanicoTaller->id,
                'mecanico_nombre' => 'Ramón Valdés',
                'mecanico_telefono' => '0981 889900',
                'marca_id' => $marcaChevrolet->id,
                'modelo' => 'Onix Plus 1.0 Turbo',
                'anio' => 2022,
                'color' => 'Blanco',
                'medida_cubierta_habitual' => '185/65 R15',
                'kilometraje_actual' => 35000,
                'observaciones' => 'Traído por Taller Don Ramón para alineación tras cambio de bujes y extremos.',
            ]
        );

        // Personal / Empleados del Taller
        Empleado::firstOrCreate(
            ['tenant_id' => $tenant->id, 'documento_ci' => '2345678'],
            [
                'nombre_completo' => 'Roberto Benítez Galeano',
                'telefono' => '0981 112233',
                'cargo' => CargoEmpleado::Alineador,
                'modalidad_pago' => ModalidadPagoEmpleado::Mensual,
                'salario_base' => 3800000,
                'porcentaje_comision' => 10,
                'fecha_ingreso' => '2022-03-01',
                'activo' => true,
            ]
        );

        Empleado::firstOrCreate(
            ['tenant_id' => $tenant->id, 'documento_ci' => '3987654'],
            [
                'nombre_completo' => 'Marcos Silva Rojas',
                'telefono' => '0982 445566',
                'cargo' => CargoEmpleado::Gomero,
                'modalidad_pago' => ModalidadPagoEmpleado::Mensual,
                'salario_base' => 3200000,
                'porcentaje_comision' => 12.5,
                'fecha_ingreso' => '2023-01-15',
                'activo' => true,
            ]
        );

        $usuarioCajero = User::firstOrCreate(
            ['email' => 'cajero@nandeiru.com'],
            [
                'tenant_id' => $tenant->id,
                'name' => 'Laura Duarte',
                'password' => Hash::make('password'),
                'rol' => RolUsuario::Cajero,
                'activo' => true,
            ]
        );

        Empleado::firstOrCreate(
            ['tenant_id' => $tenant->id, 'documento_ci' => '4123987'],
            [
                'user_id' => $usuarioCajero->id,
                'nombre_completo' => 'Laura Duarte Benítez',
                'telefono' => '0983 778899',
                'cargo' => CargoEmpleado::Cajero,
                'modalidad_pago' => ModalidadPagoEmpleado::Mensual,
                'salario_base' => 3500000,
                'porcentaje_comision' => 0,
                'fecha_ingreso' => '2023-06-01',
                'activo' => true,
            ]
        );

        Caja::firstOrCreate(
            ['tenant_id' => $tenant->id, 'nombre' => 'Caja Principal Mostrador'],
            ['activa' => true]
        );

        Caja::firstOrCreate(
            ['tenant_id' => $tenant->id, 'nombre' => 'Caja Rápida Pista'],
            ['activa' => true]
        );

        $categoriasGasto = [
            ['nombre' => 'Alquiler de Salón y Bahías', 'es_fijo' => true],
            ['nombre' => 'Servicios Básicos (ANDE / Energía)', 'es_fijo' => true],
            ['nombre' => 'Servicios Básicos (ESSAP / Agua)', 'es_fijo' => true],
            ['nombre' => 'Internet y Comunicaciones', 'es_fijo' => true],
            ['nombre' => 'Insumos Menores de Gomería', 'es_fijo' => false],
            ['nombre' => 'Mantenimiento de Máquinas y Herramientas', 'es_fijo' => false],
            ['nombre' => 'Artículos de Limpieza y Taller', 'es_fijo' => false],
            ['nombre' => 'Impuestos y Tasas Municipales', 'es_fijo' => true],
            ['nombre' => 'Viáticos y Almuerzos de Personal', 'es_fijo' => false],
        ];

        foreach ($categoriasGasto as $catGasto) {
            CategoriaGasto::firstOrCreate(
                ['tenant_id' => $tenant->id, 'nombre' => $catGasto['nombre']],
                ['es_fijo' => $catGasto['es_fijo']]
            );
        }

        // Catálogo de Servicios (Alineación, Balanceo, Rotación, Gomería)
        $catAlineacion = Categoria::where('tenant_id', $tenant->id)->where('nombre', 'Alineación y Balanceo')->first();
        $catGomeria = Categoria::where('tenant_id', $tenant->id)->where('nombre', 'Gomería y Vulcanizado')->first();

        $servicios = [
            [
                'codigo' => 'SRV-ALIN-3D',
                'nombre' => 'Alineación Computarizada 3D (Eje Delantero y Trasero)',
                'descripcion' => 'Alineación láser 3D con medición de comba, avance y convergencia para autos y SUVs.',
                'categoria_id' => $catAlineacion?->id,
                'precio_base' => 150000,
                'costo_operativo_estimado' => 20000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 45,
            ],
            [
                'codigo' => 'SRV-BAL-AUTO',
                'nombre' => 'Balanceo Dinámico por Rueda (Automóvil)',
                'descripcion' => 'Balanceo computarizado de precisión por neumático de vehículo liviano.',
                'categoria_id' => $catAlineacion?->id,
                'precio_base' => 25000,
                'costo_operativo_estimado' => 5000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 15,
            ],
            [
                'codigo' => 'SRV-BAL-CAM',
                'nombre' => 'Balanceo Dinámico por Rueda (Camioneta / SUV)',
                'descripcion' => 'Balanceo computarizado de precisión por neumático de camioneta o pickup.',
                'categoria_id' => $catAlineacion?->id,
                'precio_base' => 35000,
                'costo_operativo_estimado' => 7000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 20,
            ],
            [
                'codigo' => 'SRV-ROTACION',
                'nombre' => 'Rotación Completa de 4 Ruedas',
                'descripcion' => 'Desmontaje, rotación cruzada/lineal según tracción y calibración de presión.',
                'categoria_id' => $catAlineacion?->id,
                'precio_base' => 50000,
                'costo_operativo_estimado' => 5000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 25,
            ],
            [
                'codigo' => 'SRV-PARCHE-FRIO',
                'nombre' => 'Reparación de Pinchadura / Parche en Frío Tubeless',
                'descripcion' => 'Desarme, colocación de parche tip-top vulcanizante en frío y prueba en pileta.',
                'categoria_id' => $catGomeria?->id,
                'precio_base' => 30000,
                'costo_operativo_estimado' => 6000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 20,
            ],
            [
                'codigo' => 'SRV-PARCHE-TARUGO',
                'nombre' => 'Colocación Rápida de Tarugo Tubeless (Sin desarme)',
                'descripcion' => 'Reparación rápida exterior en pista para urgencias.',
                'categoria_id' => $catGomeria?->id,
                'precio_base' => 20000,
                'costo_operativo_estimado' => 3000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 10,
            ],
            [
                'codigo' => 'SRV-VULCANIZADO',
                'nombre' => 'Vulcanizado Térmico Estructural de Cubierta',
                'descripcion' => 'Reparación por termofusión de cortes laterales menores en autoclave.',
                'categoria_id' => $catGomeria?->id,
                'precio_base' => 75000,
                'costo_operativo_estimado' => 18000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 60,
            ],
            [
                'codigo' => 'SRV-DESARME-MONTAJE',
                'nombre' => 'Desarme y Montaje de Cubierta con Calibrado',
                'descripcion' => 'Servicio de cambio de neumático en llanta de acero o aleación.',
                'categoria_id' => $catGomeria?->id,
                'precio_base' => 20000,
                'costo_operativo_estimado' => 2000,
                'tasa_iva' => TasaIva::Iva10,
                'duracion_estimada_min' => 15,
            ],
        ];

        foreach ($servicios as $srv) {
            CatalogoServicio::firstOrCreate(
                ['tenant_id' => $tenant->id, 'codigo' => $srv['codigo']],
                [
                    'categoria_id' => $srv['categoria_id'],
                    'nombre' => $srv['nombre'],
                    'descripcion' => $srv['descripcion'],
                    'precio_base' => $srv['precio_base'],
                    'costo_operativo_estimado' => $srv['costo_operativo_estimado'],
                    'tasa_iva' => $srv['tasa_iva'],
                    'duracion_estimada_min' => $srv['duracion_estimada_min'],
                    'activo' => true,
                ]
            );
        }

        // Catálogo de Productos (Cubiertas y Accesorios) con Stock Inicial
        $catCubiertas = Categoria::where('tenant_id', $tenant->id)->where('nombre', 'Cubiertas Auto y Camioneta')->first();
        $catAccesorios = Categoria::where('tenant_id', $tenant->id)->where('nombre', 'Accesorios y Válvulas')->first();

        $marcaPirelli = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Pirelli')->first();
        $marcaGoodyear = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Goodyear')->first();
        $marcaBridgestone = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Bridgestone')->first();
        $marcaMichelin = Marca::where('tenant_id', $tenant->id)->where('nombre', 'Michelin')->first();

        $adminUser = User::where('email', 'admin@nandeiru.com')->first();

        $productos = [
            [
                'codigo_sku' => 'CUB-PIR-1757013',
                'nombre' => 'Neumático Pirelli Cinturato P1 175/70 R13 82T',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaPirelli?->id,
                'medida_cubierta' => '175/70 R13',
                'especificaciones' => ['indice_carga' => '82', 'indice_velocidad' => 'T', 'tipo_terreno' => 'H/T Pavimento'],
                'costo_unitario_actual' => 310000,
                'precio_venta_sugerido' => 450000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 24,
                'stock_minimo' => 4,
            ],
            [
                'codigo_sku' => 'CUB-GY-1856514',
                'nombre' => 'Neumático Goodyear Assurance 185/65 R14 86H',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaGoodyear?->id,
                'medida_cubierta' => '185/65 R14',
                'especificaciones' => ['indice_carga' => '86', 'indice_velocidad' => 'H', 'tipo_terreno' => 'H/T Pavimento'],
                'costo_unitario_actual' => 380000,
                'precio_venta_sugerido' => 540000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 32,
                'stock_minimo' => 8,
            ],
            [
                'codigo_sku' => 'CUB-PIR-1856515',
                'nombre' => 'Neumático Pirelli Cinturato P7 185/65 R15 88H',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaPirelli?->id,
                'medida_cubierta' => '185/65 R15',
                'especificaciones' => ['indice_carga' => '88', 'indice_velocidad' => 'H', 'tipo_terreno' => 'H/T Pavimento'],
                'costo_unitario_actual' => 420000,
                'precio_venta_sugerido' => 590000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 28,
                'stock_minimo' => 6,
            ],
            [
                'codigo_sku' => 'CUB-BS-1956515',
                'nombre' => 'Neumático Bridgestone Turanza ER300 195/65 R15 91V',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaBridgestone?->id,
                'medida_cubierta' => '195/65 R15',
                'especificaciones' => ['indice_carga' => '91', 'indice_velocidad' => 'V', 'tipo_terreno' => 'H/T Pavimento'],
                'costo_unitario_actual' => 460000,
                'precio_venta_sugerido' => 650000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 36,
                'stock_minimo' => 8,
            ],
            [
                'codigo_sku' => 'CUB-MICH-2055516',
                'nombre' => 'Neumático Michelin Primacy 4 205/55 R16 91V',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaMichelin?->id,
                'medida_cubierta' => '205/55 R16',
                'especificaciones' => ['indice_carga' => '91', 'indice_velocidad' => 'V', 'tipo_terreno' => 'H/T Pavimento'],
                'costo_unitario_actual' => 620000,
                'precio_venta_sugerido' => 890000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 20,
                'stock_minimo' => 6,
            ],
            [
                'codigo_sku' => 'CUB-BS-2656517',
                'nombre' => 'Neumático Bridgestone Dueler A/T 693 265/65 R17 112S (Hilux/Ranger)',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaBridgestone?->id,
                'medida_cubierta' => '265/65 R17',
                'especificaciones' => ['indice_carga' => '112', 'indice_velocidad' => 'S', 'tipo_terreno' => 'A/T Mixto'],
                'costo_unitario_actual' => 1100000,
                'precio_venta_sugerido' => 1550000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 24,
                'stock_minimo' => 4,
            ],
            [
                'codigo_sku' => 'CUB-GY-2657016',
                'nombre' => 'Neumático Goodyear Wrangler Adventure A/T 265/70 R16 112T',
                'categoria_id' => $catCubiertas?->id,
                'marca_id' => $marcaGoodyear?->id,
                'medida_cubierta' => '265/70 R16',
                'especificaciones' => ['indice_carga' => '112', 'indice_velocidad' => 'T', 'tipo_terreno' => 'A/T Mixto'],
                'costo_unitario_actual' => 1050000,
                'precio_venta_sugerido' => 1480000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 16,
                'stock_minimo' => 4,
            ],
            [
                'codigo_sku' => 'ACC-VALV-TR414',
                'nombre' => 'Válvula de Goma Tubeless TR414 Universal',
                'categoria_id' => $catAccesorios?->id,
                'marca_id' => null,
                'medida_cubierta' => null,
                'especificaciones' => ['material' => 'Caucho EPDM con núcleo de bronce', 'longitud' => '38mm'],
                'costo_unitario_actual' => 3500,
                'precio_venta_sugerido' => 10000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 250,
                'stock_minimo' => 50,
            ],
            [
                'codigo_sku' => 'ACC-PLOMO-5G',
                'nombre' => 'Tira de Plomos Adhesivos para Balanceo (60g / 12x5g)',
                'categoria_id' => $catAccesorios?->id,
                'marca_id' => null,
                'medida_cubierta' => null,
                'especificaciones' => ['tipo' => 'Adhesivo zincado/acero para llanta deportiva'],
                'costo_unitario_actual' => 6000,
                'precio_venta_sugerido' => 15000,
                'tasa_iva' => TasaIva::Iva10,
                'stock_actual' => 180,
                'stock_minimo' => 30,
            ],
        ];

        foreach ($productos as $prodData) {
            $initialStock = $prodData['stock_actual'];

            $producto = Producto::firstOrCreate(
                ['tenant_id' => $tenant->id, 'codigo_sku' => $prodData['codigo_sku']],
                [
                    'categoria_id' => $prodData['categoria_id'],
                    'marca_id' => $prodData['marca_id'],
                    'proveedor_habitual_id' => $distribuidor->id,
                    'nombre' => $prodData['nombre'],
                    'medida_cubierta' => $prodData['medida_cubierta'],
                    'especificaciones' => $prodData['especificaciones'],
                    'costo_unitario_actual' => $prodData['costo_unitario_actual'],
                    'precio_venta_sugerido' => $prodData['precio_venta_sugerido'],
                    'tasa_iva' => $prodData['tasa_iva'],
                    'stock_actual' => $initialStock,
                    'stock_minimo' => $prodData['stock_minimo'],
                    'activo' => true,
                ]
            );

            // Registrar movimiento de kardex inicial si no existe
            $existeMovimiento = MovimientoStock::where('tenant_id', $tenant->id)
                ->where('producto_id', $producto->id)
                ->exists();

            if (! $existeMovimiento && $initialStock > 0) {
                MovimientoStock::create([
                    'tenant_id' => $tenant->id,
                    'producto_id' => $producto->id,
                    'tipo' => TipoMovimientoStock::AjustePositivo,
                    'cantidad' => $initialStock,
                    'stock_resultante' => $initialStock,
                    'costo_unitario_momento' => $prodData['costo_unitario_actual'],
                    'origen_type' => null,
                    'origen_id' => null,
                    'motivo' => 'Inventario Inicial de Apertura de Sucursal',
                    'created_by' => $adminUser?->id,
                    'created_at' => now(),
                ]);
            }
        }

        $this->call(ClienteGrandeHistorialSeeder::class);
    }
}
