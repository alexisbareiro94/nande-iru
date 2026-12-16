export * from './auth';
import type { User } from './auth';

export interface Tenant {
    id: number;
    nombre_comercial: string;
    razon_social: string | null;
    ruc: string;
    telefono: string | null;
    direccion: string | null;
    activo: boolean;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    first_page_url: string;
    from: number | null;
    last_page: number;
    last_page_url: string;
    links: PaginationLink[];
    next_page_url: string | null;
    path: string;
    per_page: number;
    prev_page_url: string | null;
    to: number | null;
    total: number;
}

export interface Categoria {
    id: number;
    tenant_id: number;
    nombre: string;
    tipo: 'cubierta' | 'accesorio' | 'servicio' | 'insumo_taller';
    productos_count?: number;
    servicios_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Marca {
    id: number;
    tenant_id: number;
    nombre: string;
    tipo: 'producto' | 'vehiculo';
    productos_count?: number;
    vehiculos_count?: number;
    created_at: string;
    updated_at: string;
}

export interface ProveedorContacto {
    id?: number;
    proveedor_id?: number;
    nombre: string;
    telefono: string | null;
    email: string | null;
    cargo: string | null;
}

export interface DatosBancarios {
    banco?: string | null;
    titular?: string | null;
    numero_cuenta?: string | null;
    tipo_cuenta?: string | null;
    alias_cbu?: string | null;
}

export interface Proveedor {
    id: number;
    tenant_id: number;
    razon_social: string;
    ruc: string;
    telefono: string | null;
    email: string | null;
    direccion: string | null;
    datos_bancarios: DatosBancarios | null;
    contactos?: ProveedorContacto[];
    dias_credito_habitual?: number;
    limite_credito?: number | string;
    saldo_pendiente_cache?: number | string;
    compras_count?: number;
    compras_pendientes_count?: number;
    compras_vencidas_count?: number;
    productos_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Producto {
    id: number;
    tenant_id: number;
    categoria_id: number | null;
    marca_id: number | null;
    proveedor_habitual_id: number | null;
    codigo_sku: string | null;
    nombre: string;
    medida_cubierta: string | null;
    costo_unitario_actual: number | string;
    precio_venta_sugerido: number | string;
    tasa_iva: number;
    stock_actual: number | string;
    stock_minimo: number | string;
    especificaciones: Record<string, unknown> | null;
    activo: boolean;
    categoria?: Categoria;
    marca?: Marca;
    proveedor_habitual?: Proveedor;
    created_at: string;
    updated_at: string;
}

export interface CatalogoServicio {
    id: number;
    tenant_id: number;
    categoria_id: number | null;
    codigo: string | null;
    nombre: string;
    descripcion: string | null;
    precio_base: number | string;
    costo_operativo_estimado: number | string;
    tasa_iva: number;
    duracion_estimada_min: number | null;
    activo: boolean;
    categoria?: Categoria;
    created_at: string;
    updated_at: string;
}

export interface CompraItem {
    id: number;
    compra_id: number;
    producto_id: number;
    cantidad: number | string;
    costo_unitario_compra: number | string;
    tasa_iva: number;
    subtotal: number | string;
    producto?: Producto;
}

export interface Compra {
    id: number;
    tenant_id: number;
    proveedor_id: number;
    nro_factura_compra: string;
    fecha_compra: string;
    fecha_vencimiento?: string | null;
    condicion_compra: 'contado' | 'credito' | string;
    estado_pago?: 'pendiente' | 'parcial' | 'pagado' | string;
    subtotal_neto: number | string;
    monto_iva: number | string;
    total: number | string;
    monto_pagado?: number | string;
    saldo_pendiente?: number | string;
    estado: 'registrada' | 'anulada' | string;
    created_by: number;
    anulado_by?: number | null;
    anulado_at?: string | null;
    anulacion_motivo?: string | null;
    proveedor?: Proveedor;
    creator?: { id: number; name: string };
    anulador?: { id: number; name: string } | null;
    items?: CompraItem[];
    items_count?: number;
    dias_diferencia?: number;
    semaforo?: 'al_dia' | 'por_vencer' | 'vencida';
    pagos?: PagoProveedor[];
    created_at: string;
    updated_at: string;
}

export interface PagoProveedor {
    id: number;
    tenant_id: number;
    proveedor_id: number;
    compra_id?: number | null;
    numero_recibo: string;
    fecha_pago: string;
    metodo_pago: string;
    monto: number | string;
    referencia?: string | null;
    banco_origen?: string | null;
    cuenta_origen?: string | null;
    sesion_caja_id?: number | null;
    observaciones?: string | null;
    estado: string;
    created_by: number;
    proveedor?: Proveedor;
    compra?: Compra;
    creator?: { id: number; name: string };
    created_at: string;
    updated_at: string;
}

export interface MovimientoStock {
    id: number;
    tenant_id: number;
    producto_id: number;
    tipo: string;
    cantidad: number | string;
    stock_resultante: number | string;
    costo_unitario_momento: number | string;
    origen_type: string | null;
    origen_id: number | null;
    motivo: string | null;
    created_by: number | null;
    created_at: string;
    producto?: Producto;
    creator?: { id: number; name: string };
}

export interface Vehiculo {
    id: number;
    tenant_id: number;
    cliente_id: number;
    mecanico_id?: number | null;
    mecanico_nombre?: string | null;
    mecanico_telefono?: string | null;
    marca_id: number | null;
    patente: string;
    modelo: string;
    anio: number | null;
    color: string | null;
    medida_cubierta_habitual: string | null;
    kilometraje_actual: number | null;
    observaciones: string | null;
    cliente?: Cliente;
    mecanico?: Cliente;
    marca?: Marca;
    ordenes_trabajo_count?: number;
    created_at: string;
    updated_at: string;
}

export interface Cliente {
    id: number;
    tenant_id: number;
    nombre_razon_social: string;
    tipo_cliente: 'particular' | 'taller_mecanico' | 'flota';
    ruc_ci: string | null;
    telefono: string | null;
    email: string | null;
    direccion: string | null;
    permite_cuenta_corriente: boolean;
    limite_credito: number | string;
    saldo_pendiente_cache: number | string;
    notas: string | null;
    activo: boolean;
    vehiculos?: Vehiculo[];
    vehiculos_count?: number;
    vehiculos_atendidos?: Vehiculo[];
    vehiculos_atendidos_count?: number;
    ordenes_count?: number;
    visitas_count?: number;
    total_gastado?: number | string | null;
    facturas_count?: number;
    cobros_count?: number;
    created_at: string;
    updated_at: string;
}

export interface ClienteResumenConsumo {
    total_visitas: number;
    ordenes_completadas: number;
    ordenes_anuladas: number;
    total_gastado: number;
    total_pagado: number;
    saldo_pendiente_periodo: number;
    ticket_promedio: number;
    primera_visita: string | null;
    ultima_visita: string | null;
}

export interface ClienteOrdenHistorial {
    id: number;
    numero_orden: string;
    cliente_id: number;
    vehiculo_id: number | null;
    origen: 'taller' | 'mostrador' | 'caja_rapida' | string;
    fecha_emision: string;
    estado_operativo: 'en_proceso' | 'finalizada_taller' | 'completada' | 'anulada' | string;
    estado_pago: 'pendiente' | 'acumulado_cuenta' | 'parcial' | 'pagado' | 'anulado' | string;
    estado_facturacion: string;
    total_general: number | string;
    monto_pagado: number | string;
    saldo_pendiente: number | string;
    observaciones: string | null;
    items_count?: number;
    vehiculo?: {
        id: number;
        patente: string;
        modelo: string;
        marca_id: number | null;
        marca?: {
            id: number;
            nombre: string;
        } | null;
    } | null;
}

export interface Empleado {
    id: number;
    tenant_id: number;
    user_id: number | null;
    nombre_completo: string;
    documento_ci: string;
    telefono: string | null;
    cargo: 'alineador' | 'gomero' | 'cajero' | 'vendedor' | 'administrativo' | string;
    modalidad_pago: 'mensual' | 'jornal' | 'comision' | string;
    salario_base: number | string;
    porcentaje_comision: number | string;
    fecha_ingreso: string | null;
    activo: boolean;
    user?: User;
    ordenes_trabajo_count?: number;
    servicios_ejecutados_count?: number;
    created_at: string;
    updated_at: string;
}

export interface ArchivoAdjunto {
    id: number;
    tenant_id: number;
    adjuntable_type: string;
    adjuntable_id: number;
    categoria_archivo: 'ingreso' | 'proceso' | 'egreso' | string;
    ruta_storage: string;
    nombre_original: string;
    mime_type: string;
    peso_bytes: number | null;
    url: string;
    created_by: number;
    created_at: string;
    creator?: { id: number; name: string };
}

export interface ChecklistRecepcion {
    nivel_combustible?: 'vacio' | 'reserva' | '1/4' | '1/2' | '3/4' | 'lleno' | string | null;
    rueda_auxilio?: boolean;
    llave_cruz?: boolean;
    gato_hidraulico?: boolean;
    tuerca_seguridad?: boolean;
    documentos_vehiculo?: boolean;
    antena?: boolean;
    taza_rueda?: boolean;
    luces_funcionando?: boolean;
    rayones_abolladuras?: string | null;
    observaciones_recepcion?: string | null;
}

export interface OrdenTrabajo {
    id: number;
    tenant_id: number;
    orden_id: number;
    vehiculo_id: number | null;
    tecnico_principal_id: number | null;
    kilometraje_ingreso: number | null;
    proximo_servicio_km: number | null;
    proximo_servicio_fecha: string | null;
    diagnostico_ingreso: string | null;
    trabajo_realizado: string | null;
    valores_alineacion: Record<string, unknown> | null;
    checklist_recepcion?: ChecklistRecepcion | null;
    requiere_completar_ficha?: boolean;
    fecha_ingreso: string;
    fecha_finalizacion: string | null;
    tecnico_principal?: Empleado;
    vehiculo?: Vehiculo;
    archivos?: ArchivoAdjunto[];
    fotos_ingreso?: ArchivoAdjunto[];
    fotos_proceso?: ArchivoAdjunto[];
    fotos_egreso?: ArchivoAdjunto[];
}

export interface OrdenItem {
    id: number;
    tenant_id: number;
    orden_id: number;
    tipo_item: 'producto' | 'servicio';
    producto_id: number | null;
    catalogo_servicio_id: number | null;
    tecnico_ejecutor_id: number | null;
    descripcion_historica: string;
    cantidad: number | string;
    precio_unitario_con_iva: number | string;
    descuento_monto: number | string;
    precio_final_unitario: number | string;
    costo_unitario_historico: number | string;
    tasa_iva: number;
    subtotal_bruto: number | string;
    subtotal_iva: number | string;
    subtotal_neto_sin_iva: number | string;
    costo_total_historico: number | string;
    utilidad_bruta_con_iva: number | string;
    utilidad_bruta_sin_iva: number | string;
    producto?: Producto;
    servicio?: CatalogoServicio;
    tecnico_ejecutor?: Empleado;
}

export interface Orden {
    id: number;
    tenant_id: number;
    numero_orden: string;
    cliente_id: number;
    cliente_facturacion_id?: number | null;
    vehiculo_id: number | null;
    vendedor_id: number | null;
    origen: 'taller' | 'mostrador' | 'caja_rapida' | string;
    fecha_emision: string;
    estado_operativo: 'en_proceso' | 'finalizada_taller' | 'completada' | 'anulada';
    estado_pago: 'pendiente' | 'acumulado_cuenta' | 'parcial' | 'pagado';
    estado_facturacion: 'no_facturado' | 'facturado_parcial' | 'facturado_total';
    acumulado_facturacion_at?: string | null;
    subtotal_bruto: number | string;
    descuento_total: number | string;
    total_gravado_10: number | string;
    total_iva_10: number | string;
    total_gravado_5: number | string;
    total_iva_5: number | string;
    total_exento: number | string;
    total_neto_sin_iva: number | string;
    total_general: number | string;
    costo_total_historico: number | string;
    monto_pagado: number | string;
    saldo_pendiente: number | string;
    observaciones: string | null;
    created_by: number;
    anulacion_motivo: string | null;
    anulado_by: number | null;
    anulado_at: string | null;
    cliente?: Cliente;
    cliente_facturacion?: Cliente | null;
    vehiculo?: Vehiculo;
    orden_trabajo?: OrdenTrabajo;
    items?: OrdenItem[];
    imputaciones?: CobroImputacion[];
    facturas?: Factura[];
    creator?: { id: number; name: string };
    created_at?: string;
    updated_at?: string;
}

export interface GrupoAcumuladoFacturacion {
    cliente_id: number;
    cliente: {
        id: number;
        nombre_razon_social: string;
        ruc_ci: string | null;
        telefono?: string | null;
    } | null;
    ordenes_count: number;
    total_monto: number;
    total_gravado_10: number;
    total_iva_10: number;
    total_gravado_5: number;
    total_iva_5: number;
    total_exento: number;
    total_iva: number;
    todas_pagadas: boolean;
    condicion_sugerida: 'contado' | 'credito';
    ordenes: Orden[];
}

export interface ProximaFactura {
    timbrado_id?: number | null;
    timbrado: string;
    establecimiento: string;
    punto_expedicion: string;
    numero_factura: string;
    nro_completo: string;
    rango_inicial?: number;
    rango_final?: number;
    vigencia_hasta?: string | null;
    is_vigente?: boolean;
    is_vencido?: boolean;
    is_agotado?: boolean;
    alerta_vencimiento?: boolean;
    alerta_agotamiento?: boolean;
    dias_para_vencer?: number | null;
    porcentaje_utilizado?: number;
    numeros_restantes?: number;
}

export interface TimbradoItem {
    id: number;
    numero_timbrado: string;
    establecimiento: string;
    punto_expedicion: string;
    tipo_documento: string;
    vigencia_desde: string;
    vigencia_hasta: string;
    rango_inicial: number;
    rango_final: number;
    numero_actual: number;
    activo: boolean;
    es_predeterminado: boolean;
    observaciones: string | null;
    is_vigente: boolean;
    is_vencido: boolean;
    is_agotado: boolean;
    alerta_vencimiento: boolean;
    alerta_agotamiento: boolean;
    dias_para_vencer: number;
    porcentaje_utilizado: number;
    numeros_restantes: number;
    rango_formateado: string;
}

export interface Caja {
    id: number;
    tenant_id: number;
    nombre: string;
    codigo?: string | null;
    punto_expedicion_defecto?: string;
    descripcion?: string | null;
    activa: boolean;
    sesiones_count?: number;
    sesion_abierta?: boolean;
    cajero_actual?: string | null;
    created_at?: string;
    updated_at?: string;
}

export interface EmpresaConfig {
    id: number;
    nombre_comercial: string;
    razon_social: string | null;
    ruc: string;
    telefono: string | null;
    direccion: string | null;
    correo_empresa: string;
    sitio_web: string;
    ciudad: string;
    departamento: string;
    leyenda_legal_factura: string;
    dias_alerta_vencimiento_timbrado: number;
    porcentaje_alerta_agotamiento_timbrado: number;
}

export interface SesionCaja {
    id: number;
    tenant_id: number;
    caja_id: number;
    cajero_user_id: number;
    fecha_apertura: string;
    fecha_cierre: string | null;
    monto_apertura_efectivo: number | string;
    total_ingresos_efectivo: number | string;
    total_ingresos_otros: number | string;
    total_egresos_efectivo: number | string;
    total_egresos_otros?: number | string;
    saldo_esperado_efectivo: number | string;
    saldo_declarado_cierre: number | string | null;
    diferencia_arqueo: number | string | null;
    estado: 'abierta' | 'cerrada';
    observaciones: string | null;
    caja?: Caja;
    cajero?: User;
    cobros?: Cobro[];
    movimientos?: MovimientoCaja[];
    created_at?: string;
    updated_at?: string;
}

export interface CobroMetodo {
    id: number;
    cobro_id: number;
    metodo_pago: 'efectivo' | 'transferencia' | 'pos_debito' | 'pos_credito' | 'qr' | 'cheque';
    monto: number | string;
    referencia_comprobante: string | null;
}

export interface CobroImputacion {
    id: number;
    tenant_id: number;
    cobro_id: number;
    orden_id: number;
    factura_id: number | null;
    monto_imputado: number | string;
    created_at: string;
    orden?: Orden;
    cobro?: Cobro;
    factura?: Factura | null;
}

export interface Cobro {
    id: number;
    tenant_id: number;
    sesion_caja_id: number;
    cliente_id: number;
    numero_recibo: string;
    fecha_cobro: string;
    monto_total_cobrado: number | string;
    estado: 'confirmado' | 'anulado';
    metodo_devolucion?: string | null;
    referencia_devolucion?: string | null;
    anulacion_motivo?: string | null;
    anulado_by?: number | null;
    anulado_at?: string | null;
    observaciones: string | null;
    created_by: number;
    cliente?: Cliente;
    metodos?: CobroMetodo[];
    imputaciones?: CobroImputacion[];
    sesion_caja?: SesionCaja;
    creator?: { id: number; name: string };
    anulador?: { id: number; name: string } | null;
    created_at: string;
    updated_at: string;
}

export interface MovimientoCajaItemResumen {
    descripcion: string;
    tipo_item: string;
    cantidad: number;
    precio_unitario: number;
    subtotal: number;
}

export interface MovimientoCajaCobroReferencia {
    id: number;
    numero_recibo: string;
    estado: string;
    fecha_cobro?: string | null;
    monto_total_cobrado?: number;
    cliente_nombre: string;
    numeros_orden: string[];
    vehiculos?: Array<{
        patente: string;
        modelo: string | null;
    }>;
    items?: MovimientoCajaItemResumen[];
    metodos?: Array<{
        metodo_pago: string;
        monto: number;
        referencia_comprobante: string | null;
    }>;
    tiene_factura?: boolean;
    facturas?: Array<{
        numero: string;
        estado: string;
    }>;
    metodo_devolucion?: string | null;
    referencia_devolucion?: string | null;
}

export interface MovimientoCaja {
    id: number;
    tenant_id: number;
    sesion_caja_id: number;
    tipo: 'ingreso' | 'egreso';
    categoria_movimiento: string;
    metodo_pago: string;
    monto: number | string;
    concepto: string;
    origen_type: string | null;
    origen_id: number | null;
    created_by: number;
    created_at: string;
    creator?: { id: number; name: string };
    sesion_caja?: SesionCaja;
    cobro_referencia?: MovimientoCajaCobroReferencia | null;
}

export interface FacturaItem {
    id: number;
    factura_id: number;
    orden_item_id: number | null;
    descripcion: string;
    cantidad: number | string;
    precio_unitario: number | string;
    tasa_iva: number;
    monto_exento: number | string;
    monto_gravado_5: number | string;
    monto_gravado_10: number | string;
    subtotal: number | string;
    orden_item?: OrdenItem;
}

export interface FacturaOrden {
    id: number;
    tenant_id: number;
    factura_id: number;
    orden_id: number;
    monto_facturado: number | string;
    created_at: string;
    orden?: Orden;
    factura?: Factura;
}

export interface Factura {
    id: number;
    tenant_id: number;
    cliente_id: number;
    timbrado: string;
    establecimiento: string;
    punto_expedicion: string;
    numero_factura: string;
    nro_completo?: string;
    fecha_emision: string;
    condicion_venta: 'contado' | 'credito';
    razon_social_impresa: string;
    ruc_ci_impreso: string;
    total_gravado_10: number | string;
    total_iva_10: number | string;
    total_gravado_5: number | string;
    total_iva_5: number | string;
    total_exento: number | string;
    total_iva: number | string;
    total_factura: number | string;
    estado: 'emitida' | 'anulada';
    created_by: number;
    cliente?: Cliente;
    creator?: { id: number; name: string };
    items?: FacturaItem[];
    ordenes?: Orden[];
    factura_ordenes?: FacturaOrden[];
    imputaciones?: CobroImputacion[];
    ordenes_count?: number;
    created_at?: string;
    updated_at?: string;
}

export interface CategoriaGasto {
    id: number;
    tenant_id: number;
    nombre: string;
    es_fijo: boolean;
    gastos_count?: number;
    created_at?: string;
    updated_at?: string;
}

export interface GastoOperativo {
    id: number;
    tenant_id: number;
    categoria_gasto_id: number;
    proveedor_id: number | null;
    sesion_caja_id: number | null;
    fecha_gasto: string;
    nro_comprobante: string | null;
    descripcion: string;
    tasa_iva: number;
    monto_total: number | string;
    monto_iva_credito: number | string;
    monto_neto_sin_iva: number | string;
    metodo_pago: 'efectivo' | 'transferencia' | 'pos_debito' | 'pos_credito' | 'qr' | 'cheque' | 'mixto';
    estado: 'registrado' | 'anulado';
    created_by: number;
    categoria?: CategoriaGasto;
    proveedor?: Proveedor;
    sesion_caja?: {
        id: number;
        caja_id: number;
        estado: string;
        caja?: { id: number; nombre: string };
    };
    creator?: { id: number; name: string };
    created_at?: string;
    updated_at?: string;
}

export interface LiquidacionSalario {
    id: number;
    tenant_id: number;
    empleado_id: number;
    sesion_caja_id: number | null;
    periodo_anio: number;
    periodo_mes: number;
    tipo: 'sueldo_mensual' | 'adelanto' | 'comision' | 'aguinaldo' | 'bono';
    fecha_pago: string;
    monto: number | string;
    metodo_pago: 'efectivo' | 'transferencia' | 'pos_debito' | 'pos_credito' | 'qr' | 'cheque' | 'mixto';
    observaciones: string | null;
    created_by: number;
    empleado?: Empleado;
    sesion_caja?: {
        id: number;
        caja_id: number;
        estado: string;
        caja?: { id: number; nombre: string };
    };
    creator?: { id: number; name: string };
    created_at?: string;
    updated_at?: string;
}

export interface CommissionCalculationResult {
    empleado: {
        id: number;
        nombre_completo: string;
        cargo: string;
        porcentaje_comision: number;
    };
    periodo: {
        anio: number;
        mes: number;
    };
    cantidad_servicios: number;
    total_servicios_bruto: number;
    total_servicios_neto: number;
    comision_generada: number;
    comision_pagada: number;
    comision_pendiente: number;
    servicios: Array<{
        id: number;
        numero_orden: string;
        fecha: string;
        descripcion: string;
        cantidad: number;
        precio_unitario: number;
        subtotal_neto: number;
        comision_item: number;
    }>;
}

export interface Auditoria {
    id: number;
    tenant_id: number;
    user_id: number | null;
    evento: 'creacion' | 'actualizacion' | 'anulacion' | 'eliminacion' | string;
    auditable_type: string;
    auditable_id: number;
    valores_anteriores: Record<string, any> | null;
    valores_nuevos: Record<string, any> | null;
    ip_address: string | null;
    user_agent: string | null;
    created_at: string;
    user?: {
        id: number;
        name: string;
        email: string;
        rol?: string;
    };
}

export interface VehiculoMetricas {
    total_visitas: number;
    total_ordenes_activas: number;
    inversion_total: number;
    total_cubiertas_instaladas: number;
    total_servicios_ejecutados: number;
    primera_visita: string | null;
    ultima_visita: string | null;
    ultimo_kilometraje: number | null;
    kilometraje_actual_estimado: number;
    promedio_km_mensual: number;
    total_fotos: number;
}

export interface MantenimientoPreventivo {
    estado: 'al_dia' | 'proximo' | 'vencido' | 'sin_historial' | string;
    color: string;
    titulo: string;
    mensaje: string;
    proximo_km: number | null;
    proxima_fecha: string | null;
    km_restantes: number | null;
    dias_restantes: number | null;
    es_calculado_automatico: boolean;
    km_mensual_estimado: number;
    km_diario_estimado: number;
    servicios_sugeridos: string[];
    whatsapp_mensaje: string;
    whatsapp_url: string | null;
}

export interface TimelineItem {
    id: number;
    numero_orden: string;
    fecha_emision: string;
    fecha_emision_raw: string;
    estado_operativo: string;
    estado_pago: string;
    total_general: number;
    observaciones: string | null;
    diagnostico_ingreso: string | null;
    trabajo_realizado: string | null;
    kilometraje_ingreso: number | null;
    proximo_servicio_km: number | null;
    proximo_servicio_fecha: string | null;
    valores_alineacion: Record<string, unknown> | null;
    tecnico_principal: { id: number; nombre: string; cargo: string } | null;
    items: Array<{
        id: number;
        tipo_item: string;
        nombre: string;
        sku?: string | null;
        medida_cubierta?: string | null;
        marca?: string | null;
        cantidad: number;
        precio_unitario: number;
        subtotal: number;
        tecnico?: { id: number; nombre: string; cargo: string } | null;
    }>;
    fotos: Array<{
        id: number;
        url: string;
        nombre: string;
        categoria: string;
        fecha: string;
        fecha_raw?: string;
        creado_por: string;
        orden_id: number;
        numero_orden: string;
    }>;
    total_items: number;
}

export interface RepuestoCubiertaInstalada {
    producto_id: number;
    nombre: string;
    codigo_sku?: string | null;
    marca?: string | null;
    medida_cubierta?: string | null;
    es_cubierta: boolean;
    cantidad_total: number;
    total_invertido: number;
    veces_instalado: number;
    ultima_fecha: string;
    ultima_orden: string;
    ultima_orden_id: number;
}

export interface ServicioResumen {
    servicio_id: number;
    nombre: string;
    codigo?: string | null;
    veces_realizado: number;
    total_invertido: number;
    ultima_fecha: string;
    ultima_orden: string;
    ultima_orden_id: number;
    ultimo_tecnico?: string | null;
}

export interface FotoHistorica {
    id: number;
    url: string;
    nombre: string;
    categoria: string;
    fecha: string;
    fecha_raw?: string;
    creado_por: string;
    orden_id: number;
    numero_orden: string;
}

export interface TecnicoInterviniente {
    id: number;
    nombre: string;
    cargo: string;
    veces_intervino: number;
    ultimo_servicio: string;
}

export interface PresupuestoItem {
    id: number;
    tenant_id: number;
    presupuesto_id: number;
    tipo_item: 'producto' | 'servicio';
    producto_id: number | null;
    catalogo_servicio_id: number | null;
    descripcion: string;
    cantidad: number | string;
    precio_unitario_con_iva: number | string;
    descuento_monto: number | string;
    precio_final_unitario: number | string;
    tasa_iva: number;
    subtotal_bruto: number | string;
    subtotal_iva: number | string;
    subtotal_neto_sin_iva: number | string;
    producto?: Producto;
    servicio?: CatalogoServicio;
    created_at?: string;
    updated_at?: string;
}

export interface Presupuesto {
    id: number;
    tenant_id: number;
    numero_presupuesto: string;
    cliente_id: number | null;
    nombre_cliente: string | null;
    telefono_cliente: string | null;
    email_cliente: string | null;
    vehiculo_id: number | null;
    vehiculo_info: string | null;
    vendedor_id: number | null;
    created_by: number;
    fecha_emision: string;
    dias_validez: number;
    fecha_vencimiento: string;
    estado: 'borrador' | 'emitido' | 'aprobado' | 'rechazado' | 'convertido' | 'vencido';
    orden_id: number | null;
    subtotal_bruto: number | string;
    descuento_total: number | string;
    total_gravado_10: number | string;
    total_iva_10: number | string;
    total_gravado_5: number | string;
    total_iva_5: number | string;
    total_exento: number | string;
    total_neto_sin_iva: number | string;
    total_general: number | string;
    observaciones: string | null;
    converted_at: string | null;
    converted_by: number | null;
    cliente?: Cliente;
    vehiculo?: Vehiculo;
    vendedor?: Empleado;
    creator?: { id: number; name: string };
    converted_by_user?: { id: number; name: string };
    orden?: Orden;
    items?: PresupuestoItem[];
    tenant?: Tenant;
    created_at: string;
    updated_at: string;
}

export type ModoMargenPrecio = 'mantener_actual' | 'porcentaje_fijo';

export interface PreciosConfiguracion {
    cotizacion_dolar: number;
    cotizacion_actualizada_at: string | null;
    modo_margen: ModoMargenPrecio;
    margen_porcentaje: number;
    redondeo_gs: number;
    ultimo_proveedor_id: number | null;
}

export interface PrecioCoincidenciaItem {
    producto_id: number;
    nombre: string;
    codigo_sku: string | null;
    medida_cubierta: string;
    marca: string | null;
    categoria: string | null;
    stock_actual: number;
    costo_actual_gs: number;
    precio_venta_actual_gs: number;
    margen_actual_porcentaje: number | null;
    precio_usd: number;
    medida_lista: string;
    aro: string | null;
    tipo_coincidencia: 'exacto' | 'exacto_nombre' | 'medida_base';
    costo_nuevo_gs: number;
    precio_venta_nuevo_gs: number;
    margen_aplicado_porcentaje: number;
    diferencia_costo_gs: number;
    diferencia_costo_porcentaje: number | null;
}

export interface PrecioNoRegistradoItem {
    index: number;
    linea_numero: number;
    aro: string | null;
    medida_display: string;
    medida_base: string;
    sufijo: string | null;
    medida_normalizada: string;
    medida_base_normalizada: string;
    precio_usd: number;
    costo_nuevo_gs: number;
    precio_venta_nuevo_gs: number;
}

export interface PrecioLineaNoReconocida {
    linea_numero: number;
    texto: string;
}

export interface PrecioAnalyzeResponse {
    coincidencias: PrecioCoincidenciaItem[];
    no_registrados: PrecioNoRegistradoItem[];
    lineas_no_reconocidas: PrecioLineaNoReconocida[];
    advertencias: string[];
    resumen: {
        total_items_lista: number;
        total_coincidencias: number;
        total_con_stock: number;
        total_no_registrados: number;
        total_no_reconocidas: number;
    };
    parametros: {
        proveedor_id: number;
        cotizacion_dolar: number;
        cotizacion_actualizada_at: string;
        modo_margen: ModoMargenPrecio;
        margen_porcentaje: number;
        redondeo_gs: number;
    };
}





