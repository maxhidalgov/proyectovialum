<template>
  <div>
    <div class="d-flex align-center mb-4" style="gap:12px">
      <VIcon size="28" color="primary">mdi-scale-balance</VIcon>
      <div>
        <h2 class="text-h5 mb-0">Normalización de costos</h2>
        <div class="text-caption text-medium-emphasis">Ordena el costo por unidad de consumo de los componentes (termopanel: separador, butilo, sales, hotmelt, esquineros)</div>
      </div>
    </div>

    <VAlert type="info" variant="tonal" density="compact" class="mb-4">
      Esta pantalla <strong>no cambia ningún precio que usen las cotizaciones</strong>: no escribe en el catálogo ni en las listas de precios, una compra nueva no actualiza nada sola
      y nada queda confirmado hasta que tú lo confirmes. Los productos que crees aquí no aparecen en el cotizador.
    </VAlert>

    <VSnackbar v-model="snack.show" :color="snack.color" location="top right" :timeout="4000">{{ snack.text }}</VSnackbar>

    <VTabs v-model="tab" class="mb-4">
      <VTab value="fichas">Componentes normalizados</VTab>
      <VTab value="compras">Líneas de compra</VTab>
    </VTabs>

    <!-- ── FICHAS ─────────────────────────────────────────────────────────────── -->
    <div v-if="tab === 'fichas'">
      <VCard class="mb-4">
        <VCardText class="d-flex flex-wrap align-center" style="gap:12px">
          <VTextField v-model="fq" label="Buscar por producto, código o proveedor" density="compact" hide-details clearable prepend-inner-icon="mdi-magnify" style="max-width:340px" @update:model-value="debounce(cargarFichas)" />
          <VSelect v-model="fProveedor" :items="proveedores" item-title="nombre" item-value="id" label="Proveedor" density="compact" hide-details clearable style="max-width:220px" @update:model-value="cargarFichas" />
          <VSelect v-model="fEstado" :items="estadosFiltro" label="Estado" density="compact" hide-details clearable style="max-width:200px" @update:model-value="cargarFichas" />
          <VSpacer />
          <VBtn color="primary" prepend-icon="mdi-plus" @click="abrirNueva(null)">Nueva ficha</VBtn>
        </VCardText>
      </VCard>

      <VCard>
        <VDataTable :headers="headersFichas" :items="fichas" :items-per-page="25" density="compact" :loading="cargandoFichas" no-data-text="Aún no hay componentes normalizados. Empieza desde «Líneas de compra» o con «Nueva ficha».">
          <template #item.producto="{ item }">
            <div class="font-weight-medium">{{ item.producto?.nombre }}</div>
            <VChip v-if="item.producto && !item.producto.disponible_cotizacion" size="x-small" color="grey" variant="tonal">no disponible en cotizaciones</VChip>
          </template>
          <template #item.proveedor="{ item }">{{ item.proveedor?.nombre || '—' }}<span v-if="item.color"> · {{ item.color.nombre }}</span></template>
          <template #item.formato="{ item }">
            {{ item.formato }}<span v-if="item.contenido != null"> · {{ num(item.contenido) }} {{ item.unidad_contenido }}</span>
            <div class="text-caption text-medium-emphasis">{{ item.modo_precio === 'por_formato' ? 'precio del formato' : 'precio ya por ' + item.unidad_consumo }}</div>
          </template>
          <template #item.precio="{ item }">
            {{ clp(item.precio_ingresado, 2) }}<span v-if="item.precio_con_iva"> (c/IVA)</span><span v-if="item.descuento_pct > 0"> − {{ num(item.descuento_pct) }}%</span>
            <div class="text-caption text-medium-emphasis">neto {{ clp(item.precio_neto, 2) }}</div>
          </template>
          <template #item.costo="{ item }">
            <strong v-if="item.costo_unitario != null">{{ clp(item.costo_unitario, 4) }} / {{ item.unidad_consumo }}</strong>
            <span v-else class="text-error">incompleto</span>
          </template>
          <template #item.estado="{ item }">
            <VChip size="small" :color="colorEstado(item.estado)" variant="tonal">{{ item.estado }}</VChip>
            <VTooltip v-if="item.alertas.length" location="top" max-width="420">
              <template #activator="{ props }">
                <VIcon v-bind="props" size="18" class="ms-1" color="warning">mdi-alert-circle-outline</VIcon>
              </template>
              <div v-for="a in item.alertas" :key="a.tipo" class="mb-1">• {{ a.texto }}</div>
            </VTooltip>
          </template>
          <template #item.acciones="{ item }">
            <div class="d-flex justify-end" style="gap:2px">
              <VBtn v-if="item.estado !== 'confirmado'" size="small" variant="tonal" color="success" :disabled="item.costo_unitario == null" @click="confirmar(item)">Confirmar</VBtn>
              <VBtn icon size="small" variant="text" title="Editar" @click="abrirEditar(item)"><VIcon>mdi-pencil</VIcon></VBtn>
              <VBtn v-if="item.estado !== 'dudoso'" icon size="small" variant="text" title="Marcar como dudoso" @click="marcarDudoso(item)"><VIcon>mdi-help-circle-outline</VIcon></VBtn>
              <VBtn v-if="item.estado !== 'confirmado'" icon size="small" variant="text" color="error" title="Eliminar ficha" @click="eliminar(item)"><VIcon>mdi-delete-outline</VIcon></VBtn>
            </div>
          </template>
        </VDataTable>
      </VCard>
    </div>

    <!-- ── LÍNEAS DE COMPRA ───────────────────────────────────────────────────── -->
    <div v-if="tab === 'compras'">
      <VCard class="mb-4">
        <VCardText class="d-flex flex-wrap align-center" style="gap:12px">
          <VTextField v-model="cq" label="Buscar en facturas de compra (nombre o código)" density="compact" hide-details clearable prepend-inner-icon="mdi-magnify" style="max-width:360px" @update:model-value="debounce(cargarCompras)" />
          <VTextField v-model="cProveedor" label="Proveedor (emisor)" density="compact" hide-details clearable style="max-width:240px" @update:model-value="debounce(cargarCompras)" />
          <VCheckbox v-model="cSinVincular" label="Solo sin normalizar" density="compact" hide-details @update:model-value="cargarCompras" />
        </VCardText>
      </VCard>
      <VCard>
        <VDataTable :headers="headersCompras" :items="compras" :items-per-page="25" density="compact" :loading="cargandoCompras" no-data-text="Escribe al menos 2 letras o un proveedor para buscar líneas de factura.">
          <template #item.nombre="{ item }">
            <div>{{ item.nombre }}</div>
            <div class="text-caption text-medium-emphasis">{{ item.codigo }}</div>
          </template>
          <template #item.cantidad="{ item }">{{ num(item.cantidad) }} {{ item.unidad_texto || '' }}</template>
          <template #item.precio_lista="{ item }">{{ clp(item.precio_lista, 2) }}</template>
          <template #item.descuento_pct="{ item }">{{ item.descuento_pct > 0 ? num(item.descuento_pct) + ' %' : '—' }}</template>
          <template #item.precio_neto="{ item }">
            <strong>{{ clp(item.precio_neto_exacto ?? item.precio_neto, 2) }}</strong>
            <VTooltip location="top" max-width="380">
              <template #activator="{ props }">
                <VIcon v-bind="props" size="16" class="ms-1" :color="item.total_incluye_descuento ? 'success' : 'warning'">{{ item.total_incluye_descuento ? 'mdi-check-circle-outline' : 'mdi-alert-circle-outline' }}</VIcon>
              </template>
              <div>Neto exacto = total de la línea ÷ cantidad ({{ clp(item.total_linea, 0) }} ÷ {{ num(item.cantidad) }}). El precio unitario de la factura viene redondeado ({{ clp(item.precio_lista, 0) }}).</div>
              <div class="mt-1">{{ item.total_incluye_descuento
                ? 'Coincide con el total de la línea: el descuento ya está aplicado (no se aplica otra vez).'
                : 'NO coincide con el total de la línea: quizá el descuento no está incluido en el total. Revisa el detalle de la factura antes de usar este precio.' }}</div>
            </VTooltip>
          </template>
          <template #item.total_linea="{ item }">{{ clp(item.total_linea, 0) }}</template>
          <template #item.fichas="{ item }">
            <VChip v-for="f in item.fichas" :key="f.id" size="x-small" class="me-1" :color="colorEstado(f.estado)" variant="tonal">ficha #{{ f.id }} · {{ f.estado }}</VChip>
          </template>
          <template #item.acciones="{ item }">
            <VBtn size="small" variant="tonal" color="primary" @click="abrirNueva(item)">Normalizar</VBtn>
          </template>
        </VDataTable>
      </VCard>
    </div>

    <!-- ── DIÁLOGO: crear / editar ficha ──────────────────────────────────────── -->
    <VDialog v-model="dialogo" max-width="860" persistent scrollable>
      <VCard>
        <VCardTitle class="d-flex align-center">
          <span>{{ editandoId ? 'Editar ficha #' + editandoId : 'Normalizar componente' }}</span>
          <VSpacer />
          <VBtn icon variant="text" @click="dialogo = false"><VIcon>mdi-close</VIcon></VBtn>
        </VCardTitle>
        <VCardText>
          <VAlert v-if="linea" type="info" variant="tonal" density="compact" class="mb-4">
            <div><strong>Línea de compra:</strong> {{ linea.nombre }} <span class="text-medium-emphasis">({{ linea.codigo }})</span></div>
            <div>{{ linea.proveedor_emisor }} · folio {{ linea.folio }} · {{ linea.fecha }} · {{ num(linea.cantidad) }} {{ linea.unidad_texto || '' }} a {{ clp(linea.precio_lista, 2) }} c/u (precio de la factura, redondeado), descuento {{ num(linea.descuento_pct) }} %, total {{ clp(linea.total_linea, 0) }}</div>
            <div v-if="linea.precio_neto_exacto != null" class="text-caption mt-1">Precio exacto: {{ clp(linea.total_linea, 0) }} ÷ {{ num(linea.cantidad) }} = <strong>{{ clp(linea.precio_neto_exacto, 4) }}</strong> neto por unidad; el campo Precio se rellena con su valor antes del descuento ({{ clp(linea.precio_lista_exacto, 4) }}) para que el descuento no se aplique dos veces.</div>
            <div v-if="pistasNombre.length" class="text-caption mt-1">Pista (solo el nombre, verifícalo tú): menciona {{ pistasNombre.join(', ') }}. No se usa para calcular nada.</div>
          </VAlert>

          <VRow dense>
            <VCol cols="12" md="6">
              <VRadioGroup v-model="f.productoModo" inline hide-details :disabled="!!editandoId" label="Producto">
                <VRadio label="Existente" value="existente" />
                <VRadio label="Crear nuevo" value="nuevo" />
              </VRadioGroup>
              <VAutocomplete v-if="f.productoModo === 'existente'" v-model="f.producto_id" :items="productosOpc" item-title="nombre" item-value="id" label="Buscar producto del catálogo" density="compact" :disabled="!!editandoId"
                v-model:search="busquedaProducto" no-filter hide-no-data clearable @update:search="buscarProductos" />
              <VTextField v-else v-model="f.producto_nuevo_nombre" label="Nombre del producto nuevo" density="compact" :disabled="!!editandoId" hint="Queda no disponible en cotizaciones" persistent-hint />
            </VCol>
            <VCol cols="12" md="6">
              <VRadioGroup v-model="f.proveedorModo" inline hide-details label="Proveedor">
                <VRadio label="Existente" value="existente" />
                <VRadio label="Crear nuevo" value="nuevo" />
              </VRadioGroup>
              <VSelect v-if="f.proveedorModo === 'existente'" v-model="f.proveedor_id" :items="proveedores" item-title="nombre" item-value="id" label="Proveedor" density="compact" clearable />
              <VTextField v-else v-model="f.proveedor_nuevo_nombre" label="Nombre del proveedor nuevo" density="compact" />
            </VCol>
            <VCol cols="12" md="4"><VSelect v-model="f.color_id" :items="colores" item-title="nombre" item-value="id" label="Color (si corresponde)" density="compact" clearable /></VCol>
            <VCol cols="12" md="4"><VTextField v-model="f.codigo_proveedor" label="Código del proveedor" density="compact" /></VCol>
            <VCol cols="12" md="4"><VSelect v-model="f.formato" :items="formatos" label="Formato de compra" density="compact" /></VCol>
          </VRow>

          <VDivider class="my-3" />
          <div class="text-subtitle-2 mb-1">¿Cómo se interpreta el precio?</div>
          <VRadioGroup v-model="f.modo_precio" hide-details>
            <VRadio value="por_formato"><template #label><span><strong>El precio es del formato completo</strong> (el saco, el rollo, la tira…). Se divide por el contenido.</span></template></VRadio>
            <VRadio value="ya_por_unidad"><template #label><span><strong>El precio ya viene por unidad de consumo</strong> (ej. $ por metro, $ por kg). <u>No</u> se divide.</span></template></VRadio>
          </VRadioGroup>

          <VRow dense class="mt-1">
            <VCol cols="12" md="3"><VTextField v-model="f.contenido" type="number" min="0" step="any" :label="f.modo_precio === 'ya_por_unidad' ? 'Contenido del envase (referencia)' : 'Contenido del formato'" density="compact" /></VCol>
            <VCol cols="12" md="3"><VSelect v-model="f.unidad_contenido" :items="unidades" label="Unidad del contenido" density="compact" clearable /></VCol>
            <VCol cols="12" md="3"><VSelect v-model="f.unidad_consumo" :items="unidades" label="Unidad de consumo" density="compact" /></VCol>
            <VCol cols="12" md="3"><VTextField :model-value="factorTexto" label="Factor (automático)" density="compact" readonly hint="unidades de consumo por unidad de contenido" persistent-hint /></VCol>
            <VCol cols="12" md="3"><VTextField v-model="f.precio_ingresado" type="number" min="0" step="any" label="Precio" density="compact" prefix="$" /></VCol>
            <VCol cols="12" md="3"><VTextField v-model="f.descuento_pct" type="number" min="0" max="99.99" step="any" label="Descuento %" density="compact" /></VCol>
            <VCol cols="12" md="3" class="d-flex align-center"><VCheckbox v-model="f.precio_con_iva" label="El precio incluye IVA" density="compact" hide-details /></VCol>
            <VCol cols="12" md="3"><VSelect v-model="f.origen" :items="origenes" label="Origen del dato" density="compact" :disabled="!!linea" /></VCol>
            <VCol cols="12"><VTextarea v-model="f.nota" label="Nota (opcional)" rows="2" auto-grow density="compact" /></VCol>
          </VRow>

          <VAlert :type="vista.ok ? 'success' : 'warning'" variant="tonal" density="compact" class="mt-1">
            <template v-if="vista.ok">
              <div>Precio neto: <strong>{{ clp(vista.neto, 4) }}</strong><span v-if="f.precio_con_iva || Number(f.descuento_pct) > 0"> (sin IVA y con descuento)</span></div>
              <div class="text-h6">Costo por {{ f.unidad_consumo }}: {{ clp(vista.costo, 4) }}</div>
              <div class="text-caption">{{ vista.formula }}</div>
            </template>
            <template v-else>{{ vista.error }}</template>
          </VAlert>
          <VAlert v-if="Number(f.descuento_pct) > 0" type="warning" variant="tonal" density="compact" class="mt-2">Estás usando un descuento de {{ f.descuento_pct }} %. Confirma que lo obtienes siempre; se aplica una sola vez.</VAlert>
          <div v-if="errores" class="text-error mt-2">
            <div v-for="(m, k) in errores" :key="k">• {{ Array.isArray(m) ? m.join(' ') : m }}</div>
          </div>
        </VCardText>
        <VCardActions class="px-6 pb-4">
          <VSpacer />
          <VBtn variant="text" @click="dialogo = false">Cancelar</VBtn>
          <VBtn variant="tonal" color="primary" :loading="guardando" :disabled="!puedeGuardar" @click="guardar(false)">Guardar (queda propuesta)</VBtn>
          <VBtn color="success" :loading="guardando" :disabled="!puedeGuardar" @click="guardar(true)">Guardar y confirmar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import axios from '@/axiosInstance'

const tab = ref('fichas')
const snack = ref({ show: false, text: '', color: 'success' })
const aviso = (text, color = 'success') => { snack.value = { show: true, text, color } }

// Misma tabla que el servidor (CostoFormatoService). El servidor es quien decide; esto es solo la vista previa.
const FACTORES = { kg: { kg: 1, g: 1000 }, g: { g: 1, kg: 0.001 }, m: { m: 1 }, m2: { m2: 1 }, unidad: { unidad: 1 }, litro: { litro: 1 } }
const unidades = ['kg', 'g', 'm', 'm2', 'unidad', 'litro']
const formatos = ['saco', 'rollo', 'tira', 'envase', 'plancha', 'bolsa', 'caja', 'barra', 'unidad', 'otro']
const origenes = [{ title: 'Manual', value: 'manual' }, { title: 'Compra', value: 'compra' }, { title: 'Importado', value: 'importado' }]
const estadosFiltro = [{ title: 'Sin confirmar', value: 'sin_confirmar' }, { title: 'Propuesto', value: 'propuesto' }, { title: 'Dudoso', value: 'dudoso' }, { title: 'Confirmado', value: 'confirmado' }]

const num = n => (n == null || n === '' ? '—' : Number(n).toLocaleString('es-CL', { maximumFractionDigits: 6 }))
const clp = (n, dec = 2) => (n == null ? '—' : '$' + Number(n).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: dec }))
const colorEstado = e => ({ confirmado: 'success', propuesto: 'info', dudoso: 'warning' }[e] || 'grey')

let timer = null
const debounce = fn => { clearTimeout(timer); timer = setTimeout(fn, 350) }

// ── Datos de apoyo ───────────────────────────────────────────────────────────
const proveedores = ref([])
// Nombre comparable: sin tildes, puntuación ni sufijos societarios (SpA, Ltda, S.A., EIRL…). Igual que el servidor.
const claveProveedor = n => (n || '').toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '')
  .replace(/[^a-z0-9 ]+/g, ' ').replace(/\b(spa|ltda|limitada|sa|eirl|sociedad anonima|s a|s p a)\b/g, ' ').replace(/\s+/g, ' ').trim()
async function recargarProveedores() {
  try { proveedores.value = (await axios.get('/api/proveedores')).data } catch (e) { /* se queda con la lista anterior */ }
}
const colores = ref([])
async function cargarApoyo() {
  try {
    proveedores.value = (await axios.get('/api/proveedores')).data
    colores.value = (await axios.get('/api/colores')).data
  } catch (e) { aviso('No se pudieron cargar proveedores y colores', 'error') }
}

// ── Fichas ───────────────────────────────────────────────────────────────────
const fichas = ref([])
const cargandoFichas = ref(false)
const fq = ref('')
const fProveedor = ref(null)
const fEstado = ref(null)
const headersFichas = [
  { title: 'Producto', key: 'producto', sortable: false },
  { title: 'Proveedor · color', key: 'proveedor', sortable: false },
  { title: 'Formato', key: 'formato', sortable: false },
  { title: 'Precio', key: 'precio', sortable: false },
  { title: 'Costo por unidad de consumo', key: 'costo', sortable: false },
  { title: 'Estado', key: 'estado', sortable: false },
  { title: '', key: 'acciones', sortable: false, align: 'end' },
]
async function cargarFichas() {
  cargandoFichas.value = true
  try {
    const { data } = await axios.get('/api/normalizacion/formatos', { params: { q: fq.value || undefined, proveedor_id: fProveedor.value || undefined, estado: fEstado.value || undefined } })
    fichas.value = data.data
  } catch (e) { aviso('Error al cargar las fichas', 'error') } finally { cargandoFichas.value = false }
}
async function confirmar(item) {
  try { await axios.post(`/api/normalizacion/formatos/${item.id}/confirmar`); aviso('Ficha confirmada'); cargarFichas() }
  catch (e) { aviso(e.response?.data?.errors ? Object.values(e.response.data.errors).flat().join(' ') : 'No se pudo confirmar', 'error') }
}
async function marcarDudoso(item) {
  try { await axios.post(`/api/normalizacion/formatos/${item.id}/dudoso`); aviso('Marcada como dudosa', 'warning'); cargarFichas() }
  catch (e) { aviso('No se pudo marcar', 'error') }
}
async function eliminar(item) {
  if (!confirm(`¿Eliminar la ficha #${item.id}? Solo se borra la ficha; el producto y el catálogo no se tocan.`)) return
  try { await axios.delete(`/api/normalizacion/formatos/${item.id}`); aviso('Ficha eliminada'); cargarFichas() }
  catch (e) { aviso(e.response?.data?.message || 'No se pudo eliminar', 'error') }
}

// ── Líneas de compra ─────────────────────────────────────────────────────────
const compras = ref([])
const cargandoCompras = ref(false)
const cq = ref('')
const cProveedor = ref('')
const cSinVincular = ref(false)
const headersCompras = [
  { title: 'Fecha', key: 'fecha', sortable: false },
  { title: 'Folio', key: 'folio', sortable: false },
  { title: 'Proveedor', key: 'proveedor_emisor', sortable: false },
  { title: 'Producto', key: 'nombre', sortable: false },
  { title: 'Cantidad', key: 'cantidad', sortable: false },
  { title: 'P. lista', key: 'precio_lista', sortable: false, align: 'end' },
  { title: 'Desc.', key: 'descuento_pct', sortable: false, align: 'end' },
  { title: 'P. neto unit.', key: 'precio_neto', sortable: false, align: 'end' },
  { title: 'Total línea', key: 'total_linea', sortable: false, align: 'end' },
  { title: 'Normalizada', key: 'fichas', sortable: false },
  { title: '', key: 'acciones', sortable: false, align: 'end' },
]
async function cargarCompras() {
  if ((cq.value || '').length < 2 && !(cProveedor.value || '').trim()) { compras.value = []; return }
  cargandoCompras.value = true
  try {
    const { data } = await axios.get('/api/normalizacion/compras', { params: { q: cq.value || undefined, proveedor: cProveedor.value || undefined, vinculo: cSinVincular.value ? 'sin_vincular' : undefined } })
    compras.value = data.data
  } catch (e) { aviso('Error al buscar en compras', 'error') } finally { cargandoCompras.value = false }
}

// ── Diálogo ──────────────────────────────────────────────────────────────────
const dialogo = ref(false)
const guardando = ref(false)
const editandoId = ref(null)
const linea = ref(null)
const errores = ref(null)
const productosOpc = ref([])
const busquedaProducto = ref('')
const vacio = () => ({
  productoModo: 'existente', producto_id: null, producto_nuevo_nombre: '',
  proveedorModo: 'existente', proveedor_id: null, proveedor_nuevo_nombre: '',
  color_id: null, codigo_proveedor: '', formato: 'bolsa', modo_precio: null,
  contenido: '', unidad_contenido: null, unidad_consumo: 'kg',
  precio_ingresado: '', precio_con_iva: false, descuento_pct: 0, origen: 'manual', nota: '',
})
const f = ref(vacio())

const pistasNombre = computed(() => {
  if (!linea.value) return []
  const m = linea.value.nombre.match(/\d+(?:[.,]\d+)?\s?(?:kgs?|kilos?|gr?|mts?|m|und|lt|litros?)\b/gi)
  return m ? [...new Set(m.map(s => s.trim()))] : []
})

let t2 = null
function buscarProductos(q) {
  clearTimeout(t2)
  t2 = setTimeout(async () => {
    if (!q || q.length < 2) return
    try { productosOpc.value = (await axios.get('/api/normalizacion/productos', { params: { q } })).data.data } catch (e) { /* silencioso */ }
  }, 300)
}

function abrirNueva(l) {
  errores.value = null
  editandoId.value = null
  linea.value = l
  f.value = vacio()
  productosOpc.value = []
  if (l) {
    const clave = claveProveedor(l.proveedor_emisor)
    const prov = clave ? proveedores.value.find(p => claveProveedor(p.nombre) === clave) : null
    Object.assign(f.value, {
      productoModo: 'nuevo', producto_nuevo_nombre: l.nombre,
      proveedorModo: prov ? 'existente' : 'nuevo', proveedor_id: prov?.id ?? null, proveedor_nuevo_nombre: prov ? '' : l.proveedor_emisor,
      codigo_proveedor: l.codigo || '', precio_ingresado: l.precio_lista_exacto ?? l.precio_lista, descuento_pct: l.descuento_pct, origen: 'compra',
    })
    // El modo de precio y el contenido NO se adivinan: los eliges tú.
  }
  dialogo.value = true
}
function abrirEditar(item) {
  errores.value = null
  editandoId.value = item.id
  linea.value = item.compra ? { nombre: item.compra.nombre_linea, codigo: item.codigo_proveedor, proveedor_emisor: item.compra.emisor, folio: item.compra.folio, fecha: item.compra.fecha, cantidad: item.compra.cantidad, unidad_texto: item.compra.unidad_texto, precio_lista: item.precio_ingresado, descuento_pct: item.descuento_pct, total_linea: null, compra_item_id: item.compra.compra_item_id } : null
  productosOpc.value = item.producto ? [item.producto] : []
  f.value = {
    productoModo: 'existente', producto_id: item.producto?.id, producto_nuevo_nombre: '',
    proveedorModo: 'existente', proveedor_id: item.proveedor?.id ?? null, proveedor_nuevo_nombre: '',
    color_id: item.color?.id ?? null, codigo_proveedor: item.codigo_proveedor || '', formato: item.formato, modo_precio: item.modo_precio,
    contenido: item.contenido ?? '', unidad_contenido: item.unidad_contenido, unidad_consumo: item.unidad_consumo,
    precio_ingresado: item.precio_ingresado, precio_con_iva: item.precio_con_iva, descuento_pct: item.descuento_pct, origen: item.origen, nota: item.nota || '',
  }
  dialogo.value = true
}

const factorTexto = computed(() => {
  if (f.value.modo_precio === 'ya_por_unidad') return 'no se usa'
  const fa = FACTORES[f.value.unidad_contenido]?.[f.value.unidad_consumo]
  return fa == null ? (f.value.unidad_contenido ? 'incompatible' : '—') : String(fa)
})

const vista = computed(() => {
  const x = f.value
  const p = Number(x.precio_ingresado)
  const d = Number(x.descuento_pct || 0)
  if (!x.modo_precio) return { ok: false, error: 'Elige cómo se interpreta el precio.' }
  if (x.precio_ingresado === '' || !isFinite(p) || p < 0) return { ok: false, error: 'Ingresa el precio.' }
  if (!isFinite(d) || d < 0 || d >= 100) return { ok: false, error: 'El descuento debe estar entre 0 y menos de 100 %.' }
  const neto = (x.precio_con_iva ? p / 1.19 : p) * (1 - d / 100)
  if (x.modo_precio === 'ya_por_unidad') {
    return { ok: true, neto, costo: neto, formula: `El precio ya es por ${x.unidad_consumo}: no se divide${x.contenido ? ' (el contenido del envase es solo referencia)' : ''}.` }
  }
  const c = Number(x.contenido)
  if (x.contenido === '' || !isFinite(c) || c <= 0) return { ok: false, error: 'El contenido debe ser mayor que cero.' }
  if (!x.unidad_contenido) return { ok: false, error: 'Elige la unidad del contenido.' }
  const fa = FACTORES[x.unidad_contenido]?.[x.unidad_consumo]
  if (fa == null) return { ok: false, error: `No se puede convertir de ${x.unidad_contenido} a ${x.unidad_consumo}: unidades incompatibles.` }
  const costo = neto / (c * fa)
  return { ok: true, neto, costo, formula: `${clp(neto, 4)} ÷ (${num(c)} ${x.unidad_contenido} × ${fa} ${x.unidad_consumo}/${x.unidad_contenido}) = ${clp(costo, 4)} por ${x.unidad_consumo}` }
})

const puedeGuardar = computed(() => {
  const x = f.value
  const prod = editandoId.value || (x.productoModo === 'existente' ? !!x.producto_id : (x.producto_nuevo_nombre || '').trim().length > 1)
  return vista.value.ok && prod && !!x.unidad_consumo && !!x.formato
})

async function guardar(confirmarTambien) {
  errores.value = null
  guardando.value = true
  const x = f.value
  const payload = {
    color_id: x.color_id || null, codigo_proveedor: x.codigo_proveedor || null, formato: x.formato, modo_precio: x.modo_precio,
    contenido: x.contenido === '' ? null : x.contenido, unidad_contenido: x.unidad_contenido || null, unidad_consumo: x.unidad_consumo,
    precio_ingresado: x.precio_ingresado, precio_con_iva: !!x.precio_con_iva, descuento_pct: x.descuento_pct || 0,
    origen: x.origen, nota: x.nota || null, compra_item_id: linea.value?.compra_item_id || null,
  }
  if (x.proveedorModo === 'existente') payload.proveedor_id = x.proveedor_id || null
  else payload.proveedor_nuevo = { nombre: x.proveedor_nuevo_nombre }
  if (!editandoId.value) {
    if (x.productoModo === 'existente') payload.producto_id = x.producto_id
    else payload.producto_nuevo = { nombre: x.producto_nuevo_nombre }
  }
  try {
    const res = editandoId.value
      ? await axios.put(`/api/normalizacion/formatos/${editandoId.value}`, payload)
      : await axios.post('/api/normalizacion/formatos', payload)
    const id = res.data.data.id
    if (confirmarTambien) await axios.post(`/api/normalizacion/formatos/${id}/confirmar`)
    aviso(confirmarTambien ? 'Ficha guardada y confirmada' : 'Ficha guardada como propuesta')
    dialogo.value = false
    await cargarFichas()
    await recargarProveedores()
    if (tab.value === 'compras') await cargarCompras()
  } catch (e) {
    errores.value = e.response?.data?.errors || { error: e.response?.data?.message || 'No se pudo guardar' }
  } finally { guardando.value = false }
}

watch(tab, t => { if (t === 'fichas') cargarFichas() })
onMounted(() => { cargarApoyo(); cargarFichas() })
</script>
