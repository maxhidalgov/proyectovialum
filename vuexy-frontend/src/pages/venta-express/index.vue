<template>
  <VContainer fluid class="pa-4">
    <div class="d-flex align-center flex-wrap gap-3 mb-4">
      <VIcon icon="mdi-flash" size="30" color="warning" />
      <div class="flex-grow-1">
        <h1 class="text-h5 font-weight-bold">Venta Express</h1>
        <p class="text-caption text-grey mt-1">Emite una boleta o factura rápida directo a Bsale</p>
      </div>
      <VBtn variant="tonal" color="warning" class="text-none" prepend-icon="mdi-note-text-outline" @click="abrirNotas">
        Notas abiertas
      </VBtn>
      <VBtnToggle
        v-model="tipo"
        mandatory
        color="primary"
        variant="outlined"
        divided
        rounded="lg"
        class="flex-grow-1 flex-md-grow-0"
      >
        <VBtn value="boleta" class="text-none flex-grow-1 flex-md-grow-0 px-md-6">Boleta</VBtn>
        <VBtn value="factura" class="text-none flex-grow-1 flex-md-grow-0 px-md-6">Factura</VBtn>
      </VBtnToggle>
    </div>

    <VRow>
      <!-- ── Columna izquierda: documento ─────────────────────────────── -->
      <VCol cols="12" md="8">
        <VCard>
          <VCardText>
            <!-- Buscador de productos (dropdown inline, anclado al campo) -->
            <div class="prod-search">
              <VTextField
                ref="prodField"
                v-model="prodSearch"
                label="Buscar producto o servicio"
                prepend-inner-icon="mdi-magnify"
                variant="outlined"
                density="compact"
                hide-details
                clearable
                autofocus
                @update:model-value="buscarProductos"
                @keydown.enter="onEnterBuscar"
                @focus="prodFocused = true"
                @blur="onBlurProd"
              />
              <VCard v-if="prodFocused && prodResults.length" class="prod-dropdown" elevation="8">
                <VList density="compact" style="max-height:300px; overflow-y:auto">
                  <VListItem v-for="p in prodResults" :key="p.id" @mousedown.prevent="agregarProducto(p)">
                    <VListItemTitle>
                      {{ p.nombre }}
                      <VChip v-if="p.es_vidrio" size="x-small" color="info" variant="tonal" class="ml-1">por m²</VChip>
                      <VChip
                        v-if="p.es_vidrio && p.proveedor"
                        size="x-small"
                        :color="p.es_propio ? 'success' : 'warning'"
                        variant="tonal"
                        class="ml-1"
                        title="Dato interno: no aparece en el documento"
                      >{{ p.es_propio ? 'PROPIO' : 'PROVEEDOR' }} · {{ p.proveedor }}</VChip>
                      <VChip
                        v-if="p.stock !== null && p.stock !== undefined"
                        size="x-small"
                        :color="p.stock > 0 ? 'success' : 'error'"
                        variant="tonal"
                        class="ml-1"
                      >
                        {{ p.stock > 0 ? p.stock + ' disp.' : 'Sin stock' }}
                      </VChip>
                    </VListItemTitle>
                    <template #append>
                      <span class="text-body-2 font-weight-bold">
                        {{ clp(Math.round(p.precio_venta * 1.19)) }}<span class="text-caption text-medium-emphasis">{{ p.es_vidrio ? '/m² c/IVA' : ' c/IVA' }}</span>
                      </span>
                    </template>
                  </VListItem>
                </VList>
              </VCard>
              <VCard v-else-if="prodFocused && prodSearch && prodSearch.length >= 2" class="prod-dropdown" elevation="8">
                <div class="pa-3 text-caption text-medium-emphasis">Sin resultados</div>
              </VCard>
            </div>

            <div class="d-flex justify-end mt-2">
              <VBtn size="small" variant="text" color="primary" prepend-icon="mdi-plus" @click="agregarManual">
                Agregar ítem manual
              </VBtn>
            </div>

            <!-- Tabla de ítems (solo escritorio) -->
            <div class="d-none d-md-block" style="overflow-x:auto">
            <VTable density="compact" class="mt-2" style="min-width:640px">
              <thead>
                <tr>
                  <th style="width:90px; white-space:nowrap">Cant.</th>
                  <th>Detalle</th>
                  <th class="text-right" style="white-space:nowrap">$/unidad (neto)</th>
                  <th class="text-right" style="white-space:nowrap">% desc.</th>
                  <th class="text-right" style="white-space:nowrap">Subtotal (c/IVA)</th>
                  <th style="width:40px"></th>
                </tr>
              </thead>
              <tbody>
                <tr v-if="!items.length">
                  <td colspan="6" class="text-center py-8">
                    <VIcon size="40" color="disabled">mdi-barcode-scan</VIcon>
                    <div class="text-body-2 text-medium-emphasis mt-2">Escanea o escribe para buscar un producto</div>
                    <div class="text-caption text-disabled">o agrega un ítem manual</div>
                  </td>
                </tr>
                <tr v-for="(it, i) in items" :key="i" :class="{ 'nuevo-row': i === nuevoIdx }">
                  <td>
                    <VTextField v-model.number="it.cantidad" type="number" min="0" density="compact" variant="outlined" hide-details reverse style="width:76px" />
                  </td>
                  <td>
                    <!-- Productos del catálogo (con producto_id) y vidrios: nombre fijo (no se edita
                         para no ensuciar reportes/top de productos). Ítems manuales: editable. -->
                    <VTextField
                      v-if="!it.producto_id && !it.vidrio"
                      v-model="it.nombre"
                      density="compact"
                      variant="plain"
                      hide-details
                      maxlength="250"
                      placeholder="Detalle"
                    />
                    <span v-else class="text-body-2">{{ it.nombre }}</span>
                    <div v-if="it.vidrio && it.proveedor">
                      <VChip
                        size="x-small"
                        :color="it.es_propio ? 'success' : 'warning'"
                        variant="tonal"
                        label
                        title="Dato interno: no aparece en el documento"
                      >{{ it.es_propio ? 'PROPIO' : 'PROVEEDOR' }} · {{ it.proveedor }}</VChip>
                    </div>
                  </td>
                  <td class="text-right">
                    <span class="text-body-2" :class="bajoMargen(it) ? 'text-error font-weight-medium' : ''">{{ clp(it.precio) }}</span>
                    <div v-if="bajoMargen(it)" class="text-caption text-error font-weight-bold">
                      margen {{ Math.round(margenItem(it)) }}% ⚠
                    </div>
                  </td>
                  <td>
                    <VTextField v-model.number="it.descuento" type="number" min="0" max="100" density="compact" variant="outlined" hide-details reverse style="width:80px" />
                  </td>
                  <td>
                    <MoneyField :model-value="subtotalCivaItem(it)" variant="outlined" class="font-weight-medium" style="width:130px"
                                @update:model-value="setSubtotalCiva(it, $event)" />
                  </td>
                  <td>
                    <VBtn icon size="x-small" variant="text" color="error" @click="items.splice(i, 1)">
                      <VIcon size="16">mdi-close</VIcon>
                    </VBtn>
                  </td>
                </tr>
              </tbody>
            </VTable>
            </div>

            <!-- Ítems como tarjetas (solo móvil) -->
            <div class="d-md-none mt-2">
              <div v-if="!items.length" class="text-center py-8">
                <VIcon size="40" color="disabled">mdi-barcode-scan</VIcon>
                <div class="text-body-2 text-medium-emphasis mt-2">Escanea o escribe para buscar</div>
                <div class="text-caption text-disabled">o agrega un ítem manual</div>
              </div>
              <VCard v-for="(it, i) in items" :key="i" variant="tonal" class="mb-3" :class="{ 'nuevo-row': i === nuevoIdx }">
                <VCardText class="pa-3">
                  <div class="d-flex align-start justify-space-between mb-2">
                    <div class="flex-grow-1 pr-2">
                      <VTextField
                        v-if="!it.producto_id && !it.vidrio"
                        v-model="it.nombre"
                        density="compact"
                        variant="outlined"
                        hide-details
                        maxlength="250"
                        placeholder="Detalle"
                      />
                      <span v-else class="text-body-2 font-weight-medium">{{ it.nombre }}</span>
                    </div>
                    <VBtn icon size="x-small" variant="text" color="error" @click="items.splice(i, 1)">
                      <VIcon size="18">mdi-close</VIcon>
                    </VBtn>
                  </div>
                  <VRow dense>
                    <VCol cols="4">
                      <VTextField v-model.number="it.cantidad" type="number" min="0" label="Cant." density="compact" variant="outlined" hide-details />
                    </VCol>
                    <VCol cols="4">
                      <div class="text-caption text-medium-emphasis">$/unidad neto</div>
                      <div class="text-body-2" :class="bajoMargen(it) ? 'text-error font-weight-bold' : ''">{{ clp(it.precio) }}</div>
                    </VCol>
                    <VCol cols="4">
                      <VTextField v-model.number="it.descuento" type="number" min="0" max="100" label="% desc." density="compact" variant="outlined" hide-details />
                    </VCol>
                  </VRow>
                  <div v-if="bajoMargen(it)" class="text-caption mt-1 text-error font-weight-bold">
                    Margen {{ Math.round(margenItem(it)) }}% ⚠ bajo el mínimo
                  </div>
                  <div class="d-flex align-center justify-space-between mt-2">
                    <span class="text-caption text-medium-emphasis">Subtotal (c/IVA)</span>
                    <MoneyField :model-value="subtotalCivaItem(it)" variant="outlined" style="max-width:160px" class="font-weight-bold" @update:model-value="setSubtotalCiva(it, $event)" />
                  </div>
                </VCardText>
              </VCard>
            </div>
          </VCardText>
        </VCard>
      </VCol>

      <!-- ── Columna derecha: cliente, pago, total ────────────────────── -->
      <VCol cols="12" md="4">
        <VCard>
          <VCardText>
            <!-- Cliente -->
            <div class="d-flex align-center justify-space-between mb-1">
              <span class="text-subtitle-2 font-weight-bold">Cliente</span>
              <VChip v-if="tipo !== 'boleta'" size="x-small" color="error" variant="tonal">Obligatorio</VChip>
              <VChip v-else size="x-small" color="grey" variant="tonal">Opcional</VChip>
            </div>

            <div v-if="cliente" class="d-flex align-center justify-space-between pa-2 rounded border mb-2">
              <div>
                <div class="text-body-2 font-weight-medium">{{ cliente.nombre }}</div>
                <div class="text-caption text-medium-emphasis">
                  {{ cliente.identification || 'Sin RUT' }}
                  <span v-if="!cliente.bsale_id" class="text-warning"> · sin Bsale</span>
                </div>
                <VChip v-if="cliente.descuento > 0" size="x-small" color="success" variant="tonal" class="mt-1">
                  Descuento {{ cliente.descuento }}% aplicado
                </VChip>
              </div>
              <VBtn icon size="x-small" variant="text" @click="cliente = null"><VIcon size="16">mdi-close</VIcon></VBtn>
            </div>

            <template v-else>
              <VMenu v-model="cliMenu" :close-on-content-click="false" location="bottom">
                <template #activator="{ props }">
                  <VTextField
                    v-bind="props"
                    v-model="cliSearch"
                    label="Buscar cliente (nombre o RUT)"
                    prepend-inner-icon="mdi-account-search"
                    variant="outlined"
                    density="compact"
                    hide-details
                    clearable
                    @update:model-value="buscarClientes"
                  />
                </template>
                <VList v-if="cliResults.length" density="compact" style="max-height:260px">
                  <VListItem v-for="c in cliResults" :key="c.id" @click="seleccionarCliente(c)">
                    <VListItemTitle>{{ nombreCli(c) }}</VListItemTitle>
                    <VListItemSubtitle>
                      {{ c.identification || 'Sin RUT' }}
                      <span v-if="!c.bsale_id" class="text-warning"> · sin Bsale</span>
                    </VListItemSubtitle>
                  </VListItem>
                </VList>
                <VList v-else-if="cliSearch && cliSearch.length >= 2" density="compact">
                  <VListItem><VListItemTitle class="text-caption text-medium-emphasis">Sin resultados</VListItemTitle></VListItem>
                </VList>
              </VMenu>
              <VBtn size="small" variant="text" color="primary" prepend-icon="mdi-account-plus" class="mt-1" @click="abrirCrearCliente">
                Crear cliente nuevo
              </VBtn>
            </template>

            <VAlert
              v-if="notasCliente.length && tipo !== 'cotizacion'"
              type="warning" variant="tonal" density="compact" class="mt-2 mb-0"
            >
              Este cliente tiene {{ notasCliente.length }} nota{{ notasCliente.length > 1 ? 's' : '' }} de venta abierta{{ notasCliente.length > 1 ? 's' : '' }}
              ({{ notasCliente.map(n => n.folio).join(', ') }}). Si es la misma venta, emite la boleta/factura desde
              <a href="#" @click.prevent="abrirNotas">Notas abiertas</a> para no cobrarla dos veces.
            </VAlert>

            <VDivider class="my-3" />

            <!-- Formas de pago (una o varias) — no aplica a cotización -->
            <template v-if="tipo !== 'cotizacion'">
            <div class="d-flex align-center justify-space-between mb-1">
              <span class="text-subtitle-2 font-weight-bold">Formas de pago</span>
              <VBtn size="x-small" variant="text" color="primary" prepend-icon="mdi-plus" @click="agregarPago">Dividir</VBtn>
            </div>
            <div v-for="(p, i) in pagos" :key="i" class="mb-2">
              <div class="d-flex align-center gap-2">
                <VSelect
                  v-model="p.forma_pago"
                  :items="formasPago"
                  item-title="label"
                  item-value="value"
                  density="compact"
                  variant="outlined"
                  hide-details
                  style="max-width:150px"
                />
                <VTextField v-model.number="p.monto" type="number" min="0" density="compact" variant="outlined" hide-details reverse prefix="$" />
                <VBtn v-if="pagos.length > 1" icon size="x-small" variant="text" color="error" @click="pagos.splice(i, 1)"><VIcon size="16">mdi-close</VIcon></VBtn>
              </div>
              <VTextField
                v-if="esTarjeta(p.forma_pago)"
                v-model="p.voucher"
                label="N° voucher Transbank"
                density="compact"
                variant="outlined"
                hide-details
                prepend-inner-icon="mdi-credit-card-outline"
                class="mt-2"
                :error="!p.voucher"
              />
            </div>
            <div v-if="pagos.length > 1" class="d-flex justify-space-between text-caption mb-2" :class="pagosOk ? 'text-success' : 'text-warning'">
              <span>Asignado</span>
              <span>{{ clp(totalPagos) }} / {{ clp(totalBruto) }}{{ pagosOk ? ' ✓' : '' }}</span>
            </div>
            </template>

            <!-- Observaciones (nota libre en el documento) -->
            <VTextarea
              v-model="observaciones"
              label="Observaciones / nota (opcional)"
              variant="outlined"
              density="compact"
              rows="2"
              auto-grow
              hide-details
              class="mb-3"
            />

            <!-- Referencias (ej. orden de compra) — no aplica a cotización -->
            <template v-if="tipo !== 'cotizacion'">
            <div class="d-flex align-center justify-space-between mb-1">
              <span class="text-subtitle-2 font-weight-bold">Referencias</span>
              <VBtn size="x-small" variant="text" color="primary" prepend-icon="mdi-plus" @click="agregarReferencia">Agregar</VBtn>
            </div>
            <div v-for="(r, i) in referencias" :key="'ref' + i" class="d-flex align-center gap-2 mb-2">
              <VSelect v-model="r.code_sii" :items="tiposReferencia" item-title="label" item-value="value" density="compact" variant="outlined" hide-details style="max-width:130px" />
              <VTextField v-model="r.numero" label="N°" density="compact" variant="outlined" hide-details style="max-width:90px" />
              <VTextField v-model="r.fecha" type="date" density="compact" variant="outlined" hide-details title="Fecha del documento (opcional)" />
              <VBtn icon size="x-small" variant="text" color="error" @click="referencias.splice(i, 1)"><VIcon size="16">mdi-close</VIcon></VBtn>
            </div>
            </template>

            <VDivider class="my-3" />

            <!-- Totales -->
            <div class="d-flex justify-space-between text-body-2 mb-1">
              <span class="text-medium-emphasis">Neto</span><span>{{ clp(totalNeto) }}</span>
            </div>
            <div class="d-flex justify-space-between text-body-2 mb-2">
              <span class="text-medium-emphasis">IVA (19%)</span><span>{{ clp(totalIva) }}</span>
            </div>
            <div class="total-hero d-flex align-center justify-space-between rounded-lg pa-3">
              <span class="text-subtitle-1 font-weight-bold">Total</span>
              <span class="text-h4 font-weight-bold">{{ clp(totalBruto) }}</span>
            </div>

            <VAlert
              v-if="hayBajoMargen"
              type="error" variant="tonal" density="compact" class="mt-3 mb-0"
            >
              Hay una línea bajo el margen mínimo ({{ MARGEN_MINIMO }}%). Sube el precio para poder vender.
            </VAlert>

            <VBtn
              block
              size="large"
              color="primary"
              class="mt-4"
              :disabled="!itemsOk"
              append-icon="mdi-arrow-right"
              @click="dialogConfirmar = true"
            >
              Realizar venta
            </VBtn>
            <p class="text-caption text-medium-emphasis mt-2 mb-0 text-center">
              Al confirmar eliges Boleta o Factura.
            </p>
          </VCardText>
        </VCard>
      </VCol>
    </VRow>

    <!-- Spacer para que la barra fija no tape el contenido en móvil -->
    <div class="d-md-none" style="height:84px"></div>

    <!-- Barra fija de Total + CTA (solo móvil) -->
    <div v-if="items.length" class="d-md-none sticky-total pa-3">
      <div class="d-flex align-center justify-space-between gap-3">
        <div>
          <div class="text-caption text-medium-emphasis">Total ({{ tipo }})</div>
          <div class="text-h6 font-weight-bold">{{ clp(totalBruto) }}</div>
        </div>
        <VBtn color="primary" size="large" :disabled="!itemsOk" append-icon="mdi-arrow-right" @click="dialogConfirmar = true">
          Realizar venta
        </VBtn>
      </div>
    </div>

    <!-- ── Dialog confirmar tipo de documento (poka-yoke) ────────────────── -->
    <VDialog v-model="dialogConfirmar" max-width="470">
      <VCard>
        <VCardTitle class="pa-4 pb-1">¿Qué documento emitir?</VCardTitle>
        <VCardText>
          <div class="d-flex justify-space-between mb-1">
            <span class="text-medium-emphasis">Cliente</span>
            <span class="font-weight-medium">{{ cliente?.nombre || 'Consumidor Final' }}</span>
          </div>
          <div class="d-flex justify-space-between text-h6 font-weight-bold mb-3">
            <span>Total</span><span>{{ clp(totalBruto) }}</span>
          </div>

          <VAlert
            v-if="cliente && cliente.identification"
            type="info" variant="tonal" density="compact" class="mb-3"
          >
            Este cliente tiene RUT ({{ cliente.identification }}) → normalmente corresponde <strong>Factura</strong>.
          </VAlert>

          <div class="d-flex flex-column" style="gap:10px">
            <VBtn size="large" color="secondary" variant="flat" :disabled="!puedeBoleta"
                  :loading="emitiendo && tipoElegido === 'boleta'" @click="confirmarTipo('boleta')">
              <VIcon start>mdi-receipt-text-outline</VIcon> Boleta
            </VBtn>
            <VBtn size="large" color="primary" variant="flat" :disabled="!puedeFactura"
                  :loading="emitiendo && tipoElegido === 'factura'" @click="confirmarTipo('factura')">
              <VIcon start>mdi-file-document-outline</VIcon> Factura
            </VBtn>
            <VDivider />
            <VBtn size="large" color="warning" variant="tonal" :disabled="!puedeNota"
                  :loading="emitiendo && tipoElegido === 'nota_venta'" @click="confirmarTipo('nota_venta')">
              <VIcon start>mdi-note-text-outline</VIcon> Nota de venta (respaldo)
            </VBtn>
            <div class="text-caption text-medium-emphasis mt-n2">
              No va al SII. Pagado ahora: {{ clp(totalPagosNota) }}; el resto queda por cobrar. Requiere cliente.
            </div>
          </div>

          <p v-if="!puedeBoleta" class="text-caption text-warning mt-3 mb-0">
            Boleta/Factura: revisa que los pagos cuadren con el total{{ referencias.some(r => !r.numero) ? ' y que las referencias tengan número' : '' }}.
          </p>
          <p v-if="!puedeFactura" class="text-caption text-warning mt-1 mb-0">
            Factura: requiere cliente con RUT sincronizado en Bsale.
          </p>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" @click="dialogConfirmar = false">Cancelar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ── Dialog crear cliente ─────────────────────────────────────────── -->
    <VDialog v-model="cliDialog.show" max-width="520">
      <VCard>
        <VCardTitle class="pa-4 pb-2 d-flex align-center gap-2">
          <VIcon color="primary">mdi-account-plus</VIcon> Crear cliente
        </VCardTitle>
        <VCardText>
          <VBtnToggle v-model="cliDialog.tipo" mandatory color="primary" density="compact" variant="outlined" class="mb-3">
            <VBtn value="empresa" size="small">Empresa</VBtn>
            <VBtn value="persona" size="small">Persona</VBtn>
          </VBtnToggle>

          <VTextField v-if="cliDialog.tipo === 'empresa'" v-model="cliDialog.company" label="Razón social" variant="outlined" density="compact" class="mb-2" hide-details />
          <VRow v-else dense>
            <VCol cols="6"><VTextField v-model="cliDialog.firstName" label="Nombre" variant="outlined" density="compact" hide-details /></VCol>
            <VCol cols="6"><VTextField v-model="cliDialog.lastName" label="Apellido" variant="outlined" density="compact" hide-details /></VCol>
          </VRow>

          <VTextField v-model="cliDialog.code" :label="cliDialog.tipo === 'persona' ? 'RUT (opcional, ej: 12345678-9)' : 'RUT con dígito verificador (ej: 12345678-9)'" variant="outlined" density="compact" class="mt-2 mb-2" :error-messages="cliDialog.codeError" :hint="cliDialog.tipo === 'persona' ? 'Sin RUT queda solo en la app; para facturar hace falta el RUT' : 'Se corrige solo: sin puntos y con guion'" persistent-hint @blur="normalizarRutDialog" @update:model-value="cliDialog.codeError = ''" />
          <VRow dense>
            <VCol cols="6"><VTextField v-model="cliDialog.email" label="Email" variant="outlined" density="compact" hide-details /></VCol>
            <VCol cols="6"><VTextField v-model="cliDialog.phone" label="Teléfono" variant="outlined" density="compact" hide-details /></VCol>
          </VRow>
          <VTextField v-model="cliDialog.activity" label="Giro" variant="outlined" density="compact" class="mt-2" hide-details />
          <VTextField v-model="cliDialog.address" label="Dirección" variant="outlined" density="compact" class="mt-2" hide-details />
          <VRow dense class="mt-0">
            <VCol cols="6"><VTextField v-model="cliDialog.municipality" label="Comuna" variant="outlined" density="compact" hide-details /></VCol>
            <VCol cols="6"><VTextField v-model="cliDialog.city" label="Ciudad" variant="outlined" density="compact" hide-details /></VCol>
          </VRow>
          <p class="text-caption text-medium-emphasis mt-2 mb-0">
            Para <strong>facturas</strong>, Bsale suele exigir giro, dirección, comuna y ciudad.
          </p>
        </VCardText>
        <VCardActions class="pa-3">
          <VSpacer />
          <VBtn variant="text" @click="cliDialog.show = false">Cancelar</VBtn>
          <VBtn color="primary" :loading="cliDialog.loading" @click="guardarCliente">Crear</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ── Dialog medidas de vidrio ─────────────────────────────────────── -->
    <VDialog v-model="medidas.show" max-width="440">
      <VCard v-if="medidas.producto">
        <VCardTitle class="pa-4 pb-2 d-flex align-center gap-2">
          <VIcon color="info">mdi-ruler-square</VIcon> Medidas del vidrio
        </VCardTitle>
        <VCardText>
          <div class="text-body-2 font-weight-medium mb-1">{{ medidas.producto.nombre }}</div>
          <div v-if="medidas.producto.proveedor" class="mb-1">
            <VChip size="x-small" :color="medidas.producto.es_propio ? 'success' : 'warning'" variant="tonal" label>{{ medidas.producto.es_propio ? 'PROPIO' : 'PROVEEDOR' }} · {{ medidas.producto.proveedor }}</VChip>
          </div>
          <div class="text-caption text-medium-emphasis mb-3">{{ clp(medidas.producto.precio_venta) }} / m²</div>
          <VRow dense>
            <VCol cols="4"><VTextField v-model.number="medidas.ancho" label="Ancho (mm)" type="number" min="0" variant="outlined" density="compact" hide-details autofocus /></VCol>
            <VCol cols="4"><VTextField v-model.number="medidas.alto" label="Alto (mm)" type="number" min="0" variant="outlined" density="compact" hide-details /></VCol>
            <VCol cols="4"><VTextField v-model.number="medidas.piezas" label="Piezas" type="number" min="1" variant="outlined" density="compact" hide-details /></VCol>
          </VRow>

          <!-- Termopanel que fabricamos nosotros: entra a Órdenes de termopanel al emitir; el separador se elige aquí -->
          <VSelect
            v-if="medidas.producto.fabrica_termopanel"
            v-model="medidas.separador"
            :items="separadores"
            label="Color del separador"
            hint="Para la orden de fabricación. Puedes dejarlo sin definir y completarlo después."
            persistent-hint
            clearable
            variant="outlined"
            density="compact"
            class="mt-3"
          />

          <VCheckbox
            v-model="medidas.pulido"
            density="compact"
            hide-details
            color="info"
            class="mt-2"
            label="Pulido (+20%)"
          />

          <div class="mt-3 pa-3 rounded border">
            <div class="d-flex justify-space-between text-body-2">
              <span>Vidrio · {{ m2Calculado }} m²</span>
              <span>{{ clp(vidrioNeto) }}</span>
            </div>
            <div v-if="medidas.pulido" class="d-flex justify-space-between text-body-2 text-info">
              <span>Pulido (20%)</span>
              <span>{{ clp(pulidoMonto) }}</span>
            </div>
            <VDivider class="my-1" />
            <div class="d-flex justify-space-between text-body-1 font-weight-bold">
              <span>Subtotal neto</span>
              <span>{{ clp(vidrioNeto + pulidoMonto) }}</span>
            </div>
          </div>
        </VCardText>
        <VCardActions class="pa-3">
          <VSpacer />
          <VBtn variant="text" @click="medidas.show = false">Cancelar</VBtn>
          <VBtn color="primary" :disabled="m2Calculado <= 0" @click="confirmarMedidas">Agregar</VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <!-- ── Dialog resultado ─────────────────────────────────────────────── -->
    <!-- persistent: ya se emitió, no se puede volver a editar la venta; se sale con "Nueva" -->
    <VDialog v-model="resultado.show" max-width="420" persistent>
      <VCard>
        <VCardText class="text-center pa-6">
          <VIcon size="56" color="success" class="mb-2">mdi-check-circle</VIcon>
          <h2 class="text-h6 font-weight-bold mb-1">{{ resultado.tipo }} {{ resultado.cotizacion_id ? 'creada' : 'emitida' }}</h2>
          <p class="text-body-2 mb-1">N° {{ resultado.numero }} · {{ resultado.cliente }}</p>
          <p class="text-h6 font-weight-bold text-success">{{ clp(resultado.total) }}</p>
          <p v-if="resultado.por_cobrar !== undefined" class="text-body-2 mb-0" :class="resultado.por_cobrar > 0 ? 'text-warning' : 'text-success'">
            {{ resultado.por_cobrar > 0 ? `Pagado ${clp(resultado.pagado)} · Por cobrar ${clp(resultado.por_cobrar)}` : 'Pagada completa' }}
          </p>
          <VBtn
            v-if="resultado.vidrios && resultado.vidrios.length"
            block
            color="info"
            variant="tonal"
            prepend-icon="mdi-content-cut"
            class="mt-4"
            @click="imprimirOrdenCorte"
          >
            Imprimir orden de corte ({{ resultado.vidrios.length }} vidrio{{ resultado.vidrios.length > 1 ? 's' : '' }})
          </VBtn>
          <div class="d-flex gap-2 justify-center mt-3">
            <VBtn v-if="resultado.pdf" color="error" variant="tonal" prepend-icon="mdi-file-pdf-box" :href="resultado.pdf" target="_blank">Ver PDF</VBtn>
            <VBtn v-if="resultado.cotizacion_id" color="info" variant="tonal" prepend-icon="mdi-open-in-new" :to="{ name: 'cotizaciones', query: { id: resultado.cotizacion_id } }">Ver cotización</VBtn>
            <VBtn v-if="resultado.doc_id" color="success" variant="tonal" prepend-icon="mdi-send" @click="docEnviar.show = true">Enviar</VBtn>
            <VBtn color="primary" @click="nuevaVenta">Nueva</VBtn>
          </div>
        </VCardText>
      </VCard>
    </VDialog>

    <!-- ── Notas de venta abiertas (sin boleta/factura) ───────────────────── -->
    <VDialog v-model="notasDlg.show" max-width="720">
      <VCard>
        <VCardTitle class="pa-4 pb-2 d-flex align-center gap-2">
          <VIcon color="warning">mdi-note-text-outline</VIcon> Notas de venta abiertas
        </VCardTitle>
        <VCardText>
          <div v-if="notasDlg.loading" class="text-center pa-4"><VProgressCircular indeterminate /></div>
          <div v-else-if="!notasDlg.lista.length" class="text-medium-emphasis pa-2">No hay notas de venta pendientes de documento.</div>
          <div v-for="n in notasDlg.lista" :key="n.id" class="pa-3 rounded border mb-2">
            <div class="d-flex align-center justify-space-between flex-wrap gap-2">
              <div>
                <span class="font-weight-bold">{{ n.folio }}</span>
                <span class="text-medium-emphasis"> · {{ n.cliente || 'Sin cliente' }} · {{ n.fecha }}</span>
                <div class="text-body-2">
                  Total {{ clp(n.total) }} · Pagado {{ clp(n.pagado) }} ·
                  <span :class="n.por_cobrar > 0 ? 'text-warning font-weight-bold' : 'text-success'">Por cobrar {{ clp(n.por_cobrar) }}</span>
                </div>
              </div>
              <div class="d-flex gap-2">
                <VBtn v-if="n.pdf" size="small" variant="text" color="error" prepend-icon="mdi-file-pdf-box" :href="n.pdf" target="_blank">PDF</VBtn>
                <VBtn size="small" color="secondary" variant="flat" @click="abrirEmitirNota(n, 'boleta')">Boleta</VBtn>
                <VBtn size="small" color="primary" variant="flat" @click="abrirEmitirNota(n, 'factura')">Factura</VBtn>
              </div>
            </div>
          </div>
        </VCardText>
        <VCardActions><VSpacer /><VBtn variant="text" @click="notasDlg.show = false">Cerrar</VBtn></VCardActions>
      </VCard>
    </VDialog>

    <!-- ── Emitir boleta/factura desde una nota (traspaso del pago) ───────── -->
    <VDialog v-model="emiteNota.show" max-width="480" persistent>
      <VCard v-if="emiteNota.nota">
        <VCardTitle class="pa-4 pb-1">{{ emiteNota.tipo === 'boleta' ? 'Boleta' : 'Factura' }} desde {{ emiteNota.nota.folio }}</VCardTitle>
        <VCardText>
          <div class="d-flex justify-space-between mb-1"><span class="text-medium-emphasis">Cliente</span><span class="font-weight-medium">{{ emiteNota.nota.cliente }}</span></div>
          <div class="d-flex justify-space-between mb-1"><span class="text-medium-emphasis">Total</span><span>{{ clp(emiteNota.nota.total) }}</span></div>
          <div class="d-flex justify-space-between mb-3"><span class="text-medium-emphasis">Ya pagado en la nota</span><span>{{ clp(emiteNota.nota.pagado) }}</span></div>
          <VAlert v-if="emiteNota.nota.pagado > 0" type="info" variant="tonal" density="compact" class="mb-3">
            Ese pago (y su conciliación) pasa automáticamente a este documento; la nota deja de contar como abono.
          </VAlert>
          <template v-if="emiteNota.nota.por_cobrar > 0">
            <div class="text-subtitle-2 font-weight-bold mb-1">Pago del saldo ({{ clp(emiteNota.nota.por_cobrar) }})</div>
            <div v-for="(p, i) in emiteNota.pagos" :key="i" class="mb-2">
              <div class="d-flex align-center gap-2">
                <VSelect v-model="p.forma_pago" :items="formasPago" item-title="label" item-value="value" density="compact" variant="outlined" hide-details style="max-width:150px" />
                <VTextField v-model.number="p.monto" type="number" min="0" density="compact" variant="outlined" hide-details reverse prefix="$" />
                <VBtn v-if="emiteNota.pagos.length > 1" icon size="x-small" variant="text" color="error" @click="emiteNota.pagos.splice(i, 1)"><VIcon size="16">mdi-close</VIcon></VBtn>
              </div>
              <VTextField v-if="esTarjeta(p.forma_pago)" v-model="p.voucher" label="N° voucher Transbank" density="compact" variant="outlined" hide-details class="mt-2" :error="!p.voucher" />
            </div>
            <VBtn size="x-small" variant="text" color="primary" prepend-icon="mdi-plus" @click="emiteNota.pagos.push({ forma_pago: 'efectivo', monto: 0, voucher: '' })">Dividir</VBtn>
            <div class="text-caption mt-1" :class="emiteNotaOk ? 'text-success' : 'text-warning'">
              Asignado {{ clp(emiteNotaTotal) }} / {{ clp(emiteNota.nota.por_cobrar) }}{{ emiteNotaOk ? ' ✓' : '' }}
            </div>
          </template>
        </VCardText>
        <VCardActions>
          <VSpacer />
          <VBtn variant="text" :disabled="emiteNota.loading" @click="emiteNota.show = false">Cancelar</VBtn>
          <VBtn color="primary" variant="flat" :disabled="!emiteNotaOk" :loading="emiteNota.loading" @click="emitirNota">
            Emitir {{ emiteNota.tipo === 'boleta' ? 'boleta' : 'factura' }}
          </VBtn>
        </VCardActions>
      </VCard>
    </VDialog>

    <EnviarDocumentoDialog v-model="docEnviar.show" :doc="docEnviar.doc" />

    <VSnackbar v-model="snack.show" :color="snack.color" timeout="4000" location="top">{{ snack.msg }}</VSnackbar>
  </VContainer>
</template>

<script setup>
import { ref, computed, watch, nextTick } from 'vue'
import MoneyField from '@/components/documentos/MoneyField.vue'
import EnviarDocumentoDialog from '@/components/documentos/EnviarDocumentoDialog.vue'
import api from '@/axiosInstance'

const tipo = ref('boleta')

// ── Ítems ────────────────────────────────────────────────────────────────
const items = ref([])

function subtotalItem(it) {
  // Neto de la línea SIN redondear a entero: it.precio puede tener 2 decimales
  // (cuando se edita el subtotal c/IVA). Redondear aquí perdía los centavos y
  // hacía saltar el c/IVA (ej: subtotal 9 → neto 7,56 → round 8 → ×1,19 = 10).
  const neto = (Number(it.cantidad) || 0) * (Number(it.precio) || 0)
  return neto * (1 - (Number(it.descuento) || 0) / 100)
}
const netoRaw    = computed(() => items.value.reduce((s, it) => s + subtotalItem(it), 0))
const totalNeto  = computed(() => Math.round(netoRaw.value))
const totalBruto = computed(() => Math.round(netoRaw.value * 1.19))
const totalIva   = computed(() => totalBruto.value - totalNeto.value)

// Subtotal CON IVA por línea (editable → recalcula el precio unitario neto)
function subtotalCivaItem(it) {
  return Math.round(subtotalItem(it) * 1.19)
}
function setSubtotalCiva(it, val) {
  const civa = Number(val) || 0
  const cant = Number(it.cantidad) || 0
  const desc = Number(it.descuento) || 0
  const factor = cant * (1 - desc / 100) * 1.19
  it.precio = factor > 0 ? Math.round((civa / factor) * 100) / 100 : 0 // 2 decimales
}

// ── Control de margen mínimo (productos de catálogo con costo) ──────────────
const MARGEN_MINIMO = 20 // % mínimo permitido al vender (cambiar aquí si se necesita otro)
function margenItem(it) {
  // El costo (lista_precios) está en la MISMA unidad que el precio (por m² en vidrios,
  // por unidad en el resto) → se puede comparar. Los ítems manuales no tienen costo.
  const costo = Number(it.costo) || 0
  const precio = Number(it.precio) || 0
  if (costo <= 0 || precio <= 0) return null
  return (precio - costo) / precio * 100
}
function bajoMargen(it) {
  const m = margenItem(it)
  return m !== null && m < MARGEN_MINIMO
}
const hayBajoMargen = computed(() => items.value.some(it => bajoMargen(it)))

// ── Buscador de productos ────────────────────────────────────────────────
const prodSearch   = ref('')
const prodResults  = ref([])
const prodFocused  = ref(false)
let prodTimer = null
let prodBlurTimer = null

function buscarProductos(q) {
  clearTimeout(prodTimer)
  if (!q || q.length < 2) { prodResults.value = []; return }
  prodTimer = setTimeout(async () => {
    try {
      const { data } = await api.get('/api/venta-express/productos', { params: { q } })
      prodResults.value = data
    } catch { prodResults.value = [] }
  }, 300)
}
function onBlurProd() {
  // Delay para que el click en un ítem (mousedown) alcance a dispararse
  clearTimeout(prodBlurTimer)
  prodBlurTimer = setTimeout(() => { prodFocused.value = false }, 150)
}

// Buscador: foco de vuelta + resalte de la fila recién agregada (velocidad POS)
const prodField = ref(null)
const nuevoIdx  = ref(-1)
function marcarNuevo() {
  nuevoIdx.value = items.value.length - 1
  const i = nuevoIdx.value
  setTimeout(() => { if (nuevoIdx.value === i) nuevoIdx.value = -1 }, 1300)
}
function focoBuscador() {
  nextTick(() => { try { prodField.value?.focus?.() } catch (e) { /* noop */ } })
}
function onEnterBuscar() {
  if (prodResults.value.length) agregarProducto(prodResults.value[0])
}

function agregarProducto(p) {
  // Aviso de stock (no bloquea la venta, solo avisa)
  if (p.stock !== null && p.stock !== undefined && p.stock <= 0) {
    snackMsg(`⚠️ ${p.nombre} sin stock — se vende igual`, 'warning')
  }
  if (p.es_vidrio) {
    // Vidrio: pedir medidas para calcular m²
    medidas.value = { show: true, producto: p, ancho: null, alto: null, piezas: 1, pulido: false, separador: null }
  } else {
    items.value.push({ nombre: p.nombre, cantidad: 1, precio: p.precio_venta, costo: p.costo, descuento: descuentoCliente(), producto_id: p.producto_id, color_id: p.color_id })
    marcarNuevo()
    focoBuscador()
  }
  prodSearch.value = ''
  prodResults.value = []
}

// ── Medidas de vidrio (venta por m²) ───────────────────────────────────────
const PULIDO_PCT = 0.20 // el pulido cuesta 20% más sobre el valor del vidrio
const medidas = ref({ show: false, producto: null, ancho: null, alto: null, piezas: 1, pulido: false, separador: null })
const separadores = ['MATE', 'BRONCE CLARO', 'BRONCE OSCURO']

const m2Calculado = computed(() => {
  const a = Number(medidas.value.ancho) || 0
  const al = Number(medidas.value.alto) || 0
  const pz = Number(medidas.value.piezas) || 0
  return +((a / 1000) * (al / 1000) * pz).toFixed(4)
})

const vidrioNeto = computed(() => Math.round(m2Calculado.value * (medidas.value.producto?.precio_venta || 0)))
const pulidoMonto = computed(() => medidas.value.pulido ? Math.round(vidrioNeto.value * PULIDO_PCT) : 0)

function confirmarMedidas() {
  const m = medidas.value
  if (!(Number(m.ancho) > 0) || !(Number(m.alto) > 0) || !(Number(m.piezas) > 0)) {
    snackMsg('Ingresa ancho, alto y piezas', 'warning')
    return
  }
  const pz = Number(m.piezas)
  // El pulido se integra en la misma línea: precio/m² +20% y se anota en el detalle
  const precioM2 = m.pulido
    ? Math.round((m.producto.precio_venta || 0) * (1 + PULIDO_PCT))
    : (m.producto.precio_venta || 0)
  const detalle = `${m.producto.nombre} · ${m.ancho}×${m.alto} mm${pz > 1 ? ` (${pz}u)` : ''}${m.pulido ? ' · con pulido' : ''}`
  items.value.push({
    nombre: detalle,
    cantidad: m2Calculado.value, // la cantidad es el total de m²
    precio: precioM2,            // precio por m² (con pulido si aplica)
    costo: m.producto.costo,     // costo por m² (para control de margen)
    descuento: descuentoCliente(),
    producto_id: m.producto.producto_id,
    color_id: m.producto.color_id,
    proveedor: m.producto.proveedor,   // interno (solo pantalla)
    es_propio: m.producto.es_propio,
    pcp_id: m.producto.pcp_id,         // combinación vendida: el servidor decide si es fabricación propia
    separador: m.producto.fabrica_termopanel ? (m.separador || undefined) : undefined,
    // Datos estructurados para la orden de corte
    vidrio: {
      producto: m.producto.nombre,
      ancho: Number(m.ancho),
      alto: Number(m.alto),
      piezas: pz,
      pulido: !!m.pulido,
    },
  })
  medidas.value.show = false
  marcarNuevo()
  focoBuscador()
}

function agregarManual() {
  items.value.push({ nombre: '', cantidad: 1, precio: 0, descuento: 0 })
  marcarNuevo()
}

// ── Cliente ──────────────────────────────────────────────────────────────
const cliente    = ref(null)
const cliSearch  = ref('')
const cliResults = ref([])
const cliMenu    = ref(false)
let cliTimer = null

function nombreCli(c) {
  return c.razon_social || `${c.first_name || ''} ${c.last_name || ''}`.trim() || 'Cliente'
}

function buscarClientes(q) {
  clearTimeout(cliTimer)
  if (!q || q.length < 2) { cliResults.value = []; cliMenu.value = false; return }
  cliTimer = setTimeout(async () => {
    try {
      const { data } = await api.get('/api/clientes/buscar', { params: { q } })
      cliResults.value = Array.isArray(data) ? data : (data.clientes || data.data || [])
      cliMenu.value = true
    } catch { cliResults.value = [] }
  }, 300)
}

function seleccionarCliente(c) {
  cliente.value = {
    id: c.id,
    nombre: nombreCli(c),
    identification: c.identification,
    bsale_id: c.bsale_id,
    descuento: Number(c.descuento_productos || 0),
    email: c.email || '',
    telefono: c.phone || '',
  }
  cliMenu.value = false
  cliSearch.value = ''
  cliResults.value = []
  // Aplicar el descuento del cliente a las líneas de catálogo ya agregadas
  const d = descuentoCliente()
  if (d > 0) items.value.forEach(it => { if (it.producto_id) it.descuento = d })
}

// Descuento configurado del cliente (0 si no hay cliente o sin descuento)
function descuentoCliente() {
  return Number(cliente.value?.descuento || 0)
}

// Crear cliente
const cliDialog = ref({ show: false, loading: false, tipo: 'empresa', company: '', firstName: '', lastName: '', code: '', codeError: '', email: '', phone: '', activity: '', address: '', municipality: '', city: '' })

function abrirCrearCliente() {
  cliDialog.value = { show: true, loading: false, tipo: 'empresa', company: '', firstName: '', lastName: '', code: '', codeError: '', email: '', phone: '', activity: '', address: '', municipality: '', city: '' }
}

// RUT chileno: formato canónico 12345678-9 (sin puntos, con guion) y dígito verificador válido (módulo 11).
// Sin el guion Bsale toma todo como número y el documento sale con el RUT mal (ej. 781.648.981-).
function rutNormalizado(raw) {
  const l = String(raw || '').replace(/[^0-9kK]/g, '').toUpperCase()
  if (!/^\d{7,8}[0-9K]$/.test(l)) return null
  const cuerpo = l.slice(0, -1)
  let suma = 0, mult = 2
  for (let i = cuerpo.length - 1; i >= 0; i--) { suma += Number(cuerpo[i]) * mult; mult = mult === 7 ? 2 : mult + 1 }
  const r = 11 - (suma % 11)
  const dv = r === 11 ? '0' : r === 10 ? 'K' : String(r)
  return dv === l.slice(-1) ? `${cuerpo}-${dv}` : null
}
function normalizarRutDialog() {
  const d = cliDialog.value
  if (!d.code) return
  const n = rutNormalizado(d.code)
  if (n) { d.code = n; d.codeError = '' } else d.codeError = 'RUT inválido: revisa el número y el dígito verificador'
}

async function guardarCliente() {
  const d = cliDialog.value
  // Una persona puede crearse sin RUT (queda solo en la app); una empresa lo requiere
  if (!d.code && d.tipo === 'empresa') { snackMsg('Ingresa el RUT de la empresa', 'warning'); return }
  if (d.code) {
    const rut = rutNormalizado(d.code)
    if (!rut) { d.codeError = 'RUT inválido: revisa el número y el dígito verificador'; return }
    d.code = rut
  }
  d.loading = true
  try {
    const payload = {
      code: d.code || undefined,
      email: d.email || undefined,
      phone: d.phone || undefined,
      activity: d.activity || undefined,
      address: d.address || undefined,
      municipality: d.municipality || undefined,
      city: d.city || undefined,
    }
    if (d.tipo === 'empresa') payload.company = d.company
    else { payload.firstName = d.firstName; payload.lastName = d.lastName }

    const { data } = await api.post('/api/bsale-clientes/crear', payload)
    const c = data.cliente
    seleccionarCliente(c)
    cliDialog.value.show = false
    snackMsg(d.code ? 'Cliente creado en Bsale y en la app' : 'Cliente creado en la app (sin RUT)')
  } catch (e) {
    snackMsg(e.response?.data?.error || 'Error al crear el cliente', 'error')
  } finally {
    d.loading = false
  }
}

// ── Formas de pago (una o varias) ──────────────────────────────────────────
const formasPago = [
  { label: 'Efectivo',        value: 'efectivo' },
  { label: 'Transferencia',   value: 'transferencia' },
  { label: 'Tarjeta Débito',  value: 'tarjeta_debito' },
  { label: 'Tarjeta Crédito', value: 'tarjeta_credito' },
  { label: 'Cheque',          value: 'cheque' },
  { label: 'Webpay',          value: 'webpay' },
]
// Default tarjeta_debito a propósito: exige voucher obligatorio, así el vendedor
// se ve forzado a elegir la forma de pago correcta (evita dejar "efectivo" por error).
const pagos = ref([{ forma_pago: 'tarjeta_debito', monto: 0, voucher: '' }])
const esTarjeta = (fp) => ['tarjeta_debito', 'tarjeta_credito', 'webpay'].includes(fp)
const totalPagos = computed(() => pagos.value.reduce((s, p) => s + (Number(p.monto) || 0), 0))
const pagosOk = computed(() => Math.abs(totalPagos.value - totalBruto.value) < 1)
const vouchersOk = computed(() => pagos.value.every(p => !esTarjeta(p.forma_pago) || !!p.voucher))
// Nota de venta: los pagos son opcionales (abonos). Solo cuentan las filas con monto; lo que falte queda por cobrar.
const pagosNota = computed(() => pagos.value.filter(p => Number(p.monto) > 0))
const totalPagosNota = computed(() => pagosNota.value.reduce((s, p) => s + Number(p.monto), 0))
const pagosNotaOk = computed(() =>
  totalPagosNota.value <= totalBruto.value + 1 &&
  pagosNota.value.every(p => !esTarjeta(p.forma_pago) || !!p.voucher)
)

function agregarPago() {
  const restante = Math.max(0, totalBruto.value - totalPagos.value)
  pagos.value.push({ forma_pago: 'transferencia', monto: restante, voucher: '' })
}

// Si hay una sola forma de pago, se mantiene igual al total automáticamente
watch(totalBruto, (t) => {
  if (pagos.value.length === 1) pagos.value[0].monto = t
})

// ── Observaciones y referencias ────────────────────────────────────────────
const observaciones = ref('')
const referencias = ref([])
const tiposReferencia = [
  { label: 'Orden de Compra', value: 801 },
  { label: 'Nota de Pedido',  value: 802 },
  { label: 'Guía de Despacho', value: 52 },
  { label: 'Factura',         value: 33 },
]
function agregarReferencia() {
  referencias.value.push({ code_sii: 801, numero: '', fecha: '' })
}

// ── Emitir ───────────────────────────────────────────────────────────────
const emitiendo = ref(false)
const resultado = ref({ show: false, tipo: '', numero: '', total: 0, pdf: '', cliente: '', vidrios: [] })

function imprimirOrdenCorte() {
  const r = resultado.value
  const filas = (r.vidrios || []).map((v, i) => `
    <tr>
      <td style="text-align:center">${i + 1}</td>
      <td>${v.producto}</td>
      <td style="text-align:center">${v.ancho}</td>
      <td style="text-align:center">${v.alto}</td>
      <td style="text-align:center">${v.piezas}</td>
      <td style="text-align:center">${v.pulido ? 'Sí' : '—'}</td>
    </tr>`).join('')

  const html = `
    <html><head><title>Orden de Corte ${r.tipo} ${r.numero}</title>
    <style>
      body{font-family:Arial,Helvetica,sans-serif;color:#222;padding:24px}
      h1{color:#6a1b9a;margin:0 0 2px;font-size:22px}
      .sub{color:#666;font-size:13px;margin-bottom:16px}
      table{width:100%;border-collapse:collapse;margin-top:8px}
      th,td{border:1px solid #ccc;padding:8px 10px;font-size:14px}
      th{background:#f3e5f5;text-align:left}
      .pulido{margin-top:14px;font-size:12px;color:#666}
    </style></head><body>
      <h1>Vialum — Orden de Corte</h1>
      <div class="sub">${r.tipo} N° ${r.numero || '—'} · ${r.cliente || 'Consumidor Final'} · ${new Date().toLocaleDateString('es-CL')}</div>
      <table>
        <thead><tr><th style="width:36px">#</th><th>Vidrio</th><th style="width:90px">Ancho (mm)</th><th style="width:90px">Alto (mm)</th><th style="width:70px">Piezas</th><th style="width:70px">Pulido</th></tr></thead>
        <tbody>${filas}</tbody>
      </table>
      <p class="pulido">Total de piezas a cortar: ${(r.vidrios || []).reduce((s, v) => s + Number(v.piezas), 0)}</p>
    </body></html>`

  const w = window.open('', '_blank')
  if (!w) { snackMsg('Permite las ventanas emergentes para imprimir', 'warning'); return }
  w.document.write(html)
  w.document.close()
  w.focus()
  setTimeout(() => w.print(), 300)
}

const puedeEmitir = computed(() => {
  if (!items.value.length) return false
  if (items.value.some(it => !it.nombre || !(Number(it.cantidad) > 0))) return false
  if (tipo.value === 'cotizacion') return !!cliente.value // cliente obligatorio, sin Bsale
  if (tipo.value === 'nota_venta') return !!cliente.value && pagosNotaOk.value
  if (tipo.value === 'factura' && (!cliente.value || !cliente.value.bsale_id)) return false
  if (!pagosOk.value) return false
  if (!vouchersOk.value) return false
  if (referencias.value.some(r => !r.numero)) return false
  return true
})

// ── Poka-yoke: confirmar tipo de documento al realizar la venta ────────────
const dialogConfirmar = ref(false)
const tipoElegido = ref('')

const itemsOk = computed(() =>
  items.value.length > 0 &&
  !items.value.some(it => !it.nombre || !(Number(it.cantidad) > 0)) &&
  !hayBajoMargen.value // bloquea si alguna línea está bajo el margen mínimo
)
const puedeBoleta = computed(() =>
  itemsOk.value && pagosOk.value && vouchersOk.value && !referencias.value.some(r => !r.numero)
)
const puedeFactura = computed(() => puedeBoleta.value && !!cliente.value && !!cliente.value.bsale_id)
const puedeCotizacion = computed(() => itemsOk.value && !!cliente.value)
const puedeNota = computed(() => itemsOk.value && !!cliente.value && pagosNotaOk.value)

async function confirmarTipo(t) {
  tipo.value = t
  tipoElegido.value = t
  await emitir()
  // emitir muestra el resultado al tener éxito → cerramos el diálogo; si falló, queda abierto
  if (resultado.value.show) dialogConfirmar.value = false
}

function itemsPayload() {
  return items.value.map(it => ({
    nombre: it.nombre,
    cantidad: Number(it.cantidad),
    precio: Number(it.precio),
    descuento: Number(it.descuento) || 0,
    producto_id: it.producto_id || undefined,
    color_id: it.color_id ?? undefined,
    producto_nombre: it.vidrio ? it.vidrio.producto : it.nombre,
    es_vidrio: !!it.vidrio,
    ancho: it.vidrio?.ancho,
    alto: it.vidrio?.alto,
    piezas: it.vidrio?.piezas,
    pulido: it.vidrio?.pulido,
    pcp_id: it.vidrio ? (it.pcp_id || undefined) : undefined,
    separador: it.vidrio ? (it.separador || undefined) : undefined,
  }))
}

async function guardarCotizacion() {
  emitiendo.value = true
  try {
    const { data } = await api.post('/api/venta-express/cotizacion', {
      cliente_id: cliente.value.id,
      observaciones: observaciones.value || undefined,
      items: itemsPayload(),
    })
    resultado.value = {
      show: true,
      tipo: 'Cotización',
      numero: data.cotizacion_id,
      total: totalBruto.value,
      pdf: '',
      cliente: cliente.value.nombre,
      vidrios: [],
      cotizacion_id: data.cotizacion_id,
    }
  } catch (e) {
    snackMsg(e.response?.data?.error || 'No se pudo guardar la cotización', 'error')
  } finally {
    emitiendo.value = false
  }
}

// ── Notas de venta abiertas + emitir desde la nota ───────────────────────
const notasDlg = ref({ show: false, loading: false, lista: [] })
const notasCliente = ref([])
const emiteNota = ref({ show: false, nota: null, tipo: 'boleta', pagos: [], loading: false })

async function cargarNotas() {
  notasDlg.value.loading = true
  try {
    const { data } = await api.get('/api/venta-express/notas-abiertas')
    notasDlg.value.lista = data
  } catch (e) {
    snackMsg('No se pudieron cargar las notas de venta', 'error')
  } finally {
    notasDlg.value.loading = false
  }
}
async function abrirNotas() {
  notasDlg.value.show = true
  await cargarNotas()
}
// Aviso: si el cliente elegido tiene notas abiertas, recordar que el documento se emite desde la nota
watch(() => cliente.value?.id, async id => {
  notasCliente.value = []
  if (!id) return
  try {
    const { data } = await api.get('/api/venta-express/notas-abiertas', { params: { cliente_id: id } })
    notasCliente.value = data
  } catch { /* el aviso es solo informativo */ }
})

function abrirEmitirNota(n, t) {
  emiteNota.value = {
    show: true, nota: n, tipo: t, loading: false,
    pagos: n.por_cobrar > 0 ? [{ forma_pago: 'tarjeta_debito', monto: n.por_cobrar, voucher: '' }] : [],
  }
}
const emiteNotaTotal = computed(() => emiteNota.value.pagos.reduce((s, p) => s + (Number(p.monto) || 0), 0))
const emiteNotaOk = computed(() => {
  const n = emiteNota.value.nota
  if (!n) return false
  if (n.por_cobrar <= 0) return true
  return Math.abs(emiteNotaTotal.value - n.por_cobrar) < 1 &&
    emiteNota.value.pagos.every(p => !(Number(p.monto) > 0) || !esTarjeta(p.forma_pago) || !!p.voucher)
})

async function emitirNota() {
  const e = emiteNota.value
  e.loading = true
  try {
    const { data } = await api.post(`/api/venta-express/nota-venta/${e.nota.id}/emitir`, {
      tipo: e.tipo,
      pagos: e.pagos.filter(p => Number(p.monto) > 0).map(p => ({ forma_pago: p.forma_pago, monto: Number(p.monto), voucher: p.voucher || undefined })),
    })
    resultado.value = {
      show: true,
      tipo: data.documento.tipo,
      numero: data.documento.numero,
      total: data.documento.total,
      pdf: data.documento.pdf,
      cliente: data.documento.cliente,
      vidrios: [],
      doc_id: data.doc_id,
    }
    docEnviar.value = {
      show: false,
      doc: {
        id: data.doc_id,
        tipo_documento_bsale_id: data.documento.tipo === 'Boleta' ? 1 : 5,
        numero_documento_bsale: data.documento.numero,
        cliente: data.documento.cliente,
        email_sugerido: '',
        telefono_sugerido: '',
      },
    }
    emiteNota.value.show = false
    notasDlg.value.show = false
    notasCliente.value = notasCliente.value.filter(n => n.id !== e.nota.id)
    if (data.advertencia) snackMsg(data.advertencia, 'warning')
  } catch (err) {
    snackMsg(err.response?.data?.error || err.response?.data?.message || 'No se pudo emitir el documento', 'error')
  } finally {
    e.loading = false
  }
}

async function guardarNotaVenta() {
  emitiendo.value = true
  try {
    const { data } = await api.post('/api/venta-express/nota-venta', {
      cliente_id: cliente.value.id,
      observaciones: observaciones.value || undefined,
      items: itemsPayload(),
      pagos: pagosNota.value.map(p => ({ forma_pago: p.forma_pago, monto: Number(p.monto), voucher: p.voucher || undefined })),
    })
    // Link público del PDF (mismo que usa Cotizaciones para compartir)
    let pdf = ''
    try {
      const r = await api.get(`/api/cotizaciones/${data.cotizacion_id}/public-link`)
      pdf = r.data?.url || ''
    } catch { /* el PDF se puede abrir luego desde Cotizaciones */ }
    resultado.value = {
      show: true,
      tipo: 'Nota de venta',
      numero: data.folio,
      total: data.total,
      pdf,
      cliente: cliente.value.nombre,
      vidrios: items.value.filter(it => it.vidrio).map(it => it.vidrio),
      cotizacion_id: data.cotizacion_id,
      por_cobrar: data.por_cobrar,
      pagado: data.pagado,
    }
  } catch (e) {
    snackMsg(e.response?.data?.error || e.response?.data?.message || 'No se pudo guardar la nota de venta', 'error')
  } finally {
    emitiendo.value = false
  }
}

async function emitir() {
  if (!puedeEmitir.value) return
  if (tipo.value === 'cotizacion') return guardarCotizacion()
  if (tipo.value === 'nota_venta') return guardarNotaVenta()
  emitiendo.value = true
  try {
    const { data } = await api.post('/api/venta-express/emitir', {
      tipo: tipo.value,
      cliente_id: cliente.value?.id || undefined,
      observaciones: observaciones.value || undefined,
      pagos: pagos.value.map(p => ({ forma_pago: p.forma_pago, monto: Number(p.monto), voucher: p.voucher || undefined })),
      referencias: referencias.value
        .filter(r => r.numero)
        .map(r => ({
          code_sii: r.code_sii,
          numero: String(r.numero),
          fecha: r.fecha || undefined,
          razon: `${(tiposReferencia.find(t => t.value === r.code_sii)?.label) || 'Ref'} ${r.numero}`,
        })),
      items: items.value.map(it => ({
        nombre: it.nombre,
        cantidad: Number(it.cantidad),
        precio: Number(it.precio),
        descuento: Number(it.descuento) || 0,
        producto_id: it.producto_id || undefined,
        producto_nombre: it.vidrio ? it.vidrio.producto : it.nombre,
        es_vidrio: !!it.vidrio,
        ancho: it.vidrio?.ancho,
        alto: it.vidrio?.alto,
        piezas: it.vidrio?.piezas,
        pulido: it.vidrio?.pulido,
        pcp_id: it.vidrio ? (it.pcp_id || undefined) : undefined,
        separador: it.vidrio ? (it.separador || undefined) : undefined,
      })),
    })
    resultado.value = {
      show: true,
      tipo: data.documento.tipo,
      numero: data.documento.numero,
      total: data.documento.total,
      pdf: data.documento.pdf,
      cliente: data.documento.cliente,
      vidrios: items.value.filter(it => it.vidrio).map(it => it.vidrio),
      doc_id: data.doc_id,
    }
    docEnviar.value = {
      show: false,
      doc: {
        id: data.doc_id,
        tipo_documento_bsale_id: data.documento.tipo === 'Boleta' ? 1 : 5,
        numero_documento_bsale: data.documento.numero,
        cliente: data.documento.cliente,
        email_sugerido: cliente.value?.email || '',
        telefono_sugerido: cliente.value?.telefono || '',
      },
    }
  } catch (e) {
    snackMsg(e.response?.data?.error || 'No se pudo emitir el documento', 'error')
  } finally {
    emitiendo.value = false
  }
}

const docEnviar = ref({ show: false, doc: null })

function nuevaVenta() {
  items.value = []
  cliente.value = null
  pagos.value = [{ forma_pago: 'tarjeta_debito', monto: 0, voucher: '' }]
  observaciones.value = ''
  referencias.value = []
  resultado.value = { show: false, tipo: '', numero: '', total: 0, pdf: '', cliente: '', vidrios: [] }
  docEnviar.value = { show: false, doc: null }
}

// ── Helpers ──────────────────────────────────────────────────────────────
const snack = ref({ show: false, color: 'success', msg: '' })
function snackMsg(msg, color = 'success') { snack.value = { show: true, color, msg } }
const clp = v => new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', maximumFractionDigits: 0 }).format(v || 0)
// Neto con 2 decimales: $20.000,00 (punto miles, coma decimales)
const fmtNeto = v => new Intl.NumberFormat('es-CL', { style: 'currency', currency: 'CLP', minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(v || 0)
</script>

<style scoped>
/* Buscador con dropdown anclado al campo (evita que el menú se escape) */
.prod-search { position: relative; }
.prod-dropdown {
  position: absolute;
  inset-inline: 0;
  inset-block-start: calc(100% + 4px);
  z-index: 20;
  max-block-size: 320px;
  overflow: hidden;
}
/* Resalte al pasar el mouse sobre un producto del dropdown */
.prod-dropdown :deep(.v-list-item) { cursor: pointer; transition: background-color .12s ease; }
.prod-dropdown :deep(.v-list-item:hover) { background: rgba(var(--v-theme-primary), 0.14); }
/* Resalte de la fila recién agregada */
.nuevo-row { animation: flashRow 1.3s ease-out; }
@keyframes flashRow {
  0%   { background-color: rgba(var(--v-theme-success), 0.20); }
  100% { background-color: transparent; }
}
/* Total protagonista */
.total-hero {
  margin-top: 4px;
  background: rgba(var(--v-theme-primary), 0.10);
  color: rgb(var(--v-theme-primary));
}
/* Barra fija de total + CTA en móvil */
.sticky-total {
  position: fixed;
  inset-inline: 0;
  inset-block-end: 0;
  z-index: 5;
  background: rgb(var(--v-theme-surface));
  border-block-start: 1px solid rgba(var(--v-border-color), var(--v-border-opacity));
  box-shadow: 0 -2px 12px rgba(0, 0, 0, 0.08);
}
</style>
