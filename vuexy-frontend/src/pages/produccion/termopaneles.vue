<template>
  <div>
    <div class="d-flex align-center flex-wrap mb-4" style="gap:12px">
      <VIcon size="28" color="primary">mdi-window-closed-variant</VIcon>
      <div>
        <h2 class="text-h5 mb-0">Órdenes de termopanel</h2>
        <div class="text-caption text-medium-emphasis">
          Los termopaneles de las cotizaciones que pasan a «En Producción» entran solos. Selecciona los que vas a fabricar, márcalos «entregados a fabricación» o imprime la orden para el trabajador.
        </div>
      </div>
      <VSpacer />
      <VBtn variant="tonal" size="small" prepend-icon="mdi-arrow-left" @click="router.push({ name: 'produccion' })">Taller</VBtn>
    </div>

    <VSnackbar v-model="snack.show" :color="snack.color" location="top right" :timeout="5000">{{ snack.text }}</VSnackbar>

    <!-- Resumen -->
    <VRow dense class="mb-2">
      <VCol cols="6" md="3">
        <VCard variant="tonal" color="warning" class="pa-3 text-center">
          <div class="text-h5 font-weight-bold">{{ fmt(resumen.pendientes.termos, 0) }} termos</div>
          <div class="text-caption">Pendientes de entregar · {{ fmt(resumen.pendientes.m2) }} m²</div>
        </VCard>
      </VCol>
      <VCol cols="6" md="3">
        <VCard variant="tonal" color="success" class="pa-3 text-center">
          <div class="text-h5 font-weight-bold">{{ fmt(mesActual?.m2) }} m²</div>
          <div class="text-caption">Entregados a fabricación este mes ({{ mesActual?.termos ?? 0 }} termos)</div>
        </VCard>
      </VCol>
      <VCol cols="6" md="3">
        <VCard variant="tonal" :color="resumen.avisos ? 'error' : 'default'" class="pa-3 text-center">
          <div class="text-h5 font-weight-bold">{{ resumen.avisos }}</div>
          <div class="text-caption">Con aviso (la cotización cambió después de entregar)</div>
        </VCard>
      </VCol>
      <VCol cols="6" md="3">
        <VCard variant="tonal" :color="resumen.revisar ? 'warning' : 'default'" class="pa-3 text-center">
          <div class="text-h5 font-weight-bold">{{ resumen.revisar }}</div>
          <div class="text-caption">Para revisar (comprados TP o color sin separador)</div>
        </VCard>
      </VCol>
    </VRow>

    <!-- Filtros -->
    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap align-center" style="gap:12px">
        <VSelect v-model="fEstado" :items="estadosFiltro" item-title="t" item-value="v" label="Estado" density="compact" hide-details style="max-width:190px" @update:model-value="cargar" />
        <VTextField v-model="busqueda" label="Buscar cliente o ventana" density="compact" hide-details clearable prepend-inner-icon="mdi-magnify" style="max-width:260px" />
        <VTextField v-model="fDesde" type="date" label="Desde (ingreso)" density="compact" hide-details clearable style="max-width:170px" @update:model-value="cargar" />
        <VTextField v-model="fHasta" type="date" label="Hasta" density="compact" hide-details clearable style="max-width:170px" @update:model-value="cargar" />
        <VSwitch v-model="soloPropios" label="Solo los que fabricamos (DVH)" density="compact" hide-details color="primary" @update:model-value="cargar" />
        <VSpacer />
        <VBtn variant="text" prepend-icon="mdi-refresh" :loading="cargando" @click="cargar">Actualizar</VBtn>
      </VCardText>
    </VCard>

    <!-- Acciones sobre lo seleccionado -->
    <VAlert v-if="seleccionados.length" type="info" variant="tonal" density="compact" class="mb-3">
      <div class="d-flex flex-wrap align-center" style="gap:8px">
        <strong>{{ seleccionados.length }} fila(s) · {{ fmt(totalSel.termos, 0) }} termos · {{ fmt(totalSel.m2) }} m²</strong>
        <VSpacer />
        <VBtn size="small" color="success" prepend-icon="mdi-truck-fast" @click="dlgEntrega = true">Entregar a fabricación</VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="mdi-file-pdf-box" :loading="pdfCargando" @click="descargarPdf">PDF para el trabajador</VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="mdi-undo" @click="cambiarEstado('pendiente')">Volver a pendiente</VBtn>
        <VBtn size="small" variant="tonal" color="error" prepend-icon="mdi-close-circle-outline" @click="cambiarEstado('descartada')">Descartar</VBtn>
        <VBtn size="small" variant="text" @click="seleccionados = []">Cancelar</VBtn>
      </div>
    </VAlert>

    <VCard>
      <VDataTable
        v-model="seleccionados"
        show-select
        item-value="id"
        :headers="headers"
        :items="filasFiltradas"
        :items-per-page="50"
        :loading="cargando"
        density="compact"
        class="text-no-wrap"
        no-data-text="No hay termopaneles con estos filtros. Aparecen cuando una cotización pasa a «En Producción»."
      >
        <template #item.cliente="{ item }">
          <div class="font-weight-medium text-truncate" style="max-width:210px" :title="item.cliente">{{ item.cliente || '—' }}</div>
          <div class="text-caption text-medium-emphasis">
            <RouterLink v-if="item.cotizacion_id" :to="`/cotizacion-ver?id=${item.cotizacion_id}`" class="text-decoration-none">Cot. #{{ item.cotizacion_id }}</RouterLink>
            <span v-else>Manual</span>
            · {{ item.origen === 'winperfil' ? 'Winperfil' : item.origen === 'app' ? 'App' : 'Manual' }}
          </div>
        </template>

        <template #item.medida="{ item }">
          <strong>{{ item.ancho_mm }} × {{ item.alto_mm }}</strong>
        </template>

        <template #item.cantidad="{ item }">
          <VChip size="small" label color="primary" variant="tonal">{{ item.cantidad }}</VChip>
        </template>

        <template #item.composicion="{ item }">
          <div>{{ item.composicion || '—' }}</div>
          <VChip v-if="item.tipo_vidrio && item.tipo_vidrio !== 'claro'" size="x-small" color="error" variant="tonal" label>{{ item.tipo_vidrio.toUpperCase() }}</VChip>
        </template>

        <template #item.sep="{ item }">
          {{ item.sep_ancho_mm }} × {{ item.sep_alto_mm }}
        </template>

        <template #item.separador="{ item }">
          <VSelect
            v-if="!item.separador"
            :model-value="item.separador"
            :items="SEPARADORES"
            density="compact" variant="outlined" hide-details placeholder="Elegir…" style="min-width:160px"
            @update:model-value="v => guardar(item, { separador: v })"
          />
          <VChip v-else size="small" label variant="tonal" :color="item.separador === 'MATE' ? 'default' : 'brown'">{{ item.separador }}</VChip>
        </template>

        <template #item.m2="{ item }">{{ fmt(item.m2, 2) }}</template>

        <template #item.observaciones="{ item }">
          <VTextField
            :model-value="item.observaciones"
            density="compact" variant="underlined" hide-details placeholder="Observaciones…" style="min-width:170px"
            @blur="e => guardarObs(item, e.target.value)"
            @keyup.enter="e => e.target.blur()"
          />
        </template>

        <template #item.estado="{ item }">
          <VChip size="small" label :color="colorEstado(item.estado)" variant="tonal">{{ etiquetaEstado(item.estado) }}</VChip>
          <div v-if="item.entregada_at" class="text-caption">{{ fechaCorta(item.entregada_at) }}</div>
        </template>

        <template #item.avisos="{ item }">
          <VTooltip v-if="item.aviso" location="left" max-width="420">
            <template #activator="{ props }"><VIcon v-bind="props" color="error">mdi-alert-circle</VIcon></template>
            {{ item.aviso }}
          </VTooltip>
          <VTooltip v-for="(r, i) in item.revisar" :key="i" location="left" max-width="360">
            <template #activator="{ props }"><VIcon v-bind="props" color="warning" size="20">mdi-eye-check-outline</VIcon></template>
            {{ r }}
          </VTooltip>
          <VChip v-if="!item.es_propio" size="x-small" color="warning" variant="tonal" label class="ml-1">TP</VChip>
        </template>

        <template #item.acciones="{ item }">
          <VMenu v-if="item.cotizacion_id">
            <template #activator="{ props }"><VBtn v-bind="props" icon="mdi-dots-vertical" size="x-small" variant="text" /></template>
            <VList density="compact">
              <VListItem prepend-icon="mdi-sync" title="Actualizar desde la cotización" @click="sincronizar(item.cotizacion_id)" />
            </VList>
          </VMenu>
        </template>
      </VDataTable>
    </VCard>

    <!-- m² por mes -->
    <VExpansionPanels class="mt-4">
      <VExpansionPanel>
        <VExpansionPanelTitle>m² entregados a fabricación por mes</VExpansionPanelTitle>
        <VExpansionPanelText>
          <VTable density="compact">
            <thead><tr><th>Mes</th><th class="text-right">Termos</th><th class="text-right">m²</th><th class="text-right">ML separador*</th></tr></thead>
            <tbody>
              <tr v-for="m in mesesDesc" :key="m.mes">
                <td>{{ etiquetaMes(m.mes) }}</td>
                <td class="text-right">{{ m.termos }}</td>
                <td class="text-right font-weight-bold">{{ fmt(m.m2, 2) }}</td>
                <td class="text-right">{{ fmt(m.ml, 2) }}</td>
              </tr>
            </tbody>
          </VTable>
          <div class="text-caption text-medium-emphasis mt-2">Cuenta por la fecha en que se marcó «entregado a fabricación». *ML = perímetro del vidrio × cantidad, como en tu Excel.</div>
        </VExpansionPanelText>
      </VExpansionPanel>
    </VExpansionPanels>

    <!-- Entregar a fabricación -->
    <VDialog v-model="dlgEntrega" max-width="420">
      <VCard title="Entregar a fabricación">
        <VCardText>
          <div class="mb-3">Se marcan {{ seleccionados.length }} fila(s) como entregadas. La fecha queda guardada para el reporte de m² por mes.</div>
          <VTextField v-model="fechaEntrega" type="date" label="Fecha de entrega" density="compact" hide-details />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dlgEntrega = false">Cancelar</VBtn>
          <VBtn color="success" variant="flat" :loading="guardando" @click="entregar">Entregar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import axios from '@/axiosInstance'

const router = useRouter()

const SEPARADORES = ['MATE', 'BRONCE CLARO', 'BRONCE OSCURO']
const estadosFiltro = [
  { v: 'pendiente', t: 'Pendientes' },
  { v: 'entregada', t: 'Entregadas' },
  { v: 'descartada', t: 'Descartadas' },
  { v: 'todas', t: 'Todas' },
]

const headers = [
  { title: 'Cliente', key: 'cliente', sortable: true },
  { title: 'Ventana', key: 'ventana', sortable: true },
  { title: 'Vidrio', key: 'medida', sortable: false },
  { title: 'Cant.', key: 'cantidad', sortable: true },
  { title: 'Composición', key: 'composicion', sortable: false },
  { title: 'Separador', key: 'sep', sortable: false },
  { title: 'Color sep.', key: 'separador', sortable: false },
  { title: 'm²', key: 'm2', sortable: true, align: 'end' },
  { title: 'Observaciones', key: 'observaciones', sortable: false },
  { title: 'Estado', key: 'estado', sortable: true },
  { title: '', key: 'avisos', sortable: false },
  { title: '', key: 'acciones', sortable: false },
]

const filas = ref([])
const meses = ref([])
const cargando = ref(false)
const guardando = ref(false)
const pdfCargando = ref(false)
const seleccionados = ref([])
const fEstado = ref('pendiente')
const fDesde = ref(null)
const fHasta = ref(null)
const soloPropios = ref(false)
const busqueda = ref('')
const dlgEntrega = ref(false)
const fechaEntrega = ref(new Date().toISOString().slice(0, 10))
const snack = ref({ show: false, text: '', color: 'success' })

const avisar = (text, color = 'success') => { snack.value = { show: true, text, color } }
const fmt = (n, d = 1) => new Intl.NumberFormat('es-CL', { maximumFractionDigits: d }).format(Number(n) || 0)
const MESES = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic']
const etiquetaMes = k => `${MESES[Number(k.slice(5, 7)) - 1]} ${k.slice(0, 4)}`
const fechaCorta = f => (f ? new Date(f).toLocaleDateString('es-CL') : '')
const colorEstado = e => ({ pendiente: 'warning', entregada: 'success', descartada: 'default' }[e] ?? 'default')
const etiquetaEstado = e => ({ pendiente: 'Pendiente', entregada: 'Entregada', descartada: 'Descartada' }[e] ?? e)

const filasFiltradas = computed(() => {
  const q = (busqueda.value || '').trim().toLowerCase()
  if (!q) return filas.value
  return filas.value.filter(f => `${f.cliente ?? ''} ${f.ventana ?? ''}`.toLowerCase().includes(q))
})

const totalSel = computed(() => {
  const ids = new Set(seleccionados.value)
  return filas.value.filter(f => ids.has(f.id)).reduce((a, f) => ({ termos: a.termos + f.cantidad, m2: a.m2 + f.m2 }), { termos: 0, m2: 0 })
})

const resumen = computed(() => {
  const pend = filas.value.filter(f => f.estado === 'pendiente')
  return {
    pendientes: { termos: pend.reduce((a, f) => a + f.cantidad, 0), m2: pend.reduce((a, f) => a + f.m2, 0) },
    avisos: filas.value.filter(f => f.aviso).length,
    revisar: filas.value.filter(f => f.estado !== 'descartada' && f.revisar?.length).length,
  }
})

const mesActual = computed(() => meses.value[meses.value.length - 1])
const mesesDesc = computed(() => [...meses.value].reverse())

async function cargar() {
  cargando.value = true
  try {
    const params = {}
    if (fEstado.value !== 'todas') params.estado = [fEstado.value]
    else params.estado = ['pendiente', 'entregada', 'descartada']
    if (soloPropios.value) params.propio = 1
    if (fDesde.value) params.desde = fDesde.value
    if (fHasta.value) params.hasta = fHasta.value
    const [{ data }, { data: m }] = await Promise.all([
      axios.get('/api/ordenes-termopanel', { params }),
      axios.get('/api/ordenes-termopanel/resumen-mensual', { params: { meses: 12 } }),
    ])
    filas.value = data.data
    meses.value = m.meses
    const visibles = new Set(filas.value.map(f => f.id))
    seleccionados.value = seleccionados.value.filter(id => visibles.has(id))
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo cargar la lista.', 'error')
  } finally {
    cargando.value = false
  }
}

async function cambiarEstado(estado, fecha = null) {
  if (!seleccionados.value.length) return
  guardando.value = true
  try {
    await axios.post('/api/ordenes-termopanel/estado', { ids: seleccionados.value, estado, fecha })
    avisar(estado === 'entregada' ? 'Entregadas a fabricación.' : estado === 'pendiente' ? 'Vueltas a pendiente.' : 'Descartadas.')
    seleccionados.value = []
    await cargar()
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo cambiar el estado.', 'error')
  } finally {
    guardando.value = false
  }
}

async function entregar() {
  await cambiarEstado('entregada', fechaEntrega.value)
  dlgEntrega.value = false
}

async function guardar(item, cambios) {
  try {
    const { data } = await axios.patch(`/api/ordenes-termopanel/${item.id}`, cambios)
    Object.assign(item, data)
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo guardar.', 'error')
  }
}

function guardarObs(item, valor) {
  const nuevo = (valor ?? '').trim()
  if (nuevo === (item.observaciones ?? '')) return
  guardar(item, { observaciones: nuevo || null })
}

async function sincronizar(cotizacionId) {
  try {
    const { data } = await axios.post(`/api/cotizaciones/${cotizacionId}/ordenes-termopanel/sincronizar`)
    const r = data.resumen
    avisar(`Cotización #${cotizacionId}: ${r.creadas} nuevas, ${r.actualizadas} actualizadas, ${r.eliminadas} quitadas, ${r.avisos} con aviso.`)
    if (r.errores?.length) avisar(r.errores.join(' · '), 'warning')
    await cargar()
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo actualizar desde la cotización.', 'error')
  }
}

async function descargarPdf() {
  pdfCargando.value = true
  try {
    const { data } = await axios.get('/api/ordenes-termopanel/pdf', { params: { ids: seleccionados.value }, responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([data], { type: 'application/pdf' }))
    const a = document.createElement('a')
    a.href = url
    a.setAttribute('download', `Orden_termopaneles_${new Date().toISOString().slice(0, 10)}.pdf`)
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => window.URL.revokeObjectURL(url), 1000)
  } catch (e) {
    avisar('No se pudo generar el PDF.', 'error')
  } finally {
    pdfCargando.value = false
  }
}

onMounted(cargar)
</script>
