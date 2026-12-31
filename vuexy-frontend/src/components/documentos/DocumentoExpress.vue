<script setup>
import { ref, computed, watch, onMounted, nextTick } from 'vue'
import api from '@/axiosInstance'
import logoVialum from '@/assets/images/logo-vialum.png'
import MoneyField from './MoneyField.vue'

// Vendedor = usuario logeado (desde localStorage, igual que el nav)
const currentUser = JSON.parse(localStorage.getItem('user') || '{}')
const vendedor = computed(() => currentUser.name || currentUser.nombre || currentUser.email || 'Mostrador')

// Logo como data URI para que sí aparezca al imprimir en el iframe aislado
const logoDataUrl = ref('')
onMounted(async () => {
  try {
    const blob = await (await fetch(logoVialum)).blob()
    const reader = new FileReader()
    reader.onload = () => { logoDataUrl.value = reader.result }
    reader.readAsDataURL(blob)
  } catch (e) { /* si falla, el print usa la URL normal */ }
})

// ── Componente compartido: emisión de documento (mostrador) ──────────────────
// Un solo componente en dos modos:
//   mode="venta"      → Boleta / Factura (entra plata). Botón "Realizar venta".
//   mode="cotizacion" → Cotización de productos/vidrios (no emite). Cliente obligatorio.
// PROTOTIPO: el botón principal NO emite todavía, solo muestra el resumen.
const props = defineProps({
  mode: { type: String, default: 'venta' }, // 'venta' | 'cotizacion'
})
const esCotizacion = computed(() => props.mode === 'cotizacion')

const IVA = 0.19
const CLP = n => '$' + Math.round(Number(n) || 0).toLocaleString('es-CL')
const miles = n => (Number(n) || 0).toLocaleString('es-CL', { maximumFractionDigits: 2 })
const parseMiles = v => {
  const s = String(v).replace(/\./g, '').replace(',', '.').replace(/[^0-9.]/g, '')
  return s === '' ? 0 : parseFloat(s)
}

const tipo  = ref(props.mode === 'cotizacion' ? 'cotizacion' : 'boleta') // boleta | factura | cotizacion
const fecha = ref(new Date().toISOString().slice(0, 10))

// ── Cliente ─────────────────────────────────────────────────────────────────
const cliente       = ref(null)
const clienteSearch = ref('')
const clientes      = ref([])
let cliTimer

function buscarClientes(q) {
  clearTimeout(cliTimer)
  if (!q || q.length < 2) { clientes.value = []; return }
  cliTimer = setTimeout(async () => {
    try {
      const { data } = await api.get('/api/clientes/buscar', { params: { q } })
      clientes.value = data
    } catch { clientes.value = [] }
  }, 300)
}

// Descuento % configurado en la ficha del cliente (mismo campo que Venta Express)
function descuentoCliente() { return Number(cliente.value?.descuento || 0) }

// ── Contacto (persona de la empresa a quien va dirigida la cotización) ──────
// Ej.: cliente "Guindo Santo" (RUT de la empresa) y cotización para "Juanito Pérez".
const contactos      = ref([])
const contacto       = ref(null)
const nuevoContVacio = () => ({ show: false, loading: false, error: '', nombre: '', cargo: '', telefono: '', email: '' })
const nuevoCont      = ref(nuevoContVacio())
const nombreContacto = c => c ? (c.nombre + (c.cargo ? ` — ${c.cargo}` : '')) : ''

// Al cambiar de cliente se cargan sus contactos y se limpia el elegido (cada empresa tiene los suyos)
watch(cliente, async (c) => {
  contacto.value = null
  contactos.value = []
  if (!c?.id) return
  try {
    const { data } = await api.get(`/api/clientes/${c.id}/contactos`)
    contactos.value = data
  } catch { contactos.value = [] }
})

function abrirNuevoContacto() { nuevoCont.value = { ...nuevoContVacio(), show: true } }
async function guardarContacto() {
  const n = nuevoCont.value
  n.error = ''
  n.loading = true
  try {
    const { data } = await api.post(`/api/clientes/${cliente.value.id}/contactos`, {
      nombre: n.nombre.trim(),
      cargo: n.cargo || undefined,
      telefono: n.telefono || undefined,
      email: n.email || undefined,
    })
    if (!contactos.value.some(x => x.id === data.id)) contactos.value.push(data)
    contacto.value = data           // queda seleccionado
    nuevoCont.value.show = false
  } catch (e) {
    n.error = e.response?.data?.message || 'No se pudo guardar el contacto.'
  } finally {
    n.loading = false
  }
}

// Crear cliente (prototipo: lo agrega localmente; el módulo real llama a Bsale)
const nuevoCliVacio = () => ({ show: false, loading: false, error: '', tipo: 'empresa', razon_social: '', identification: '', giro: '', email: '', telefono: '', direccion: '', comuna: '', ciudad: '' })
const nuevoCli = ref(nuevoCliVacio())
function abrirNuevoCliente() {
  nuevoCli.value = { ...nuevoCliVacio(), show: true, razon_social: clienteSearch.value || '' }
}
async function guardarCliente() {
  const c = nuevoCli.value
  c.error = ''
  c.loading = true
  try {
    const payload = {
      code: c.identification || undefined,
      email: c.email || undefined,
      phone: c.telefono || undefined,
      activity: c.giro || undefined,
      address: c.direccion || undefined,
      municipality: c.comuna || undefined,
      city: c.ciudad || undefined,
    }
    if (c.tipo === 'empresa') {
      payload.company = c.razon_social
    } else {
      const parts = (c.razon_social || '').trim().split(/\s+/)
      payload.firstName = parts.shift() || ''
      payload.lastName = parts.join(' ')
    }
    const { data } = await api.post('/api/bsale-clientes/crear', payload)
    cliente.value = data.cliente     // trae id, razon_social/first_name, descuento, etc.
    nuevoCli.value.show = false
  } catch (e) {
    c.error = e.response?.data?.error || e.response?.data?.message || 'No se pudo crear el cliente.'
  } finally {
    c.loading = false
  }
}

// ── Productos ────────────────────────────────────────────────────────────────
const prodSearch  = ref('')
const prodResults = ref([])
const prodLoading = ref(false)
const prodSel     = ref(null)
let prodTimer

function buscarProductos(q) {
  clearTimeout(prodTimer)
  if (!q || q.length < 2) { prodResults.value = []; return }
  prodLoading.value = true
  prodTimer = setTimeout(async () => {
    try {
      const { data } = await api.get('/api/venta-express/productos', { params: { q } })
      prodResults.value = data
    } catch { prodResults.value = [] }
    finally { prodLoading.value = false }
  }, 300)
}

function agregarProducto(p) {
  if (!p) return
  // Limpiar el buscador (si no, queda el último producto seleccionado)
  nextTick(() => { prodSel.value = null; prodSearch.value = ''; prodResults.value = [] })
  if (p.es_vidrio) {
    medidas.value = { show: true, producto: p, ancho: null, alto: null, piezas: 1, pulido: false }
    return
  }
  items.value.push({ nombre: p.nombre, cantidad: 1, precio: p.precio_venta, costo: p.costo, descuento: optDesc.value ? descuentoCliente() : 0, producto_id: p.producto_id, stock: p.stock, es_vidrio: false, proveedor: p.proveedor, es_propio: p.es_propio })
}
function agregarManual() {
  items.value.push({ nombre: 'Nuevo ítem', cantidad: 1, precio: 0, costo: 0, descuento: 0, producto_id: null, es_vidrio: false })
}
function quitar(i) { items.value.splice(i, 1) }

// ── Vidrio: medidas por m² (igual que Venta Express) ─────────────────────────
const PULIDO_PCT = 0.20
const medidas = ref({ show: false, producto: null, ancho: null, alto: null, piezas: 1, pulido: false })
const m2Calc = computed(() => {
  const a = Number(medidas.value.ancho) || 0
  const al = Number(medidas.value.alto) || 0
  const pz = Number(medidas.value.piezas) || 0
  return +((a / 1000) * (al / 1000) * pz).toFixed(4)
})
const precioM2 = computed(() => {
  const base = medidas.value.producto?.precio_venta || 0
  return Math.round(base * (medidas.value.pulido ? 1 + PULIDO_PCT : 1))
})
function confirmarMedidas() {
  const m = medidas.value
  if (!(Number(m.ancho) > 0) || !(Number(m.alto) > 0) || !(Number(m.piezas) > 0)) return
  items.value.push({
    nombre: m.producto.nombre + (m.pulido ? ' · con pulido' : '') + ` (${m.ancho}×${m.alto}mm ×${m.piezas})`,
    cantidad: m2Calc.value, precio: precioM2.value, costo: m.producto.costo, descuento: optDesc.value ? descuentoCliente() : 0,
    producto_id: m.producto.producto_id, es_vidrio: true, proveedor: m.producto.proveedor, es_propio: m.producto.es_propio,
    ancho: m.ancho, alto: m.alto, piezas: m.piezas, pulido: m.pulido,
  })
  medidas.value.show = false
}

// ── Ítems ────────────────────────────────────────────────────────────────────
const items = ref([])

const subtotal = it => (Number(it.cantidad) || 0) * (Number(it.precio) || 0) * (1 - (Number(it.descuento) || 0) / 100)
const neto  = computed(() => items.value.reduce((s, it) => s + subtotal(it), 0))
const iva   = computed(() => neto.value * IVA)
const total = computed(() => neto.value + iva.value)

const MARGEN_MIN = 0.20
const margen = it => {
  const c = Number(it.costo) || 0, p = Number(it.precio) || 0
  return c > 0 && p > 0 ? (p - c) / p : null
}
const bajoMargen = it => { const m = margen(it); return m !== null && m < MARGEN_MIN }
const hayBajoMargen = computed(() => items.value.some(bajoMargen))

// ── Pago / opciones ───────────────────────────────────────────────────────────
const pagoLabels = { tarjeta_debito: 'Tarjeta débito', tarjeta_credito: 'Tarjeta crédito', transferencia: 'Transferencia', efectivo: 'Efectivo' }
const formasPago = Object.entries(pagoLabels).map(([value, label]) => ({ value, label }))
const esTarjeta = fp => ['tarjeta_debito', 'tarjeta_credito'].includes(fp)

// Pagos: uno o varios (split), igual que Venta Express. Default tarjeta_debito a
// propósito (exige voucher → obliga a elegir la forma correcta).
const pagos = ref([{ forma_pago: 'tarjeta_debito', monto: 0, voucher: '' }])
const totalPagos = computed(() => pagos.value.reduce((s, p) => s + (Number(p.monto) || 0), 0))
const pagosOk    = computed(() => Math.abs(totalPagos.value - total.value) < 1)
const vouchersOk = computed(() => pagos.value.every(p => !esTarjeta(p.forma_pago) || !!p.voucher))
function agregarPago() {
  const restante = Math.max(0, Math.round(total.value - totalPagos.value))
  pagos.value.push({ forma_pago: 'transferencia', monto: restante, voucher: '' })
}
// Con un solo pago, su monto sigue al total automáticamente
watch(total, t => { if (pagos.value.length === 1) pagos.value[0].monto = Math.round(t) }, { immediate: true })
// Forma de pago principal (mayor monto) — la que se guarda para el resumen de boletas
const formaPagoResumen = computed(() => {
  if (!pagos.value.length) return '—'
  if (pagos.value.length > 1) return `Varios (${pagos.value.length})`
  return pagoLabels[pagos.value[0].forma_pago]
})

const optRef   = ref(false)
const optDesc  = ref(true)

// Orden de corte: NO es opcional — es automática si la venta incluye vidrios
// (igual que el Venta Express antiguo: al emitir aparece "Imprimir orden de corte").
const tieneVidrios = computed(() => items.value.some(it => it.es_vidrio))

// Referencias (OC / nota de pedido / guía) — mismos códigos SII que Venta Express
const referencias = ref([])
const tiposReferencia = [
  { label: 'Orden de Compra', value: 801 },
  { label: 'Nota de Pedido',  value: 802 },
  { label: 'Guía de Despacho', value: 52 },
]
function agregarReferencia() { referencias.value.push({ code_sii: 801, numero: '', fecha: '' }) }
watch(optRef, v => { if (v && !referencias.value.length) agregarReferencia() })
const nota     = ref('')
const validez     = ref(15)  // días de validez de la cotización
const dirDespacho = ref('')  // dirección de despacho/obra (opcional), aparece en la hoja

// Descuento por cliente: al elegir cliente o (des)activar el switch, aplicar a
// las líneas de catálogo (con producto_id). Las líneas manuales no se tocan.
function aplicarDescuentoCliente() {
  const d = (optDesc.value && cliente.value) ? descuentoCliente() : 0
  items.value.forEach(it => { if (it.producto_id) it.descuento = d })
}
watch([cliente, optDesc], aplicarDescuentoCliente)

// Puede realizar: reglas de bloqueo (margen, voucher, cliente en cotización)
const refsIncompletas = computed(() => optRef.value && referencias.value.some(r => !r.numero))
const puedeRealizar = computed(() => {
  if (!items.value.length) return false
  if (hayBajoMargen.value) return false
  if (esCotizacion.value) return !!(cliente.value && cliente.value.id)
  return pagosOk.value && vouchersOk.value && !refsIncompletas.value
})
const bloqueoMsg = computed(() => {
  if (!items.value.length) return 'Agrega al menos un ítem.'
  if (hayBajoMargen.value) return `Hay una línea bajo el margen mínimo (${Math.round(MARGEN_MIN * 100)}%). Sube el precio.`
  if (esCotizacion.value && !cliente.value) return 'La cotización requiere cliente.'
  if (esCotizacion.value && !cliente.value.id) return 'El cliente debe estar registrado (créalo primero).'
  if (!vouchersOk.value) return 'Falta el N° de voucher Transbank.'
  if (!pagosOk.value) return 'Los pagos no cuadran con el total.'
  if (refsIncompletas.value) return 'Completa el N° de las referencias.'
  return ''
})

const tipoHint = computed(() => {
  if (tipo.value === 'boleta')  return { color: 'info',    icon: 'mdi-receipt-text-outline', text: 'Boleta: cliente opcional. Se emite a Bsale y entra al resumen mensual de boletas.' }
  if (tipo.value === 'factura') return { color: 'warning', icon: 'mdi-file-document-outline', text: 'Factura: exige cliente con RUT y datos en Bsale (comuna/ciudad).' }
  return { color: 'secondary', icon: 'mdi-note-text-outline', text: 'Cotización: no emite a Bsale. Crea una cotización interna en Evaluación. Cliente obligatorio.' }
})
// En modo venta: solo Boleta/Factura (la cotización se hace en su propio módulo).
const tipoDocOpts = [
  { value: 'boleta', label: 'Boleta' },
  { value: 'factura', label: 'Factura' },
]
const btnLabel = computed(() => esCotizacion.value ? 'Guardar cotización' : 'Realizar venta')

// ── Preview / resumen ─────────────────────────────────────────────────────────
const previewOpen = ref(false)
const nombreCli = c => c ? (c.razon_social || [c.first_name, c.last_name].filter(Boolean).join(' ') || c.nombre || '') : ''
const clienteNombre = computed(() => cliente.value ? nombreCli(cliente.value) : 'Consumidor Final')
const tipoLabel = computed(() => ({ boleta: 'Boleta electrónica', factura: 'Factura electrónica', cotizacion: 'Cotización' }[tipo.value]))
// CSS de la hoja carta para impresión (sin scope; se inyecta en el iframe).
const COTI_CSS = `
  .coti-head { display:flex; justify-content:space-between; gap:24px; align-items:flex-start; flex-wrap:wrap; }
  .coti-head img { height:52px; display:block; }
  .coti-company { margin-top:12px; font-size:11px; color:#8a9099; line-height:1.55; }
  .coti-company .legal { font-weight:700; color:#4a5560; font-size:12px; display:block; margin-bottom:1px; }
  .coti-box { border:1px solid #c9d4e2; min-width:200px; height:fit-content; }
  .coti-box-title { color:#1B3A6B; font-weight:700; letter-spacing:.14em; text-align:center; border-bottom:1px solid #e7ecf2; padding:6px 0 5px; font-size:13px; }
  .coti-box table { width:100%; }
  .coti-box td { padding:4px 14px; font-size:11.5px; }
  .coti-box td:first-child { color:#8a9099; }
  .coti-box td:last-child { text-align:right; font-weight:700; color:#2b2f36; }
  .coti-rule { height:2px; background:#1B3A6B; margin:16px 0; }
  .coti-section { color:#1B3A6B; font-size:10.5px; font-weight:700; letter-spacing:.08em; text-transform:uppercase; border-bottom:1px solid #dfe4ea; padding-bottom:5px; margin:14px 0 8px; }
  .coti-cliente-name { font-size:15px; font-weight:700; color:#1B3A6B; margin:0; }
  .coti-muted { color:#5a616b; font-size:11.5px; margin:0; }
  .coti-intro { margin:16px 0 12px; font-size:12.5px; color:#3a3f47; }
  .coti-table { width:100%; border-collapse:collapse; margin-top:4px; }
  .coti-table th { background:#eef2f7; color:#5a6472; text-align:left; font-size:9.5px; letter-spacing:.06em; text-transform:uppercase; font-weight:700; padding:9px 10px; border-top:2px solid #1B3A6B; border-bottom:1px solid #d5deea; }
  .coti-table th.r, .coti-table td.r { text-align:right; }
  .coti-table th.c, .coti-table td.c { text-align:center; }
  .coti-table td { padding:10px; border-bottom:1px solid #e7ebf0; font-size:12px; vertical-align:top; }
  .coti-table td.name { font-weight:700; color:#2b2f36; }
  .coti-totales { display:flex; justify-content:flex-end; margin-top:16px; }
  .coti-totales table { min-width:300px; border-collapse:collapse; }
  .coti-totales td { padding:6px 12px; color:#6b7280; font-size:12.5px; }
  .coti-totales td.r { text-align:right; color:#2b2f36; font-weight:700; }
  .coti-totales tr.line td { border-top:1px solid #dfe4ea; }
  .coti-total-band td { background:#1B3A6B; color:#fff; padding:12px; font-weight:700; }
  .coti-total-band td:first-child { font-size:14px; letter-spacing:.14em; color:#fff; }
  .coti-total-band td.r { font-size:19px; color:#fff; }
  .coti-nota { margin-top:14px; padding:10px 12px; background:#f6f8fb; border-left:3px solid #1B3A6B; font-size:12px; }
  .coti-bottom { display:flex; justify-content:space-between; align-items:flex-end; gap:24px; margin-top:22px; }
  .coti-cond-title { font-size:10px; font-weight:700; letter-spacing:.08em; color:#9aa1ab; text-transform:uppercase; margin-bottom:6px; }
  .coti-bottom ul { margin:0; padding-left:16px; color:#55606b; font-size:12px; line-height:1.8; }
  .coti-firma { text-align:right; }
  .coti-firma .lbl { font-size:9.5px; font-weight:700; letter-spacing:.08em; color:#9aa1ab; text-transform:uppercase; }
  .coti-firma .nm { font-weight:700; color:#2b2f36; font-size:13px; }
  .coti-firma .sub { font-size:11px; color:#6b7280; }
  .coti-foot { margin-top:24px; border-top:1px solid #e7ebf0; padding-top:6px; text-align:center; font-size:10px; color:#8a9099; }
`
const PRINT_CSS = `
  @page { size: Letter; margin: 14mm; }
  * { box-sizing: border-box; }
  body { margin: 0; font-family: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif; color: #2b2f36; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
  .coti-paper { background: #fff; color: #2b2f36; font-size: 12.5px; line-height: 1.55; }
` + COTI_CSS
function imprimir() {
  const el = document.getElementById('doc-print')
  if (!el) return
  const iframe = document.createElement('iframe')
  iframe.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;'
  document.body.appendChild(iframe)
  // Reemplazar el logo por el data URI para que aparezca sí o sí al imprimir
  let cuerpo = el.outerHTML
  if (logoDataUrl.value) cuerpo = cuerpo.replace(/<img\b[^>]*>/, `<img src="${logoDataUrl.value}" alt="VIALUM" style="height:40px;display:block">`)
  const doc = iframe.contentWindow.document
  doc.open()
  doc.write(`<!doctype html><html><head><meta charset="utf-8"><base href="${location.origin}/"><title>Cotización VIALUM</title><style>${PRINT_CSS}</style></head><body>${cuerpo}</body></html>`)
  doc.close()
  const done = () => { try { iframe.contentWindow.focus(); iframe.contentWindow.print() } catch (e) {} setTimeout(() => iframe.remove(), 800) }
  if (iframe.contentWindow.document.readyState === 'complete') setTimeout(done, 150)
  else iframe.onload = () => setTimeout(done, 150)
}

const resumen    = ref(null)      // venta (prototipo): resumen en pantalla
const guardando  = ref(false)
const errorMsg   = ref('')
const cotGuardada = ref(null)     // { id, total, cliente }

async function realizar() {
  if (!puedeRealizar.value || guardando.value) return
  if (esCotizacion.value) return guardarCotizacion()
  // Venta: la emisión real vive en el Venta Express actual; aquí solo resumen.
  resumen.value = {
    tipo: tipo.value, cliente: clienteNombre.value, forma_pago: formaPagoResumen.value,
    neto: CLP(neto.value), iva: CLP(iva.value), total: CLP(total.value), items: items.value.length,
  }
}

async function guardarCotizacion() {
  errorMsg.value = ''
  guardando.value = true
  try {
    const { data } = await api.post('/api/venta-express/cotizacion', {
      cliente_id: cliente.value.id,
      contacto_id: contacto.value?.id || undefined,
      observaciones: nota.value || undefined,
      items: items.value.map(it => ({
        nombre: it.nombre,
        cantidad: Number(it.cantidad),
        precio: Number(it.precio),
        descuento: Number(it.descuento) || 0,
        producto_id: it.producto_id || undefined,
        es_vidrio: !!it.es_vidrio,
        ancho: it.ancho ?? undefined,
        alto: it.alto ?? undefined,
        piezas: it.piezas ?? undefined,
        pulido: it.pulido ?? undefined,
      })),
    })
    cotGuardada.value = { id: data.cotizacion_id, total: CLP(total.value), cliente: clienteNombre.value }
  } catch (e) {
    errorMsg.value = e.response?.data?.error || e.response?.data?.message || 'No se pudo guardar la cotización.'
  } finally {
    guardando.value = false
  }
}

function nuevaCotizacion() {
  cotGuardada.value = null
  errorMsg.value = ''
  items.value = []
  cliente.value = null
  contacto.value = null
  contactos.value = []
  nota.value = ''
  dirDespacho.value = ''
}
</script>

<template>
  <div>
    <div class="d-flex align-center flex-wrap gap-2 mb-6">
      <h4 class="text-h4 mb-0">{{ esCotizacion ? 'Cotización rápida' : 'Venta Express' }}</h4>
      <VChip size="small" color="primary" variant="tonal" label>Prototipo</VChip>
      <span class="text-medium-emphasis text-body-2">· {{ esCotizacion ? 'Cotizar productos / vidrios (sin armador)' : 'Emisión de boleta o factura (mostrador)' }}</span>
    </div>

    <VRow>
      <!-- ══════════ Documento ══════════ -->
      <VCol cols="12" md="9">
        <VCard class="pa-6 pa-sm-8">
          <!-- Header -->
          <div class="d-flex flex-wrap justify-space-between gap-6 rounded pa-6 mb-6" style="background: rgba(var(--v-theme-on-surface), 0.04)">
            <div>
              <img :src="logoVialum" alt="VIALUM" height="34" class="mb-1" style="display:block">
              <div class="text-caption text-primary font-weight-medium mb-3" style="letter-spacing:.14em">VENTANAS PVC · ALUMINIO</div>
              <p class="text-high-emphasis font-weight-medium mb-0">HIDALGO E HIDALGO LIMITADA · RUT 76.096.031-4</p>
              <p class="text-medium-emphasis mb-0">Balmaceda 454, Los Ángeles</p>
              <p class="text-medium-emphasis mb-0">contacto@vialum.cl · +56 43 2 311859</p>
            </div>

            <div class="d-flex flex-column gap-3">
              <div v-if="!esCotizacion">
                <div class="text-caption text-medium-emphasis text-end mb-1">Tipo de documento</div>
                <VBtnToggle v-model="tipo" mandatory color="primary" variant="outlined" divided class="doc-toggle">
                  <VBtn v-for="o in tipoDocOpts" :key="o.value" :value="o.value" size="small" class="text-none">{{ o.label }}</VBtn>
                </VBtnToggle>
              </div>
              <div v-else class="d-flex align-center justify-end gap-2">
                <VChip color="secondary" variant="tonal" label>Cotización</VChip>
              </div>
              <div class="d-flex align-center justify-end gap-3">
                <span class="text-medium-emphasis">N°</span>
                <span class="font-weight-medium text-medium-emphasis">— (al {{ esCotizacion ? 'guardar' : 'emitir' }})</span>
              </div>
              <div class="d-flex align-center justify-end gap-3">
                <span class="text-medium-emphasis">Fecha</span>
                <VTextField v-model="fecha" type="date" density="compact" hide-details style="max-inline-size: 175px" />
              </div>
            </div>
          </div>

          <!-- Cliente + Pago -->
          <VRow>
            <VCol cols="12" :sm="esCotizacion ? 12 : 7">
              <h6 class="text-h6 mb-3">
                {{ esCotizacion ? 'Cliente' : (tipo === 'boleta' ? 'Cliente' : 'Facturar a') }}
                <span v-if="esCotizacion" class="text-error text-body-2">· obligatorio</span>
              </h6>
              <div class="d-flex align-center gap-2 mb-3" style="max-inline-size: 380px">
                <VAutocomplete
                  v-model="cliente"
                  v-model:search="clienteSearch"
                  :items="clientes"
                  :item-title="nombreCli"
                  return-object no-filter clearable hide-details density="compact"
                  placeholder="Buscar cliente por nombre o RUT…"
                  @update:search="buscarClientes"
                >
                  <template #no-data>
                    <div class="px-4 py-2 text-caption text-medium-emphasis">
                      {{ clienteSearch ? 'Sin resultados' : 'Escribe para buscar… (vacío = Consumidor Final)' }}
                    </div>
                  </template>
                </VAutocomplete>
                <VBtn icon variant="tonal" color="primary" size="small" @click="abrirNuevoCliente" title="Nuevo cliente">
                  <VIcon>mdi-account-plus</VIcon>
                </VBtn>
              </div>

              <template v-if="cliente">
                <p class="font-weight-medium mb-0">
                  {{ nombreCli(cliente) }}
                  <VChip v-if="descuentoCliente() > 0" size="x-small" color="success" variant="tonal" label class="ml-1">Descuento {{ descuentoCliente() }}%</VChip>
                </p>
                <p class="text-medium-emphasis mb-0" v-if="cliente.identification">RUT {{ cliente.identification }}</p>
                <p class="text-medium-emphasis mb-0" v-if="cliente.direccion">{{ cliente.direccion }}</p>

                <!-- Contacto: persona de la empresa a quien va dirigida la cotización (opcional) -->
                <div v-if="esCotizacion && cliente.id" class="d-flex align-center gap-2 mt-3" style="max-inline-size: 380px">
                  <VAutocomplete
                    v-model="contacto"
                    :items="contactos"
                    :item-title="nombreContacto"
                    item-value="id"
                    return-object clearable hide-details density="compact"
                    label="Contacto / Atención (opcional)"
                    placeholder="¿A quién va dirigida?"
                    no-data-text="Esta empresa aún no tiene contactos. Crea uno con el botón +"
                  />
                  <VBtn icon variant="tonal" color="primary" size="small" @click="abrirNuevoContacto" title="Nuevo contacto">
                    <VIcon>mdi-account-plus-outline</VIcon>
                  </VBtn>
                </div>
                <p v-if="contacto" class="text-medium-emphasis mb-0 mt-1">
                  Atención: <strong>{{ contacto.nombre }}</strong>
                  <span v-if="contacto.telefono"> · {{ contacto.telefono }}</span>
                  <span v-if="contacto.email"> · {{ contacto.email }}</span>
                </p>
              </template>
              <template v-else>
                <p class="font-weight-medium mb-0">Consumidor Final</p>
                <p class="text-medium-emphasis mb-0">Venta de mostrador sin datos de cliente.</p>
              </template>
              <p v-if="dirDespacho" class="text-medium-emphasis mb-0 mt-1">Despacho: {{ dirDespacho }}</p>
            </VCol>

            <VCol v-if="!esCotizacion" cols="12" sm="5">
              <h6 class="text-h6 mb-3">Pago</h6>
              <table class="text-body-2">
                <tbody>
                  <tr><td class="text-medium-emphasis pe-6 py-1">Forma de pago</td><td class="font-weight-medium">{{ formaPagoResumen }}</td></tr>
                  <tr><td class="text-medium-emphasis pe-6 py-1">Total a pagar</td><td class="font-weight-medium">{{ CLP(total) }}</td></tr>
                  <tr><td class="text-medium-emphasis pe-6 py-1">Vendedor</td><td class="font-weight-medium">{{ vendedor }}</td></tr>
                </tbody>
              </table>
            </VCol>
          </VRow>

          <VDivider class="my-6 border-dashed" />

          <!-- Ítems -->
          <div class="items-grid items-head text-caption font-weight-bold text-medium-emphasis text-uppercase mb-2" style="letter-spacing:.05em">
            <div>Detalle</div>
            <div class="text-end">Cantidad</div>
            <div class="text-end">Precio unit.</div>
            <div class="text-end">Desc. %</div>
            <div class="text-end">Subtotal</div>
            <div></div>
          </div>

          <div v-for="(it, i) in items" :key="i" class="items-grid item-row mb-3">
            <div class="detalle-cell">
              <VTextField v-model="it.nombre" density="compact" hide-details variant="plain"
                :readonly="it.es_vidrio" class="font-weight-medium" />
              <div class="d-flex align-center gap-2 px-3">
                <VChip v-if="it.es_vidrio" size="x-small" color="primary" variant="tonal" label>VIDRIO · m²</VChip>
                <VChip v-if="it.proveedor && it.es_vidrio" size="x-small" :color="it.es_propio ? 'success' : 'warning'" variant="tonal" label
                  title="Dato interno: no aparece en el documento">{{ it.es_propio ? 'PROPIO · ' : 'PROVEEDOR · ' }}{{ it.proveedor }}</VChip>
                <span v-if="margen(it) !== null" class="text-caption"
                  :class="margen(it) < MARGEN_MIN ? 'text-error font-weight-bold' : 'text-medium-emphasis'">
                  margen {{ Math.round(margen(it) * 100) }}%
                </span>
                <VChip v-if="it.stock != null && it.stock <= 0" size="x-small" color="warning" variant="tonal" label>sin stock</VChip>
              </div>
            </div>
            <VTextField v-model.number="it.cantidad" type="number" density="compact" hide-details reverse />
            <MoneyField v-model="it.precio" />
            <VTextField v-model.number="it.descuento" type="number" density="compact" hide-details reverse suffix="%" />
            <div class="text-end font-weight-bold align-self-center">{{ CLP(subtotal(it)) }}</div>
            <VBtn icon variant="text" size="small" color="error" class="align-self-center" @click="quitar(i)">
              <VIcon size="20">mdi-close</VIcon>
            </VBtn>
          </div>

          <div class="d-flex flex-wrap align-center gap-3 mt-2">
            <VAutocomplete
              v-model="prodSel"
              v-model:search="prodSearch"
              :items="prodResults" :loading="prodLoading"
              item-title="nombre" return-object no-filter hide-details density="compact"
              placeholder="Buscar producto de lista de precios…" prepend-inner-icon="mdi-magnify"
              style="min-inline-size: 280px; max-inline-size: 380px"
              @update:search="buscarProductos"
              @update:model-value="agregarProducto"
            >
              <template #item="{ props: p, item }">
                <VListItem v-bind="p" :title="item.raw.nombre"
                  :subtitle="CLP(item.raw.precio_venta) + (item.raw.es_vidrio ? ' /m²' : '') + (item.raw.proveedor && item.raw.es_vidrio ? ' · ' + (item.raw.es_propio ? 'PROPIO (' : 'PROVEEDOR (') + item.raw.proveedor + ')' : '') + (item.raw.stock != null ? ' · ' + (item.raw.stock > 0 ? item.raw.stock + ' disp.' : 'sin stock') : '')" />
              </template>
              <template #no-data>
                <div class="px-4 py-2 text-caption text-medium-emphasis">{{ prodSearch ? 'Sin productos' : 'Escribe para buscar productos…' }}</div>
              </template>
            </VAutocomplete>
            <VBtn size="small" variant="tonal" prepend-icon="mdi-plus" @click="agregarManual">Ítem manual</VBtn>
          </div>

          <VDivider class="my-6 border-dashed" />

          <!-- Totales -->
          <div class="d-flex flex-wrap justify-space-between gap-6">
            <div>
              <p class="mb-1"><span class="font-weight-medium">Vendedor:</span> {{ vendedor }}</p>
              <p class="text-medium-emphasis text-body-2 mb-0">Gracias por su compra.</p>
            </div>
            <div style="min-inline-size: 260px">
              <div class="d-flex justify-space-between py-1"><span class="text-medium-emphasis">Neto</span><span class="font-weight-medium">{{ CLP(neto) }}</span></div>
              <div class="d-flex justify-space-between py-1"><span class="text-medium-emphasis">IVA 19%</span><span class="font-weight-medium">{{ CLP(iva) }}</span></div>
              <VDivider class="my-2" />
              <div class="d-flex justify-space-between align-baseline">
                <span class="text-h6">Total</span>
                <span class="text-h4 font-weight-bold text-success">{{ CLP(total) }}</span>
              </div>
            </div>
          </div>

          <VDivider class="my-6 border-dashed" />
          <h6 class="text-h6 mb-2">Observaciones</h6>
          <VTextarea v-model="nota" rows="2" placeholder="Nota que aparece en el documento (opcional)…" hide-details />

          <!-- Referencias (OC / nota de pedido / guía) — solo venta, cuando se activa el switch -->
          <template v-if="!esCotizacion && optRef">
            <VDivider class="my-6 border-dashed" />
            <div class="d-flex align-center justify-space-between mb-3">
              <h6 class="text-h6 mb-0">Referencias</h6>
              <VBtn size="small" variant="tonal" color="primary" prepend-icon="mdi-plus" @click="agregarReferencia">Agregar</VBtn>
            </div>
            <div v-for="(r, i) in referencias" :key="'ref' + i" class="d-flex align-center gap-2 mb-2 flex-wrap">
              <VSelect v-model="r.code_sii" :items="tiposReferencia" item-title="label" item-value="value" density="compact" hide-details style="max-inline-size:190px" />
              <VTextField v-model="r.numero" label="N° documento" density="compact" hide-details style="max-inline-size:150px" :error="!r.numero" />
              <VTextField v-model="r.fecha" type="date" density="compact" hide-details style="max-inline-size:170px" title="Fecha del documento (opcional)" />
              <VBtn icon size="small" variant="text" color="error" @click="referencias.splice(i, 1)"><VIcon size="18">mdi-close</VIcon></VBtn>
            </div>
            <p v-if="!referencias.length" class="text-caption text-medium-emphasis">Sin referencias. Agrega una orden de compra, nota de pedido o guía.</p>
          </template>
        </VCard>
      </VCol>

      <!-- ══════════ Panel de acciones ══════════ -->
      <VCol cols="12" md="3">
        <VCard class="mb-4">
          <VCardText class="d-flex flex-column gap-3">
            <VBtn block color="success" prepend-icon="mdi-flash" :disabled="!puedeRealizar" :loading="guardando" @click="realizar">{{ btnLabel }}</VBtn>
            <p v-if="bloqueoMsg" class="text-caption text-error mb-0 mt-n1">{{ bloqueoMsg }}</p>
            <VBtn block color="secondary" variant="tonal" prepend-icon="mdi-eye-outline" @click="previewOpen = true">Vista previa</VBtn>
            <VBtn block color="secondary" variant="tonal" prepend-icon="mdi-content-save-outline">Guardar borrador</VBtn>
          </VCardText>
        </VCard>

        <VCard v-if="!esCotizacion" class="mb-4">
          <VCardText>
            <div class="d-flex align-center justify-space-between mb-2">
              <p class="text-caption font-weight-bold text-uppercase text-disabled mb-0" style="letter-spacing:.06em">Formas de pago</p>
              <VBtn size="x-small" variant="text" color="primary" prepend-icon="mdi-plus" @click="agregarPago">Dividir</VBtn>
            </div>
            <div v-for="(p, i) in pagos" :key="i" class="mb-3">
              <div class="d-flex align-center gap-2">
                <VSelect v-model="p.forma_pago" :items="formasPago" item-title="label" item-value="value" density="compact" hide-details style="max-inline-size:150px" />
                <MoneyField v-model="p.monto" />
                <VBtn v-if="pagos.length > 1" icon size="x-small" variant="text" color="error" @click="pagos.splice(i, 1)"><VIcon size="16">mdi-close</VIcon></VBtn>
              </div>
              <VTextField v-if="esTarjeta(p.forma_pago)" v-model="p.voucher" class="mt-2" density="compact" hide-details
                placeholder="N° voucher Transbank" prepend-inner-icon="mdi-credit-card-outline" :error="!p.voucher" />
            </div>
            <div v-if="pagos.length > 1" class="d-flex justify-space-between text-caption" :class="pagosOk ? 'text-success' : 'text-warning'">
              <span>Asignado</span>
              <span>{{ CLP(totalPagos) }} / {{ CLP(total) }}{{ pagosOk ? ' ✓' : '' }}</span>
            </div>
          </VCardText>
        </VCard>

        <VCard v-if="esCotizacion" class="mb-4">
          <VCardText>
            <p class="text-caption font-weight-bold text-uppercase text-disabled mb-2" style="letter-spacing:.06em">Datos de la cotización</p>
            <VTextField v-model.number="validez" type="number" label="Validez (días)" density="compact" hide-details class="mb-3" />
            <VTextField v-model="dirDespacho" label="Dirección de despacho (opcional)" density="compact" hide-details />
          </VCardText>
        </VCard>

        <VCard class="mb-4">
          <VCardText>
            <p class="text-caption font-weight-bold text-uppercase text-disabled mb-2" style="letter-spacing:.06em">Opciones</p>
            <div v-if="!esCotizacion && tieneVidrios" class="d-flex align-center gap-2 text-body-2 text-info mb-3">
              <VIcon size="18">mdi-content-cut</VIcon> Incluye vidrios → se generará orden de corte
            </div>
            <VSwitch v-if="!esCotizacion" v-model="optRef" label="Agregar referencias (OC / guía)" density="compact" hide-details color="primary" />
            <VSwitch v-model="optDesc" label="Aplicar descuento por cliente" density="compact" hide-details color="primary" />
          </VCardText>
        </VCard>

        <VAlert :type="tipoHint.color" variant="tonal" density="compact" :icon="tipoHint.icon" class="text-body-2">{{ tipoHint.text }}</VAlert>

        <VAlert v-if="errorMsg" type="error" variant="tonal" class="mt-4 text-body-2">{{ errorMsg }}</VAlert>

        <VAlert v-if="cotGuardada" type="success" variant="tonal" class="mt-4 text-body-2">
          <div class="font-weight-bold mb-1">✓ Cotización guardada</div>
          N° {{ cotGuardada.id }} · {{ cotGuardada.cliente }}<br>
          <span class="text-h6">Total {{ cotGuardada.total }}</span>
          <div class="d-flex gap-2 mt-3">
            <VBtn size="small" color="primary" :to="{ name: 'cotizaciones' }">Ver en Cotizaciones</VBtn>
            <VBtn size="small" variant="tonal" @click="nuevaCotizacion">Nueva</VBtn>
          </div>
        </VAlert>

        <VAlert v-if="resumen && !esCotizacion" type="success" variant="tonal" class="mt-4 text-body-2">
          <div class="font-weight-bold mb-1">Prototipo — resumen de {{ resumen.tipo }}</div>
          Cliente: {{ resumen.cliente }}<br>
          <template v-if="resumen.forma_pago">Forma de pago: {{ resumen.forma_pago }}<br></template>
          Ítems: {{ resumen.items }} · Neto {{ resumen.neto }} · IVA {{ resumen.iva }}<br>
          <span class="text-h6">Total {{ resumen.total }}</span>
          <div class="text-caption text-medium-emphasis mt-1">(No se emitió nada — es solo el prototipo.)</div>
        </VAlert>
      </VCol>
    </VRow>

    <!-- ══════════ Modal: medidas de vidrio ══════════ -->
    <VDialog v-model="medidas.show" max-width="440">
      <VCard>
        <VCardItem>
          <VCardTitle>Medidas del vidrio</VCardTitle>
          <VCardSubtitle>{{ medidas.producto?.nombre }}<span v-if="medidas.producto?.proveedor"> · {{ medidas.producto.es_propio ? 'PROPIO' : 'PROVEEDOR' }} ({{ medidas.producto.proveedor }})</span></VCardSubtitle>
        </VCardItem>
        <VCardText>
          <VRow>
            <VCol cols="6"><VTextField v-model.number="medidas.ancho" type="number" label="Ancho (mm)" density="compact" /></VCol>
            <VCol cols="6"><VTextField v-model.number="medidas.alto"  type="number" label="Alto (mm)"  density="compact" /></VCol>
            <VCol cols="6"><VTextField v-model.number="medidas.piezas" type="number" label="Piezas" density="compact" /></VCol>
            <VCol cols="6" class="d-flex align-center"><VSwitch v-model="medidas.pulido" label="Con pulido (+20%)" color="primary" hide-details density="compact" /></VCol>
          </VRow>
          <VAlert type="info" variant="tonal" density="compact" class="text-body-2">
            {{ m2Calc }} m² × {{ CLP(precioM2) }}/m² = <strong>{{ CLP(m2Calc * precioM2) }}</strong> neto
          </VAlert>
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="medidas.show = false">Cancelar</VBtn>
          <VBtn color="primary" :disabled="!(m2Calc > 0)" @click="confirmarMedidas">Agregar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ══════════ Modal: nuevo cliente ══════════ -->
    <VDialog v-model="nuevoCli.show" max-width="560">
      <VCard>
        <VCardItem>
          <VCardTitle>Nuevo cliente</VCardTitle>
          <VCardSubtitle>{{ nuevoCli.identification ? 'Se crea en Bsale y en la app, y queda seleccionado' : 'Sin RUT se crea solo en la app y queda seleccionado' }}</VCardSubtitle>
        </VCardItem>
        <VCardText>
          <VRow>
            <VCol cols="12" sm="8"><VTextField v-model="nuevoCli.razon_social" label="Razón social / Nombre" density="compact" /></VCol>
            <VCol cols="12" sm="4">
              <VSelect v-model="nuevoCli.tipo" :items="[{title:'Empresa',value:'empresa'},{title:'Persona',value:'persona'}]" label="Tipo" density="compact" />
            </VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCli.identification" :label="nuevoCli.tipo === 'persona' ? 'RUT (opcional)' : 'RUT'" density="compact" placeholder="12.345.678-9" :hint="nuevoCli.tipo === 'persona' ? 'Solo hace falta para facturar' : ''" persistent-hint /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCli.giro" label="Giro" density="compact" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCli.email" label="Email" type="email" density="compact" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCli.telefono" label="Teléfono" density="compact" /></VCol>
            <VCol cols="12"><VTextField v-model="nuevoCli.direccion" label="Dirección" density="compact" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCli.comuna" label="Comuna" density="compact" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCli.ciudad" label="Ciudad" density="compact" /></VCol>
          </VRow>
          <VAlert type="info" variant="tonal" density="compact" class="text-caption">
            Comuna y ciudad son obligatorias para facturar. Se crea en Bsale y en la app, y queda seleccionado.
          </VAlert>
          <VAlert v-if="nuevoCli.error" type="error" variant="tonal" density="compact" class="text-caption mt-2">{{ nuevoCli.error }}</VAlert>
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="nuevoCli.show = false">Cancelar</VBtn>
          <VBtn color="primary" :loading="nuevoCli.loading" :disabled="!nuevoCli.razon_social || (nuevoCli.tipo === 'empresa' && !nuevoCli.identification)" @click="guardarCliente">Guardar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ══════════ Modal: nuevo contacto de la empresa ══════════ -->
    <VDialog v-model="nuevoCont.show" max-width="460">
      <VCard>
        <VCardItem>
          <VCardTitle>Nuevo contacto</VCardTitle>
          <VCardSubtitle>Persona de {{ nombreCli(cliente) }} a quien va dirigida la cotización</VCardSubtitle>
        </VCardItem>
        <VCardText>
          <VRow>
            <VCol cols="12"><VTextField v-model="nuevoCont.nombre" label="Nombre" density="compact" autofocus placeholder="Juanito Pérez" /></VCol>
            <VCol cols="12"><VTextField v-model="nuevoCont.cargo" label="Cargo (opcional)" density="compact" placeholder="Jefe de obra" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCont.telefono" label="Teléfono (opcional)" density="compact" /></VCol>
            <VCol cols="12" sm="6"><VTextField v-model="nuevoCont.email" label="Email (opcional)" type="email" density="compact" /></VCol>
          </VRow>
          <VAlert v-if="nuevoCont.error" type="error" variant="tonal" density="compact" class="text-caption mt-2">{{ nuevoCont.error }}</VAlert>
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VSpacer />
          <VBtn variant="tonal" color="secondary" @click="nuevoCont.show = false">Cancelar</VBtn>
          <VBtn color="primary" :loading="nuevoCont.loading" :disabled="!nuevoCont.nombre.trim()" @click="guardarContacto">Guardar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ══════════ Vista Previa del documento ══════════ -->
    <VDialog v-model="previewOpen" :max-width="esCotizacion ? 840 : 640" scrollable>
      <VCard>
        <!-- ═══ COTIZACIÓN: hoja carta bien presentada ═══ -->
        <VCardText v-if="esCotizacion" class="pa-0">
          <div id="doc-print" class="coti-paper">
            <div class="coti-head">
              <div>
                <img :src="logoVialum" alt="VIALUM" style="display:block">
                <div class="coti-company">
                  <span class="legal">HIDALGO E HIDALGO LIMITADA</span>
                  RUT 76.096.031-4 · Vidriería, aluminios y ferretería<br>
                  Balmaceda 454, Los Ángeles<br>
                  contacto@vialum.cl · +56 43 2 311859
                </div>
              </div>
              <div class="coti-box">
                <div class="coti-box-title">COTIZACIÓN</div>
                <table>
                  <tbody>
                    <tr><td>N°</td><td>—</td></tr>
                    <tr><td>Fecha</td><td>{{ fecha.split('-').reverse().join('/') }}</td></tr>
                    <tr><td>Validez</td><td>{{ validez }} días</td></tr>
                  </tbody>
                </table>
              </div>
            </div>

            <div class="coti-rule"></div>

            <div class="coti-section">Cliente</div>
            <p class="coti-cliente-name">{{ clienteNombre }}</p>
            <template v-if="cliente">
              <p class="coti-muted" v-if="cliente.identification">RUT {{ cliente.identification }}</p>
              <p class="coti-muted" v-if="cliente.direccion">{{ cliente.direccion }}</p>
              <p class="coti-muted" v-if="cliente.email">{{ cliente.email }}</p>
              <p class="coti-muted" v-if="contacto">
                <strong>Atención:</strong> {{ contacto.nombre }}
                <template v-if="contacto.cargo"> · {{ contacto.cargo }}</template>
                <template v-if="contacto.telefono"> · {{ contacto.telefono }}</template>
                <template v-if="contacto.email"> · {{ contacto.email }}</template>
              </p>
            </template>
            <p class="coti-muted" v-if="dirDespacho"><strong>Despacho:</strong> {{ dirDespacho }}</p>

            <p class="coti-intro">De acuerdo con lo solicitado, presentamos nuestra propuesta comercial:</p>

            <table class="coti-table">
              <thead>
                <tr><th>Detalle</th><th class="c">Cant.</th><th class="r">P. Unit.</th><th class="c">Desc.</th><th class="r">Subtotal</th></tr>
              </thead>
              <tbody>
                <tr v-for="(it, i) in items" :key="i">
                  <td class="name">{{ it.nombre }}</td>
                  <td class="c">{{ it.cantidad }}</td>
                  <td class="r">{{ CLP(it.precio) }}</td>
                  <td class="c">{{ it.descuento ? it.descuento + '%' : '—' }}</td>
                  <td class="r">{{ CLP(subtotal(it)) }}</td>
                </tr>
              </tbody>
            </table>

            <div class="coti-totales">
              <table>
                <tbody>
                  <tr class="line"><td>Neto</td><td class="r">{{ CLP(neto) }}</td></tr>
                  <tr><td>IVA 19%</td><td class="r">{{ CLP(iva) }}</td></tr>
                  <tr class="coti-total-band"><td>TOTAL</td><td class="r">{{ CLP(total) }}</td></tr>
                </tbody>
              </table>
            </div>

            <div v-if="nota" class="coti-nota"><strong>Nota:</strong> {{ nota }}</div>

            <div class="coti-bottom">
              <div>
                <div class="coti-cond-title">Condiciones comerciales</div>
                <ul>
                  <li>Validez de la oferta: {{ validez }} días corridos.</li>
                  <li>Valores expresados en pesos chilenos. Precios netos, IVA no incluido.</li>
                  <li>Forma de pago y plazo de entrega: a convenir.</li>
                  <li>Despacho e instalación se cotizan por separado si aplica.</li>
                </ul>
              </div>
              <div class="coti-firma">
                <div class="lbl">Ejecutivo comercial</div>
                <div class="nm">{{ vendedor }}</div>
                <div class="sub">{{ currentUser.email || 'contacto@vialum.cl' }}</div>
              </div>
            </div>

            <div class="coti-foot">www.vialum.cl · contacto@vialum.cl · Los Ángeles</div>
          </div>
        </VCardText>

        <!-- ═══ VENTA: el documento final es de Bsale ═══ -->
        <VCardText v-else class="pa-6">
          <div class="d-flex align-center gap-3 mb-4">
            <VIcon color="info" size="30">mdi-information-outline</VIcon>
            <div>
              <div class="text-h6">El documento final lo genera Bsale</div>
              <div class="text-medium-emphasis text-body-2">La {{ tipo }} se emite con el formato oficial de Bsale. Esto es solo un resumen.</div>
            </div>
          </div>
          <VTable class="border">
            <thead><tr><th>Detalle</th><th class="text-end">Cant.</th><th class="text-end">P. Unit</th><th class="text-end">Subtotal</th></tr></thead>
            <tbody>
              <tr v-for="(it, i) in items" :key="i">
                <td>{{ it.nombre }}</td><td class="text-end">{{ it.cantidad }}</td><td class="text-end">{{ CLP(it.precio) }}</td><td class="text-end">{{ CLP(subtotal(it)) }}</td>
              </tr>
            </tbody>
          </VTable>
          <div class="d-flex justify-space-between align-baseline mt-4">
            <span class="text-medium-emphasis">Total (IVA incluido)</span>
            <span class="text-h5 font-weight-bold text-success">{{ CLP(total) }}</span>
          </div>
        </VCardText>

        <VDivider />
        <VCardActions class="pa-4 d-print-none">
          <VChip size="small" color="secondary" variant="tonal" label>Vista previa · no {{ esCotizacion ? 'guardada' : 'emitida' }}</VChip>
          <VSpacer />
          <VBtn v-if="esCotizacion" variant="tonal" color="secondary" prepend-icon="mdi-printer" @click="imprimir">Imprimir</VBtn>
          <VBtn color="primary" @click="previewOpen = false">Cerrar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<style scoped>
.doc-toggle { block-size: 34px; }
.doc-toggle .v-btn { min-inline-size: 74px; }

.items-grid {
  display: grid;
  grid-template-columns: minmax(0, 1fr) 88px 140px 78px 120px 40px;
  gap: 10px;
  align-items: center;
}
.items-head { display: none; padding-inline: 13px; }
@media (min-width: 960px) { .items-head { display: grid; } }

.item-row {
  padding: 8px 12px;
  border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-radius: 8px;
}
.item-row:hover { border-color: rgba(var(--v-border-color), 0.9); }
.detalle-cell { min-inline-size: 0; }

@media (max-width: 959px) {
  .items-grid { grid-template-columns: 1fr 1fr; }
  .detalle-cell { grid-column: 1 / -1; }
}

/* ── Hoja carta de cotización (papel blanco; calca el PDF descargable) ── */
.coti-paper { background: #fff; color: #2b2f36; padding: 44px 48px; font-size: 12.5px; line-height: 1.55; }
.coti-head { display: flex; justify-content: space-between; gap: 24px; align-items: flex-start; flex-wrap: wrap; }
.coti-head img { height: 52px; display: block; }
.coti-company { margin-top: 12px; font-size: 11px; color: #8a9099; line-height: 1.55; }
.coti-company .legal { font-weight: 700; color: #4a5560; font-size: 12px; display: block; margin-bottom: 1px; }
.coti-box { border: 1px solid #c9d4e2; min-inline-size: 200px; block-size: fit-content; }
.coti-box-title { color: #1B3A6B; font-weight: 700; letter-spacing: .14em; text-align: center; border-bottom: 1px solid #e7ecf2; padding: 6px 0 5px; font-size: 13px; }
.coti-box table { inline-size: 100%; }
.coti-box td { padding: 4px 14px; font-size: 11.5px; }
.coti-box td:first-child { color: #8a9099; }
.coti-box td:last-child { text-align: right; font-weight: 700; color: #2b2f36; }
.coti-rule { block-size: 2px; background: #1B3A6B; margin: 16px 0; }
.coti-section { color: #1B3A6B; font-size: 10.5px; font-weight: 700; letter-spacing: .08em; text-transform: uppercase; border-bottom: 1px solid #dfe4ea; padding-bottom: 5px; margin: 14px 0 8px; }
.coti-cliente-name { font-size: 15px; font-weight: 700; color: #1B3A6B; margin: 0; }
.coti-muted { color: #5a616b; font-size: 11.5px; margin: 0; }
.coti-intro { margin: 16px 0 12px; font-size: 12.5px; color: #3a3f47; }
.coti-table { inline-size: 100%; border-collapse: collapse; margin-top: 4px; }
.coti-table th { background: #eef2f7; color: #5a6472; text-align: left; font-size: 9.5px; letter-spacing: .06em; text-transform: uppercase; font-weight: 700; padding: 9px 10px; border-top: 2px solid #1B3A6B; border-bottom: 1px solid #d5deea; }
.coti-table th.r, .coti-table td.r { text-align: right; }
.coti-table th.c, .coti-table td.c { text-align: center; }
.coti-table td { padding: 10px; border-bottom: 1px solid #e7ebf0; font-size: 12px; vertical-align: top; }
.coti-table td.name { font-weight: 700; color: #2b2f36; }
.coti-totales { display: flex; justify-content: flex-end; margin-top: 16px; }
.coti-totales table { min-inline-size: 300px; border-collapse: collapse; }
.coti-totales td { padding: 6px 12px; color: #6b7280; font-size: 12.5px; }
.coti-totales td.r { text-align: right; color: #2b2f36; font-weight: 700; }
.coti-totales tr.line td { border-top: 1px solid #dfe4ea; }
.coti-total-band td { background: #1B3A6B; color: #fff; padding: 12px; font-weight: 700; }
.coti-total-band td:first-child { font-size: 14px; letter-spacing: .14em; color: #fff; }
.coti-total-band td.r { font-size: 19px; color: #fff; }
.coti-nota { margin-top: 14px; padding: 10px 12px; background: #f6f8fb; border-left: 3px solid #1B3A6B; font-size: 12px; }
.coti-bottom { display: flex; justify-content: space-between; align-items: flex-end; gap: 24px; margin-top: 22px; }
.coti-cond-title { font-size: 10px; font-weight: 700; letter-spacing: .08em; color: #9aa1ab; text-transform: uppercase; margin-bottom: 6px; }
.coti-bottom ul { margin: 0; padding-inline-start: 16px; color: #55606b; font-size: 12px; line-height: 1.8; }
.coti-firma { text-align: right; }
.coti-firma .lbl { font-size: 9.5px; font-weight: 700; letter-spacing: .08em; color: #9aa1ab; text-transform: uppercase; }
.coti-firma .nm { font-weight: 700; color: #2b2f36; font-size: 13px; }
.coti-firma .sub { font-size: 11px; color: #6b7280; }
.coti-foot { margin-top: 24px; border-top: 1px solid #e7ebf0; padding-top: 6px; text-align: center; font-size: 10px; color: #8a9099; }
</style>
