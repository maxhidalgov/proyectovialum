<template>
  <div>
    <div class="d-flex align-center flex-wrap mb-4" style="gap:12px">
      <VIcon size="28" color="primary">mdi-content-cut</VIcon>
      <div>
        <h2 class="text-h5 mb-0">Corte de vidrio · CNC</h2>
        <div class="text-caption text-medium-emphasis">
          Los termopaneles de las órdenes entran solos (cada termo = 2 vidrios, agrupados por espesor). Puedes agregar vidrios a mano o traer los vidrios sueltos de una cotización. Selecciona y exporta el archivo para la máquina.
        </div>
      </div>
      <VSpacer />
      <VBtn variant="tonal" size="small" prepend-icon="mdi-window-closed-variant" @click="router.push({ name: 'produccion-termopaneles' })">Órdenes de termopanel</VBtn>
    </div>

    <VSnackbar v-model="snack.show" :color="snack.color" location="top right" :timeout="6000">{{ snack.text }}</VSnackbar>

    <VCard class="mb-4">
      <VCardText class="d-flex flex-wrap align-center" style="gap:12px">
        <VSelect v-model="fEstado" :items="estadosFiltro" item-title="t" item-value="v" label="Estado" density="compact" hide-details style="max-width:190px" @update:model-value="cargar" />
        <VTextField v-model="busqueda" label="Buscar cliente o ventana" density="compact" hide-details clearable prepend-inner-icon="mdi-magnify" style="max-width:260px" />
        <VSpacer />
        <VBtn variant="tonal" prepend-icon="mdi-plus" @click="abrirNueva">Agregar vidrio</VBtn>
        <VBtn variant="tonal" prepend-icon="mdi-file-import-outline" @click="dlgTraer = true">Traer de una cotización</VBtn>
        <VBtn variant="text" prepend-icon="mdi-cog-outline" @click="dlgMateriales = true">Códigos de material</VBtn>
        <VBtn variant="text" prepend-icon="mdi-refresh" :loading="cargando" @click="cargar">Actualizar</VBtn>
      </VCardText>
    </VCard>

    <VAlert v-if="seleccionados.length" type="info" variant="tonal" density="compact" class="mb-3">
      <div class="d-flex flex-wrap align-center" style="gap:8px">
        <strong>{{ seleccionados.length }} fila(s) · {{ totalSel.vidrios }} vidrios · {{ fmt(totalSel.m2) }} m²</strong>
        <VSwitch v-model="marcar" label="Marcar como exportadas al descargar" density="compact" hide-details color="primary" />
        <VSpacer />
        <VBtn size="small" color="success" prepend-icon="mdi-file-excel" :loading="exportando" @click="exportar('xls')">Exportar .xls</VBtn>
        <VBtn size="small" variant="tonal" prepend-icon="mdi-file-delimited" :loading="exportando" @click="exportar('csv')">Exportar .csv</VBtn>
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
        no-data-text="No hay vidrios en la lista. Entran solos desde las órdenes de termopanel, o agrégalos a mano."
      >
        <template #item.cliente="{ item }">
          <div class="font-weight-medium text-truncate" style="max-width:210px" :title="item.cliente">{{ item.cliente || '—' }}</div>
          <div class="text-caption text-medium-emphasis">
            <RouterLink v-if="item.cotizacion_id" :to="`/cotizacion-ver?id=${item.cotizacion_id}`" class="text-decoration-none">Cot. #{{ item.cotizacion_id }}</RouterLink>
            <span v-else>Manual</span>
            · {{ item.origen === 'termopanel' ? 'Termopanel' : item.origen === 'cotizacion' ? 'Vidrio suelto' : 'Manual' }}
          </div>
        </template>
        <template #item.medida="{ item }"><strong>{{ item.ancho_mm }} × {{ item.alto_mm }}</strong></template>
        <template #item.cantidad="{ item }"><VChip size="small" label color="primary" variant="tonal">{{ item.cantidad }}</VChip></template>
        <template #item.espesor_mm="{ item }">
          <span v-if="item.espesor_mm">{{ item.espesor_mm }} mm</span><span v-else class="text-error">—</span>
          <VChip v-if="item.tipo_vidrio && item.tipo_vidrio !== 'claro'" size="x-small" label color="warning" variant="flat" class="ml-1 text-uppercase">{{ item.tipo_vidrio }}</VChip>
          <VChip v-if="item.codigo_material !== null && item.codigo_material !== undefined" size="x-small" label variant="tonal" class="ml-1">cód. {{ item.codigo_material }}</VChip>
        </template>
        <template #item.m2="{ item }">{{ fmt(item.m2, 2) }}</template>
        <template #item.nota="{ item }">
          <VTextField
            :model-value="item.nota" density="compact" variant="underlined" hide-details placeholder="Nota…" style="min-width:150px"
            @blur="e => guardarNota(item, e.target.value)" @keyup.enter="e => e.target.blur()"
          />
        </template>
        <template #item.estado="{ item }">
          <VChip size="small" label :color="colorEstado(item.estado)" variant="tonal">{{ etiquetaEstado(item.estado) }}</VChip>
          <div v-if="item.exportada_at" class="text-caption">{{ fechaCorta(item.exportada_at) }}</div>
        </template>
        <template #item.avisos="{ item }">
          <VTooltip v-for="(r, i) in item.revisar" :key="i" location="left" max-width="360">
            <template #activator="{ props }"><VIcon v-bind="props" color="warning" size="20">mdi-eye-check-outline</VIcon></template>
            {{ r }}
          </VTooltip>
        </template>
        <template #item.acciones="{ item }">
          <VBtn v-if="item.estado === 'pendiente'" icon="mdi-pencil" size="x-small" variant="text" @click="abrirEditar(item)" />
        </template>
      </VDataTable>
    </VCard>

    <!-- Agregar / editar -->
    <VDialog v-model="dlgPieza" max-width="480">
      <VCard :title="form.id ? 'Editar vidrio' : 'Agregar vidrio'">
        <VCardText>
          <VRow dense>
            <VCol cols="12" sm="6"><VTextField v-model="form.cliente" label="Cliente (Customer)" density="compact" hide-details /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="form.ventana" label="Ventana / orden (Order)" density="compact" hide-details /></VCol>
            <VCol cols="6" sm="4"><VTextField v-model.number="form.ancho_mm" type="number" label="Ancho mm (X)" density="compact" hide-details /></VCol>
            <VCol cols="6" sm="4"><VTextField v-model.number="form.alto_mm" type="number" label="Alto mm (Y)" density="compact" hide-details /></VCol>
            <VCol cols="6" sm="4"><VTextField v-model.number="form.cantidad" type="number" label="Cantidad" density="compact" hide-details /></VCol>
            <VCol cols="6" sm="4"><VTextField v-model.number="form.espesor_mm" type="number" label="Espesor mm" density="compact" hide-details /></VCol>
            <VCol cols="6" sm="8"><VSelect v-model="form.tipo_vidrio" :items="tipos" label="Tipo de vidrio" density="compact" hide-details /></VCol>
            <VCol cols="12"><VTextField v-model="form.nota" label="Nota" density="compact" hide-details /></VCol>
          </VRow>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dlgPieza = false">Cancelar</VBtn>
          <VBtn color="primary" variant="flat" :loading="guardando" @click="guardarPieza">Guardar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Traer de una cotización -->
    <VDialog v-model="dlgTraer" max-width="460">
      <VCard title="Traer vidrios de una cotización">
        <VCardText>
          <div class="mb-3 text-body-2">Trae los vidrios que no son termopanel (por ejemplo un cristal de 5 mm). Si ya los habías traído no se duplican.</div>
          <VTextField v-model.number="cotizacionTraer" type="number" label="N° de cotización" density="compact" hide-details />
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dlgTraer = false">Cancelar</VBtn>
          <VBtn color="primary" variant="flat" :loading="guardando" :disabled="!cotizacionTraer" @click="traer">Traer</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- Códigos de material -->
    <VDialog v-model="dlgMateriales" max-width="560">
      <VCard title="Código de material de la CNC">
        <VCardText>
          <div class="mb-3 text-body-2">El «MATERIAL CODE» que lee la máquina para cada espesor y tipo de vidrio (empavonado, semilla, laminado… llevan el suyo). Lo que no tenga código no se exporta.</div>
          <div v-for="m in materiales" :key="`${m.espesor_mm}|${m.tipo_vidrio}`" class="d-flex align-center mb-2" style="gap:12px">
            <div style="width:150px">{{ m.espesor_mm }} mm <VChip size="x-small" label variant="tonal" class="ml-1 text-uppercase">{{ m.tipo_vidrio }}</VChip></div>
            <VTextField v-model.number="m.codigo" type="number" density="compact" hide-details label="Código" style="max-width:120px" />
            <VBtn size="small" variant="tonal" :disabled="m.codigo === null || m.codigo === ''" @click="guardarMaterial(m)">Guardar</VBtn>
          </div>
          <div class="d-flex align-center flex-wrap" style="gap:12px">
            <VTextField v-model.number="nuevoMat.espesor_mm" type="number" density="compact" hide-details label="Nuevo espesor mm" style="max-width:150px" />
            <VSelect v-model="nuevoMat.tipo_vidrio" :items="tipos" density="compact" hide-details label="Tipo" style="max-width:150px" />
            <VTextField v-model.number="nuevoMat.codigo" type="number" density="compact" hide-details label="Código" style="max-width:110px" />
            <VBtn size="small" variant="tonal" :disabled="!nuevoMat.espesor_mm || nuevoMat.codigo === null || nuevoMat.codigo === ''" @click="guardarMaterial(nuevoMat, true)">Agregar</VBtn>
          </div>
        </VCardText>
        <VCardActions><VSpacer /><VBtn variant="text" @click="dlgMateriales = false">Cerrar</VBtn></VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import axios from '@/axiosInstance'

const router = useRouter()

const estadosFiltro = [
  { v: 'pendiente', t: 'Pendientes' },
  { v: 'exportada', t: 'Exportadas' },
  { v: 'descartada', t: 'Descartadas' },
  { v: 'todas', t: 'Todas' },
]
const headers = [
  { title: 'Cliente', key: 'cliente', sortable: true },
  { title: 'Ventana', key: 'ventana', sortable: true },
  { title: 'Vidrio', key: 'medida', sortable: false },
  { title: 'Cant.', key: 'cantidad', sortable: true },
  { title: 'Espesor', key: 'espesor_mm', sortable: true },
  { title: 'm²', key: 'm2', sortable: true, align: 'end' },
  { title: 'Nota', key: 'nota', sortable: false },
  { title: 'Estado', key: 'estado', sortable: true },
  { title: '', key: 'avisos', sortable: false },
  { title: '', key: 'acciones', sortable: false },
]

const filas = ref([])
const materiales = ref([])
const cargando = ref(false)
const guardando = ref(false)
const exportando = ref(false)
const seleccionados = ref([])
const fEstado = ref('pendiente')
const busqueda = ref('')
const marcar = ref(true)
const dlgPieza = ref(false)
const dlgTraer = ref(false)
const dlgMateriales = ref(false)
const cotizacionTraer = ref(null)
const form = ref({})
const tipos = ref(['claro', 'empavonado', 'semilla', 'laminado', 'low-e', 'control solar'])
const nuevoMat = ref({ espesor_mm: null, tipo_vidrio: 'claro', codigo: null })
const snack = ref({ show: false, text: '', color: 'success' })

const avisar = (text, color = 'success') => { snack.value = { show: true, text, color } }
const fmt = (n, d = 1) => new Intl.NumberFormat('es-CL', { maximumFractionDigits: d }).format(Number(n) || 0)
const fechaCorta = f => (f ? new Date(f).toLocaleDateString('es-CL') : '')
const colorEstado = e => ({ pendiente: 'warning', exportada: 'success', descartada: 'default' }[e] ?? 'default')
const etiquetaEstado = e => ({ pendiente: 'Pendiente', exportada: 'Exportada', descartada: 'Descartada' }[e] ?? e)

const filasFiltradas = computed(() => {
  const q = (busqueda.value || '').trim().toLowerCase()
  if (!q) return filas.value
  return filas.value.filter(f => `${f.cliente ?? ''} ${f.ventana ?? ''}`.toLowerCase().includes(q))
})
const totalSel = computed(() => {
  const ids = new Set(seleccionados.value)
  return filas.value.filter(f => ids.has(f.id)).reduce((a, f) => ({ vidrios: a.vidrios + f.cantidad, m2: a.m2 + f.m2 }), { vidrios: 0, m2: 0 })
})

async function cargar() {
  cargando.value = true
  try {
    const estado = fEstado.value === 'todas' ? ['pendiente', 'exportada', 'descartada'] : [fEstado.value]
    const { data } = await axios.get('/api/cnc-piezas', { params: { estado } })
    filas.value = data.data
    materiales.value = data.materiales
    if (data.tipos?.length) tipos.value = data.tipos
    const visibles = new Set(filas.value.map(f => f.id))
    seleccionados.value = seleccionados.value.filter(id => visibles.has(id))
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo cargar la lista.', 'error')
  } finally {
    cargando.value = false
  }
}

function abrirNueva() {
  form.value = { cliente: '', ventana: '', ancho_mm: null, alto_mm: null, cantidad: 1, espesor_mm: 4, tipo_vidrio: 'claro', nota: '' }
  dlgPieza.value = true
}
function abrirEditar(item) {
  form.value = { id: item.id, cliente: item.cliente, ventana: item.ventana, ancho_mm: item.ancho_mm, alto_mm: item.alto_mm, cantidad: item.cantidad, espesor_mm: item.espesor_mm, tipo_vidrio: item.tipo_vidrio || 'claro', nota: item.nota }
  dlgPieza.value = true
}
async function guardarPieza() {
  guardando.value = true
  try {
    const { id, ...datos } = form.value
    if (id) await axios.patch(`/api/cnc-piezas/${id}`, datos)
    else await axios.post('/api/cnc-piezas', datos)
    dlgPieza.value = false
    avisar('Guardado.')
    await cargar()
  } catch (e) {
    avisar(e.response?.data?.message || 'Revisa los datos del vidrio.', 'error')
  } finally {
    guardando.value = false
  }
}

async function guardarNota(item, valor) {
  const nuevo = (valor ?? '').trim()
  if (nuevo === (item.nota ?? '')) return
  try {
    const { data } = await axios.patch(`/api/cnc-piezas/${item.id}`, { nota: nuevo || null })
    item.nota = data.nota
  } catch (e) {
    avisar('No se pudo guardar la nota.', 'error')
  }
}

async function cambiarEstado(estado) {
  if (!seleccionados.value.length) return
  try {
    await axios.post('/api/cnc-piezas/estado', { ids: seleccionados.value, estado })
    seleccionados.value = []
    await cargar()
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo cambiar el estado.', 'error')
  }
}

async function traer() {
  guardando.value = true
  try {
    const { data } = await axios.post(`/api/cotizaciones/${cotizacionTraer.value}/cnc-piezas/traer`)
    const r = data.resumen
    let msg = `${r.creadas} grupo(s) agregados, ${r.existentes} ya estaban.`
    if (r.sin_espesor) msg += ` ${r.sin_espesor} sin espesor: complétalo con el lápiz antes de exportar.`
    avisar(msg, r.sin_espesor ? 'warning' : 'success')
    dlgTraer.value = false
    await cargar()
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo traer los vidrios de esa cotización.', 'error')
  } finally {
    guardando.value = false
  }
}

async function exportar(formato) {
  exportando.value = true
  try {
    const res = await axios.get('/api/cnc-piezas/exportar', { params: { ids: seleccionados.value, formato, marcar: marcar.value ? 1 : 0 }, responseType: 'blob' })
    const url = window.URL.createObjectURL(new Blob([res.data]))
    const a = document.createElement('a')
    a.href = url
    const hoy = new Date()
    const ddmmaaaa = String(hoy.getDate()).padStart(2, '0') + String(hoy.getMonth() + 1).padStart(2, '0') + hoy.getFullYear()
    a.setAttribute('download', `cnc${ddmmaaaa}.${formato}`) // el importador de la CNC pide nombres tipo cnc30122026
    document.body.appendChild(a)
    a.click()
    a.remove()
    setTimeout(() => window.URL.revokeObjectURL(url), 1000)
    const omitidas = Number(res.headers['x-cnc-omitidas'] || 0)
    avisar(omitidas ? `Descargado. ${omitidas} fila(s) quedaron fuera por no tener código de material.` : 'Archivo descargado.', omitidas ? 'warning' : 'success')
    seleccionados.value = []
    await cargar()
  } catch (e) {
    let msg = 'No se pudo generar el archivo.'
    try { msg = JSON.parse(await e.response.data.text()).message || msg } catch { /* sin detalle */ }
    avisar(msg, 'error')
  } finally {
    exportando.value = false
  }
}

async function guardarMaterial(m, nuevo = false) {
  try {
    await axios.put(`/api/cnc-materiales/${m.espesor_mm}`, { codigo: m.codigo, tipo_vidrio: m.tipo_vidrio || 'claro' })
    avisar('Código guardado.')
    if (nuevo) nuevoMat.value = { espesor_mm: null, tipo_vidrio: 'claro', codigo: null }
    await cargar()
  } catch (e) {
    avisar(e.response?.data?.message || 'No se pudo guardar el código.', 'error')
  }
}

onMounted(cargar)
</script>
