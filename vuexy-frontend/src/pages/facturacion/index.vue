<template>
  <div>
    <!-- Stats cards -->
    <v-row class="mb-4">
      <v-col cols="6" sm="3">
        <v-card variant="outlined" class="pa-3">
          <div class="d-flex align-center gap-2 mb-1">
            <v-icon size="16" color="warning">mdi-clock-outline</v-icon>
            <span class="text-caption text-medium-emphasis">Por facturar</span>
          </div>
          <div class="text-h6 font-weight-bold">{{ statsPorFacturar.count }}</div>
          <div class="text-caption text-medium-emphasis">{{ clp(statsPorFacturar.monto) }}</div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card variant="outlined" class="pa-3">
          <div class="d-flex align-center gap-2 mb-1">
            <v-icon size="16" color="info">mdi-receipt-text</v-icon>
            <span class="text-caption text-medium-emphasis">Facturadas</span>
          </div>
          <div class="text-h6 font-weight-bold">{{ statsFacturadas.count }}</div>
          <div class="text-caption text-medium-emphasis">{{ clp(statsFacturadas.monto) }}</div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card variant="outlined" class="pa-3">
          <div class="d-flex align-center gap-2 mb-1">
            <v-icon size="16" color="success">mdi-check-circle-outline</v-icon>
            <span class="text-caption text-medium-emphasis">Cobradas</span>
          </div>
          <div class="text-h6 font-weight-bold">{{ statsPagadas.count }}</div>
          <div class="text-caption text-medium-emphasis">{{ clp(statsPagadas.monto) }}</div>
        </v-card>
      </v-col>
      <v-col cols="6" sm="3">
        <v-card variant="outlined" class="pa-3">
          <div class="d-flex align-center gap-2 mb-1">
            <v-icon size="16" color="primary">mdi-briefcase-outline</v-icon>
            <span class="text-caption text-medium-emphasis">Total en cartera</span>
          </div>
          <div class="text-h6 font-weight-bold">{{ cotizacionesFiltradas.length }}</div>
          <div class="text-caption text-medium-emphasis">{{ clp(totalCartera) }}</div>
        </v-card>
      </v-col>
    </v-row>

    <!-- Filtros -->
    <v-card class="mb-4">
      <v-card-text class="pb-2">
        <v-row dense>
          <v-col cols="12" md="4">
            <v-text-field
              v-model="filtros.busqueda"
              label="Buscar por cliente, ID..."
              prepend-inner-icon="mdi-magnify"
              variant="outlined"
              density="compact"
              clearable
              hide-details
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="filtros.estado"
              :items="estadosFacturacion"
              label="Estado"
              variant="outlined"
              density="compact"
              clearable
              hide-details
            />
          </v-col>
          <v-col cols="12" md="3">
            <v-select
              v-model="filtros.cliente"
              :items="clientesUnicos"
              :item-title="(c) => c.razon_social || `${c.first_name || ''} ${c.last_name || ''}`.trim() || 'Sin nombre'"
              item-value="id"
              label="Cliente"
              variant="outlined"
              density="compact"
              clearable
              hide-details
            />
          </v-col>
          <v-col cols="12" md="2" class="d-flex align-center">
            <v-btn size="small" variant="text" @click="limpiarFiltros">Limpiar</v-btn>
          </v-col>
        </v-row>
      </v-card-text>
    </v-card>

    <!-- Tabla -->
    <v-card>
      <v-data-table
        v-model:items-per-page="itemsPorPagina"
        :headers="headers"
        :items="cotizacionesFiltradas"
        :loading="loading"
        item-value="id"
        show-expand
      >
        <!-- Número -->
        <template #item.id="{ item }">
          <v-chip color="primary" variant="outlined" size="small">#{{ item.id }}</v-chip>
        </template>

        <!-- Cliente -->
        <template #item.cliente="{ item }">
          <div v-if="item.cliente">
            <div class="font-weight-medium text-body-2">
              {{ item.cliente.razon_social || `${item.cliente.first_name || ''} ${item.cliente.last_name || ''}`.trim() || 'Sin nombre' }}
            </div>
            <div class="text-caption text-medium-emphasis">{{ item.cliente.identification || item.cliente.email }}</div>
          </div>
          <span v-else class="text-caption text-medium-emphasis">Sin cliente</span>
        </template>

        <!-- Total -->
        <template #item.total="{ item }">
          <span class="font-weight-bold text-success">{{ clp(item.total) }}</span>
        </template>

        <!-- Estado -->
        <template #item.estado_facturacion="{ item }">
          <v-chip :color="colorEstado(item.estado_facturacion)" size="small" variant="tonal">
            {{ textoEstado(item.estado_facturacion) }}
          </v-chip>
        </template>

        <!-- Fecha -->
        <template #item.fecha="{ item }">
          <span class="text-caption">{{ fmtFecha(item.fecha) }}</span>
        </template>

        <!-- Facturado y cobrado (dos barras) -->
        <template #item.cobrado="{ item }">
          <div v-if="tieneFacturado(item)" style="min-width: 100px">
            <div class="d-flex justify-space-between text-caption mb-1">
              <span class="text-info">Fact: {{ pctEmitido(item) }}%</span>
              <span v-if="soloBoletas(item)" class="text-info" title="El cobro de boletas se concilia en el módulo Boletas">🧾 Boleta</span>
              <span v-else class="text-success">Cobr: {{ pctCobrado(item) }}%</span>
            </div>
            <v-progress-linear :model-value="pctEmitido(item)" color="info" bg-color="grey-lighten-3" rounded height="3" class="mb-1" />
            <v-progress-linear v-if="!soloBoletas(item)" :model-value="pctCobrado(item)" color="success" bg-color="grey-lighten-3" rounded height="3" />
            <div v-else class="text-caption text-info">cobro en módulo Boletas</div>
          </div>
          <span v-else class="text-caption text-disabled">—</span>
        </template>

        <!-- Acciones -->
        <template #item.acciones="{ item }">
          <div class="d-flex align-center gap-1" @click.stop>
            <v-btn
              v-if="puedeEmitir(item)"
              color="success" variant="tonal" size="small"
              @click="abrirModalBsale(item)"
            >
              <v-icon size="16" start>mdi-receipt</v-icon>
              Emitir
            </v-btn>
            <v-menu>
              <template #activator="{ props }">
                <v-btn v-bind="props" icon="mdi-dots-vertical" variant="text" size="x-small" />
              </template>
              <v-list density="compact">
                <v-list-item @click="verDetalleCompleto(item)">
                  <v-list-item-title>Ver detalle</v-list-item-title>
                </v-list-item>
                <v-list-item @click="abrirDialogVincular(item)">
                  <template #prepend><v-icon size="18">mdi-link-variant</v-icon></template>
                  <v-list-item-title>Vincular boleta/documento…</v-list-item-title>
                </v-list-item>
                <v-list-item v-if="!item.facturacion_cerrada" @click="cerrarFacturacion(item, true)">
                  <template #prepend><v-icon size="18" color="success">mdi-check-circle-outline</v-icon></template>
                  <v-list-item-title>Cerrar proceso (ya conciliado)</v-list-item-title>
                </v-list-item>
                <v-list-item v-else @click="cerrarFacturacion(item, false)">
                  <template #prepend><v-icon size="18" color="warning">mdi-lock-open-variant-outline</v-icon></template>
                  <v-list-item-title>Reabrir proceso</v-list-item-title>
                </v-list-item>
                <v-divider />
                <v-list-item class="text-error" @click="eliminarCotizacion(item)">
                  <v-list-item-title>Eliminar</v-list-item-title>
                </v-list-item>
              </v-list>
            </v-menu>
          </div>
        </template>

        <!-- Expanded row: items + historial de documentos con estado de cobro -->
        <template #expanded-row="{ columns, item }">
          <tr>
            <td :colspan="columns.length" class="pa-0">
              <div class="pa-4 expanded-row-content">
                <v-row>
                  <!-- Izquierda: items cotización -->
                  <v-col cols="12" md="7">
                    <div v-if="item.cliente_facturacion_id && item.cliente_facturacion_id !== item.cliente_id" class="mb-3 d-flex align-center gap-2">
                      <v-icon size="14" color="warning">mdi-alert-circle-outline</v-icon>
                      <span class="text-caption text-medium-emphasis">
                        Facturado a: <strong>{{ item.cliente_facturacion?.razon_social || `${item.cliente_facturacion?.first_name || ''} ${item.cliente_facturacion?.last_name || ''}`.trim() }}</strong>
                        — {{ item.cliente_facturacion?.identification }}
                      </span>
                    </div>
                    <p class="text-caption font-weight-medium mb-2">
                      Items ({{ (item.ventanas?.length || 0) + (item.detalles?.length || 0) }})
                    </p>
                    <v-table density="compact">
                      <thead>
                        <tr>
                          <th>Descripción</th>
                          <th>Cant.</th>
                          <th class="text-right">P. Unit. (neto)</th>
                          <th class="text-right">Total (neto)</th>
                        </tr>
                      </thead>
                      <tbody>
                        <tr v-for="v in item.ventanas" :key="`v-${v.id}`">
                          <td>
                            <span class="text-body-2">{{ v.tipo_ventana?.nombre || 'Ventana' }}</span>
                            <span class="text-caption text-medium-emphasis ml-1">{{ v.ancho }}×{{ v.alto }}mm</span>
                          </td>
                          <td>{{ v.cantidad }}</td>
                          <td class="text-right">{{ clp(v.precio_unitario) }}</td>
                          <td class="text-right font-weight-medium">{{ clp(v.precio) }}</td>
                        </tr>
                        <tr v-for="d in item.detalles" :key="`d-${d.id}`">
                          <td>
                            <span class="text-body-2">{{ d.descripcion || d.lista_precio?.producto?.nombre || 'Producto' }}</span>
                            <span v-if="d.lista_precio?.color" class="text-caption text-medium-emphasis ml-1">— {{ d.lista_precio.color.nombre }}</span>
                          </td>
                          <td>{{ d.cantidad }}</td>
                          <td class="text-right">{{ clp(d.precio_unitario) }}</td>
                          <td class="text-right font-weight-medium">{{ clp(d.total) }}</td>
                        </tr>
                      </tbody>
                    </v-table>
                    <div class="d-flex justify-end mt-2">
                      <div style="min-width:180px">
                        <div class="d-flex justify-space-between font-weight-bold py-1">
                          <span>Total Neto</span><span class="text-success">{{ clp(item.total) }}</span>
                        </div>
                      </div>
                    </div>
                    <div v-if="item.modificaciones?.length" class="mt-3">
                      <p class="text-caption font-weight-medium mb-1">Modificaciones del proyecto</p>
                      <div v-for="m in item.modificaciones" :key="m.id" class="text-caption d-flex align-start gap-2 mb-2">
                        <v-icon size="14" :color="difModificacion(m) >= 0 ? 'warning' : 'info'" class="mt-1">mdi-swap-horizontal</v-icon>
                        <div>
                          <strong>{{ m.tipo === 'cambio_oferta' ? `Cambio de oferta ${m.oferta_anterior} → ${m.oferta_nueva}` : 'Ajuste de precio' }}</strong>
                          · {{ fechaModificacion(m) }}
                          <div>
                            Neto {{ clp(m.total_anterior) }} → {{ clp(m.total_nuevo) }}
                            <strong :class="difModificacion(m) >= 0 ? 'text-warning' : 'text-info'">
                              ({{ difModificacion(m) >= 0 ? '+' : '−' }}{{ clp(Math.abs(difModificacion(m))) }})
                            </strong>
                          </div>
                          <div v-if="m.motivo" class="text-medium-emphasis">{{ m.motivo }}</div>
                        </div>
                      </div>
                    </div>
                  </v-col>

                  <!-- Derecha: historial de emisiones con estado de cobro -->
                  <v-col cols="12" md="5">
                    <p class="text-caption font-weight-medium mb-2">Historial de facturación y cobro</p>

                    <div v-if="item.documentos_facturacion?.length || item.documentos_repartidos?.length">
                      <div
                        v-for="doc in item.documentos_facturacion"
                        :key="doc.id"
                        class="mb-3 pa-3 rounded"
                        style="border: 1px solid rgba(var(--v-border-color), var(--v-border-opacity))"
                      >
                        <!-- Cabecera del doc -->
                        <div class="d-flex align-center justify-space-between mb-2">
                          <div class="d-flex align-center gap-1">
                            <v-icon size="14" :color="doc.estado === 'emitido' ? 'success' : doc.estado === 'anulado' ? 'error' : 'warning'">
                              {{ doc.estado === 'emitido' ? 'mdi-check-circle' : doc.estado === 'anulado' ? 'mdi-cancel' : 'mdi-clock-outline' }}
                            </v-icon>
                            <span class="text-body-2 font-weight-medium text-capitalize"
                                  :class="doc.estado === 'anulado' ? 'text-decoration-line-through text-disabled' : ''">{{ doc.tipo }}</span>
                            <span class="text-caption text-medium-emphasis">({{ doc.porcentaje }}%)</span>
                            <v-chip v-if="doc.estado === 'anulado'" size="x-small" color="error" variant="tonal" class="ml-1">Anulado</v-chip>
                          </div>
                          <div class="d-flex align-center">
                            <v-btn
                              v-if="doc.url_pdf_bsale"
                              icon size="x-small" variant="text" color="info"
                              :href="`/boleta/${doc.id}/pdf`" target="_blank"
                            >
                              <v-icon size="14">mdi-file-pdf-box</v-icon>
                            </v-btn>
                            <v-btn
                              v-if="doc.estado === 'emitido'"
                              size="x-small" variant="text" color="secondary" class="text-none"
                              title="Esta factura cubre más de una cotización: reparte su monto entre ellas"
                              @click.stop="abrirRepartirDocEmitido(doc, item)"
                            >
                              <v-icon size="12" start>mdi-call-split</v-icon>
                              Repartir
                            </v-btn>
                            <v-btn
                              v-if="doc.estado === 'emitido'"
                              size="x-small" variant="text" color="error" class="text-none"
                              @click.stop="anularDocumento(doc, item)"
                            >
                              Anular
                            </v-btn>
                          </div>
                        </div>

                        <!-- Monto y N° doc -->
                        <div class="text-caption text-medium-emphasis mb-2">
                          <span class="font-weight-medium text-body-2"
                                :class="doc.estado === 'anulado' ? 'text-decoration-line-through text-disabled' : ''">{{ clp(doc.monto) }}</span>
                          <span v-if="doc.numero_documento_bsale" class="ml-2">· Doc #{{ doc.numero_documento_bsale }}</span>
                          <span v-if="doc.fecha_emision" class="ml-2">· {{ doc.fecha_emision }}</span>
                        </div>

                        <!-- Estado de cobro (solo docs emitidos) -->
                        <template v-if="doc.estado === 'emitido'">
                          <!-- Boletas: el cobro se gestiona en el módulo Boletas (resumen mensual por forma de pago) -->
                          <div v-if="esBoleta(doc)" class="d-flex align-center gap-2 mt-1">
                            <v-chip size="x-small" color="info" variant="tonal">
                              <v-icon size="12" start>mdi-receipt-text-outline</v-icon>
                              Boleta — cobro por resumen mensual
                            </v-chip>
                            <v-btn size="x-small" variant="text" color="info" to="/boletas" @click.stop>
                              Ir a módulo Boletas
                            </v-btn>
                          </div>
                          <!-- Facturas / anticipos: se concilian aquí contra los movimientos bancarios -->
                          <template v-else>
                            <div class="d-flex justify-space-between text-caption mb-1">
                              <span class="text-success">Cobrado: {{ clp(doc.monto_cobrado || 0) }}</span>
                              <span :class="(doc.pendiente || 0) > 0 ? 'text-warning' : 'text-success'">
                                {{ (doc.pendiente || 0) > 0 ? `Por cobrar: ${clp(doc.pendiente)}` : '✓ Cobrado' }}
                              </span>
                            </div>
                            <v-progress-linear
                              :model-value="doc.monto > 0 ? ((doc.monto_cobrado || 0) / doc.monto) * 100 : 0"
                              color="success"
                              bg-color="warning"
                              height="4"
                              rounded
                              class="mb-2"
                            />
                            <v-btn
                              size="x-small"
                              variant="tonal"
                              color="success"
                              @click.stop="abrirConciliarCobro(doc, item)"
                            >
                              <v-icon size="12" start>mdi-link-variant</v-icon>
                              Conciliar cobro
                            </v-btn>
                          </template>
                        </template>
                        <v-chip v-else-if="doc.estado === 'pendiente'" size="x-small" color="warning" variant="tonal">Pendiente de emisión</v-chip>
                        <div v-else-if="doc.estado === 'anulado'" class="text-caption text-disabled">Anulado en Bsale (no cuenta como facturado)</div>
                      </div>

                      <!-- Documentos repartidos: 1 factura ↔ varias cotizaciones -->
                      <div
                        v-for="doc in item.documentos_repartidos"
                        :key="'r' + doc.id"
                        class="mb-3 pa-3 rounded"
                        style="border: 1px dashed rgba(var(--v-border-color), var(--v-border-opacity))"
                      >
                        <div class="d-flex align-center justify-space-between mb-1">
                          <div class="d-flex align-center gap-1">
                            <v-icon size="14" color="info">mdi-call-split</v-icon>
                            <span class="text-body-2 font-weight-medium text-capitalize">{{ doc.tipo }}</span>
                            <v-chip size="x-small" color="info" variant="tonal" class="ml-1">repartida</v-chip>
                          </div>
                          <v-btn size="x-small" variant="text" color="error" class="text-none" @click.stop="desrepartirDoc(doc, item)">Deshacer</v-btn>
                        </div>
                        <div class="text-caption text-medium-emphasis">
                          <span class="font-weight-medium text-body-2">{{ clp(doc.monto) }}</span> de esta cotización
                          <span class="ml-1">· factura total {{ clp(doc.doc_monto) }}</span>
                          <span v-if="doc.numero_documento_bsale" class="ml-1">· Doc #{{ doc.numero_documento_bsale }}</span>
                          <span v-if="doc.fecha_emision" class="ml-1">· {{ doc.fecha_emision }}</span>
                        </div>
                        <div v-if="!esBoleta(doc)" class="text-caption mt-1 text-success">Cobrado (parte): {{ clp(doc.monto_cobrado || 0) }}</div>
                        <div v-else class="text-caption text-info mt-1">Boleta — cobro por resumen mensual</div>
                      </div>

                      <!-- Vincular / repartir doc Bsale -->
                      <div class="mt-2 d-flex justify-end gap-2">
                        <v-btn size="x-small" color="secondary" variant="tonal" @click.stop="abrirRepartir(item)">
                          <v-icon size="12" start>mdi-call-split</v-icon>
                          Repartir factura entre proyectos
                        </v-btn>
                        <v-btn size="x-small" color="info" variant="tonal" @click.stop="abrirDialogVincular(item)">
                          <v-icon size="12" start>mdi-link-variant-plus</v-icon>
                          Vincular doc Bsale
                        </v-btn>
                      </div>

                      <!-- Totales globales cobro -->
                      <div class="mt-2 pa-3 rounded border">
                        <!-- Boletas: el cobro no se cuadra aquí sino en el módulo Boletas -->
                        <template v-if="soloBoletas(item)">
                          <div class="d-flex justify-space-between align-center text-caption">
                            <span>Facturado (boleta): {{ clp(item.total_emitido || 0) }}</span>
                            <v-btn size="x-small" variant="text" color="info" to="/boletas" @click.stop>
                              Cobro en módulo Boletas →
                            </v-btn>
                          </div>
                        </template>
                        <template v-else>
                          <div class="d-flex justify-space-between text-caption mb-1">
                            <span>Facturado: {{ clp(item.total_emitido || 0) }}</span>
                            <span>Cobrado: {{ clp(item.total_cobrado || 0) }}</span>
                          </div>
                          <v-progress-linear
                            :model-value="(item.total_emitido || 0) > 0 ? ((item.total_cobrado || 0) / item.total_emitido) * 100 : 0"
                            color="success"
                            bg-color="warning"
                            rounded height="6"
                          />
                          <div v-if="(item.saldo_por_cobrar || 0) > 0" class="text-caption text-warning text-end mt-1">
                            Por cobrar: {{ clp(item.saldo_por_cobrar) }}
                          </div>
                          <div v-else-if="(item.total_cobrado || 0) > 0" class="text-caption text-success text-end mt-1">
                            ✓ Completamente cobrada
                          </div>
                        </template>
                      </div>
                    </div>

                    <div v-else class="text-center pa-4">
                      <v-icon size="32" color="grey" class="mb-1">mdi-receipt-text-outline</v-icon>
                      <p class="text-caption text-medium-emphasis">Sin documentos emitidos aún</p>
                      <div class="d-flex gap-2 justify-center mt-2 flex-wrap">
                        <v-btn size="small" color="success" variant="tonal" @click.stop="abrirModalBsale(item)">
                          Emitir primer documento
                        </v-btn>
                        <v-btn size="small" color="info" variant="tonal" @click.stop="abrirDialogVincular(item)">
                          <v-icon size="14" start>mdi-link-variant-plus</v-icon>
                          Vincular doc Bsale
                        </v-btn>
                        <v-btn size="small" color="secondary" variant="tonal" @click.stop="abrirRepartir(item)">
                          <v-icon size="14" start>mdi-call-split</v-icon>
                          Repartir factura entre proyectos
                        </v-btn>
                      </div>
                    </div>
                  </v-col>
                </v-row>
              </div>
            </td>
          </tr>
        </template>

        <!-- Footer -->
        <template #bottom>
          <div class="d-flex justify-space-between align-center px-4 py-2 text-caption text-medium-emphasis">
            <span>{{ cotizacionesFiltradas.length }} de {{ cotizacionesAprobadas.length }} cotizaciones</span>
          </div>
        </template>
      </v-data-table>
    </v-card>

    <!-- Modal Bsale -->
    <ModalBsale
      v-model="mostrarModalBsale"
      :cotizacion="cotizacionSeleccionada"
      @documento-generado="onDocumentoGenerado"
    />

    <!-- Modal detalle -->
    <v-dialog v-model="mostrarModalDetalle" max-width="1200px">
      <DetalleCotizacion
        v-if="mostrarModalDetalle"
        :cotizacion="cotizacionSeleccionada"
        @cerrar="mostrarModalDetalle = false"
      />
    </v-dialog>

    <!-- ── Modal Conciliar Cobro ────────────────────────────────────────────── -->
    <v-dialog v-model="dialogConciliarCobro" max-width="1100" scrollable>
      <v-card v-if="docConciliando">
        <v-card-title class="d-flex align-center pa-4 pb-2">
          <span>Conciliar Cobro</span>
          <v-chip size="x-small" color="info" variant="tonal" class="ml-2 text-capitalize">{{ docConciliando.tipo }}</v-chip>
          <v-chip size="x-small" color="success" variant="tonal" class="ml-1">{{ clp(docConciliando.monto) }}</v-chip>
          <v-spacer />
          <v-btn icon variant="text" @click="dialogConciliarCobro = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>

        <v-card-text class="pa-0">
          <v-row no-gutters style="min-height: 440px">

            <!-- Izquierda: ingresos bancarios disponibles -->
            <v-col cols="12" md="8" class="border-e">
              <div class="pa-4">
                <p class="text-subtitle-2 font-weight-bold mb-3 text-primary">Ingresos bancarios (Créditos disponibles)</p>

                <!-- Ya asignados -->
                <div v-if="cobrosAsignados.length" class="mb-4">
                  <p class="text-caption text-medium-emphasis mb-2">Asignados a esta factura:</p>
                  <v-table density="compact">
                    <tbody>
                      <tr v-for="a in cobrosAsignados" :key="a.pivot_id">
                        <td class="text-caption">{{ fmtFecha(a.fecha_contable) }}</td>
                        <td class="text-caption" style="max-width:240px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">{{ a.descripcion }}</td>
                        <td class="text-end text-caption font-weight-bold text-success">{{ clp(a.monto_asignado) }}</td>
                        <td>
                          <v-btn size="x-small" icon variant="text" color="error"
                            :loading="loadingDesasignarCobro[a.pivot_id]"
                            @click="desasignarCobro(a.pivot_id)">
                            <v-icon size="14">mdi-close</v-icon>
                          </v-btn>
                        </td>
                      </tr>
                    </tbody>
                  </v-table>
                  <v-divider class="my-3" />
                </div>

                <!-- Buscador -->
                <v-text-field
                  v-model="buscarMovCobro"
                  placeholder="Buscar por descripción del ingreso..."
                  density="compact"
                  variant="outlined"
                  prepend-inner-icon="mdi-magnify"
                  hide-details
                  class="mb-3"
                  clearable
                  @update:modelValue="cargarMovDisponibles"
                />

                <!-- Lista -->
                <div v-if="loadingMovDisp" class="text-center py-6">
                  <v-progress-circular indeterminate size="28" />
                </div>
                <div v-else style="overflow-x: auto">
                  <v-table density="compact">
                    <thead>
                      <tr>
                        <th>Saldo disponible</th>
                        <th>Monto total</th>
                        <th>Fecha</th>
                        <th>Descripción</th>
                        <th></th>
                      </tr>
                    </thead>
                    <tbody>
                      <tr v-for="mov in movDisponibles" :key="mov.id">
                        <td class="font-weight-bold text-success">{{ clp(mov.saldo_por_asignar) }}</td>
                        <td>{{ clp(mov.monto) }}</td>
                        <td class="text-caption">{{ fmtFecha(mov.fecha_contable) }}</td>
                        <td class="text-caption" style="max-width:200px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                          {{ mov.descripcion }}
                          <span v-if="mov.glosa" class="text-medium-emphasis d-block">{{ mov.glosa }}</span>
                        </td>
                        <td>
                          <v-btn size="x-small" color="success" variant="tonal"
                            :loading="loadingAsignarCobro[mov.id]"
                            :disabled="saldoPorCobrar <= 0"
                            @click="asignarCobro(mov)">
                            Seleccionar
                          </v-btn>
                        </td>
                      </tr>
                      <tr v-if="!movDisponibles.length">
                        <td colspan="5" class="text-center text-caption text-medium-emphasis py-4">
                          Sin ingresos bancarios disponibles
                        </td>
                      </tr>
                    </tbody>
                  </v-table>
                </div>
              </div>
            </v-col>

            <!-- Derecha: resumen doc -->
            <v-col cols="12" md="4">
              <div class="pa-4">
                <p class="text-subtitle-2 font-weight-bold mb-3 text-primary">Resumen</p>
                <v-card variant="outlined" class="pa-4">
                  <p class="font-weight-bold mb-0">{{ cotizConciliando?.cliente?.razon_social || `${cotizConciliando?.cliente?.first_name || ''} ${cotizConciliando?.cliente?.last_name || ''}`.trim() }}</p>
                  <p class="text-caption text-medium-emphasis mb-3">Cot. #{{ cotizConciliando?.id }}</p>
                  <v-divider class="mb-3" />
                  <div class="d-flex justify-space-between">
                    <span class="text-body-2">Total factura</span>
                    <span class="font-weight-bold">{{ clp(docConciliando.monto) }}</span>
                  </div>
                  <div class="d-flex justify-space-between mt-1">
                    <span class="text-body-2 text-success">Cobrado</span>
                    <span class="text-success">{{ clp(docConciliando.monto - saldoPorCobrar) }}</span>
                  </div>
                  <v-divider class="my-2" />
                  <div class="d-flex justify-space-between">
                    <span class="text-body-2 font-weight-bold" :class="saldoPorCobrar > 0 ? 'text-warning' : 'text-success'">Por cobrar</span>
                    <span class="font-weight-bold text-h6" :class="saldoPorCobrar > 0 ? 'text-warning' : 'text-success'">
                      {{ clp(saldoPorCobrar) }}
                    </span>
                  </div>
                  <v-progress-linear
                    :model-value="docConciliando.monto > 0 ? ((docConciliando.monto - saldoPorCobrar) / docConciliando.monto) * 100 : 0"
                    color="success" bg-color="warning" height="8" rounded class="mt-3"
                  />
                  <v-chip v-if="saldoPorCobrar <= 0" color="success" variant="tonal" class="mt-3 w-100" style="justify-content:center">
                    <v-icon start size="14">mdi-check-circle</v-icon> Cobrada completamente
                  </v-chip>
                </v-card>
              </div>
            </v-col>
          </v-row>
        </v-card-text>
      </v-card>
    </v-dialog>

    <!-- ── Modal Vincular Doc Bsale Huérfano ──────────────────────────────── -->
    <v-dialog v-model="dialogVincular" max-width="820" scrollable>
      <v-card v-if="cotizVinculando">
        <v-card-title class="d-flex align-center pa-4 pb-2">
          <v-icon start color="info">mdi-link-variant-plus</v-icon>
          Vincular documento Bsale
          <v-spacer />
          <v-btn icon variant="text" @click="dialogVincular = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-subtitle class="px-4 pb-3">
          Cot. #{{ cotizVinculando.id }} ·
          <span class="text-medium-emphasis">
            {{ cotizVinculando.cliente?.razon_social || `${cotizVinculando.cliente?.first_name || ''} ${cotizVinculando.cliente?.last_name || ''}`.trim() }}
          </span>
          · Total: <span class="font-weight-bold">{{ clp(Math.round((cotizVinculando.total || 0) * 1.19)) }}</span>
        </v-card-subtitle>
        <v-divider />

        <v-card-text class="pa-4">
          <p class="text-body-2 text-medium-emphasis mb-4">
            Documentos emitidos directamente en Bsale (sin cotización asignada). Al vincular, el porcentaje se calculará automáticamente respecto al total de la cotización.
          </p>

          <div class="d-flex flex-wrap align-center mb-4" style="gap:8px">
            <v-text-field
              v-model="buscarHuerfano"
              placeholder="Buscar por N° doc, tipo, N° comprobante..."
              density="compact"
              variant="outlined"
              prepend-inner-icon="mdi-magnify"
              hide-details
              clearable
              style="flex:1;min-width:220px"
              @update:modelValue="cargarHuerfanos"
            />
            <v-text-field v-model="huerfanoDesde" type="date" label="Desde" density="compact"
              variant="outlined" hide-details style="max-width:160px" clearable
              @update:modelValue="cargarHuerfanos" />
            <v-text-field v-model="huerfanoHasta" type="date" label="Hasta" density="compact"
              variant="outlined" hide-details style="max-width:160px" clearable
              @update:modelValue="cargarHuerfanos" />
          </div>

          <div v-if="loadingHuerfanos" class="text-center py-8">
            <v-progress-circular indeterminate size="32" color="info" />
          </div>

          <v-table v-else density="compact">
            <thead>
              <tr>
                <th>Cliente</th>
                <th>RUT</th>
                <th>Tipo</th>
                <th>Pago</th>
                <th>N° Bsale</th>
                <th class="cursor-pointer user-select-none" @click="ordenarHuerfanos('monto')">
                  Monto <v-icon size="12">{{ iconoOrden('monto') }}</v-icon>
                </th>
                <th>% sobre cot.</th>
                <th class="cursor-pointer user-select-none" @click="ordenarHuerfanos('fecha_emision')">
                  Fecha <v-icon size="12">{{ iconoOrden('fecha_emision') }}</v-icon>
                </th>
                <th></th>
              </tr>
            </thead>
            <tbody>
              <tr v-for="doc in huerfanosOrdenados" :key="doc.id">
                <td class="text-caption" style="max-width:180px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
                  {{ doc.cliente_nombre_local || doc.bsale_cliente_nombre || '-' }}
                </td>
                <td class="text-caption text-medium-emphasis">{{ doc.bsale_cliente_rut || '-' }}</td>
                <td>
                  <v-chip size="x-small" variant="tonal" color="info" class="text-capitalize">{{ doc.tipo }}</v-chip>
                </td>
                <td>
                  <v-chip v-if="formaPagoLabel(doc)" size="x-small" variant="tonal" color="secondary">{{ formaPagoLabel(doc) }}</v-chip>
                  <span v-else class="text-caption text-disabled">-</span>
                </td>
                <td class="text-caption">{{ doc.numero_documento_bsale || '-' }}</td>
                <td class="text-caption font-weight-bold text-success">{{ clp(doc.monto) }}</td>
                <td class="text-caption text-medium-emphasis">
                  {{ cotizVinculando.total > 0 ? Math.round((doc.monto / (cotizVinculando.total * 1.19)) * 100) + '%' : '-' }}
                </td>
                <td class="text-caption">{{ fmtFecha(doc.fecha_emision) }}</td>
                <td>
                  <v-btn
                    size="x-small"
                    color="info"
                    variant="tonal"
                    :loading="loadingVincular[doc.id]"
                    @click="vincularDoc(doc)"
                  >
                    <v-icon size="12" start>mdi-link</v-icon>
                    Vincular
                  </v-btn>
                </td>
              </tr>
              <tr v-if="!huerfanos.length">
                <td colspan="9" class="text-center text-caption text-medium-emphasis py-8">
                  <v-icon size="32" color="grey" class="d-block mx-auto mb-2">mdi-receipt-text-check-outline</v-icon>
                  No hay documentos Bsale sin cotización asignada
                </td>
              </tr>
            </tbody>
          </v-table>
        </v-card-text>
      </v-card>
    </v-dialog>

    <!-- ── Repartir 1 factura entre varias cotizaciones ─────────────────── -->
    <v-dialog v-model="dialogRepartir" max-width="820" scrollable>
      <v-card>
        <v-card-title class="d-flex align-center pa-4 pb-2">
          <v-icon start color="secondary">mdi-call-split</v-icon>
          Repartir factura entre proyectos
          <v-spacer />
          <v-btn icon variant="text" @click="dialogRepartir = false"><v-icon>mdi-close</v-icon></v-btn>
        </v-card-title>
        <v-card-subtitle class="px-4 pb-2 text-wrap">
          Una sola factura (emitida en Bsale) que cubre varias cotizaciones. Elige la factura y reparte su monto entre los proyectos.
        </v-card-subtitle>
        <v-divider />

        <v-card-text class="pa-4">
          <!-- Paso 1: elegir la factura -->
          <p class="text-overline text-medium-emphasis mb-1">1. Factura (documento Bsale sin cotización)</p>
          <div v-if="repartirDoc" class="d-flex align-center gap-2 mb-3 pa-2 rounded" style="border:1px solid rgba(var(--v-border-color),var(--v-border-opacity))">
            <v-icon color="success" size="16">mdi-check-circle</v-icon>
            <span class="text-body-2 font-weight-medium text-capitalize">{{ repartirDoc.tipo }}</span>
            <span class="text-caption">· Doc #{{ repartirDoc.numero_documento_bsale }} · {{ fmtFecha(repartirDoc.fecha_emision) }}</span>
            <span class="text-body-2 font-weight-bold text-success ml-auto">{{ clp(repartirDoc.monto) }}</span>
            <v-btn size="x-small" variant="text" @click="repartirDoc = null">Cambiar</v-btn>
          </div>
          <template v-else>
            <div class="d-flex flex-wrap align-center mb-2" style="gap:8px">
              <v-text-field v-model="repartirBuscarDoc" placeholder="Buscar factura por N° doc / cliente / RUT..."
                density="compact" variant="outlined" hide-details clearable prepend-inner-icon="mdi-magnify"
                style="flex:1;min-width:220px" @update:modelValue="cargarRepartirDocs" />
              <v-text-field v-model="repartirDesde" type="date" label="Desde" density="compact" variant="outlined" hide-details style="max-width:150px" clearable @update:modelValue="cargarRepartirDocs" />
              <v-text-field v-model="repartirHasta" type="date" label="Hasta" density="compact" variant="outlined" hide-details style="max-width:150px" clearable @update:modelValue="cargarRepartirDocs" />
            </div>
            <div style="max-height:200px;overflow-y:auto">
              <v-table density="compact">
                <tbody>
                  <tr v-for="d in repartirDocs" :key="d.id" class="cursor-pointer" @click="seleccionarDocReparto(d)">
                    <td class="text-caption">{{ d.cliente_nombre_local || d.bsale_cliente_nombre || 'Consumidor Final' }}</td>
                    <td><v-chip size="x-small" variant="tonal" color="info" class="text-capitalize">{{ d.tipo }}</v-chip></td>
                    <td class="text-caption">#{{ d.numero_documento_bsale }}</td>
                    <td class="text-caption">{{ fmtFecha(d.fecha_emision) }}</td>
                    <td class="text-right text-caption font-weight-bold text-success">{{ clp(d.monto) }}</td>
                  </tr>
                  <tr v-if="!repartirDocs.length"><td colspan="5" class="text-center text-caption text-medium-emphasis py-4">Sin documentos sin asignar</td></tr>
                </tbody>
              </v-table>
            </div>
          </template>

          <!-- Paso 2: proyectos y montos -->
          <p class="text-overline text-medium-emphasis mb-1 mt-3">2. Proyectos y montos</p>
          <v-autocomplete
            :items="cotizacionesParaRepartir" item-title="titulo" item-value="id" return-object
            placeholder="Agregar otra cotización..." density="compact" variant="outlined" hide-details
            class="mb-2" @update:modelValue="agregarCotReparto" :model-value="null" />
          <v-table density="compact">
            <thead>
              <tr><th>Proyecto</th><th class="text-right">Total (bruto)</th><th class="text-right" style="width:150px">Monto asignado</th><th style="width:36px"></th></tr>
            </thead>
            <tbody>
              <tr v-for="(r, idx) in repartirCots" :key="r.cotizacion.id">
                <td class="text-caption">#{{ r.cotizacion.id }} · {{ nombreCliente(r.cotizacion) }}</td>
                <td class="text-right text-caption text-medium-emphasis">{{ clp(Math.round((r.cotizacion.total || 0) * 1.19)) }}</td>
                <td class="text-right">
                  <v-text-field v-model.number="r.monto" type="number" min="0" density="compact" variant="outlined" hide-details prefix="$" style="max-width:150px" />
                </td>
                <td>
                  <v-btn icon size="x-small" variant="text" color="error" @click="quitarCotReparto(idx)"><v-icon size="14">mdi-close</v-icon></v-btn>
                </td>
              </tr>
            </tbody>
          </v-table>

          <div class="d-flex justify-space-between align-center mt-3 pa-2 rounded" :class="repartoOk ? 'bg-success-lighten-5' : 'bg-warning-lighten-5'">
            <span class="text-caption">
              Asignado: <strong>{{ clp(sumaReparto) }}</strong>
              <span v-if="repartirDoc"> / factura {{ clp(repartirDoc.monto) }}</span>
              <span v-if="repartirDoc && Math.abs(sumaReparto - repartirDoc.monto) > 1" class="text-warning ml-1">
                ({{ sumaReparto > repartirDoc.monto ? 'excede' : 'falta' }} {{ clp(Math.abs(sumaReparto - repartirDoc.monto)) }})
              </span>
            </span>
            <v-btn size="small" variant="text" color="secondary" :disabled="!repartirDoc" @click="repartirProporcional">Repartir proporcional</v-btn>
          </div>

          <v-alert v-if="errorRepartir" color="error" variant="tonal" density="compact" class="mt-3 text-caption">{{ errorRepartir }}</v-alert>
        </v-card-text>
        <v-divider />
        <v-card-actions class="pa-3">
          <v-spacer />
          <v-btn variant="text" @click="dialogRepartir = false">Cancelar</v-btn>
          <v-btn color="secondary" :loading="savingRepartir" :disabled="!repartirDoc || repartirCots.length < 1 || sumaReparto <= 0" @click="confirmarReparto">
            Repartir entre {{ repartirCots.length }} proyecto(s)
          </v-btn>
        </v-card-actions>
      </v-card>
    </v-dialog>

    <!-- Snackbar -->
    <v-snackbar v-model="snack.show" :color="snack.color" location="top right" :timeout="4000">
      {{ snack.text }}
      <template #actions>
        <v-btn variant="text" @click="snack.show = false">Cerrar</v-btn>
      </template>
    </v-snackbar>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import api from '@/axiosInstance'
import ModalBsale from '@/components/facturacion/ModalBsale.vue'
import DetalleCotizacion from '@/components/DetalleCotizacion.vue'

// ── Estado ───────────────────────────────────────────────────────────
const loading               = ref(false)
const cotizacionesAprobadas = ref([])
const mostrarModalBsale     = ref(false)
const mostrarModalDetalle   = ref(false)
const cotizacionSeleccionada = ref(null)
const itemsPorPagina        = ref(15)
const snack = ref({ show: false, text: '', color: 'success' })

const filtros = ref({ busqueda: '', estado: null, cliente: null })

// ── Conciliar cobro ──────────────────────────────────────────────────
const dialogConciliarCobro   = ref(false)
const docConciliando         = ref(null)
const cotizConciliando       = ref(null)
const cobrosAsignados        = ref([])
const movDisponibles         = ref([])
const saldoPorCobrar         = ref(0)
const buscarMovCobro         = ref('')
const loadingMovDisp         = ref(false)
const loadingAsignarCobro    = ref({})
const loadingDesasignarCobro = ref({})

// ── Vincular doc Bsale huérfano ───────────────────────────────────────
const dialogVincular   = ref(false)
const cotizVinculando  = ref(null)
const huerfanos        = ref([])
const buscarHuerfano   = ref('')
const huerfanoDesde    = ref('')
const huerfanoHasta    = ref('')
const loadingHuerfanos = ref(false)
const loadingVincular  = ref({})
const ordenHuerfano    = ref({ campo: 'fecha_emision', dir: 'desc' })

const huerfanosOrdenados = computed(() => {
  const { campo, dir } = ordenHuerfano.value
  const mult = dir === 'asc' ? 1 : -1
  return [...huerfanos.value].sort((a, b) => {
    let va = a[campo], vb = b[campo]
    if (campo === 'monto') { va = Number(va) || 0; vb = Number(vb) || 0 }
    else { va = String(va || ''); vb = String(vb || '') }
    return va < vb ? -1 * mult : va > vb ? 1 * mult : 0
  })
})
function ordenarHuerfanos(campo) {
  const o = ordenHuerfano.value
  if (o.campo === campo) o.dir = o.dir === 'asc' ? 'desc' : 'asc'
  else { o.campo = campo; o.dir = 'desc' }
}
function iconoOrden(campo) {
  if (ordenHuerfano.value.campo !== campo) return 'mdi-unfold-more-horizontal'
  return ordenHuerfano.value.dir === 'asc' ? 'mdi-menu-up' : 'mdi-menu-down'
}
// Forma de pago legible (misma lógica que el backend de Operaciones)
function formaPagoLabel(doc) {
  const fp = (doc.forma_pago || '').toLowerCase()
  if (fp.includes('credito')) return 'Tarjeta crédito'
  if (fp.includes('debito'))  return 'Tarjeta débito'
  if (fp.includes('tarjeta')) return 'Tarjeta'
  if (fp.includes('transfer')) return 'Transferencia'
  if (fp.includes('efectivo')) return 'Efectivo'
  if (fp.includes('cheque'))   return 'Cheque'
  if (doc.nro_comprobante_transbank) return 'Tarjeta'
  return fp ? fp.charAt(0).toUpperCase() + fp.slice(1) : ''
}

// ── Headers ──────────────────────────────────────────────────────────
const headers = [
  { title: '#',               key: 'id',                 sortable: true,  width: '80px' },
  { title: 'Cliente',         key: 'cliente',            sortable: false },
  { title: 'Total Neto',      key: 'total',              sortable: true },
  { title: 'Estado',          key: 'estado_facturacion', sortable: true },
  { title: 'Fecha',           key: 'fecha',              sortable: true },
  { title: 'Facturado/Cobrado', key: 'cobrado',          sortable: false, width: '130px' },
  { title: 'Acciones',        key: 'acciones',           sortable: false, width: '130px' },
]

const estadosFacturacion = [
  { title: 'Por facturar', value: 'aprobada' },
  { title: 'Facturada',    value: 'facturada' },
  { title: 'Cobrada',      value: 'pagada' },
]

// ── Computed ─────────────────────────────────────────────────────────
const clientesUnicos = computed(() => {
  const seen = new Set()
  return cotizacionesAprobadas.value
    .map(c => c.cliente)
    .filter(c => c && !seen.has(c.id) && seen.add(c.id))
})

const cotizacionesFiltradas = computed(() => {
  let list = cotizacionesAprobadas.value
  if (filtros.value.busqueda) {
    const q = filtros.value.busqueda.toLowerCase()
    list = list.filter(c =>
      String(c.id).includes(q) ||
      c.cliente?.razon_social?.toLowerCase().includes(q) ||
      c.cliente?.first_name?.toLowerCase().includes(q) ||
      c.cliente?.last_name?.toLowerCase().includes(q) ||
      c.cliente?.identification?.toLowerCase().includes(q)
    )
  }
  if (filtros.value.estado)  list = list.filter(c => c.estado_facturacion === filtros.value.estado)
  if (filtros.value.cliente) list = list.filter(c => c.cliente?.id === filtros.value.cliente)
  return list
})

const statsPorFacturar = computed(() => stats('aprobada'))
const statsFacturadas  = computed(() => stats('facturada'))
const statsPagadas     = computed(() => stats('pagada'))
// cotizaciones.total está en NETO; el módulo de facturación trabaja en BRUTO
// (documentos, cobros y Bsale van con IVA), así que mostramos ×1.19.
const totalCartera     = computed(() => Math.round(cotizacionesFiltradas.value.reduce((s, c) => s + Number(c.total), 0) * 1.19))

function stats(estado) {
  const list = cotizacionesAprobadas.value.filter(c => c.estado_facturacion === estado)
  return { count: list.length, monto: Math.round(list.reduce((s, c) => s + Number(c.total), 0) * 1.19) }
}

// ── Helpers de cobro por cotización ─────────────────────────────────
function totalEmitido(item) {
  // El backend ya suma documentos propios + porción repartida (1 factura ↔ N cot.)
  if (item.total_emitido != null) return Number(item.total_emitido)
  return item.documentos_facturacion?.filter(d => d.estado === 'emitido').reduce((s, d) => s + Number(d.monto), 0) || 0
}
function totalCobrado(item) {
  if (item.total_cobrado != null) return Number(item.total_cobrado)
  return item.documentos_facturacion?.filter(d => d.estado === 'emitido').reduce((s, d) => s + Number(d.monto_cobrado || 0), 0) || 0
}
function pctEmitido(item) {
  // total en NETO; los documentos emitidos (monto) están en BRUTO → comparar en bruto
  const totalBruto = Number(item.total) * 1.19
  return totalBruto > 0 ? Math.min(100, Math.round((totalEmitido(item) / totalBruto) * 100)) : 0
}
function pctCobrado(item) {
  const emitido = totalEmitido(item)
  return emitido > 0 ? Math.round((totalCobrado(item) / emitido) * 100) : 0
}
// ¿Se puede emitir un documento? El estado pasa a 'pagada' apenas TODO lo emitido está cobrado,
// aunque solo se haya facturado una parte (ej. 50% facturado y cobrado): en ese caso igual
// queda saldo por facturar. Si el proceso se cerró a mano (boletas, ya conciliado) no se ofrece.
// Se tolera hasta $1.000 de diferencia por redondeos de IVA.
function puedeEmitir(item) {
  if (item.estado_facturacion !== 'pagada') return true
  if (item.facturacion_cerrada) return false
  const saldoPorFacturar = Number(item.total) * 1.19 - totalEmitido(item)
  return saldoPorFacturar > 1000
}

// ── Carga ────────────────────────────────────────────────────────────
async function cargarCotizaciones() {
  loading.value = true
  try {
    const { data } = await api.get('/api/cotizaciones/aprobadas')
    cotizacionesAprobadas.value = data.cotizaciones || []
  } catch (e) {
    mostrarSnack('Error al cargar cotizaciones', 'error')
  } finally {
    loading.value = false
  }
}

// ── Acciones ─────────────────────────────────────────────────────────
function abrirModalBsale(item) {
  cotizacionSeleccionada.value = item
  mostrarModalBsale.value = true
}

async function verDetalleCompleto(item) {
  try {
    const { data } = await api.get(`/api/cotizaciones/${item.id}`)
    cotizacionSeleccionada.value = data
  } catch {
    cotizacionSeleccionada.value = item
  }
  mostrarModalDetalle.value = true
}

async function eliminarCotizacion(item) {
  if (!confirm(`¿Eliminar cotización #${item.id}?`)) return
  try {
    await api.delete(`/api/cotizaciones/${item.id}`)
    cotizacionesAprobadas.value = cotizacionesAprobadas.value.filter(c => c.id !== item.id)
    mostrarSnack('Cotización eliminada')
  } catch {
    mostrarSnack('Error al eliminar', 'error')
  }
}

async function onDocumentoGenerado() {
  mostrarSnack('Documento generado correctamente')
  await cargarCotizaciones()
}

async function anularDocumento(doc, item) {
  if (!confirm(
    `¿Anular el documento ${doc.tipo} (${doc.porcentaje}%) de $${Number(doc.monto).toLocaleString('es-CL')}?\n\n` +
    `Úsalo si anulaste esta factura en Bsale (nota de crédito). Dejará de contar como facturado. ` +
    `Si re-emitiste otra factura en Bsale, luego vincúlala con "Vincular doc Bsale".`,
  )) return
  try {
    await api.patch(`/api/documentos-facturacion/${doc.id}/anular`)
    mostrarSnack('Documento anulado')
    await cargarCotizaciones()
  } catch (e) {
    mostrarSnack(e.response?.data?.message || 'Error al anular el documento', 'error')
  }
}

function limpiarFiltros() {
  filtros.value = { busqueda: '', estado: null, cliente: null }
}

// ── Conciliar cobro ──────────────────────────────────────────────────
function abrirConciliarCobro(doc, cot) {
  docConciliando.value    = doc
  cotizConciliando.value  = cot
  buscarMovCobro.value    = ''
  cobrosAsignados.value   = []
  movDisponibles.value    = []
  saldoPorCobrar.value    = 0
  dialogConciliarCobro.value = true
  cargarEstadoCobro()
}

async function cargarEstadoCobro() {
  if (!docConciliando.value) return
  try {
    const { data } = await api.get(`/api/ventas/${docConciliando.value.id}/movimientos`)
    cobrosAsignados.value = data.asignados
    saldoPorCobrar.value  = data.saldo_por_cobrar
  } catch (e) { console.error(e) }
  await cargarMovDisponibles()
}

async function cargarMovDisponibles() {
  if (!docConciliando.value) return
  loadingMovDisp.value = true
  try {
    const { data } = await api.get(`/api/ventas/${docConciliando.value.id}/movimientos-disponibles`, {
      params: { buscar: buscarMovCobro.value || undefined }
    })
    movDisponibles.value = data.data ?? data
  } catch (e) { console.error(e) }
  finally { loadingMovDisp.value = false }
}

async function asignarCobro(mov) {
  loadingAsignarCobro.value[mov.id] = true
  try {
    const monto = Math.min(mov.saldo_por_asignar, saldoPorCobrar.value)
    await api.post(`/api/ventas/${docConciliando.value.id}/movimientos`, {
      movimiento_id: mov.id,
      monto,
    })
    await cargarEstadoCobro()
    await cargarCotizaciones()
  } catch (e) {
    console.error(e)
  } finally {
    loadingAsignarCobro.value[mov.id] = false
  }
}

async function desasignarCobro(pivotId) {
  loadingDesasignarCobro.value[pivotId] = true
  try {
    await api.delete(`/api/ventas/${docConciliando.value.id}/movimientos/${pivotId}`)
    await cargarEstadoCobro()
    await cargarCotizaciones()
  } catch (e) {
    console.error(e)
  } finally {
    loadingDesasignarCobro.value[pivotId] = false
  }
}

// ── Vincular doc Bsale huérfano ──────────────────────────────────────
async function abrirDialogVincular(item) {
  cotizVinculando.value = item
  // Sin prellenar búsqueda: las boletas a "Consumidor Final" no tienen cliente y el
  // filtro por nombre/RUT las escondería. Se buscan por fecha / monto / N° doc.
  buscarHuerfano.value  = ''
  huerfanoDesde.value   = ''
  huerfanoHasta.value   = ''
  huerfanos.value       = []
  dialogVincular.value  = true
  await cargarHuerfanos()
}

// ── Cerrar / reabrir el proceso completo (facturado + conciliado con banco) ──
async function cerrarFacturacion(item, cerrada) {
  if (cerrada && !confirm(`¿Cerrar el proceso de "${item.cliente?.nombre || item.cliente?.razon_social || 'este cliente'}"?\nUsa esto cuando el pago ya esté conciliado con el banco (o en el módulo Boletas).`)) return
  try {
    await api.post(`/api/cotizaciones/${item.id}/cerrar-facturacion`, { cerrada })
    mostrarSnack(cerrada ? 'Proceso cerrado' : 'Proceso reabierto')
    await cargarCotizaciones()
  } catch (e) {
    mostrarSnack(e.response?.data?.message || 'No se pudo actualizar', 'error')
  }
}

async function cargarHuerfanos() {
  loadingHuerfanos.value = true
  try {
    const { data } = await api.get('/api/documentos-facturacion/huerfanos', {
      params: {
        buscar: buscarHuerfano.value || undefined,
        desde:  huerfanoDesde.value || undefined,
        hasta:  huerfanoHasta.value || undefined,
      },
    })
    huerfanos.value = data
  } catch (e) {
    console.error(e)
  } finally {
    loadingHuerfanos.value = false
  }
}

async function vincularDoc(doc) {
  loadingVincular.value[doc.id] = true
  try {
    await api.patch(`/api/documentos-facturacion/${doc.id}/vincular`, {
      cotizacion_id: cotizVinculando.value.id,
    })
    dialogVincular.value = false
    mostrarSnack(`Documento ${doc.numero_documento_bsale ? '#' + doc.numero_documento_bsale : ''} vinculado correctamente`)
    await cargarCotizaciones()
  } catch (e) {
    const msg = e.response?.data?.message || 'Error al vincular documento'
    mostrarSnack(msg, 'error')
  } finally {
    loadingVincular.value[doc.id] = false
  }
}

// ── Repartir 1 factura entre varias cotizaciones ──────────────────────
const dialogRepartir    = ref(false)
const repartirDoc       = ref(null)
const repartirBuscarDoc = ref('')
const repartirDesde     = ref('')
const repartirHasta     = ref('')
const repartirDocs      = ref([])
const repartirCots      = ref([])   // [{ cotizacion, monto }]
const savingRepartir    = ref(false)
const errorRepartir     = ref(null)

const sumaReparto = computed(() => repartirCots.value.reduce((s, r) => s + (Number(r.monto) || 0), 0))
const repartoOk = computed(() => repartirDoc.value && Math.abs(sumaReparto.value - Number(repartirDoc.value.monto)) <= 1)
const nombreCliente = (c) => c?.cliente?.razon_social
  || `${c?.cliente?.first_name || ''} ${c?.cliente?.last_name || ''}`.trim()
  || `Cot #${c?.id}`
// Cotizaciones disponibles para agregar (no las ya incluidas)
const cotizacionesParaRepartir = computed(() => {
  const usados = new Set(repartirCots.value.map(r => r.cotizacion.id))
  return cotizacionesAprobadas.value
    .filter(c => !usados.has(c.id))
    .map(c => ({ ...c, titulo: `#${c.id} · ${nombreCliente(c)} · ${clp(Math.round((c.total || 0) * 1.19))}` }))
})

function abrirRepartir(item) {
  repartirDoc.value       = null
  repartirBuscarDoc.value = ''
  repartirDesde.value     = ''
  repartirHasta.value     = ''
  repartirDocs.value      = []
  repartirCots.value      = [{ cotizacion: item, monto: 0 }]
  errorRepartir.value     = null
  dialogRepartir.value    = true
  cargarRepartirDocs()
}
async function cargarRepartirDocs() {
  try {
    const { data } = await api.get('/api/documentos-facturacion/huerfanos', {
      params: { buscar: repartirBuscarDoc.value || undefined, desde: repartirDesde.value || undefined, hasta: repartirHasta.value || undefined },
    })
    repartirDocs.value = data
  } catch (e) { console.error(e) }
}
function seleccionarDocReparto(d) {
  repartirDoc.value = d
  repartirProporcional()
}
function agregarCotReparto(cot) {
  if (!cot) return
  if (!repartirCots.value.some(r => r.cotizacion.id === cot.id)) {
    repartirCots.value.push({ cotizacion: cot, monto: 0 })
    repartirProporcional()
  }
}
// Repartir una factura que YA está emitida y pegada a esta cotización (ej. 1 factura por 2 cotizaciones):
// arranca con la factura elegida y esta cotización; se agregan las demás y se reparte el monto.
function abrirRepartirDocEmitido(doc, item) {
  repartirDoc.value       = { ...doc, monto: Number(doc.monto) }
  repartirBuscarDoc.value = ''
  repartirDesde.value     = ''
  repartirHasta.value     = ''
  repartirDocs.value      = []
  repartirCots.value      = [{ cotizacion: item, monto: Number(doc.monto) }]
  errorRepartir.value     = null
  dialogRepartir.value    = true
}
function quitarCotReparto(idx) {
  repartirCots.value.splice(idx, 1)
  repartirProporcional()
}
// Reparte el monto de la factura proporcional al total (bruto) de cada cotización
function repartirProporcional() {
  if (!repartirDoc.value || !repartirCots.value.length) return
  const total = Number(repartirDoc.value.monto)
  const brutos = repartirCots.value.map(r => Math.round((r.cotizacion.total || 0) * 1.19))
  const sumaBrutos = brutos.reduce((s, b) => s + b, 0)
  let acumulado = 0
  repartirCots.value.forEach((r, i) => {
    if (i === repartirCots.value.length - 1) {
      r.monto = Math.max(0, total - acumulado)   // el último absorbe el redondeo
    } else {
      const parte = sumaBrutos > 0 ? Math.round(total * (brutos[i] / sumaBrutos)) : Math.round(total / repartirCots.value.length)
      r.monto = parte
      acumulado += parte
    }
  })
}
async function confirmarReparto() {
  errorRepartir.value = null
  savingRepartir.value = true
  try {
    await api.post(`/api/documentos-facturacion/${repartirDoc.value.id}/repartir`, {
      asignaciones: repartirCots.value
        .filter(r => Number(r.monto) > 0)
        .map(r => ({ cotizacion_id: r.cotizacion.id, monto: Number(r.monto) })),
    })
    dialogRepartir.value = false
    mostrarSnack('Factura repartida entre los proyectos')
    await cargarCotizaciones()
  } catch (e) {
    errorRepartir.value = e.response?.data?.message || 'No se pudo repartir la factura'
  } finally {
    savingRepartir.value = false
  }
}
async function desrepartirDoc(doc, item) {
  if (!confirm('¿Deshacer el reparto de esta factura? Volverá a quedar sin asignar.')) return
  try {
    await api.delete(`/api/documentos-facturacion/${doc.id}/repartir`)
    mostrarSnack('Reparto deshecho')
    await cargarCotizaciones()
  } catch (e) {
    mostrarSnack(e.response?.data?.message || 'No se pudo deshacer', 'error')
  }
}

// ── Helpers ──────────────────────────────────────────────────────────
const clp = (n) => new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 }).format(Number(n) || 0)

// ── Historial de modificaciones (cambios de oferta / ajustes de precio) ──
const difModificacion = m => Math.round((Number(m.total_nuevo) || 0) - (Number(m.total_anterior) || 0))
const fechaModificacion = m => (m.created_at ? new Date(m.created_at).toLocaleDateString('es-CL') : '')

const fmtFecha = (f) => f ? new Date(f).toLocaleDateString('es-CL') : '-'
const colorEstado = (e) => ({ aprobada: 'warning', facturada: 'info', pagada: 'success' }[e] || 'grey')
const textoEstado = (e) => ({ aprobada: 'Por facturar', facturada: 'Facturada', pagada: 'Cobrada' }[e] || e)

// Boleta electrónica (tipo_documento_bsale_id = 1): su cobro se gestiona en el módulo Boletas
const esBoleta = (doc) => Number(doc?.tipo_documento_bsale_id) === 1

// Cotización cuyos documentos emitidos son todos boletas → el cobro no se cuadra aquí
function soloBoletas(item) {
  const emitidos = [
    ...(item.documentos_facturacion?.filter(d => d.estado === 'emitido') || []),
    ...(item.documentos_repartidos || []),
  ]
  return emitidos.length > 0 && emitidos.every(esBoleta)
}
// ¿Tiene algo facturado (documento propio emitido o porción de una factura repartida)?
function tieneFacturado(item) {
  return item.documentos_facturacion?.some(d => d.estado === 'emitido') || (item.documentos_repartidos?.length > 0)
}

function mostrarSnack(text, color = 'success') {
  snack.value = { show: true, text, color }
}

const route = useRoute()
const router = useRouter()

onMounted(async () => {
  await cargarCotizaciones()
  // "Aprobar y cobrar" (desde Winperfil): abre directo la emisión de esa cotización
  const idEmitir = Number(route.query.emitir)
  if (idEmitir) {
    const item = cotizacionesAprobadas.value.find(c => c.id === idEmitir)
    if (item) abrirModalBsale(item)
    else mostrarSnack('No encontré la cotización para emitir: ábrela desde la lista.', 'warning')
    router.replace({ query: {} })
  }
})
</script>

<style scoped>
.expanded-row-content {
  border-top: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  border-bottom: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
}
</style>
