<template>
  <div>
    <div class="d-flex align-center mb-4" style="gap:12px">
      <VIcon size="28" color="primary">mdi-calculator-variant</VIcon>
      <div>
        <h2 class="text-h5 mb-0">Calculadora de termopanel fabricado</h2>
        <div class="text-caption text-medium-emphasis">Costo de un paño según sus medidas. Prueba aislada: no se conecta a cotizaciones ni a ventanas.</div>
      </div>
    </div>

    <VAlert type="info" variant="tonal" density="compact" class="mb-4">
      <strong>Calcular no guarda nada ni cambia precios.</strong> «Guardar receta» solo guarda la receta y sus versiones: no cambia precios, fichas ni cotizaciones, y no se conecta a ventanas. Los precios salen de las fichas <strong>confirmadas</strong> de «Normalización de costos» y del catálogo (solo lectura).
      Un valor <em>provisional</em> se usa pero marca el resultado como provisional; uno <em>pendiente</em> deja el costo incompleto y no se muestra como total.
      El margen de venta no está aquí: esto es solo costo (la mano de obra puede llevar un «% de disminución» para que, al aplicar el margen, el precio incluya el monto real).
    </VAlert>

    <VSnackbar v-model="snack.show" :color="snack.color" location="top right" :timeout="4000">{{ snack.text }}</VSnackbar>

    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap align-center" style="gap:12px">
        <VTextField v-model="ancho" type="number" min="1" label="Ancho del vidrio (mm)" density="compact" hide-details style="max-width:200px" />
        <VTextField v-model="alto" type="number" min="1" label="Alto del vidrio (mm)" density="compact" hide-details style="max-width:200px" />
        <VBtn size="small" variant="tonal" @click="medidas(1000, 1000)">1000 × 1000</VBtn>
        <VBtn size="small" variant="tonal" @click="medidas(500, 500)">500 × 500</VBtn>
        <VSpacer />
        <VBtn size="small" variant="text" prepend-icon="mdi-restore" @click="restaurar">Restaurar receta base</VBtn>
      </VCardText>
      <VDivider />
      <VCardText class="d-flex flex-wrap align-center" style="gap:10px">
        <VChip v-if="recetaActual" color="primary" variant="tonal" size="small" prepend-icon="mdi-book-open-variant">Receta: {{ recetaActual.nombre }} · v{{ recetaActual.numero }}</VChip>
        <span v-else class="text-caption text-medium-emphasis">Receta sin guardar</span>
        <VSpacer />
        <VBtn size="small" variant="tonal" prepend-icon="mdi-folder-open-outline" @click="abrirRecetas">Recetas guardadas</VBtn>
        <VBtn v-if="recetaActual" size="small" color="primary" prepend-icon="mdi-content-save-plus-outline" @click="abrirGuardar('version')">Guardar nueva versión</VBtn>
        <VBtn size="small" :color="recetaActual ? undefined : 'primary'" :variant="recetaActual ? 'tonal' : 'elevated'" prepend-icon="mdi-content-save-outline" @click="abrirGuardar('nueva')">Guardar como receta nueva</VBtn>
      </VCardText>
    </VCard>

    <!-- Guardar -->
    <VDialog v-model="dlgGuardar" max-width="480">
      <VCard :title="guardarModo === 'nueva' ? 'Guardar como receta nueva' : `Guardar nueva versión de «${recetaActual?.nombre}»`">
        <VCardText class="d-flex flex-column" style="gap:12px">
          <VTextField v-if="guardarModo === 'nueva'" v-model="formGuardar.nombre" label="Nombre de la receta" density="compact" hide-details autofocus />
          <VTextField v-if="guardarModo === 'nueva'" v-model="formGuardar.nota" label="Nota (opcional)" density="compact" hide-details />
          <VTextField v-model="formGuardar.comentario" label="¿Qué cambió? (opcional)" density="compact" hide-details />
          <div class="text-caption text-medium-emphasis">Se guardan las medidas, los parámetros con su estado, las fuentes de precio elegidas y una foto del resultado con los precios de hoy. Las versiones anteriores no se modifican.</div>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn @click="dlgGuardar = false">Cancelar</VBtn>
          <VBtn color="primary" :loading="guardando" :disabled="guardarModo === 'nueva' && !formGuardar.nombre.trim()" @click="guardarReceta">Guardar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Recetas guardadas -->
    <VDialog v-model="dlgRecetas" max-width="860">
      <VCard title="Recetas guardadas">
        <VCardText>
          <div v-if="!recetas.length" class="text-medium-emphasis">Aún no hay recetas guardadas.</div>
          <VTable v-else density="compact">
            <thead><tr><th>Receta</th><th>Versiones</th><th class="text-end">Último total</th><th>Estado</th><th></th></tr></thead>
            <tbody>
              <template v-for="rc in recetas" :key="rc.id">
                <tr>
                  <td><strong>{{ rc.nombre }}</strong><div v-if="rc.nota" class="text-caption text-medium-emphasis">{{ rc.nota }}</div></td>
                  <td>{{ rc.versiones }}</td>
                  <td class="text-end">{{ rc.ultima_version?.total != null ? clp(rc.ultima_version.total) : '—' }}</td>
                  <td>{{ rc.ultima_version?.estado_total || '—' }}</td>
                  <td class="text-end">
                    <VBtn size="x-small" variant="tonal" class="me-1" @click="cargarVersion(rc, rc.ultima_version.numero)">Cargar última</VBtn>
                    <VBtn size="x-small" variant="text" @click="verVersiones(rc)">{{ abierta === rc.id ? 'Ocultar versiones' : 'Versiones' }}</VBtn>
                  </td>
                </tr>
                <tr v-if="abierta === rc.id">
                  <td colspan="5" class="bg-grey-lighten-5 py-2">
                    <div v-for="v in versiones" :key="v.numero" class="d-flex align-center" style="gap:10px">
                      <VCheckbox v-model="seleccion" :value="v.numero" density="compact" hide-details style="flex:none" />
                      <span><strong>v{{ v.numero }}</strong> · {{ v.fecha }} · {{ v.total != null ? clp(v.total) : 'sin total' }} · {{ v.estado_total }}<span v-if="v.comentario" class="text-medium-emphasis"> · {{ v.comentario }}</span></span>
                      <VSpacer />
                      <VBtn size="x-small" variant="text" @click="cargarVersion(rc, v.numero)">Cargar</VBtn>
                    </div>
                    <VBtn size="small" class="mt-2" variant="tonal" :disabled="seleccion.length !== 2" prepend-icon="mdi-compare" @click="comparar(rc)">Comparar las 2 marcadas</VBtn>
                    <span v-if="seleccion.length !== 2" class="text-caption text-medium-emphasis ms-2">Marca exactamente 2 versiones</span>
                  </td>
                </tr>
              </template>
            </tbody>
          </VTable>
        </VCardText>
        <VCardActions><VSpacer /><VBtn @click="dlgRecetas = false">Cerrar</VBtn></VCardActions>
      </VCard>
    </VDialog>

    <!-- Comparar -->
    <VDialog v-model="dlgComparar" max-width="900">
      <VCard v-if="comparacion" :title="`Comparación v${comparacion.a.numero} → v${comparacion.b.numero}`">
        <VCardText>
          <VAlert v-if="!comparacion.mismas_medidas" type="warning" variant="tonal" density="compact" class="mb-3">Las dos versiones tienen medidas distintas ({{ num(comparacion.a.ancho_mm) }}×{{ num(comparacion.a.alto_mm) }} y {{ num(comparacion.b.ancho_mm) }}×{{ num(comparacion.b.alto_mm) }} mm): la diferencia de costo incluye ese cambio.</VAlert>
          <div class="mb-3">
            Total v{{ comparacion.a.numero }}: <strong>{{ comparacion.a.total != null ? clp(comparacion.a.total) : 'sin total (' + comparacion.a.estado_total + ')' }}</strong> →
            v{{ comparacion.b.numero }}: <strong>{{ comparacion.b.total != null ? clp(comparacion.b.total) : 'sin total (' + comparacion.b.estado_total + ')' }}</strong>
            <span v-if="comparacion.delta_total != null"> · diferencia: <strong :class="comparacion.delta_total > 0 ? 'text-error' : 'text-success'">{{ comparacion.delta_total > 0 ? '+' : '' }}{{ clp(comparacion.delta_total) }}</strong></span>
            <div class="text-caption text-medium-emphasis">Cada versión conserva los precios del día en que se guardó.</div>
          </div>
          <VTable density="compact">
            <thead><tr><th>Componente</th><th>Qué cambió</th><th class="text-end">Costo antes</th><th class="text-end">Costo después</th><th class="text-end">Diferencia</th></tr></thead>
            <tbody>
              <tr v-for="f in comparacion.componentes" :key="f.clave">
                <td>{{ f.etiqueta }}</td>
                <td><span v-if="!f.cambios.length" class="text-medium-emphasis">sin cambios</span><div v-for="c in f.cambios" :key="c.campo">{{ c.campo }}: {{ c.antes ?? '—' }} → <strong>{{ c.despues ?? '—' }}</strong></div></td>
                <td class="text-end">{{ f.costo_a != null ? clp(f.costo_a) : '—' }}</td>
                <td class="text-end">{{ f.costo_b != null ? clp(f.costo_b) : '—' }}</td>
                <td class="text-end">{{ f.delta != null && f.delta !== 0 ? (f.delta > 0 ? '+' : '') + clp(f.delta) : '—' }}</td>
              </tr>
            </tbody>
          </VTable>
        </VCardText>
        <VCardActions><VSpacer /><VBtn @click="dlgComparar = false">Cerrar</VBtn></VCardActions>
      </VCard>
    </VDialog>

    <!-- Resultado -->
    <VCard v-if="res" class="mb-4" :color="colorTotal" variant="tonal">
      <VCardText>
        <div class="d-flex flex-wrap align-center" style="gap:16px">
          <div>
            <div class="text-overline">{{ res.estado_total === 'incompleto' ? 'INCOMPLETO' : res.estado_total === 'provisional' ? 'PROVISIONAL' : 'DEFINITIVO' }}</div>
            <div v-if="res.total != null" class="text-h4">{{ clp(res.total) }}</div>
            <div v-else class="text-h6">Sin total: faltan datos</div>
            <div class="text-caption">Paño {{ num(res.ancho_mm) }} × {{ num(res.alto_mm) }} mm · {{ res.area_m2.toFixed(3) }} m² · perímetro del vidrio {{ res.perimetro_vidrio_m.toFixed(3) }} m</div>
          </div>
          <VSpacer />
          <div v-if="res.estado_total === 'incompleto'" class="text-right">
            <div class="text-caption">Subtotal PARCIAL (solo lo que tiene precio y datos)</div>
            <div class="text-h6">{{ clp(res.subtotal_parcial) }}</div>
            <div class="text-caption font-weight-bold">NO es el costo del termopanel</div>
          </div>
        </div>
        <div class="mt-2">{{ res.nota }}</div>
        <ul v-if="res.faltantes.length" class="mt-2 ps-5">
          <li v-for="f in res.faltantes" :key="f.clave"><strong>{{ f.etiqueta }}:</strong> {{ f.motivos.join(' · ') }}</li>
        </ul>
      </VCardText>
    </VCard>

    <!-- Componentes -->
    <VCard :loading="calculando">
      <VTable density="compact">
        <thead>
          <tr>
            <th style="min-width:150px">Componente</th>
            <th style="min-width:230px">Precio sale de</th>
            <th style="min-width:380px">Cómo se consume (editable)</th>
            <th class="text-end">Consumo</th>
            <th class="text-end">Costo unit.</th>
            <th class="text-end">Costo</th>
            <th>Estado</th>
          </tr>
        </thead>
        <tbody>
          <tr v-for="c in componentes" :key="c.clave" style="vertical-align:top">
            <td class="py-2"><strong>{{ c.etiqueta }}</strong><div class="text-caption text-medium-emphasis">{{ nombreForma[c.forma] }}</div></td>
            <td class="py-2" style="min-width:230px">
              <VSelect v-if="c.tipo_fuente !== 'ninguna'" v-model="c.fuenteId" :items="opcionesFuente(c)" item-title="titulo" item-value="id" :label="c.tipo_fuente === 'catalogo' ? 'Cristal del catálogo' : 'Ficha confirmada'"
                density="compact" hide-details clearable />
              <span v-else class="text-caption text-medium-emphasis">Sin precio unitario: es un monto por paño</span>
            </td>
            <td class="py-2">
              <div class="d-flex flex-wrap" style="gap:6px">
                <template v-for="k in clavesParams(c)" :key="k">
                  <VSelect v-if="k === 'base'" v-model="c.params.base" :items="['vidrio', 'marco']" label="Base del perímetro" density="compact" hide-details style="width:130px" />
                  <VSelect v-else-if="k === 'unidad_cantidad'" v-model="c.params.unidad_cantidad" :items="['kg', 'g']" label="Unidad" density="compact" hide-details style="width:90px" />
                  <VTextField v-else-if="esLigado(c, k)" :model-value="valorLigado(c, k)" type="number" disabled :label="etiquetaParam[k] + ' · del separador'" density="compact" hide-details style="width:150px" />
                  <VTextField v-else :model-value="c.params[k]" type="number" step="any" min="0" :label="etiquetaParam[k] || k" density="compact" hide-details style="width:130px"
                    :placeholder="(c.estados[k] || 'definido') === 'pendiente' ? 'pendiente' : ''" @update:model-value="v => cambiar(c, k, v)">
                    <template #append-inner>
                      <VIcon size="18" :color="colorEstado(c.estados[k])" style="cursor:pointer" :title="tituloEstado(c.estados[k])" @click="ciclar(c, k)">{{ iconoEstado(c.estados[k]) }}</VIcon>
                    </template>
                  </VTextField>
                </template>
              </div>
            </td>
            <td class="py-2 text-end">{{ r(c.clave)?.cantidad != null ? num(r(c.clave).cantidad, 4) + ' ' + r(c.clave).unidad : '—' }}</td>
            <td class="py-2 text-end">{{ r(c.clave)?.costo_unitario != null ? clp(r(c.clave).costo_unitario, 4) + ' / ' + r(c.clave).unidad_costo : '—' }}</td>
            <td class="py-2 text-end"><strong>{{ r(c.clave)?.costo != null ? clp(r(c.clave).costo) : '—' }}</strong></td>
            <td class="py-2">
              <VChip size="small" variant="tonal" :color="colorFila(r(c.clave)?.estado)">{{ r(c.clave)?.estado || '…' }}</VChip>
              <VTooltip v-if="r(c.clave) && (r(c.clave).motivos.length || r(c.clave).alertas.length)" location="left" max-width="420">
                <template #activator="{ props }"><VIcon v-bind="props" size="18" class="ms-1" color="warning">mdi-alert-circle-outline</VIcon></template>
                <div v-for="m in r(c.clave).motivos" :key="m">• {{ m }}</div>
                <div v-for="m in r(c.clave).alertas" :key="m" class="text-medium-emphasis">• {{ m }}</div>
              </VTooltip>
              <div v-if="r(c.clave)?.detalle" class="text-caption text-medium-emphasis" style="max-width:260px">{{ r(c.clave).detalle }}</div>
            </td>
          </tr>
        </tbody>
      </VTable>
    </VCard>
  </div>
</template>

<script setup>
import { computed, onMounted, ref, watch } from 'vue'
import axios from '@/axiosInstance'

const snack = ref({ show: false, text: '', color: 'error' })
const aviso = (text, color = 'error') => { snack.value = { show: true, text, color } }

const num = (n, d = 2) => (n == null || n === '' ? '—' : Number(n).toLocaleString('es-CL', { maximumFractionDigits: d }))
const clp = (n, d = 0) => (n == null ? '—' : '$' + Number(n).toLocaleString('es-CL', { minimumFractionDigits: 0, maximumFractionDigits: d }))

const nombreForma = { area: 'por área (m²)', perimetro: 'por perímetro (m)', unidades: 'por unidades', peso_por_metro: 'peso por metro lineal', volumen_seccion: 'volumen de sección × densidad', fijo: 'monto fijo por paño' }
const etiquetaParam = {
  veces: 'Veces', recargo_pct: 'Recargo %', descuento_lado_mm: 'Descuento por lado (mm)', merma_pct: 'Pérdida %', cantidad: 'Cantidad por paño',
  cantidad_por_metro: 'Cantidad por metro', ancho_mm: 'Ancho (mm)', fondo_mm: 'Fondo (mm)', ancho_separador_mm: 'Ancho del separador (mm)', holgura_butilo_mm: 'Holgura butilo (mm)', densidad_g_cm3: 'Densidad (g/cm³)', monto: 'Monto real $ por paño', reduccion_pct: '% de disminución (compensa el margen)',
}

const ancho = ref(1000)
const alto = ref(1000)
const base = ref(null)          // receta base + listas desde el servidor
const componentes = ref([])
const res = ref(null)
const calculando = ref(false)

const medidas = (a, h) => { ancho.value = a; alto.value = h }

// Parámetros numéricos de cada forma (los que pueden quedar pendientes) + los de texto
// El ancho y el fondo del hotmelt salen del separador (el servidor los calcula; aquí solo se muestran).
const esLigado = (c, k) => c.clave === 'hotmelt' && (k === 'ancho_mm' || k === 'fondo_mm') && componentes.value.some(x => x.clave === 'separador')
function valorLigado(c, k) {
  const sep = componentes.value.find(x => x.clave === 'separador')
  if (k === 'fondo_mm') return sep?.params?.descuento_lado_mm ?? ''
  const a = c.params.ancho_separador_mm
  return a == null || a === '' ? '' : Number(a) + Number(c.params.holgura_butilo_mm || 0)
}
function clavesParams(c) {
  const numericos = Object.keys(base.value?.formas?.[c.forma] || {})
  const texto = []
  if (['perimetro', 'peso_por_metro', 'volumen_seccion'].includes(c.forma)) texto.push('base')
  if (c.forma === 'peso_por_metro') texto.push('unidad_cantidad')
  return [...texto, ...numericos]
}

function opcionesFuente(c) {
  if (!base.value) return []
  if (c.tipo_fuente === 'catalogo') return base.value.cristales.map(x => ({ id: x.id, titulo: `${x.nombre} — ${clp(x.costo_unitario)}/m²` }))
  return base.value.fichas.map(f => ({ id: f.id, titulo: `#${f.id} ${f.nombre}${f.usable ? '' : ' (sin confirmar: no se usa)'}` }))
}

// Estado de cada parámetro: definido → provisional → pendiente → definido
const orden = ['definido', 'provisional', 'pendiente']
function ciclar(c, k) {
  const sig = orden[(orden.indexOf(c.estados[k] || 'definido') + 1) % orden.length]
  c.estados[k] = sig
  if (sig === 'pendiente') c.params[k] = null
}
function cambiar(c, k, v) {
  c.params[k] = v === '' ? null : Number(v)
  if (c.estados[k] === 'pendiente' && v !== '' && v != null) c.estados[k] = 'provisional'   // un valor tecleado queda provisional hasta confirmarlo
}
const colorEstado = e => ({ definido: 'success', provisional: 'warning', pendiente: 'error' }[e || 'definido'])
const iconoEstado = e => ({ definido: 'mdi-check-circle', provisional: 'mdi-progress-question', pendiente: 'mdi-help-circle' }[e || 'definido'])
const tituloEstado = e => ({ definido: 'Definido (clic para marcar provisional)', provisional: 'Provisional (clic para marcar pendiente)', pendiente: 'Pendiente (clic para marcar definido)' }[e || 'definido'])
const colorFila = e => ({ ok: 'success', provisional: 'warning', incompleto: 'error' }[e] || 'grey')
const colorTotal = computed(() => ({ incompleto: 'error', provisional: 'warning', definitivo: 'success' }[res.value?.estado_total] || 'grey'))
const r = clave => res.value?.componentes?.find(x => x.clave === clave)

// ── Persistencia de la selección de fuentes (solo comodidad del navegador) ─────────
const KEY = 'calculadora-termopanel-fuentes'
function leerFuentes() { try { return JSON.parse(localStorage.getItem(KEY) || '{}') } catch (e) { return {} } }
function guardarFuentes() { try { localStorage.setItem(KEY, JSON.stringify(Object.fromEntries(componentes.value.map(c => [c.clave, c.fuenteId])))) } catch (e) { /* sin almacenamiento */ } }

function armar() {
  const guardadas = leerFuentes()
  componentes.value = JSON.parse(JSON.stringify(base.value.receta_base)).map(c => ({ ...c, fuenteId: guardadas[c.clave] ?? null }))
}
function restaurar() { recetaActual.value = null; armar(); calcular() }

async function cargar() {
  try {
    base.value = (await axios.get('/api/normalizacion/calculadora/opciones')).data
    armar()
    await calcular()
  } catch (e) { aviso('No se pudo cargar la calculadora') }
}

const armarPayload = () => ({
  ancho_mm: Number(ancho.value), alto_mm: Number(alto.value),
  componentes: componentes.value.map(c => ({
    clave: c.clave, etiqueta: c.etiqueta, forma: c.forma, params: c.params, estados: c.estados,
    fuente: c.fuenteId ? { tipo: c.tipo_fuente, id: c.fuenteId } : null,
  })),
})

// ── Recetas guardadas (etapa 3): una lista compartida; no se conecta a ventanas ni cotizaciones ─────────
const recetaActual = ref(null)          // { id, nombre, numero } de la versión cargada o recién guardada
const dlgGuardar = ref(false)
const guardarModo = ref('nueva')
const formGuardar = ref({ nombre: '', nota: '', comentario: '' })
const guardando = ref(false)
const dlgRecetas = ref(false)
const recetas = ref([])
const abierta = ref(null)
const versiones = ref([])
const seleccion = ref([])
const dlgComparar = ref(false)
const comparacion = ref(null)

const msgError = (e, def) => (e.response?.data?.errors ? Object.values(e.response.data.errors).flat().join(' ') : (e.response?.data?.message || def))

function abrirGuardar(modo) {
  guardarModo.value = modo
  formGuardar.value = { nombre: '', nota: '', comentario: '' }
  dlgGuardar.value = true
}
async function guardarReceta() {
  guardando.value = true
  try {
    const nueva = guardarModo.value === 'nueva'
    const cuerpo = { ...armarPayload(), comentario: formGuardar.value.comentario || null }
    if (nueva) { cuerpo.nombre = formGuardar.value.nombre.trim(); cuerpo.nota = formGuardar.value.nota || null }
    const r = (nueva ? await axios.post('/api/normalizacion/recetas', cuerpo) : await axios.post(`/api/normalizacion/recetas/${recetaActual.value.id}/versiones`, cuerpo)).data.data
    recetaActual.value = { id: r.id, nombre: r.nombre, numero: r.versiones[0].numero }
    dlgGuardar.value = false
    aviso(`Receta guardada: ${r.nombre} · v${r.versiones[0].numero}`, 'success')
  } catch (e) { aviso(msgError(e, 'No se pudo guardar la receta')) } finally { guardando.value = false }
}
async function abrirRecetas() {
  dlgRecetas.value = true
  abierta.value = null
  try { recetas.value = (await axios.get('/api/normalizacion/recetas')).data.data } catch (e) { aviso('No se pudieron cargar las recetas') }
}
async function verVersiones(rc) {
  if (abierta.value === rc.id) { abierta.value = null; return }
  try {
    versiones.value = (await axios.get(`/api/normalizacion/recetas/${rc.id}`)).data.data.versiones
    seleccion.value = []
    abierta.value = rc.id
  } catch (e) { aviso('No se pudieron cargar las versiones') }
}
async function cargarVersion(rc, numero) {
  try {
    const v = (await axios.get(`/api/normalizacion/recetas/${rc.id}/versiones/${numero}`)).data.data
    armar()
    ancho.value = v.ancho_mm
    alto.value = v.alto_mm
    for (const g of v.componentes) {
      const c = componentes.value.find(x => x.clave === g.clave)
      if (!c) continue
      c.params = JSON.parse(JSON.stringify(g.params || {}))
      c.estados = JSON.parse(JSON.stringify(g.estados || {}))
      c.fuenteId = g.fuente?.id ?? null
    }
    recetaActual.value = { id: rc.id, nombre: rc.nombre, numero: v.numero }
    dlgRecetas.value = false
    aviso(`Receta cargada con los precios de hoy. Total guardado en v${v.numero} (precios de ${String(v.fecha).slice(0, 10)}): ${v.total != null ? clp(v.total) : 'sin total'}`, 'info')
  } catch (e) { aviso(msgError(e, 'No se pudo cargar la versión')) }
}
async function comparar(rc) {
  const [a, b] = [...seleccion.value].sort((x, y) => x - y)
  try {
    comparacion.value = (await axios.get(`/api/normalizacion/recetas/${rc.id}/comparar`, { params: { a, b } })).data.data
    dlgComparar.value = true
  } catch (e) { aviso(msgError(e, 'No se pudo comparar')) }
}

let timer = null
async function calcular() {
  if (!base.value) return
  calculando.value = true
  try {
    res.value = (await axios.post('/api/normalizacion/calculadora', armarPayload())).data.data
  } catch (e) {
    res.value = null
    aviso(e.response?.data?.errors ? Object.values(e.response.data.errors).flat().join(' ') : 'No se pudo calcular')
  } finally { calculando.value = false }
}

watch([ancho, alto, componentes], () => { guardarFuentes(); clearTimeout(timer); timer = setTimeout(calcular, 400) }, { deep: true })
onMounted(cargar)
</script>
