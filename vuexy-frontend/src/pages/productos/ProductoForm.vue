<template>
  <v-container fluid>
    <v-row justify="center">
      <v-col cols="12" sm="11" md="10" lg="8">
        <v-card elevation="2" class="pa-6">

          <v-card-title class="text-h5 text-center mb-2">
            {{ modoEdicion ? 'Editar Producto' : 'Agregar Producto' }}
          </v-card-title>

          <v-card-text>
            <v-card-subtitle class="text-subtitle-1 font-weight-medium mb-2">
              Datos del producto
            </v-card-subtitle>

            <v-form @submit.prevent="handleSubmit" ref="formRef">
              <v-row class="gap-y-6 gap-x-4">
                <v-col cols="12" sm="6">
                  <v-text-field
                    v-model="productoActual.nombre"
                    label="Nombre del producto"
                    prepend-inner-icon="mdi-label-outline"
                    outlined
                    color="primary"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <v-select
                    v-model="productoActual.tipo_producto_id"
                    :items="tiposProducto"
                    item-title="nombre"
                    item-value="id"
                    label="Tipo de producto"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <v-select
                    v-model="productoActual.unidad_id"
                    :items="unidades"
                    item-title="nombre"
                    item-value="id"
                    label="Unidad de medida"
                    outlined
                    color="primary"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <v-text-field
                    v-model="productoActual.largo_total"
                    label="Largo total (m)"
                    type="number"
                    step="0.01"
                    outlined
                    color="primary"
                  />
                </v-col>

                <v-col cols="12" sm="6">
                  <v-text-field
                    v-model="productoActual.peso_por_metro"
                    label="Peso por metro (kg)"
                    type="number"
                    step="0.01"
                    outlined
                    color="primary"
                  />
                </v-col>
              </v-row>

              <v-divider class="my-6" />

              <v-card-subtitle class="text-subtitle-1 font-weight-medium mb-2">
                Combinaciones proveedor + color + costo
              </v-card-subtitle>

              <v-row
                v-for="(combo, index) in combinacionesProveedorColor"
                :key="index"
                
              >
                <v-col cols="12" sm="4">
                  <v-select
                    v-model="combo.proveedor_id"
                    :items="proveedores"
                    item-title="nombre"
                    item-value="id"
                    label="Proveedor"
                    outlined
                    color="primary"
                  />
                </v-col>
                <v-col cols="12" sm="4">
                  <v-select
                    v-model="combo.color_id"
                    :items="colores"
                    item-title="nombre"
                    item-value="id"
                    label="Color"
                    outlined
                    color="primary"
                  />
                </v-col>


                <v-col cols="12" sm="4">
                  <v-text-field
                  v-model="combo.codigo_proveedor" label="Código proveedor" />
                </v-col>
                
                <v-col cols="10" sm="3">
                  <v-text-field
                    v-model="combo.costo"
                    label="Costo"
                    type="number"
                    step="0.01"
                    outlined
                    color="primary"
                  />
                </v-col>
                <template v-if="esM2 && recetas.length">
                  <v-col cols="12" sm="4">
                    <v-select
                      v-model="combo.receta_termopanel_id"
                      :items="recetas"
                      item-title="nombre"
                      item-value="id"
                      label="Receta de termopanel (costo)"
                      clearable
                      outlined
                      color="primary"
                      hint="Opcional. La receta calcula el costo por m² de esta combinación; se guarda con «Actualizar costo» y queda fijo hasta la próxima vez."
                      persistent-hint
                      @update:model-value="alElegirReceta(combo)"
                    />
                  </v-col>
                  <v-col v-if="combo.receta_termopanel_id" cols="12" sm="4">
                    <v-select
                      v-model="combo.receta_termopanel_numero"
                      :items="versionesDe(combo)"
                      item-title="title"
                      item-value="numero"
                      :item-props="v => ({ disabled: !v.usable })"
                      label="Versión fija"
                      outlined
                      color="primary"
                      hint="Solo cambia cuando tú eliges otra versión."
                      persistent-hint
                    />
                  </v-col>
                  <v-col v-if="combo.receta_termopanel_id" cols="12" sm="4" class="d-flex align-center">
                    <v-btn
                      color="primary"
                      variant="tonal"
                      :disabled="!puedeActualizarCosto(combo)"
                      :loading="cargandoCosto"
                      @click="verCostoDesdeReceta(combo)"
                    >
                      Actualizar costo desde la receta
                    </v-btn>
                    <span v-if="!puedeActualizarCosto(combo)" class="text-caption ml-2">Guarda el producto primero.</span>
                  </v-col>
                </template>
                <v-col cols="12" sm="1" class="h-100 d-flex align-center justify-center">
                  <v-btn icon @click="eliminarCombinacion(index)" color="error" size="small">
                    <v-icon>mdi-delete</v-icon>
                  </v-btn>
                </v-col>
              </v-row>

              <v-btn variant="text" color="primary" @click="agregarCombinacion" class="mb-6">
                + Agregar combinación
              </v-btn>

              <v-btn block color="primary" type="submit" class="mb-2">
                {{ modoEdicion ? 'Actualizar Producto' : 'Agregar Producto' }}
              </v-btn>
              <v-btn block v-if="modoEdicion" color="secondary" @click="cancelarEdicion">
                Cancelar
              </v-btn>
            </v-form>
          </v-card-text>
        </v-card>
      </v-col>
    </v-row>

    <!-- Tabla -->
    <v-row>
      <v-col cols="12" md="10" lg="8" class="mx-auto mt-6">
        <v-data-table
          :items="productos"
          :headers="headers"
          :search="filtro"
          class="elevation-1"
        >
  <!-- Buscador -->
  <template #top>
    <v-text-field
      v-model="filtro"
      label="Buscar producto"
      class="mx-4"
      prepend-inner-icon="mdi-magnify"
      clearable
      dense
    />
  </template>

  <!-- Colores 
  <template #item.colores="{ item }">
    <div v-if="item.colores_por_proveedor?.length">
      <v-chip
        v-for="combo in item.colores_por_proveedor"
        :key="combo.color_id + '-' + combo.proveedor_id"
        class="ma-1"
        size="small"
        color="primary"
        variant="tonal"
      >
        {{ combo.color?.nombre }}
      </v-chip>
    </div>
    <span v-else class="text-disabled">Sin colores</span>
  </template>-->

<!-- Proveedor -->
<template #item.proveedor="{ item }">
  <div v-if="item.colores_por_proveedor?.length">
    <v-chip
      v-for="proveedor in obtenerProveedoresUnicos(item.colores_por_proveedor)"
      :key="proveedor"
      class="ma-1"
      size="small"
      color="secondary"
      variant="tonal"
    >
      {{ proveedor }}
    </v-chip>
  </div>
  <span v-else class="text-disabled">Sin proveedor</span>
</template>
  <!-- Costo 
  <template #item.costo="{ item }">
    <div v-if="item.colores_por_proveedor?.length">
      <div
        v-for="combo in item.colores_por_proveedor"
        :key="combo.color_id + '-' + combo.proveedor_id"
      >
        <strong>{{ combo.color?.nombre }}</strong> – {{ combo.proveedor?.nombre }}:<br />
        ${{ Number(combo.costo).toLocaleString() }}
      </div>
    </div>
    <span v-else class="text-disabled">Sin datos</span>
  </template>-->

  <!-- Acciones -->
  <template #item.acciones="{ item }">
    <v-btn icon color="warning" @click="editarProducto(item)">
      <v-icon>mdi-pencil</v-icon>
    </v-btn>
    <v-btn icon color="error" @click="eliminarProducto(item.id)">
      <v-icon>mdi-delete</v-icon>
    </v-btn>
  </template>
</v-data-table>
      </v-col>
    </v-row>

    <!-- Snackbar -->
    <v-dialog v-model="dialogoCosto" max-width="520">
      <v-card v-if="vistaCosto" title="Actualizar costo desde la receta">
        <v-card-text>
          <div class="mb-2">Receta: <strong>{{ vistaCosto.receta }}</strong> · calculada a {{ vistaCosto.ancho_mm }} × {{ vistaCosto.alto_mm }} mm ({{ vistaCosto.area_m2 }} m²)</div>
          <div class="mb-2">Costo del vidrio a esa medida, con los precios de hoy: <strong>${{ Math.round(vistaCosto.total).toLocaleString('es-CL') }}</strong></div>
          <div class="text-h6 mb-2">
            ${{ vistaCosto.costo_actual.toLocaleString('es-CL') }} /m²  →  <span class="text-primary">${{ vistaCosto.costo_nuevo.toLocaleString('es-CL') }} /m²</span>
          </div>
          <v-alert v-if="vistaCosto.estado === 'provisional'" type="warning" variant="tonal" density="compact" class="mb-2">
            La receta es PROVISIONAL (tiene supuestos sin confirmar): el costo puede cambiar cuando los confirmes.
          </v-alert>
          <div v-if="vistaCosto.lista?.length" class="mb-2">
            <div class="font-weight-medium">Lista de precios (se mantiene el margen de cada fila):</div>
            <div v-for="f in vistaCosto.lista" :key="f.id">
              Margen {{ f.margen }} % · costo ${{ f.costo_antes.toLocaleString('es-CL') }} → <span class="text-primary">${{ vistaCosto.costo_nuevo.toLocaleString('es-CL') }}</span>
              · venta neta ${{ f.venta_antes.toLocaleString('es-CL') }} → <span class="text-primary">${{ f.venta_nueva.toLocaleString('es-CL') }}</span>
            </div>
          </div>
          <div v-else class="text-caption mb-1">Esta combinación no tiene una fila enlazada en la lista de precios: la lista no cambia.</div>
          <div class="text-caption">Cambia el costo de esta combinación y las filas de la lista de precios enlazadas a ella. Las de otros proveedores no se tocan.</div>
        </v-card-text>
        <v-card-actions>
          <v-spacer />
          <v-btn @click="dialogoCosto = false">Cancelar</v-btn>
          <v-btn color="primary" variant="elevated" :loading="cargandoCosto" @click="aplicarCostoDesdeReceta">Guardar costo nuevo</v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <v-snackbar v-model="snackbar.visible" :color="snackbar.color" :timeout="3000" top right>
      {{ snackbar.text }}
    </v-snackbar>
  </v-container>

</template>

  
  <script setup>
  import { ref, reactive, onMounted, computed } from 'vue'
 import api from '@/axiosInstance'

 
  const productoActual = reactive({
    nombre: '',
  //  tipo: '',
    unidad_id: '',
    largo_total: '',
    peso_por_metro: '',
    codigo_proveedor: ''
  })

  const obtenerProveedoresUnicos = (combinaciones) => {
  const nombres = combinaciones
    .map(combo => combo.proveedor?.nombre)
    .filter(Boolean) // elimina nulls o undefined
  return [...new Set(nombres)] // elimina duplicados
}
  
  const productos = ref([])
  const proveedores = ref([])
  const colores = ref([])
  const unidades = ref([])
  const combinacionesProveedorColor = ref([])
  const modoEdicion = ref(false)
  const productoSeleccionado = ref(null)
  const filtro = ref('')
  const tiposProducto = ref([])
  const codigo_proveedor = ref('')
  
  const snackbar = reactive({
    visible: false,
    text: '',
    color: 'success'
  })
  
  //const tipos = ['perfil', 'vidrio', 'herraje', 'accesorio']
  
  const headers = [
    { title: 'Nombre', key: 'nombre' },
    { title: 'Tipo', key: 'tipo_producto.nombre' },
    { title: 'Unidad', key: 'unidad.nombre' },
    //{ title: 'Colores', value: 'colores' },
    { title: 'Proveedor', value: 'proveedor' },
    //{ title: 'Costo', value: 'costo' },
    { title: 'Acciones', key: 'acciones', sortable: false }
  ]
  
  const showSnackbar = (message, color = 'success') => {
    snackbar.text = message
    snackbar.color = color
    snackbar.visible = true
  }
  
  const agregarCombinacion = () => {
    combinacionesProveedorColor.value.push({
      proveedor_id: '',
      color_id: '',
      codigo_proveedor: '',
      costo: '',
      receta_termopanel_id: null,
      receta_termopanel_numero: null,
    })
  }

  // Recetas de termopanel guardadas (solo para elegir una por combinación; si no hay permiso o no hay recetas, el campo no aparece)
  const recetas = ref([])
  const cargarRecetas = async () => {
    try {
      const { data } = await api.get('api/normalizacion/recetas')
      recetas.value = data.data ?? []
    } catch {
      recetas.value = []
    }
  }
  const esM2 = computed(() => unidades.value.find(u => u.id === productoActual.unidad_id)?.nombre === 'm2')
  const versionesDe = (combo) => (recetas.value.find(r => r.id === combo.receta_termopanel_id)?.versiones_lista ?? []).map(v => ({
    numero: v.numero,
    usable: v.estado_total !== 'incompleto',
    title: `v${v.numero} · ${v.estado_total === 'incompleto' ? 'incompleta (no usable)' : v.estado_total} · ${v.total != null ? '$' + Math.round(v.total).toLocaleString('es-CL') : 'sin total'}${v.comentario ? ' · ' + v.comentario : ''}`,
  }))
  // Costo fijo desde la receta: ver el costo nuevo (solo lectura) y, si se confirma, guardarlo en esa combinación
  const dialogoCosto = ref(false)
  const vistaCosto = ref(null)
  const cargandoCosto = ref(false)
  const comboCosto = ref(null)
  const claveReceta = (c) => `${c.receta_termopanel_id ?? ''}:${c.receta_termopanel_numero ?? ''}`
  const puedeActualizarCosto = (c) => !!c.id && !!c.receta_termopanel_id && c._receta_guardada === claveReceta(c)
  const verCostoDesdeReceta = async (combo) => {
    cargandoCosto.value = true
    try {
      const { data } = await api.get(`api/productos/combinaciones/${combo.id}/costo-receta`)
      vistaCosto.value = data.data
      comboCosto.value = combo
      dialogoCosto.value = true
    } catch (e) {
      showSnackbar(e?.response?.data?.errors?.receta?.[0] ?? 'No se pudo calcular el costo desde la receta.', 'error')
    } finally {
      cargandoCosto.value = false
    }
  }
  const aplicarCostoDesdeReceta = async () => {
    cargandoCosto.value = true
    try {
      const { data } = await api.post(`api/productos/combinaciones/${comboCosto.value.id}/costo-receta`)
      comboCosto.value.costo = data.data.costo_nuevo
      dialogoCosto.value = false
      showSnackbar(`Costo actualizado: $${data.data.costo_nuevo.toLocaleString('es-CL')} por m²${data.data.lista?.length ? ' y lista de precios al día' : ''}`)
      await cargarProductos()
    } catch (e) {
      showSnackbar(e?.response?.data?.errors?.receta?.[0] ?? 'No se pudo guardar el costo.', 'error')
    } finally {
      cargandoCosto.value = false
    }
  }
  const alElegirReceta = (combo) => {
    const usables = versionesDe(combo).filter(v => v.usable)
    combo.receta_termopanel_numero = combo.receta_termopanel_id ? (usables[0]?.numero ?? null) : null
  }

  
  const eliminarCombinacion = (index) => {
    combinacionesProveedorColor.value.splice(index, 1)
  }
  
  const resetFormulario = () => {
    Object.assign(productoActual, {
      nombre: '',
      //tipo: '',
      tipo_producto_id: '', // 👈 aquí lo agregas
      unidad_id: '',
      largo_total: '',
      peso_por_metro: '',
      codigo_proveedor: '',
    })
    productoSeleccionado.value = null
    modoEdicion.value = false
    combinacionesProveedorColor.value = []
  }
  
  const handleSubmit = async () => {
    modoEdicion.value ? await actualizarProducto() : await crearProducto()
  }
  
  const crearProducto = async () => {
    try {
      await api.post('api/productos', {
        ...productoActual,
        producto_color_proveedor: combinacionesProveedorColor.value
      })
      showSnackbar('Producto agregado con éxito')
      cargarProductos()
      resetFormulario()
    } catch (error) {
      console.error(error)
      showSnackbar('Error al crear producto', 'error')
    }
  }
  
  const actualizarProducto = async () => {
    try {
      await api.put(`api/productos/${productoActual.id}`, {
        ...productoActual,
        producto_color_proveedor: combinacionesProveedorColor.value
      })
      showSnackbar('Producto actualizado')
      cargarProductos()
      resetFormulario()
    } catch (error) {
      console.error(error)
      showSnackbar('Error al actualizar producto', 'error')
    }
  }
  
  const eliminarProducto = async (id) => {
    try {
      await api.delete(`api/productos/${id}`)
      cargarProductos()
      showSnackbar('Producto eliminado')
    } catch (error) {
      console.error(error)
      showSnackbar('Error al eliminar producto', 'error')
    }
  }
  
  const editarProducto = (item) => {
  productoSeleccionado.value = item
  modoEdicion.value = true

  Object.assign(productoActual, {
    id: item.id, // ✅ Este campo es esencial para la actualización
    nombre: item.nombre,
    //tipo: item.tipo,
    tipo_producto_id: item.tipo_producto_id,
    unidad_id: item.unidad_id,
    largo_total: item.largo_total,
    peso_por_metro: item.peso_por_metro,
    codigo_proveedor: item.codigo_proveedor,
  })

  // Si también estás cargando combinaciones
  combinacionesProveedorColor.value = item.colores_por_proveedor.map(combo => ({
    id: combo.id,
    _receta_guardada: `${combo.receta_termopanel_id ?? ''}:${combo.receta_termopanel_numero ?? ''}`,
    proveedor_id: combo.proveedor_id,
    color_id: combo.color_id,
    costo: combo.costo,
    codigo_proveedor: combo.codigo_proveedor ?? '',
    receta_termopanel_id: combo.receta_termopanel_id ?? null,
    receta_termopanel_numero: combo.receta_termopanel_numero ?? null,
  }))
}
  
  const cancelarEdicion = () => resetFormulario()
  
  const cargarProductos = async () => {
  try {
    const { data } = await api.get('api/productos')
    console.log('🧪 Productos cargados:', data) // 👈 verifica aquí
    productos.value = data
  } catch (error) {
    console.error('Error cargando productos:', error)
  }
}
  
  const cargarColores = async () => {
    const res = await api.get('api/colores')
    colores.value = res.data
  }
  
  const cargarProveedores = async () => {
    const res = await api.get('api/proveedores')
    proveedores.value = res.data
  }
  
  const cargarUnidades = async () => {
    const res = await api.get('api/unidades')
    unidades.value = res.data
  }
  const cargarTiposProducto = async () => {
  try {
    const { data } = await api.get('api/tipos_producto')
    tiposProducto.value = data
  } catch (error) {
    console.error('Error al cargar tipos de producto:', error)
  }
}
  
  onMounted(() => {
    cargarColores()
    cargarProveedores()
    cargarProductos()
    cargarUnidades()
    cargarTiposProducto()
    cargarRecetas()
    
  })
  </script>
  