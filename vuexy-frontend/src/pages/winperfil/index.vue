<template>
  <div>
    <!-- Header -->
    <VRow class="mb-4" align="center">
      <VCol>
        <div class="d-flex align-center gap-3">
          <VAvatar color="deep-purple" variant="tonal" size="44" rounded>
            <VIcon size="22">mdi-window-maximize</VIcon>
          </VAvatar>
          <div>
            <h4 class="text-h5 font-weight-bold">Winperfil</h4>
            <p class="text-body-2 text-medium-emphasis mb-0">
              Sincronización de presupuestos y pedidos desde Winperfil ERP
            </p>
          </div>
        </div>
      </VCol>
      <VCol cols="auto">
        <div class="d-flex gap-2">
          <VBtn
            variant="tonal"
            :color="conexion.ok === true ? 'success' : conexion.ok === false ? 'error' : 'default'"
            :loading="testandoConexion"
            prepend-icon="mdi-connection"
            size="small"
            @click="testConexion"
          >
            {{ conexion.ok === true ? 'Conectado' : conexion.ok === false ? 'Sin conexión' : 'Probar conexión' }}
          </VBtn>
          <VBtn
            color="deep-purple"
            prepend-icon="mdi-sync"
            :loading="syncTodoLoading"
            :disabled="conexion.ok === false"
            @click="syncTodo"
          >
            Sincronizar Todo
          </VBtn>
        </div>
      </VCol>
    </VRow>

    <!-- Alerta de estado de conexión -->
    <VAlert
      v-if="conexion.mensaje"
      :color="conexion.ok ? 'success' : 'warning'"
      variant="tonal"
      density="compact"
      closable
      class="mb-4"
      @click:close="conexion.mensaje = ''"
    >
      <VIcon size="16" class="mr-1">{{ conexion.ok ? 'mdi-check-circle' : 'mdi-alert' }}</VIcon>
      {{ conexion.mensaje }}
      <span v-if="!conexion.ok" class="text-caption d-block mt-1">
        Asegúrate de que Winperfil esté corriendo en <code>localhost:2024</code> y de estar usando la app localmente.
      </span>
    </VAlert>

    <!-- Resultado del último sync -->
    <VAlert
      v-if="syncResult"
      color="info"
      variant="tonal"
      density="compact"
      closable
      class="mb-4"
      @click:close="syncResult = null"
    >
      <div class="font-weight-medium mb-1">Resultado de la sincronización</div>
      <div v-if="syncResult.clientes" class="text-caption">
        <strong>Clientes:</strong>
        creados {{ syncResult.clientes.creados ?? 0 }},
        actualizados {{ syncResult.clientes.actualizados ?? 0 }},
        omitidos {{ syncResult.clientes.omitidos ?? 0 }}
        <span v-if="syncResult.clientes.error" class="text-error"> — {{ syncResult.clientes.error }}</span>
      </div>
      <div v-if="syncResult.presupuestos" class="text-caption">
        <strong>Presupuestos:</strong>
        total {{ syncResult.presupuestos.total ?? 0 }},
        creados {{ syncResult.presupuestos.creados ?? 0 }},
        actualizados {{ syncResult.presupuestos.actualizados ?? 0 }}
        <span v-if="syncResult.presupuestos.errores?.length" class="text-warning">
          — {{ syncResult.presupuestos.errores.length }} con error
        </span>
        <span v-if="syncResult.presupuestos.error" class="text-error"> — {{ syncResult.presupuestos.error }}</span>
      </div>
      <div v-if="syncResult.pedidos" class="text-caption">
        <strong>Pedidos:</strong>
        total {{ syncResult.pedidos.total ?? 0 }},
        creados {{ syncResult.pedidos.creados ?? 0 }},
        actualizados {{ syncResult.pedidos.actualizados ?? 0 }}
      </div>
    </VAlert>

    <!-- Configuración de sincronización -->
    <VCard class="mb-4">
      <VCardText>
        <VRow dense align="center">
          <VCol cols="12" sm="3" md="2">
            <VTextField
              v-model="filtros.desde"
              label="Desde"
              type="date"
              density="compact"
              variant="outlined"
              hide-details
            />
          </VCol>
          <VCol cols="12" sm="3" md="2">
            <VTextField
              v-model="filtros.hasta"
              label="Hasta"
              type="date"
              density="compact"
              variant="outlined"
              hide-details
            />
          </VCol>
          <VCol cols="12" sm="2" md="1">
            <VSelect
              v-model="filtros.serie"
              :items="['A', 'B', 'C']"
              label="Serie"
              density="compact"
              variant="outlined"
              hide-details
            />
          </VCol>
          <VCol cols="12" sm="3" md="2">
            <VTextField
              v-model="filtroCliente"
              label="Cliente"
              placeholder="Nombre o RUT"
              density="compact"
              variant="outlined"
              hide-details
              clearable
              prepend-inner-icon="mdi-magnify"
            />
          </VCol>
          <VCol cols="12" sm="3" md="2">
            <VSelect
              v-model="filtroEstado"
              :items="estadosDisponibles"
              label="Estado"
              density="compact"
              variant="outlined"
              hide-details
              clearable
            />
          </VCol>
          <VCol cols="auto">
            <VBtn variant="tonal" size="small" prepend-icon="mdi-eye" @click="cargarPresupuestos">
              Previsualizar
            </VBtn>
          </VCol>
          <VCol cols="auto">
            <VBtn
              color="deep-purple"
              variant="tonal"
              size="small"
              prepend-icon="mdi-download"
              :loading="syncPresupLoading"
              @click="syncPresupuestos"
            >
              Sincronizar Presupuestos
            </VBtn>
          </VCol>
          <VCol cols="auto">
            <VBtn
              color="indigo"
              variant="tonal"
              size="small"
              prepend-icon="mdi-factory"
              :loading="syncPedidosLoading"
              @click="syncPedidos"
            >
              Sincronizar Pedidos
            </VBtn>
          </VCol>
          <VCol cols="auto">
            <VBtn
              color="teal"
              variant="tonal"
              size="small"
              prepend-icon="mdi-account-sync"
              :loading="syncClientesLoading"
              @click="syncClientes"
            >
              Sync Clientes
            </VBtn>
          </VCol>
        </VRow>
      </VCardText>
    </VCard>

    <!-- Tabs: Presupuestos Winperfil | Cotizaciones Sincronizadas -->
    <VTabs v-model="tab" class="mb-4">
      <VTab value="preview">
        <VIcon size="16" class="mr-1">mdi-magnify</VIcon>
        Winperfil Live ({{ presupuestosWin.length }})
      </VTab>
      <VTab value="pendientes">
        <VIcon start size="16">mdi-clipboard-alert-outline</VIcon>
        Pendientes técnicos ({{ pendientes.length }})
      </VTab>
      <VTab value="sync">
        <VIcon size="16" class="mr-1">mdi-database-check</VIcon>
        Sincronizados ({{ cotizSyncCount }})
      </VTab>
    </VTabs>

    <VWindow v-model="tab">
      <!-- TAB 1: Presupuestos raw de Winperfil -->
      <VWindowItem value="preview">
        <VCard>
          <VDataTable
            :headers="headersWin"
            :items="presupuestosFiltrados"
            :loading="loadingWin"
            density="compact"
            class="text-no-wrap"
            :items-per-page="50"
          >
            <!-- Número -->
            <template #item.PRESUPUESTO_NUMERO="{ item }">
              <span class="font-weight-bold font-monospace">
                {{ item.PRESUPUESTO_SERIE }}-{{ item.NUMFACTURA ?? item.PRESUPUESTO_NUMERO }}
              </span>
            </template>

            <!-- Fecha -->
            <template #item.FECHAFACTURA="{ item }">
              {{ formatFecha(item.FECHAFACTURA) }}
            </template>

            <!-- Cliente -->
            <template #item.NOMBRECLIENTE="{ item }">
              <div>
                <span>{{ item.NOMBRECLIENTE }}</span>
                <span v-if="item.CIFCLIENTE" class="text-caption text-medium-emphasis d-block">
                  {{ item.CIFCLIENTE }}
                </span>
              </div>
            </template>

            <!-- Base / Total -->
            <template #item.BASE="{ item }">
              <span class="font-weight-bold">{{ clp(calcTotal(item)) }}</span>
              <span class="text-caption text-medium-emphasis d-block">
                Base: {{ clp(item.BASE) }}
              </span>
            </template>

            <!-- Estado ACEPTADO -->
            <template #item.ACEPTADO="{ item }">
              <VChip :color="colorAceptado(item.ACEPTADO)" size="x-small" variant="tonal">
                {{ labelAceptado(item.ACEPTADO) }}
              </VChip>
            </template>

            <!-- Detalles -->
            <template #item.detalles="{ item }">
              <VChip
                v-if="item.DETALLES?.length"
                size="x-small"
                color="default"
                variant="tonal"
              >
                {{ item.DETALLES.length }} líneas
              </VChip>
              <span v-else class="text-caption text-disabled">—</span>
            </template>

            <!-- Sync status -->
            <template #item._synced="{ item }">
              <VChip v-if="item._synced" size="x-small" color="success" variant="tonal">
                <VIcon start size="10">mdi-check</VIcon>Sync
              </VChip>
              <VChip v-else size="x-small" color="warning" variant="tonal">
                Pendiente
              </VChip>
            </template>

            <!-- Acciones -->
            <template #item.actions="{ item }">
              <div class="d-flex align-center justify-end ga-1">
                <VBtn
                  v-if="item._hermanas?.length"
                  size="x-small"
                  color="warning"
                  variant="tonal"
                  prepend-icon="mdi-swap-horizontal"
                  :disabled="syncingId !== null"
                  @click="abrirCambiarOferta(item)"
                >
                  Cambiar oferta
                </VBtn>
                <VBtn
                  size="x-small"
                  :color="item._synced ? 'success' : 'deep-purple'"
                  variant="tonal"
                  :loading="syncingId === (item.NUMFACTURA ?? item.PRESUPUESTO_NUMERO)"
                  @click="syncUno(item)"
                >
                  {{ item._synced ? 'Re-sync' : 'Importar' }}
                </VBtn>
              </div>
            </template>

            <template #no-data>
              <div class="text-center py-8 text-medium-emphasis">
                <VIcon size="40" class="mb-2">mdi-window-maximize</VIcon>
                <p>Haz clic en "Previsualizar" para cargar los presupuestos de Winperfil</p>
              </div>
            </template>
          </VDataTable>
        </VCard>
      </VWindowItem>

      <!-- TAB 2: Cotizaciones ya sincronizadas -->
      <VWindowItem value="pendientes">
        <VCard>
          <VCardText>
            <div class="d-flex align-center justify-space-between mb-3 flex-wrap gap-2">
              <div class="text-body-2 text-medium-emphasis">
                Proyectos aprobados a los que aún les falta algo del lado de Winperfil para fabricar con cantidades exactas.
                <a href="/guia#semaforo" target="_blank" rel="noopener">¿Cómo funciona? Ver guía</a>
              </div>
              <VBtn size="small" variant="tonal" prepend-icon="mdi-refresh" :loading="cargandoPend" @click="cargarPendientes">Actualizar</VBtn>
            </div>
            <VAlert v-if="!pendientes.length && !cargandoPend" type="success" variant="tonal" density="compact">
              Todo al día: ningún proyecto está esperando algo en Winperfil.
            </VAlert>
            <VTable v-else density="comfortable">
              <thead>
                <tr>
                  <th style="width:36px"></th>
                  <th>Cliente</th>
                  <th>Qué falta</th>
                  <th>Desde</th>
                  <th class="text-right">Acción</th>
                </tr>
              </thead>
              <tbody>
                <tr v-for="p in pendientes" :key="p.id">
                  <td><VIcon size="14" :color="p.nivel === 'rojo' ? 'error' : 'warning'">mdi-circle</VIcon></td>
                  <td>
                    <div class="font-weight-medium">{{ p.cliente }}</div>
                    <div class="text-caption text-medium-emphasis">Cot. #{{ p.id }} · WP {{ p.winperfil_numero }} · {{ clp(p.total_bruto) }}</div>
                  </td>
                  <td>
                    {{ p.texto }}
                    <div v-if="p.nivel === 'rojo' && p.ventanas.length" class="text-caption text-medium-emphasis">
                      Vendido: {{ p.ventanas.join(' · ') }}
                    </div>
                    <div v-else-if="p.pedido_proveedor" class="text-caption text-medium-emphasis">Ya hay material pedido</div>
                  </td>
                  <td :class="p.dias >= 2 ? 'text-error font-weight-medium' : ''">{{ p.dias }} d</td>
                  <td class="text-right">
                    <VBtn v-if="p.nivel === 'rojo'" size="x-small" color="primary" variant="tonal" @click="buscarOfertas(p)">
                      Buscar oferta en Winperfil
                    </VBtn>
                    <VBtn v-else size="x-small" color="success" variant="tonal" @click="marcarDefinitiva(p)">
                      Pauta definitiva lista
                    </VBtn>
                  </td>
                </tr>
              </tbody>
            </VTable>
          </VCardText>
        </VCard>
      </VWindowItem>

      <VWindowItem value="sync">
        <VCard>
          <VCardText class="pb-0">
            <VRow dense align="center">
              <VCol cols="auto">
                <VBtn variant="tonal" size="small" prepend-icon="mdi-refresh" @click="cargarSync">
                  Actualizar
                </VBtn>
              </VCol>
              <VCol cols="auto">
                <VBtn
                  color="deep-purple"
                  variant="tonal"
                  size="small"
                  prepend-icon="mdi-update"
                  :loading="resyncLoading"
                  :disabled="cotizSyncCount === 0 || resyncLoading"
                  @click="resyncSincronizados"
                >
                  {{ resyncLoading ? `Re-sync... ${resyncProgreso}` : `Re-sync sin imagen (${cotizSyncCount})` }}
                </VBtn>
              </VCol>
              <!-- Barra de progreso del re-sync -->
              <VCol v-if="resyncLoading && resyncTotal > 0" cols="12" class="pt-1 pb-0">
                <VProgressLinear
                  :model-value="resyncPorcentaje"
                  color="deep-purple"
                  height="6"
                  rounded
                  bg-color="surface-variant"
                />
                <p class="text-caption text-medium-emphasis text-center mt-1 mb-0">
                  Procesando {{ resyncProcesados }}/{{ resyncTotal }} presupuestos...
                </p>
              </VCol>
            </VRow>
          </VCardText>

          <VDataTable
            :headers="headersSync"
            :items="cotizacionesFiltradas"
            :loading="loadingSync"
            density="compact"
            class="text-no-wrap"
            :items-per-page="50"
          >
            <!-- Número Winperfil -->
            <template #item.winperfil_numero="{ item }">
              <span class="font-weight-bold font-monospace">
                {{ item.winperfil_serie }}-{{ item.winperfil_numero }}
              </span>
            </template>

            <!-- Fecha -->
            <template #item.fecha="{ item }">
              {{ item.fecha?.slice(0, 10) }}
            </template>

            <!-- Cliente -->
            <template #item.cliente_nombre="{ item }">
              <div>
                <span>{{ item.cliente_nombre }}</span>
                <span v-if="item.cliente_rut" class="text-caption text-medium-emphasis d-block">
                  {{ item.cliente_rut }}
                </span>
              </div>
            </template>

            <!-- Total -->
            <template #item.total="{ item }">
              <span class="font-weight-bold">{{ clp(item.total) }}</span>
            </template>

            <!-- Estado -->
            <template #item.estado="{ item }">
              <VChip
                size="x-small"
                color="default"
                variant="tonal"
              >
                {{ item.estado ?? '—' }}
              </VChip>
            </template>

            <!-- Pedido -->
            <template #item.pedido_id="{ item }">
              <VChip v-if="item.pedido_id" size="x-small" color="indigo" variant="tonal">
                <VIcon start size="10">mdi-factory</VIcon>{{ item.pedido_estado || 'Pedido' }}
              </VChip>
              <span v-else class="text-caption text-disabled">—</span>
            </template>

            <!-- Sincronizado -->
            <template #item.winperfil_synced_at="{ item }">
              <span class="text-caption text-medium-emphasis">
                {{ item.winperfil_synced_at ? formatSyncDate(item.winperfil_synced_at) : '—' }}
              </span>
            </template>

            <!-- Acciones -->
            <template #item.id="{ item }">
              <VBtn
                size="x-small"
                variant="tonal"
                color="primary"
                :to="{ name: 'cotizaciones', query: { id: item.id } }"
                icon
              >
                <VIcon size="14">mdi-open-in-new</VIcon>
              </VBtn>
            </template>

            <template #no-data>
              <div class="text-center py-8 text-medium-emphasis">
                <VIcon size="40" class="mb-2">mdi-database-off</VIcon>
                <p>No hay cotizaciones sincronizadas desde Winperfil</p>
              </div>
            </template>
          </VDataTable>
        </VCard>
      </VWindowItem>
    </VWindow>

    <!-- ── Modal: ofertas de Winperfil para vincular como oferta técnica ───────── -->
    <VDialog v-model="ofertasDialog.show" max-width="560">
      <VCard v-if="ofertasDialog.item">
        <VCardItem>
          <VCardTitle>Oferta técnica en Winperfil</VCardTitle>
          <VCardSubtitle>{{ ofertasDialog.item.cliente }} · presupuesto {{ ofertasDialog.item.presupuesto }}</VCardSubtitle>
        </VCardItem>
        <VCardText>
          <div v-if="ofertasDialog.loading" class="text-center py-6"><VProgressCircular indeterminate color="primary" /></div>
          <VAlert v-else-if="ofertasDialog.error" type="warning" variant="tonal" density="compact">{{ ofertasDialog.error }}</VAlert>
          <template v-else>
            <p class="text-body-2 mb-3">
              Vendido: <strong>{{ ofertasDialog.item.ventanas.join(' · ') }}</strong>.
              Crea en Winperfil una oferta con solo eso y vincúlala aquí: <strong>se conserva el precio acordado</strong>,
              cambian los materiales y cortes a los exactos.
            </p>
            <VAlert v-if="!ofertasDialog.ofertas.length" type="info" variant="tonal" density="compact">
              Todavía no hay otra oferta de este presupuesto en Winperfil. Créala allá (duplica la oferta y deja solo lo vendido) y vuelve a buscar.
            </VAlert>
            <VList v-else density="compact" lines="two">
              <VListItem v-for="o in ofertasDialog.ofertas" :key="o.numfactura" class="px-0">
                <VListItemTitle>
                  Oferta {{ o.orden }} · N° {{ o.numfactura }}
                  <VChip v-if="o.aceptado === 'T'" size="x-small" color="success" variant="tonal" class="ml-1">Aceptada</VChip>
                </VListItemTitle>
                <VListItemSubtitle>{{ o.lineas }} línea(s) · {{ clp(o.total_bruto) }} con IVA · {{ o.fecha }}</VListItemSubtitle>
                <template #append>
                  <VBtn size="small" color="primary" :loading="ofertasDialog.vinculando === o.numfactura" @click="vincularOferta(o)">Vincular</VBtn>
                </template>
              </VListItem>
            </VList>
          </template>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="ofertasDialog.show = false">Cerrar</VBtn>
          <VBtn variant="text" prepend-icon="mdi-refresh" :disabled="ofertasDialog.loading" @click="buscarOfertas(ofertasDialog.item)">Volver a buscar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <VSnackbar v-model="snackPend.show" :color="snackPend.color" timeout="4000">{{ snackPend.text }}</VSnackbar>

    <!-- ── Modal: cambiar la oferta vigente de una cotización existente ─────── -->
    <VDialog v-model="cambiarOferta.show" max-width="560">
      <VCard v-if="cambiarOferta.item">
        <VCardItem>
          <VCardTitle>Cambiar oferta</VCardTitle>
          <VCardSubtitle>
            {{ cambiarOferta.item.NOMBRECLIENTE }} · presupuesto {{ cambiarOferta.item.PRESUPUESTO_NUMERO }}
          </VCardSubtitle>
        </VCardItem>
        <VCardText>
          <p class="mb-3">
            La oferta <strong>{{ cambiarOferta.item.NUMFACTURA }}</strong>
            (neto {{ clp(cambiarOferta.item.BASE) }}) pasará a ser la vigente de una cotización que ya existe en la app,
            en vez de crear una duplicada.
          </p>
          <VRadioGroup v-model="cambiarOferta.hermanaId" hide-details>
            <VRadio
              v-for="h in cambiarOferta.item._hermanas"
              :key="h.id"
              :value="h.id"
            >
              <template #label>
                Cotización #{{ h.id }} · oferta {{ h.numero }} · neto {{ clp(h.total) }}
                <VChip v-if="h.estado_produccion" size="x-small" class="ml-2" variant="tonal">{{ h.estado_produccion }}</VChip>
              </template>
            </VRadio>
          </VRadioGroup>
          <VTextField
            v-model="cambiarOferta.motivo"
            class="mt-4"
            label="Motivo del cambio (opcional)"
            placeholder="Ej: el cliente agregó una ventana"
            density="compact"
            variant="outlined"
            hide-details
          />
          <VAlert type="info" variant="tonal" density="compact" class="mt-4 text-body-2">
            Se mantienen el estado de producción, el pedido a proveedor, el material y el cliente.
            Las ventanas y el total se actualizan desde Winperfil, y después podrás fijar el total final.
            La oferta anterior no se volverá a importar.
          </VAlert>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="cambiarOferta.show = false">Cancelar</VBtn>
          <VBtn color="warning" :disabled="!cambiarOferta.hermanaId" :loading="syncingId !== null" @click="confirmarCambiarOferta">
            Cambiar oferta
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ── Modal: confirmar datos al importar de Winperfil ──────────────────── -->
    <VDialog v-model="importModal.show" max-width="520" persistent>
      <VCard>
        <VCardItem>
          <VCardTitle>Confirmar cotización importada</VCardTitle>
          <VCardSubtitle>N° {{ importModal.numero }} · {{ importModal.ventanas?.length ? ventanasVendidas.length + ' de ' + importModal.ventanas.length : importModal.n_ventanas }} ventana(s)</VCardSubtitle>
        </VCardItem>
        <VCardText>
          <VRow dense>
            <VCol cols="12" sm="6">
              <VSelect v-model="importModal.estado_cotizacion_id" :items="estadosCotizacion" item-title="nombre" item-value="id"
                       label="Estado" density="compact" variant="outlined" hide-details />
            </VCol>
            <VCol cols="12" sm="6">
              <VSelect v-model="importModal.material" :items="materialesModal" label="Color / Material"
                       density="compact" variant="outlined" hide-details />
            </VCol>
            <VCol cols="12">
              <VTextField v-model="importModal.eett" label="EETT (especificaciones)" density="compact" variant="outlined" hide-details />
            </VCol>
          </VRow>

          <template v-if="importModal.ventanas?.length > 1">
            <VDivider class="my-4" />
            <div class="d-flex align-center justify-space-between mb-1">
              <div class="text-subtitle-2">¿Qué ventanas se vendieron?</div>
              <VBtn size="x-small" variant="text" :disabled="!ventanasExcluidas.length" @click="marcarTodasVendidas">Todas</VBtn>
            </div>
            <div class="text-caption text-medium-emphasis mb-2">
              Desmarca las que el cliente no compró: se quitan de la cotización y el total se recalcula.
              <a href="/guia#venta-parcial" target="_blank" rel="noopener">Ver guía</a>
            </div>
            <div style="max-height:210px; overflow-y:auto">
              <VCheckbox
                v-for="v in importModal.ventanas" :key="v.id"
                v-model="v.vendida" density="compact" hide-details color="primary"
                @update:model-value="recalcularVendido"
              >
                <template #label>
                  <span class="text-body-2">{{ v.descripcion }}</span>
                  <span class="ml-2 text-caption text-medium-emphasis">{{ clp(v.total) }}</span>
                </template>
              </VCheckbox>
            </div>
            <VAlert v-if="ventanasExcluidas.length" type="info" variant="tonal" density="compact" class="mt-2 text-caption">
              Venta parcial: queda anotado que falta crear en Winperfil la oferta con solo lo vendido (para materiales y cortes exactos).
            </VAlert>
          </template>

          <VDivider class="my-4" />
          <div class="text-caption text-medium-emphasis mb-2">
            Editá el total y se <strong>prorratea a las {{ importModal.ventanas?.length ? ventanasVendidas.length : importModal.n_ventanas }} ventanas</strong> para que cuadre.
          </div>
          <VRow dense>
            <VCol cols="6">
              <div class="text-caption text-medium-emphasis mb-1">Total Neto</div>
              <MoneyField :model-value="importModal.neto" variant="outlined" @update:model-value="onNeto" />
            </VCol>
            <VCol cols="6">
              <div class="text-caption text-medium-emphasis mb-1">Total Bruto (c/IVA)</div>
              <MoneyField :model-value="importModal.bruto" variant="outlined" @update:model-value="onBruto" />
            </VCol>
          </VRow>
          <VCheckbox
            v-model="importModal.sin_iva"
            label="Venta sin IVA (el cliente paga el neto, sin ×1,19)"
            density="compact" hide-details class="mt-2"
            @update:model-value="onSinIva"
          />
        </VCardText>
        <VCardActions class="pa-4 pt-0">
          <VBtn variant="text" color="secondary" @click="cerrarImportModal">Dejar como está</VBtn>
          <VSpacer />
          <VBtn variant="tonal" color="primary" :loading="importModal.loading" :disabled="sinVentanas" @click="confirmarImport()">Confirmar</VBtn>
          <VBtn color="success" :loading="importModal.loading" :disabled="sinVentanas" prepend-icon="mdi-cash-register" @click="confirmarImport(true)">
            Aprobar y cobrar
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import axios from '@/axiosInstance'
import MoneyField from '@/components/documentos/MoneyField.vue'
import { asegurarGraficosCotizacion } from '@/composables/useSvgToPng'

const router = useRouter()
const route = useRoute()

// ── Estado de conexión ─────────────────────────────────────────────────────────
const conexion = ref({ ok: null, mensaje: '' })
const testandoConexion = ref(false)

async function testConexion() {
  testandoConexion.value = true
  try {
    const { data } = await axios.get('/api/winperfil/test')
    conexion.value = { ok: true, mensaje: data.mensaje }
  } catch (e) {
    const msg = e.response?.data?.mensaje || e.message || 'Sin respuesta'
    conexion.value = { ok: false, mensaje: msg }
  } finally {
    testandoConexion.value = false
  }
}

// ── Filtros ────────────────────────────────────────────────────────────────────
const hoy = new Date()
const primerDiaMes = `${hoy.getFullYear()}-${String(hoy.getMonth() + 1).padStart(2, '0')}-01`
const ultimoDiaMes = new Date(hoy.getFullYear(), hoy.getMonth() + 1, 0).toISOString().slice(0, 10)

const filtros = ref({
  desde: primerDiaMes,
  hasta: ultimoDiaMes,
  serie: 'A',
})

// Filtros client-side (aplican sobre los datos ya cargados, en ambos tabs)
const filtroCliente = ref('')
const filtroEstado  = ref(null)

// ── Tabs ──────────────────────────────────────────────────────────────────────
const tab = ref(route.query.tab === 'pendientes' ? 'pendientes' : 'preview')

// ── Pendientes técnicos (semáforo 🔴🟡🟢) ───────────────────────────────────────
const pendientes = ref([])
const cargandoPend = ref(false)
const snackPend = ref({ show: false, text: '', color: 'success' })
const ofertasDialog = ref({ show: false, item: null, loading: false, error: '', ofertas: [], vinculando: null })

async function cargarPendientes() {
  cargandoPend.value = true
  try {
    const { data } = await axios.get('/api/winperfil/pendientes')
    pendientes.value = data.items || []
  } catch (e) {
    console.error(e)
  } finally {
    cargandoPend.value = false
  }
}

async function buscarOfertas(p) {
  ofertasDialog.value = { show: true, item: p, loading: true, error: '', ofertas: [], vinculando: null }
  try {
    const { data } = await axios.get(`/api/winperfil/pendientes/${p.id}/ofertas`)
    ofertasDialog.value.ofertas = data.ofertas || []
  } catch (e) {
    ofertasDialog.value.error = e.response?.data?.error || 'No se pudo consultar Winperfil'
  } finally {
    ofertasDialog.value.loading = false
  }
}

// Vincula la oferta técnica (solo lo vendido) conservando el precio acordado
async function vincularOferta(o) {
  const d = ofertasDialog.value
  d.vinculando = o.numfactura
  try {
    await axios.post('/api/winperfil/importar-uno', {
      serie: 'A',
      numero: d.item.presupuesto,
      numfactura: o.numfactura,
      reemplazar_cotizacion_id: d.item.id,
      conservar_precio: 1,
      motivo: 'Oferta técnica de lo vendido (venta parcial)',
    })
    d.show = false
    snackPend.value = { show: true, text: `Oferta ${o.numfactura} vinculada: materiales y cortes ya son los exactos.`, color: 'success' }
    await Promise.all([cargarPendientes(), cargarSync()])
  } catch (e) {
    d.error = e.response?.data?.error || e.response?.data?.message || 'No se pudo vincular la oferta'
  } finally {
    d.vinculando = null
  }
}

async function marcarDefinitiva(p) {
  if (!confirm(`¿La pauta definitiva de ${p.cliente} ya está lista en Winperfil?`)) return
  try {
    await axios.patch('/api/winperfil/estado-tecnico', { cotizacion_id: p.id, estado: 'definitiva' })
    snackPend.value = { show: true, text: 'Marcado como definitivo.', color: 'success' }
    await cargarPendientes()
  } catch (e) {
    snackPend.value = { show: true, text: e.response?.data?.message || 'No se pudo actualizar', color: 'error' }
  }
}

// ── Tab 1: Presupuestos Winperfil (live) ──────────────────────────────────────
const loadingWin       = ref(false)
const presupuestosWin  = ref([])
const syncingId        = ref(null)

// ── Modal de confirmación al importar de Winperfil ──────────────────────────
const estadosCotizacion = [
  { id: 1, nombre: 'Evaluación' }, { id: 2, nombre: 'Aprobada' }, { id: 3, nombre: 'Rechazada' },
  { id: 4, nombre: 'Anulada' }, { id: 5, nombre: 'Enviada' }, { id: 6, nombre: 'Facturada' },
  { id: 7, nombre: 'En Producción' }, { id: 8, nombre: 'Entregada' },
]
const materialesModal = ['PVC', 'Aluminio', 'Otros']
const importModal = ref({ show: false, loading: false, id: null, numero: null, estado_cotizacion_id: 1, material: 'PVC', eett: '', neto: 0, bruto: 0, sin_iva: false, n_ventanas: 0, ventanas: [] })

// Venta parcial: ventanas marcadas como vendidas / no vendidas
const ventanasVendidas  = computed(() => (importModal.value.ventanas || []).filter(v => v.vendida))
const ventanasExcluidas = computed(() => (importModal.value.ventanas || []).filter(v => !v.vendida))
const sinVentanas = computed(() => (importModal.value.ventanas?.length || 0) > 0 && ventanasVendidas.value.length === 0)

// El total pasa a ser la suma de lo vendido (sigue siendo editable)
function recalcularVendido() {
  const neto = Math.round(ventanasVendidas.value.reduce((s, v) => s + Number(v.total || 0), 0))
  importModal.value.neto = neto
  importModal.value.bruto = Math.round(neto * factorIvaModal())
}
function marcarTodasVendidas() {
  importModal.value.ventanas.forEach(v => { v.vendida = true })
  recalcularVendido()
}

// Venta pactada sin IVA: bruto = neto (lo que paga el cliente)
function factorIvaModal() { return importModal.value.sin_iva ? 1 : 1.19 }
function onNeto(v)  { importModal.value.neto  = Number(v) || 0; importModal.value.bruto = Math.round(importModal.value.neto * factorIvaModal()) }
function onBruto(v) { importModal.value.bruto = Number(v) || 0; importModal.value.neto  = Math.round(importModal.value.bruto / factorIvaModal()) }
function onSinIva() { importModal.value.bruto = Math.round(importModal.value.neto * factorIvaModal()) }
function cerrarImportModal() { importModal.value.show = false }

// aprobarYCobrar: deja la cotización Aprobada y abre directo la emisión de la boleta/factura
async function confirmarImport(aprobarYCobrar = false) {
  const m = importModal.value
  m.loading = true
  try {
    const idAprobada = estadosCotizacion.find(e => e.nombre === 'Aprobada')?.id
    await axios.post(`/api/cotizaciones/${m.id}/confirmar-import-winperfil`, {
      estado_cotizacion_id: (aprobarYCobrar && idAprobada) ? idAprobada : (m.estado_cotizacion_id || undefined),
      ventanas_excluidas: ventanasExcluidas.value.length ? ventanasExcluidas.value.map(v => v.id) : undefined,
      material: m.material || undefined,
      eett:     m.eett || undefined,
      total:    m.neto || undefined,
      tipo:     'neto',
      sin_iva:  !!m.sin_iva,
    })
    // Pre-renderizar y guardar los PNG de las ventanas para que el PDF muestre
    // las imágenes aunque nadie abra antes la vista de la cotización.
    await asegurarGraficosCotizacion(axios, m.id)
    m.show = false
    await cargarSync()
    if (aprobarYCobrar) router.push({ path: '/facturacion', query: { emitir: m.id } })
  } catch (e) {
    conexion.value = { ok: false, mensaje: e.response?.data?.message || 'No se pudo confirmar la importación' }
  } finally {
    m.loading = false
  }
}

const headersWin = [
  { title: 'Nº',         key: 'PRESUPUESTO_NUMERO', sortable: true  },
  { title: 'Fecha',      key: 'FECHAFACTURA',        sortable: true  },
  { title: 'Cliente',    key: 'NOMBRECLIENTE',       sortable: false },
  { title: 'Total',      key: 'BASE',                align: 'end', sortable: true },
  { title: 'Estado',     key: 'ACEPTADO',            align: 'center', sortable: true },
  { title: 'Detalles',   key: 'detalles',            align: 'center', sortable: false },
  { title: 'Sync',       key: '_synced',             align: 'center', sortable: false },
  { title: '',           key: 'actions',             sortable: false, width: '100px' },
]

async function cargarPresupuestos() {
  loadingWin.value = true
  try {
    const { data } = await axios.get('/api/winperfil/presupuestos', {
      params: {
        serie:   filtros.value.serie,
        desde:   fechaParaWinperfil(filtros.value.desde),
        hasta:   fechaParaWinperfil(filtros.value.hasta),
        detalle: true,
      },
    })
    presupuestosWin.value = Array.isArray(data) ? data : []
    if (!conexion.value.ok) conexion.value = { ok: true, mensaje: 'Conectado' }
  } catch (e) {
    const msg = e.response?.data?.error || e.message
    conexion.value = { ok: false, mensaje: msg }
    presupuestosWin.value = []
  } finally {
    loadingWin.value = false
  }
}

const cambiarOferta = ref({ show: false, item: null, hermanaId: null, motivo: '' })

function abrirCambiarOferta(item) {
  cambiarOferta.value = { show: true, item, hermanaId: item._hermanas.length === 1 ? item._hermanas[0].id : null, motivo: '' }
}

async function confirmarCambiarOferta() {
  const { item, hermanaId } = cambiarOferta.value
  if (!item || !hermanaId) return
  await syncUno(item, hermanaId, cambiarOferta.value.motivo)
  cambiarOferta.value.show = false
}

async function syncUno(item, reemplazarCotizacionId = null, motivo = '') {
  const id = item.NUMFACTURA ?? item.PRESUPUESTO_NUMERO
  syncingId.value = id
  try {
    // Importa SOLO esta oferta específica:
    //  - numero (PRESUPUESTO_NUMERO): con el que Winperfil devuelve TODAS las ofertas del presupuesto.
    //  - numfactura (NUMFACTURA): identifica cuál de esas ofertas/versiones importar.
    const { data } = await axios.post('/api/winperfil/importar-uno', {
      serie: item.PRESUPUESTO_SERIE || filtros.value.serie,
      numero: item.PRESUPUESTO_NUMERO,
      numfactura: item.NUMFACTURA,
      ...(reemplazarCotizacionId ? { reemplazar_cotizacion_id: reemplazarCotizacionId, motivo: motivo || undefined } : {}),
    })
    // Refrescar estado sync
    await cargarPresupuestos()
    await cargarSync()

    // Abrir modal de confirmación (estado, color/EETT, total prorrateado)
    const c = data?.cotizacion
    if (c?.id) {
      const neto = Math.round(c.total || c.neto_ventanas || 0)
      importModal.value = {
        show: true, loading: false,
        id: c.id,
        numero: item.NUMFACTURA ?? item.PRESUPUESTO_NUMERO,
        estado_cotizacion_id: c.estado_cotizacion_id || 1,
        material: c.material || 'PVC',
        eett: c.eett || '',
        neto,
        bruto: Math.round(neto * 1.19),
        sin_iva: false,
        n_ventanas: c.n_ventanas || 0,
        ventanas: (c.ventanas || []).map(v => ({ ...v, vendida: true })),
      }
    }
  } catch (e) {
    console.error(e)
    conexion.value = { ok: false, mensaje: e.response?.data?.error || 'No se pudo importar el presupuesto' }
  } finally {
    syncingId.value = null
  }
}

// ── Tab 2: Cotizaciones sincronizadas ─────────────────────────────────────────
const loadingSync      = ref(false)
const cotizacionesSync = ref([])
const cotizSyncCount   = computed(() => cotizacionesSync.value.length)

// Estados disponibles para el select (según el tab activo)
const estadosDisponibles = computed(() => {
  if (tab.value === 'preview') {
    return [...new Set(presupuestosWin.value.map(p => labelAceptado(p.ACEPTADO)))].filter(Boolean)
  }
  return [...new Set(cotizacionesSync.value.map(c => c.estado).filter(Boolean))]
})

// Búsqueda tolerante: Winperfil guarda espacios duros/dobles en los nombres (ej. "Jose  Carrasco"),
// así que se normaliza (minúsculas, sin tildes, espacios simples) y se exige que aparezca cada palabra,
// en cualquier orden.
const normalizarTexto = t => String(t ?? '')
  .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
  .toLowerCase().replace(/[\s\u00A0]+/g, ' ').trim()

const coincideCliente = hayTexto => {
  const hay = normalizarTexto(hayTexto)
  return normalizarTexto(filtroCliente.value).split(' ').every(palabra => hay.includes(palabra))
}

// Tablas filtradas client-side por cliente + estado
const presupuestosFiltrados = computed(() =>
  presupuestosWin.value.filter(p => {
    if (filtroCliente.value) {
      if (!coincideCliente(`${p.NOMBRECLIENTE ?? ''} ${p.CIFCLIENTE ?? ''}`)) return false
    }
    if (filtroEstado.value && labelAceptado(p.ACEPTADO) !== filtroEstado.value) return false
    return true
  }),
)

const cotizacionesFiltradas = computed(() =>
  cotizacionesSync.value.filter(c => {
    if (filtroCliente.value) {
      if (!coincideCliente(`${c.cliente_nombre ?? ''} ${c.cliente_rut ?? ''} ${c.observaciones ?? ''}`)) return false
    }
    if (filtroEstado.value && (c.estado ?? '') !== filtroEstado.value) return false
    return true
  }),
)

const headersSync = [
  { title: 'Nº Winperfil',  key: 'winperfil_numero',   sortable: true  },
  { title: 'Fecha',         key: 'fecha',               sortable: true  },
  { title: 'Cliente',       key: 'cliente_nombre',      sortable: false },
  { title: 'Total',         key: 'total',               align: 'end', sortable: true },
  { title: 'Estado',        key: 'estado',              align: 'center', sortable: false },
  { title: 'Pedido',        key: 'pedido_id',           align: 'center', sortable: false },
  { title: 'Últ. sync',     key: 'winperfil_synced_at', sortable: true  },
  { title: '',              key: 'id',                  sortable: false, width: '48px' },
]

async function cargarSync() {
  loadingSync.value = true
  try {
    const { data } = await axios.get('/api/winperfil/cotizaciones', {
      params: {
        serie:  filtros.value.serie,
        desde:  filtros.value.desde,
        hasta:  filtros.value.hasta,
      },
    })
    cotizacionesSync.value = Array.isArray(data) ? data : []
  } catch (e) {
    console.error(e)
  } finally {
    loadingSync.value = false
  }
}

// ── Acciones de sync ──────────────────────────────────────────────────────────
const syncPresupLoading   = ref(false)
const syncPedidosLoading  = ref(false)
const syncClientesLoading = ref(false)
const syncTodoLoading     = ref(false)
const resyncLoading   = ref(false)
const resyncTotal     = ref(0)
const resyncProcesados = ref(0)
const resyncProgreso  = computed(() =>
  resyncTotal.value > 0 ? `${resyncProcesados.value}/${resyncTotal.value}` : ''
)
const resyncPorcentaje = computed(() =>
  resyncTotal.value > 0 ? Math.round((resyncProcesados.value / resyncTotal.value) * 100) : 0
)
const syncResult      = ref(null)

async function syncPresupuestos() {
  syncPresupLoading.value = true
  syncResult.value = null
  try {
    const { data } = await axios.post('/api/winperfil/sync/presupuestos', {
      serie: filtros.value.serie,
      desde: fechaParaWinperfil(filtros.value.desde),
      hasta: fechaParaWinperfil(filtros.value.hasta),
    })
    syncResult.value = { presupuestos: data }
    await cargarPresupuestos()
    await cargarSync()
  } catch (e) {
    syncResult.value = { presupuestos: { error: e.response?.data?.error || e.message } }
  } finally {
    syncPresupLoading.value = false
  }
}

async function syncPedidos() {
  syncPedidosLoading.value = true
  try {
    const { data } = await axios.post('/api/winperfil/sync/pedidos', {
      serie: filtros.value.serie,
      desde: fechaParaWinperfil(filtros.value.desde),
      hasta: fechaParaWinperfil(filtros.value.hasta),
    })
    syncResult.value = { pedidos: data }
    await cargarSync()
  } catch (e) {
    console.error(e)
  } finally {
    syncPedidosLoading.value = false
  }
}

async function syncClientes() {
  syncClientesLoading.value = true
  try {
    const { data } = await axios.post('/api/winperfil/sync/clientes')
    syncResult.value = { clientes: data }
  } catch (e) {
    console.error(e)
  } finally {
    syncClientesLoading.value = false
  }
}

async function resyncSincronizados() {
  resyncLoading.value   = true
  resyncTotal.value     = 0
  resyncProcesados.value = 0
  syncResult.value      = null

  let totalActualizados = 0
  let todosErrores      = []
  let offset            = 0
  const LOTE            = 50

  try {
    // Primera llamada para saber el total pendiente
    let continuar = true
    while (continuar) {
      const { data } = await axios.post('/api/winperfil/sync/resync', {
        serie:       filtros.value.serie,
        solo_sin_svg: true,
        limite:      LOTE,
        offset,
      })

      // Actualizar totales
      if (resyncTotal.value === 0 && data.total > 0) {
        resyncTotal.value = data.total
      }
      resyncProcesados.value += (data.procesados ?? 0)
      totalActualizados      += (data.actualizados ?? 0)
      if (data.errores?.length) todosErrores.push(...data.errores)

      // ¿Hay más?
      if (data.next_offset != null && data.pendientes > 0) {
        offset = data.next_offset
      } else {
        continuar = false
      }
    }

    syncResult.value = {
      presupuestos: {
        ok:          true,
        total:       resyncTotal.value,
        actualizados: totalActualizados,
        errores:     todosErrores,
      },
    }
    await cargarSync()
  } catch (e) {
    syncResult.value = { presupuestos: { error: e.response?.data?.error || e.message } }
  } finally {
    resyncLoading.value = false
  }
}

async function syncTodo() {
  syncTodoLoading.value = true
  syncResult.value = null
  try {
    const { data } = await axios.post('/api/winperfil/sync/todo', {
      serie: filtros.value.serie,
      desde: fechaParaWinperfil(filtros.value.desde),
      hasta: fechaParaWinperfil(filtros.value.hasta),
    })
    syncResult.value = data.resultados
    await cargarPresupuestos()
    await cargarSync()
  } catch (e) {
    const msg = e.response?.data?.error || e.message
    conexion.value = { ok: false, mensaje: 'Error en sync: ' + msg }
  } finally {
    syncTodoLoading.value = false
  }
}

// ── Helpers ───────────────────────────────────────────────────────────────────
// Las fechas del input type="date" ya vienen en yyyy-mm-dd que es lo que espera la API
function fechaParaWinperfil(iso) {
  return iso ?? ''
}

function formatFecha(f) {
  if (!f) return '—'
  // DD/MM/YYYY o DD-MM-YYYY
  if (/^\d{2}[\/\-]\d{2}[\/\-]\d{4}/.test(f)) return f.slice(0, 10).replace(/-/g, '/')
  // YYYY-MM-DD
  if (/^\d{4}-\d{2}-\d{2}/.test(f)) {
    const [y, m, d] = f.slice(0, 10).split('-')
    return `${d}/${m}/${y}`
  }
  return f
}

function formatSyncDate(dt) {
  if (!dt) return '—'
  return new Date(dt).toLocaleDateString('es-CL', { day: '2-digit', month: '2-digit', year: '2-digit', hour: '2-digit', minute: '2-digit' })
}

function calcTotal(item) {
  const base = parseFloat(item.BASE || 0)
  const iva  = parseFloat(item.IVA  || 19)
  return base * (1 + iva / 100)
}

function colorAceptado(v) {
  switch (v?.toUpperCase()) {
    case 'T': return 'success'
    case 'C': return 'info'
    default:  return 'warning' // 'F' o vacío → pendiente de aceptar
  }
}

function labelAceptado(v) {
  switch (v?.toUpperCase()) {
    case 'T': return 'Aceptado'
    case 'C': return 'Facturado'
    default:  return 'Pendiente' // 'F' en Winperfil = no aceptado aún, NO rechazado
  }
}

const clp = n => new Intl.NumberFormat('es-CL', {
  style: 'currency', currency: 'CLP', maximumFractionDigits: 0,
}).format(Number(n) || 0)

// Recargar automáticamente al cambiar filtros de fecha o serie (con debounce
// para no disparar dos llamadas cuando cambian desde+hasta seguidos).
let filtroTimeout = null
watch(
  () => [filtros.value.desde, filtros.value.hasta, filtros.value.serie],
  () => {
    clearTimeout(filtroTimeout)
    filtroTimeout = setTimeout(() => {
      if (tab.value === 'preview') {
        // El tab Live consulta Winperfil directamente; solo si no está caída la conexión
        if (conexion.value.ok !== false) cargarPresupuestos()
      } else {
        cargarSync()
      }
    }, 300)
  },
)

onMounted(async () => {
  cargarPendientes()
  await testConexion()
  if (conexion.value.ok) {
    await Promise.all([cargarPresupuestos(), cargarSync()])
  } else {
    await cargarSync() // Solo carga los que ya están en BD aunque Winperfil no esté disponible
  }
})
</script>
