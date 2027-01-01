<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">Exportación</div>
    <div class="text-caption text-grey-7 q-mb-md">Autoriza la exportación final de los lotes ya verificados, indicando a qué país va</div>

    <q-inner-loading :showing="admin.cargando" />

    <div v-if="!admin.cargando && admin.lotesParaExportar.length === 0" class="caja-tema rounded-borders q-pa-xl text-center">
      <q-icon name="local_shipping" size="48px" color="brown-6" class="q-mb-sm" />
      <div class="text-subtitle1 text-brown-9">No hay lotes esperando autorización</div>
      <div class="text-caption text-grey-7" style="max-width: 420px; margin: 0 auto">
        Acá van a aparecer los lotes que el Verificador ya marcó como "Verificado" y todavía no fueron exportados.
      </div>
    </div>

    <q-list v-else bordered separator class="rounded-borders caja-tema">
      <q-item v-for="c in admin.lotesParaExportar" :key="c.id">
        <q-item-section avatar>
          <q-icon name="local_cafe" color="brown-7" size="28px" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ c.codigo_trazabilidad }} · {{ c.variedad_cafe }} · {{ c.cantidad }} kg</q-item-label>
          <q-item-label caption>
            {{ c.parcela?.productor?.nombre_completo }} · {{ c.parcela?.nombre_parcela }}
          </q-item-label>
          <q-item-label caption class="row items-center q-gutter-xs">
            <q-badge color="positive" label="Verificado" />
            <router-link v-if="c.ofertas_aceptadas" to="/administrador/pedidos" class="enlace-pedidos">
              <q-badge color="green-8" text-color="white">
                <q-icon name="verified" size="12px" class="q-mr-xs" />
                {{ c.ofertas_aceptadas === 1 ? 'Aceptaron tu oferta' : `${c.ofertas_aceptadas} aceptaron tu oferta` }}
              </q-badge>
            </router-link>
            <router-link v-if="c.pedidos_abiertos" to="/administrador/pedidos" class="enlace-pedidos">
              <q-badge color="amber-8" text-color="white">
                <q-icon name="shopping_bag" size="12px" class="q-mr-xs" />
                {{ c.pedidos_abiertos === 1 ? '1 comprador lo pidió' : `${c.pedidos_abiertos} compradores lo pidieron` }}
              </q-badge>
            </router-link>
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-btn unelevated no-caps color="brown-8" icon="task_alt" label="Autorizar exportación" @click="abrirDialogoAutorizar(c)" />
        </q-item-section>
      </q-item>
    </q-list>

    <div class="text-h5 text-brown-9 q-mb-xs q-mt-xl">Seguimiento de envío</div>
    <div class="text-caption text-grey-7 q-mb-md">
      Mira por dónde va cada lote y cuándo llega, como en Google Maps. Puedes mandarle un enlace al chofer para que su celular
      comparta la ubicación solo, o ir cargando cada estado a mano.
    </div>

    <div v-if="!admin.cargando && admin.lotesExportados.length === 0" class="caja-tema rounded-borders q-pa-xl text-center">
      <q-icon name="local_shipping" size="48px" color="brown-6" class="q-mb-sm" />
      <div class="text-subtitle1 text-brown-9">Todavía no hay lotes exportados</div>
      <div class="text-caption text-grey-7">Acá vas a poder ir cargando el seguimiento una vez que autorices alguna exportación.</div>
    </div>

    <q-list v-else bordered separator class="rounded-borders caja-tema">
      <q-expansion-item v-for="c in admin.lotesExportados" :id="`lote-${c.id}`" :key="c.id" v-model="abiertos[c.id]" expand-separator class="lote-exportado">
        <template #header>
          <q-item-section avatar>
            <q-icon :name="iconoEstado(ultimoEstado(c))" :color="colorEstado(ultimoEstado(c))" size="28px" />
          </q-item-section>
          <q-item-section>
            <q-item-label>{{ c.codigo_trazabilidad }} · {{ c.variedad_cafe }}</q-item-label>
            <q-item-label caption>
              {{ c.parcela?.productor?.nombre_completo }}
              <template v-if="c.exportacion"> → {{ c.exportacion.ciudad_destino }}, {{ c.exportacion.pais_destino }}</template>
            </q-item-label>
          </q-item-section>
          <q-item-section side>
            <div class="row items-center q-gutter-xs no-wrap">
              <q-badge v-if="c.exportacion?.enlace_chofer_activo && ultimoEstado(c) !== 'entregado'" color="green-7" outline>
                <q-icon name="my_location" size="12px" class="q-mr-xs" />GPS
              </q-badge>
              <q-badge :color="colorEstado(ultimoEstado(c))" :label="etiquetaEstado(ultimoEstado(c)) || 'Sin envío cargado'" />
            </div>
          </q-item-section>
        </template>

        <q-card flat class="caja-tema">
          <q-card-section>
            <!-- A donde va -->
            <div v-if="c.exportacion" class="destino q-mb-md">
              <div class="destino__fila">
                <q-icon :name="iconoMedio(c.exportacion.medio_transporte)" size="20px" color="brown-7" />
                <b>{{ c.exportacion.ciudad_destino }}, {{ c.exportacion.pais_destino }}</b>
                <span class="text-grey-7">· {{ textoMedio(c.exportacion) }}</span>
              </div>
              <div class="text-caption text-grey-8 row items-center q-gutter-x-xs">
                <span>
                  Comprador: {{ c.exportacion.comprador }}
                  <template v-if="c.exportacion.numero_guia"> · N° {{ c.exportacion.numero_guia }}</template>
                </span>
                <q-badge v-if="c.exportacion.cuenta_comprador" color="teal-7" outline>
                  <q-icon name="verified_user" size="12px" class="q-mr-xs" />Con cuenta: lo sigue en «Mis compras»
                  <q-tooltip>{{ c.exportacion.cuenta_comprador.usuario?.email }}</q-tooltip>
                </q-badge>
                <q-btn
                  flat dense no-caps size="sm" color="brown-8"
                  :icon="c.exportacion.cuenta_comprador ? 'swap_horiz' : 'person_search'"
                  :label="c.exportacion.cuenta_comprador ? 'Cambiar' : 'Elegir su cuenta'"
                  @click="abrirDialogoCuenta(c)"
                />
              </div>
              <!-- Lo que dijo el comprador cuando le llegó -->
              <div v-if="c.exportacion.recibido_el" class="llegada q-mt-xs" :class="c.exportacion.llegada === 'con_problemas' ? 'llegada--mal' : 'llegada--bien'">
                <q-icon :name="c.exportacion.llegada === 'con_problemas' ? 'report_problem' : 'thumb_up'" size="16px" />
                <span>
                  <b>{{ c.exportacion.llegada === 'con_problemas' ? 'Le llegó con problemas' : 'Le llegó bien' }}</b>
                  ({{ fechaHoraBolivia(c.exportacion.recibido_el) }})
                  <template v-if="c.exportacion.puntaje_comprador !== null && c.exportacion.puntaje_comprador !== undefined"> · su cata: <b>{{ c.exportacion.puntaje_comprador }} puntos</b></template>
                  <template v-if="c.exportacion.comentario_comprador"> · «{{ c.exportacion.comentario_comprador }}»</template>
                  <router-link v-if="c.exportacion.llegada === 'con_problemas'" to="/administrador/reclamos" class="q-ml-xs">ver reclamo</router-link>
                </span>
              </div>
              <div v-if="c.exportacion.precio_productor_bs" class="text-caption text-grey-8">
                Pagado al productor: <b>{{ formatoBs(c.exportacion.precio_productor_bs) }} Bs por quintal</b>
                <span class="text-grey-6"> · {{ c.exportacion.mostrar_precio ? 'se muestra en el QR' : 'no se muestra en el QR' }}</span>
              </div>
              <q-btn
                v-if="c.exportacion.enlace_seguimiento"
                flat dense no-caps size="sm" color="brown-8" icon="open_in_new"
                label="Ver en la página del transportista"
                type="a" :href="c.exportacion.enlace_seguimiento" target="_blank" rel="noopener noreferrer"
                class="q-mt-xs"
              />
            </div>
            <div v-else class="text-caption text-grey-7 q-mb-md">Este lote se exportó antes de que el sistema guardara el destino.</div>

            <!-- La carga: cuánto va, quién lo lleva y con qué precinto -->
            <div v-if="c.exportacion" class="seccion q-mb-md">
              <div class="seccion__titulo">
                <q-icon name="inventory_2" color="brown-7" size="20px" /> La carga
                <q-space />
                <q-btn
                  v-if="!c.exportacion.recibido_el"
                  flat dense no-caps color="brown-8" :icon="faltaEnCarga(c).length ? 'edit_note' : 'edit'"
                  :label="faltaEnCarga(c).length ? 'Completar datos' : 'Cambiar'" @click="abrirDialogoCarga(c)"
                />
              </div>
              <dl class="carga">
                <div v-for="d in datosCarga(c)" :key="d.nombre" class="carga__dato"><dt>{{ d.nombre }}</dt><dd>{{ d.valor }}</dd></div>
              </dl>
              <div v-if="faltaEnCarga(c).length && !c.exportacion.recibido_el" class="text-caption text-grey-8">Falta: {{ faltaEnCarga(c).join(', ') }}.</div>
              <div v-if="diferencias(c).length" class="llegada llegada--mal q-mt-sm" role="status">
                <q-icon name="report_problem" size="16px" />
                <span><b>No coincide con lo que se mandó:</b> {{ diferencias(c).join(' y ') }}.</span>
              </div>
              <div v-else-if="revisado(c)" class="llegada llegada--bien q-mt-sm">
                <q-icon name="fact_check" size="16px" /><span>{{ revisado(c) }}</span>
              </div>
            </div>

            <!-- Chofer, entrega y documentos -->
            <AccionesEnvio
              :lote="c" :estado="ultimoEstado(c)" :seguimiento="seguimientos[c.id]" :ocupado="ocupadoEnlace === c.id"
              class="q-mb-md"
              @crear-enlace="crearEnlace(c)" @subir-fotos="abrirDialogoFotos(c)" @subir-documento="abrirDialogoDocumento(c)"
              @abrir="cual => abrirVentana(cual, c)"
            />

            <!-- Ruta en el mapa y hora estimada de llegada -->
            <MapaRutaEnvio
              :parcela="c.parcela"
              :envios="c.envios"
              :exportacion="c.exportacion"
              :etiqueta-estado="etiquetaEstado"
              :formatear-fecha="formatearFecha"
              :url-seguimiento="`/administrador/lotes/${c.id}/seguimiento`"
              height="420px"
              class="q-mb-lg"
              :key="c.envios.length"
              @seguimiento="d => (seguimientos[c.id] = d)"
            />

            <div v-if="c.envios.length === 0" class="text-caption text-grey-7 q-mb-sm">
              Este lote todavía no tiene ningún estado de envío cargado.
            </div>
            <q-timeline v-else color="brown-7" class="q-mb-sm">
              <q-timeline-entry
                v-for="(e, i) in c.envios"
                :key="e.id"
                :title="`${i + 1}. ${etiquetaEstado(e.estado)}`"
                :subtitle="formatearFecha(e.fecha)"
                :icon="iconoEstado(e.estado)"
                :color="colorEstado(e.estado)"
              >
                <div v-if="e.lugar"><q-icon name="place" size="16px" color="brown-6" /> {{ e.lugar }}</div>
                <div v-for="(tramo, n) in tramosDe(e)" :key="n" class="text-caption text-grey-7">
                  <q-icon :name="tramo.medio === 'barco' ? 'directions_boat' : 'local_shipping'" size="14px" />
                  {{ textoTramo(tramo, n) }}
                </div>
                <div v-if="e.nota">{{ e.nota }}</div>
                <q-badge v-if="e.confirmado" color="green-8" class="q-mt-xs">
                  <q-icon name="verified" size="13px" class="q-mr-xs" />Confirmado por el comprador
                </q-badge>
              </q-timeline-entry>
            </q-timeline>
            <q-btn
              unelevated no-caps color="brown-8" icon="add_location_alt" label="Agregar estado de envío"
              :disable="ultimoEstado(c) === 'entregado'"
              @click="abrirDialogoEnvio(c)"
            />
          </q-card-section>
        </q-card>
      </q-expansion-item>
    </q-list>

    <!-- Autorizar: a donde va el lote -->
    <q-dialog v-model="dlgAutorizar">
      <q-card class="caja-tema" style="width: 100%; max-width: 540px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Autorizar exportación</div>
          <div class="text-caption text-grey-7">Lote {{ loteAutorizar?.codigo_trazabilidad }} · el lote queda marcado como exportado</div>
        </q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-select
            v-model="formDestino.pais_destino"
            :options="paisesFiltrados"
            label="País de destino"
            use-input hide-selected fill-input input-debounce="0"
            new-value-mode="add-unique"
            outlined dense bg-color="white"
            @filter="filtrarPaises"
            @update:model-value="sugerirMedio"
          />
          <q-input v-model="formDestino.ciudad_destino" label="Ciudad o puerto de destino (ej. Hamburgo)" outlined dense bg-color="white" />
          <q-select
            v-model="formDestino.comprador_id"
            :options="opcionesCompradores"
            emit-value map-options
            label="¿A quién se le vende?"
            hint="Si tiene cuenta, verá el viaje y los documentos en «Mis compras»"
            outlined dense bg-color="white"
            :loading="cargandoCompradores"
            @update:model-value="alElegirComprador"
          >
            <template #option="scope">
              <q-item v-bind="scope.itemProps">
                <q-item-section>
                  <q-item-label>{{ scope.opt.label }}</q-item-label>
                  <q-item-label v-if="scope.opt.detalle" caption>{{ scope.opt.detalle }}</q-item-label>
                </q-item-section>
                <q-item-section v-if="scope.opt.acepto" side>
                  <q-badge color="green-8" label="Aceptó la oferta" />
                </q-item-section>
                <q-item-section v-else-if="scope.opt.pidio" side>
                  <q-badge color="amber-8" label="Lo pidió" />
                </q-item-section>
              </q-item>
            </template>
          </q-select>
          <q-input
            v-if="!formDestino.comprador_id"
            v-model="formDestino.comprador"
            label="Nombre del comprador (empresa)"
            hint="No se muestra en la página pública del QR"
            outlined dense bg-color="white"
          />
          <div>
            <div class="text-caption text-grey-8 q-mb-xs">Cómo viaja</div>
            <q-btn-toggle
              v-model="formDestino.medio_transporte"
              spread no-caps unelevated
              toggle-color="brown-7" color="white" text-color="brown-8"
              class="toggle-medio"
              :options="[
                { label: 'Camión', value: 'camion', icon: 'local_shipping', disable: hayMarEnMedio },
                { label: 'Camión y barco', value: 'barco', icon: 'directions_boat' }
              ]"
            />
            <div class="text-caption text-grey-7 q-mt-xs">
              <template v-if="hayMarEnMedio">
                A {{ formDestino.pais_destino }} no se llega solo en camión, porque hay mar de por medio: va en camión hasta el puerto y de ahí en barco.
              </template>
              <template v-else-if="formDestino.medio_transporte === 'barco'">
                Bolivia no tiene mar: el lote va en camión hasta el puerto y de ahí en barco hasta el destino.
              </template>
              <template v-else>
                Todo el viaje por carretera (para países vecinos como Perú, Chile, Argentina, Brasil o Paraguay).
              </template>
            </div>
          </div>
          <q-select
            v-if="formDestino.medio_transporte === 'barco'"
            v-model="formDestino.puerto_embarque"
            :options="PUERTOS"
            emit-value map-options
            label="Puerto de embarque"
            outlined dense bg-color="white"
          />
          <div class="row q-col-gutter-sm">
            <div class="col-6"><q-input v-model.number="formDestino.kg" type="number" min="0" step="0.01" label="Kilos que se mandan" suffix="kg" outlined dense bg-color="white" /></div>
            <div class="col-6"><q-input v-model.number="formDestino.sacos" type="number" min="1" step="1" label="Sacos (opcional)" outlined dense bg-color="white" /></div>
          </div>
          <div class="text-caption text-grey-7">El chofer, la placa, el precinto y el contenedor se completan después, en «La carga» del lote.</div>
          <q-input
            v-model.number="formDestino.precio_productor_bs"
            type="number" min="0" step="0.01"
            label="Precio pagado al productor (opcional)"
            suffix="Bs por quintal (46 kg)"
            outlined dense bg-color="white"
          />
          <q-checkbox
            v-if="formDestino.precio_productor_bs"
            v-model="formDestino.mostrar_precio"
            color="brown-8" dense
            label="Mostrar el precio en la página pública del QR (comercio justo)"
          />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" icon="task_alt" label="Autorizar" no-caps :loading="autorizando" @click="autorizar" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- La carga: se completa cuando ya se sabe quién la lleva -->
    <q-dialog v-model="dlgCarga">
      <q-card class="caja-tema" style="width: 100%; max-width: 520px">
        <q-card-section>
          <div class="text-h6 text-brown-9">La carga</div>
          <div class="text-caption text-grey-7">Lote {{ loteCarga?.codigo_trazabilidad }}. Llena lo que ya sepas; lo demás lo puedes agregar después.</div>
        </q-card-section>
        <q-card-section class="form-carga">
          <div class="form-carga__par">
            <q-input v-model.number="formCarga.kg" type="number" min="0" step="0.01" label="Kilos" suffix="kg" outlined dense bg-color="white" />
            <q-input v-model.number="formCarga.sacos" type="number" min="1" step="1" label="Sacos" outlined dense bg-color="white" />
          </div>
          <q-input v-model="formCarga.transportista" label="Empresa de transporte" maxlength="120" outlined dense bg-color="white" />
          <div class="form-carga__par">
            <q-input v-model="formCarga.chofer_nombre" label="Nombre del chofer" maxlength="120" outlined dense bg-color="white" />
            <q-input v-model="formCarga.placa" label="Placa del camión" maxlength="20" outlined dense bg-color="white" />
          </div>
          <q-input
            v-model="formCarga.precinto" label="Número de precinto" maxlength="60" outlined dense bg-color="white"
            hint="El sello numerado con el que se cierra el camión o el contenedor. Al recibirlo, el comprador dice si llegó igual."
          />
          <q-input v-model="formCarga.numero_guia" label="N° de contenedor o guía" maxlength="80" outlined dense bg-color="white" />
          <q-input v-model="formCarga.enlace_seguimiento" label="Enlace de seguimiento de la naviera" type="url" outlined dense bg-color="white" hint="La página de rastreo del contenedor (https://…)" />
          <div class="text-caption text-grey-8">
            <q-icon name="lock" size="14px" /> El chofer, la placa, la empresa y el precinto solo los ven tú y el comprador. En el QR no salen.
          </div>
          <div v-if="errorCarga" class="text-negative text-caption" role="alert">{{ errorCarga }}</div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" icon="save" label="Guardar" no-caps :loading="guardandoCarga" @click="guardarCarga" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Lote ya exportado: a qué cuenta de comprador se le vendió -->
    <q-dialog v-model="dlgCuenta">
      <q-card class="caja-tema" style="width: 100%; max-width: 460px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Cuenta del comprador</div>
          <div class="text-caption text-grey-7">
            Lote {{ loteCuenta?.codigo_trazabilidad }}. El comprador que elijas verá el viaje del lote y todos sus documentos en «Mis compras».
          </div>
        </q-card-section>
        <q-card-section>
          <q-select
            v-model="cuentaElegida"
            :options="opcionesCompradores"
            emit-value map-options
            label="Comprador"
            outlined dense bg-color="white"
            :loading="cargandoCompradores"
          >
            <template #option="scope">
              <q-item v-bind="scope.itemProps">
                <q-item-section>
                  <q-item-label>{{ scope.opt.label }}</q-item-label>
                  <q-item-label v-if="scope.opt.detalle" caption>{{ scope.opt.detalle }}</q-item-label>
                </q-item-section>
              </q-item>
            </template>
          </q-select>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" icon="save" label="Guardar" no-caps :loading="guardandoCuenta" @click="guardarCuenta" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Agregar un estado de envio, con su lugar en el mapa -->
    <q-dialog v-model="dlgEnvio">
      <q-card class="caja-tema" style="width: 100%; max-width: 560px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Agregar estado de envío</div>
          <div class="text-caption text-grey-7">Lote {{ loteSeleccionado?.codigo_trazabilidad }}</div>
        </q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-select
            v-model="formEnvio.estado"
            :options="opcionesEstado"
            emit-value map-options
            label="Nuevo estado"
            dense outlined bg-color="white"
            @update:model-value="alElegirEstado"
          />
          <q-input v-model="formEnvio.fecha" label="Fecha" type="date" dense outlined bg-color="white" />
          <div v-if="loteSeleccionado?.exportacion?.medio_transporte === 'barco'">
            <div class="text-caption text-grey-8 q-mb-xs">¿Cómo llegó hasta este punto?</div>
            <q-btn-toggle
              v-model="formEnvio.medio"
              spread no-caps unelevated dense
              toggle-color="brown-7" color="white" text-color="brown-8"
              class="toggle-medio"
              :options="[
                { label: 'Por carretera', value: 'camion', icon: 'local_shipping' },
                { label: 'Por mar', value: 'barco', icon: 'directions_boat' }
              ]"
            />
            <div class="text-caption text-grey-7 q-mt-xs">Con esto el sistema dibuja el camino real (por la carretera o por la ruta de los barcos).</div>
          </div>
          <div class="text-caption text-grey-8">
            <template v-if="formEnvio.estado === 'entregado' && loteSeleccionado?.exportacion?.lat_destino">
              Se entregó en <b>{{ loteSeleccionado.exportacion.ciudad_destino }}, {{ loteSeleccionado.exportacion.pais_destino }}</b>. Si fue en otro lugar, búscalo o marca el punto en el mapa.
            </template>
            <template v-else>¿Dónde está el lote ahora? Si estás con él, toca "Usar mi ubicación actual"; si no, búscalo o marca el punto en el mapa.</template>
          </div>
          <MapaCafe
            v-if="dlgEnvio"
            height="260px"
            buscador
            :solo-bolivia="false"
            texto-buscador="Buscar un lugar (ej. Puerto de Arica)"
            gps-al-inicio
            texto-marcar-aqui="Usar mi ubicación actual"
            :centro="centroDialogo"
            :zoom="5"
            @listo="alListoMapaEnvio"
            @resultado="r => marcarPunto(r.lat, r.lng, false, r.lugar || r.titulo)"
            @marcar-aqui="p => marcarPunto(p.lat, p.lng, true)"
          />
          <q-input v-model="formEnvio.lugar" label="Lugar (ej. Puerto de Arica, Chile)" dense outlined bg-color="white">
            <template v-if="formEnvio.lat !== null" #append>
              <q-chip dense removable color="brown-1" text-color="brown-9" icon="place" @remove="quitarPunto">
                {{ formEnvio.lat.toFixed(4) }}, {{ formEnvio.lng.toFixed(4) }}
              </q-chip>
            </template>
          </q-input>
          <q-input v-model="formEnvio.nota" label="Nota (opcional)" hint="La ve también quien escanee el QR" type="textarea" rows="2" dense outlined bg-color="white" />
          <div v-if="formEnvio.estado === 'entregado' && loteSeleccionado?.exportacion">
            <div class="text-caption text-grey-8 q-mb-xs">Foto de los sacos entregados (opcional, sirve de prueba)</div>
            <ElegirFotos v-model="fotosEnvio" :ya="misFotos(loteSeleccionado)" :ocupado="guardandoEnvio" />
          </div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" label="Guardar" no-caps :loading="guardandoEnvio" @click="guardarEnvio" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- El detalle de una tarjeta: chofer, entrega o documentos -->
    <q-dialog v-model="ventana.abierta">
      <q-card v-if="loteVentana" class="caja-tema" style="width: 100%; max-width: 560px">
        <q-card-section class="row items-start no-wrap q-pb-sm">
          <div class="col">
            <div class="text-h6 text-brown-9">{{ TITULOS_VENTANA[ventana.cual] }}</div>
            <div class="text-caption text-grey-7">Lote {{ loteVentana.codigo_trazabilidad }}</div>
          </div>
          <q-btn v-close-popup flat round dense icon="close" color="brown-8" aria-label="Cerrar" />
        </q-card-section>

        <q-card-section v-if="ventana.cual === 'chofer'" class="q-pt-none">
          <template v-if="loteVentana.exportacion.enlace_chofer_activo">
            <div class="entrega__estado q-mb-sm">
              <q-icon :name="loteVentana.exportacion.chofer_acepto_el ? 'how_to_reg' : 'hourglass_empty'" :color="loteVentana.exportacion.chofer_acepto_el ? 'green-8' : 'amber-9'" size="18px" />
              <span class="text-body2 text-grey-8">
                {{ loteVentana.exportacion.chofer_acepto_el ? `El chofer aceptó compartir su ubicación (${fechaHoraBolivia(loteVentana.exportacion.chofer_acepto_el)}).` : 'El chofer todavía no abrió el enlace o no aceptó compartir su ubicación.' }}
              </span>
            </div>
            <div class="ventana__botones">
              <q-btn unelevated no-caps color="green-8" icon="chat" label="Enviar por WhatsApp" :loading="ocupadoEnlace === loteVentana.id" @click="enviarWhatsapp(loteVentana)" />
              <q-btn outline no-caps color="brown-8" icon="content_copy" label="Copiar enlace" :loading="ocupadoEnlace === loteVentana.id" @click="copiarEnlace(loteVentana)" />
              <q-btn flat no-caps color="negative" icon="link_off" label="Desactivar" @click="desactivarEnlace(loteVentana)" />
            </div>
            <div class="text-caption text-grey-8 q-mt-md">
              El lugar exacto solo lo ven tú y el comprador del lote; el QR dice nada más «cerca de Oruro», por ejemplo.
              Si se queda sin señal, el celular guarda los puntos y los manda al volver. En la campana te avisamos si lleva 2 horas sin señal,
              si está parado hace 3 horas, si se sale de la ruta y cuando llega.
            </div>
          </template>
          <template v-else>
            <div class="text-body2 text-grey-8 q-mb-md">El enlace está desactivado: el chofer ya no comparte su ubicación.</div>
            <q-btn unelevated no-caps color="green-8" icon="add_link" label="Crear enlace nuevo" :loading="ocupadoEnlace === loteVentana.id" @click="crearEnlace(loteVentana)" />
          </template>
        </q-card-section>

        <q-card-section v-else-if="ventana.cual === 'entrega'" class="q-pt-none">
          <div class="entrega__estado q-mb-md">
            <q-icon :name="entregaDe(loteVentana).icono" :color="entregaDe(loteVentana).color" size="18px" />
            <span class="text-body2 text-grey-8">{{ entregaDe(loteVentana).texto }}</span>
          </div>
          <FotosEntrega
            v-if="loteVentana.fotos_entrega?.length"
            :fotos="loteVentana.fotos_entrega" ruta="/administrador/fotos-entrega" yo="cooperativa" :borrables="['cooperativa', 'chofer']"
            class="q-mb-md"
            @borrada="id => (loteVentana.fotos_entrega = loteVentana.fotos_entrega.filter(f => f.id !== id))"
          />
          <q-btn v-if="misFotos(loteVentana) < MAX_FOTOS" unelevated no-caps color="brown-8" icon="add_a_photo" label="Subir foto de la entrega" @click="abrirDialogoFotos(loteVentana)" />
        </q-card-section>

        <q-card-section v-else class="q-pt-none">
          <q-list bordered separator class="rounded-borders lista-documentos">
            <q-item v-for="d in loteVentana.documentos || []" :key="d.id">
              <q-item-section avatar>
                <q-icon :name="/\.pdf$/i.test(d.nombre_archivo || '') ? 'picture_as_pdf' : 'image'" color="brown-7" />
              </q-item-section>
              <q-item-section>
                <q-item-label>{{ nombreDocumento(d) }}</q-item-label>
                <q-item-label caption>
                  {{ [d.entidad, d.numero ? 'N° ' + d.numero : '', d.fecha_emision ? formatearFecha(d.fecha_emision) : '', d.publico ? 'lo ve el comprador' : ''].filter(Boolean).join(' · ') }}
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap">
                  <q-btn flat round dense icon="download" color="brown-8" aria-label="Descargar" @click="descargar(d)"><q-tooltip>Descargar</q-tooltip></q-btn>
                  <q-btn flat round dense icon="delete" color="negative" aria-label="Eliminar" @click="eliminarDocumento(loteVentana, d)"><q-tooltip>Eliminar</q-tooltip></q-btn>
                </div>
              </q-item-section>
            </q-item>
            <q-item v-for="d in documentosQueFaltan(loteVentana)" :key="d.value">
              <q-item-section avatar><q-icon name="radio_button_unchecked" color="grey-6" /></q-item-section>
              <q-item-section>
                <q-item-label class="text-grey-8">{{ d.label }}</q-item-label>
                <q-item-label caption>Falta subirlo</q-item-label>
              </q-item-section>
              <q-item-section side><q-btn flat dense no-caps color="brown-8" label="Subir" @click="abrirDialogoDocumento(loteVentana, d.value)" /></q-item-section>
            </q-item>
          </q-list>
          <q-btn outline no-caps color="brown-8" icon="upload_file" label="Subir otro documento" class="q-mt-md" @click="abrirDialogoDocumento(loteVentana, 'otro')" />
        </q-card-section>
      </q-card>
    </q-dialog>

    <!-- Subir fotos de la entrega -->
    <q-dialog v-model="dlgFotos" :persistent="subiendoFotos">
      <q-card class="caja-tema" style="width: 100%; max-width: 460px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Fotos de la entrega</div>
          <div class="text-caption text-grey-7">
            Lote {{ loteFotos?.codigo_trazabilidad }}. Por ejemplo, la que te mandó el transportista por WhatsApp.
            {{ loteFotos?.exportacion?.cuenta_comprador ? 'También las ve el comprador; no salen en la página del QR.' : 'No salen en la página del QR.' }}
          </div>
        </q-card-section>
        <q-card-section class="q-pt-none">
          <ElegirFotos v-model="fotosNuevas" :ya="misFotos(loteFotos)" :ocupado="subiendoFotos" />
          <div v-if="errorFotos" class="text-negative text-caption q-mt-sm" role="alert">{{ errorFotos }}</div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps :disable="subiendoFotos" v-close-popup />
          <q-btn unelevated color="brown-8" icon="upload" label="Subir" no-caps :disable="!fotosNuevas.length" :loading="subiendoFotos" @click="subirFotosNuevas" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Subir un documento de exportacion -->
    <q-dialog v-model="dlgDocumento">
      <q-card class="caja-tema" style="width: 100%; max-width: 500px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Subir documento de exportación</div>
          <div class="text-caption text-grey-7">Lote {{ loteDocumento?.codigo_trazabilidad }} · PDF, JPG o PNG de hasta 5 MB</div>
        </q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-select
            v-model="formDocumento.tipo"
            :options="TIPOS_DOCUMENTO"
            emit-value map-options
            label="Documento"
            outlined dense bg-color="white"
            @update:model-value="t => (formDocumento.publico = t !== 'declaracion_aduana')"
          />
          <q-input v-if="formDocumento.tipo === 'otro'" v-model="formDocumento.nombre" label="Nombre del documento" outlined dense bg-color="white" />
          <q-input v-model="formDocumento.numero" label="Número (opcional)" outlined dense bg-color="white" />
          <q-input v-model="formDocumento.fecha_emision" label="Fecha de emisión (opcional)" type="date" :max="hoyISO()" outlined dense bg-color="white" />
          <q-file
            v-model="formDocumento.archivo"
            label="Archivo"
            accept=".pdf,.jpg,.jpeg,.png"
            :max-file-size="5 * 1024 * 1024"
            outlined dense bg-color="white"
            @rejected="() => $q.notify({ type: 'negative', message: 'El archivo tiene que ser PDF, JPG o PNG de hasta 5 MB.' })"
          >
            <template #prepend><q-icon name="attach_file" /></template>
          </q-file>
          <q-toggle v-model="formDocumento.publico" color="green-7" label="El comprador lo puede descargar desde el QR" />
          <div v-if="formDocumento.tipo === 'declaracion_aduana' && formDocumento.publico" class="text-caption text-orange-9">
            Ojo: la declaración de exportación suele tener precios y datos del comprador.
          </div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" icon="upload" label="Subir" no-caps :loading="subiendo" @click="subirDocumento" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, reactive, computed, onMounted, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar, copyToClipboard } from 'quasar'
import L from 'leaflet'
import { useAdministradorStore } from '@/stores/administrador'
import { aFecha, hoyISO } from '@/utils/fechas'
import { buscarLugares, nombreDelPunto } from '@/utils/nominatim'
import { iconoPin } from '@/utils/capasMapa'
import { mensajeDeError } from '@/utils/descargas'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import AccionesEnvio from '@/components/AccionesEnvio.vue'
import MapaRutaEnvio from '@/components/mapa/MapaRutaEnvio.vue'
import ElegirFotos from '@/components/ElegirFotos.vue'
import FotosEntrega from '@/components/FotosEntrega.vue'
import { api } from '@/boot/axios'
import { alCambiarDatos } from '@/utils/enVivo'
import { esVecino, llegaPorTierra, tramosDe } from '@/utils/transporte'
import { MAX_FOTOS, subirFotos } from '@/utils/fotos'

const $q = useQuasar()
const admin = useAdministradorStore()
const route = useRoute()
const router = useRouter()

// Lo ultimo que se supo de cada lote (posicion, llegada estimada, medio sugerido)
const seguimientos = reactive({})

// ---------- Autorizar: a donde va el lote ----------
// Paises que suelen comprar cafe boliviano de especialidad (se puede escribir otro)
const PAISES = ['Alemania', 'Estados Unidos', 'Bélgica', 'Países Bajos', 'Francia', 'Reino Unido', 'Italia', 'España', 'Suiza', 'Suecia', 'Noruega', 'Dinamarca', 'Japón', 'Corea del Sur', 'China', 'Taiwán', 'Australia', 'Canadá', 'Chile', 'Perú', 'Argentina', 'Brasil', 'Paraguay']
// A los vecinos se llega por carretera; al resto, en camion hasta un puerto y en barco
// Bolivia no tiene mar: los puertos por donde sale el cafe (en el backend, config/rutas.php)
const PUERTOS = [
  { value: 'arica', label: 'Arica (Chile) · el más usado' },
  { value: 'iquique', label: 'Iquique (Chile)' },
  { value: 'ilo', label: 'Ilo (Perú)' },
  { value: 'matarani', label: 'Matarani (Perú)' }
]
const paisesFiltrados = ref(PAISES)
function filtrarPaises (texto, actualizar) {
  actualizar(() => {
    const t = texto.toLowerCase()
    paisesFiltrados.value = PAISES.filter(p => p.toLowerCase().includes(t))
  })
}

// Fecha con hora, en hora de Bolivia
function fechaHoraBolivia (iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleString('es-BO', { timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

const dlgAutorizar = ref(false)
const autorizando = ref(false)
const loteAutorizar = ref(null)
const formDestino = ref({})

function abrirDialogoAutorizar (c, compradorId = null) {
  loteAutorizar.value = c
  formDestino.value = {
    pais_destino: '', ciudad_destino: '', comprador: '', comprador_id: null, medio_transporte: 'barco', puerto_embarque: 'arica',
    // Si no se cambia, va todo lo que queda en el inventario
    kg: Number(c.inventario?.cantidad_disponible ?? c.cantidad) || null, sacos: null,
    precio_productor_bs: null, mostrar_precio: true
  }
  dlgAutorizar.value = true
  // Quién pidió este lote (para marcarlo en la lista de compradores)
  pidieron.value = new Set()
  aceptaron.value = new Set()
  const pedidos = c.pedidos_abiertos
    ? admin.cargarPedidos('abiertos')
      .then(lista => {
        const deEste = lista.filter(p => p.cosecha_id === c.id && p.tipo !== 'muestra')
        pidieron.value = new Set(deEste.map(p => p.comprador?.id))
        aceptaron.value = new Set(deEste.filter(p => p.estado === 'aceptado').map(p => p.comprador?.id))
      })
      .catch(() => { /* sin la marca "Lo pidió" */ })
    : Promise.resolve()
  Promise.all([cargarCompradores(), pedidos]).then(() => {
    // si no vino elegido y uno solo aceptó la oferta, se le pone a él
    const elegido = compradorId || (aceptaron.value.size === 1 ? [...aceptaron.value][0] : null)
    if (elegido && !formDestino.value.comprador_id && admin.compradores.some(x => x.id === elegido)) {
      formDestino.value.comprador_id = elegido
      alElegirComprador(elegido)
    }
  })
}

// ---------- Comprador con cuenta ----------
const cargandoCompradores = ref(false)
const pidieron = ref(new Set())
const aceptaron = ref(new Set())
async function cargarCompradores () {
  cargandoCompradores.value = true
  try {
    await admin.cargarCompradores()
  } catch {
    $q.notify({ type: 'warning', message: 'No se pudo cargar la lista de compradores: puedes escribir el nombre.' })
  } finally {
    cargandoCompradores.value = false
  }
}
const opcionesCompradores = computed(() => [
  { label: 'No tiene cuenta (escribo su nombre)', value: null },
  ...[...admin.compradores]
    .sort((a, b) => (Number(aceptaron.value.has(b.id)) * 2 + Number(pidieron.value.has(b.id))) - (Number(aceptaron.value.has(a.id)) * 2 + Number(pidieron.value.has(a.id))))
    .map(x => ({
      label: x.nombre_mostrar,
      value: x.id,
      detalle: [x.empresa ? x.nombre : null, [x.ciudad, x.pais].filter(Boolean).join(', '), x.email].filter(Boolean).join(' · '),
      pidio: pidieron.value.has(x.id),
      acepto: aceptaron.value.has(x.id)
    }))
])
// Con cuenta: su nombre sale de la cuenta y, si falta, se sugiere su país como destino
function alElegirComprador (id) {
  const x = admin.compradores.find(c => c.id === id)
  if (!x) return
  formDestino.value.comprador = x.nombre_mostrar
  if (!formDestino.value.pais_destino && x.pais) {
    formDestino.value.pais_destino = x.pais
    sugerirMedio(x.pais)
  }
  if (!formDestino.value.ciudad_destino && x.ciudad) formDestino.value.ciudad_destino = x.ciudad
}

const dlgCuenta = ref(false)
const loteCuenta = ref(null)
const cuentaElegida = ref(null)
const guardandoCuenta = ref(false)
function abrirDialogoCuenta (c) {
  loteCuenta.value = c
  cuentaElegida.value = c.exportacion?.cuenta_comprador?.id || null
  pidieron.value = new Set()
  dlgCuenta.value = true
  cargarCompradores()
}
async function guardarCuenta () {
  guardandoCuenta.value = true
  try {
    const data = await admin.asignarComprador(loteCuenta.value.id, cuentaElegida.value)
    $q.notify({ type: 'positive', message: data.message })
    dlgCuenta.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar el comprador.' })
  } finally {
    guardandoCuenta.value = false
  }
}

function sugerirMedio (pais) {
  formDestino.value.medio_transporte = esVecino(pais) ? 'camion' : 'barco'
}
// Un camión no puede cruzar el mar: con esos países solo se deja «Camión y barco»
const hayMarEnMedio = computed(() => !!formDestino.value.pais_destino && !llegaPorTierra(formDestino.value.pais_destino))

async function autorizar () {
  const f = formDestino.value
  if (!f.pais_destino || !f.ciudad_destino || (!f.comprador_id && !f.comprador)) {
    $q.notify({ type: 'negative', message: 'Completa el país, la ciudad o puerto y el comprador.' })
    return
  }
  autorizando.value = true
  try {
    // Punto del destino para el mapa de la ruta (si no se encuentra, se guarda igual sin punto)
    let punto = {}
    try {
      const [lugar] = await buscarLugares(`${f.ciudad_destino}, ${f.pais_destino}`, { limite: 1 })
      if (lugar) punto = { lat_destino: lugar.lat, lng_destino: lugar.lng }
    } catch { /* sin conexion al buscador: va sin punto */ }
    const tienePrecio = f.precio_productor_bs !== null && f.precio_productor_bs !== ''
    await admin.autorizarExportacion(loteAutorizar.value.id, {
      ...f,
      comprador_id: f.comprador_id || null,
      puerto_embarque: f.medio_transporte === 'barco' ? f.puerto_embarque : null,
      kg: f.kg || null,
      sacos: f.sacos || null,
      precio_productor_bs: tienePrecio ? f.precio_productor_bs : null,
      mostrar_precio: tienePrecio ? f.mostrar_precio : true,
      ...punto
    })
    $q.notify({ type: 'positive', message: `Exportación autorizada hacia ${f.ciudad_destino}, ${f.pais_destino}.` })
    if (!punto.lat_destino) {
      $q.notify({ type: 'warning', message: 'No se encontró el destino en el mapa: la hora de llegada no se podrá calcular.' })
    }
    dlgAutorizar.value = false
    admin.cargarLotesExportados()
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo autorizar la exportación.' })
  } finally {
    autorizando.value = false
  }
}

// ---------- La carga ----------
const kilos = kg => `${Number(kg).toLocaleString('es-BO')} kg`
function datosCarga (c) {
  const x = c.exportacion
  return [
    ['Cuánto va', [x.kg || c.cantidad ? kilos(x.kg || c.cantidad) : '', x.sacos ? (x.sacos === 1 ? '1 saco' : `${x.sacos} sacos`) : ''].filter(Boolean).join(' · ')],
    ['Chofer', x.chofer_nombre],
    ['Placa', x.placa],
    ['Empresa', x.transportista],
    ['Precinto', x.precinto],
    ['Contenedor', x.numero_guia]
  ].filter(([, valor]) => valor).map(([nombre, valor]) => ({ nombre, valor }))
}
function faltaEnCarga (c) {
  const x = c.exportacion
  return [['sacos', x.sacos], ['chofer', x.chofer_nombre], ['placa', x.placa], ['precinto', x.precinto]].filter(([, v]) => !v).map(([n]) => n)
}
// Lo que el comprador recibió contra lo que salió (igual que Exportacion::noCoincide en el servidor)
function diferencias (c) {
  const x = c.exportacion
  const conto = x.sacos_recibidos !== null && x.sacos_recibidos !== undefined
  return [
    x.sacos && conto && x.sacos_recibidos !== x.sacos ? `salieron ${x.sacos} sacos y le llegaron ${x.sacos_recibidos}` : '',
    x.precinto_llegada === 'mal' ? 'el precinto llegó roto o con otro número' : ''
  ].filter(Boolean)
}
function revisado (c) {
  const x = c.exportacion
  const partes = [
    x.sacos && x.sacos_recibidos === x.sacos ? `contó los ${x.sacos} sacos` : '',
    x.precinto_llegada === 'ok' ? 'el precinto llegó con el mismo número y sin romper' : ''
  ].filter(Boolean)
  return partes.length ? `El comprador lo revisó: ${partes.join(' y ')}.` : ''
}

const CAMPOS_CARGA = ['kg', 'sacos', 'transportista', 'chofer_nombre', 'placa', 'precinto', 'numero_guia', 'enlace_seguimiento']
const dlgCarga = ref(false)
const loteCarga = ref(null)
const formCarga = ref({})
const guardandoCarga = ref(false)
const errorCarga = ref('')
function abrirDialogoCarga (c) {
  loteCarga.value = c
  formCarga.value = Object.fromEntries(CAMPOS_CARGA.map(k => [k, c.exportacion[k] ?? '']))
  if (!formCarga.value.kg) formCarga.value.kg = Number(c.cantidad) || ''
  errorCarga.value = ''
  dlgCarga.value = true
}
async function guardarCarga () {
  guardandoCarga.value = true
  errorCarga.value = ''
  try {
    const datos = Object.fromEntries(CAMPOS_CARGA.map(k => [k, formCarga.value[k] === '' ? null : formCarga.value[k]]))
    const { message } = await admin.guardarCarga(loteCarga.value.id, datos)
    $q.notify({ type: 'positive', message })
    dlgCarga.value = false
  } catch (err) {
    errorCarga.value = err.response?.data?.message || 'No se pudo guardar. Revisa tu conexión.'
  } finally {
    guardandoCarga.value = false
  }
}

// ---------- Estados del envio ----------
const etiquetasEstado = { listo_transporte: 'Listo para transporte', en_transito: 'En tránsito', en_aduana: 'En aduana', entregado: 'Entregado al comprador' }
const coloresEstado = { listo_transporte: 'grey-7', en_transito: 'blue-7', en_aduana: 'orange-8', entregado: 'positive' }
const iconosEstado = { listo_transporte: 'inventory_2', en_transito: 'local_shipping', en_aduana: 'fact_check', entregado: 'check_circle' }
const opcionesEstado = Object.entries(etiquetasEstado).map(([value, label]) => ({ value, label }))
// "avion" queda solo para mostrar los envios viejos
const MEDIOS = { barco: ['Camión y barco', 'directions_boat'], avion: ['Avión', 'flight'], camion: ['Camión', 'local_shipping'] }

function ultimoEstado (c) {
  return c.envios?.length ? c.envios[c.envios.length - 1].estado : null
}
function etiquetaEstado (estado) {
  return etiquetasEstado[estado] || ''
}
function colorEstado (estado) {
  return coloresEstado[estado] || 'grey-6'
}
function iconoEstado (estado) {
  return iconosEstado[estado] || 'local_shipping'
}
function iconoMedio (medio) {
  return MEDIOS[medio]?.[1] || 'local_shipping'
}
function textoMedio (x) {
  if (x.medio_transporte === 'barco') return x.puerto_embarque ? `Camión hasta ${x.puerto_embarque.replace(/^Puerto de /, '')} y barco` : 'Camión y barco'
  return MEDIOS[x.medio_transporte]?.[0] || x.medio_transporte
}
function textoTramo (tramo, n = 0) {
  const km = Number(tramo.km).toLocaleString('es-BO')
  const como = tramo.medio === 'barco' ? 'Por mar' : 'Por carretera'
  const fuente = { aproximada: ' (aproximado, en línea recta)', gps: ' (según el GPS del chofer)' }[tramo.fuente] || ''
  return `${como} · ${km} km${n ? '' : ' desde el punto anterior'}${fuente}`
}
function formatoBs (n) {
  return Number(n).toLocaleString('es-BO', { minimumFractionDigits: 2, maximumFractionDigits: 2 })
}
function formatearFecha (fecha) {
  if (!fecha) return ''
  return aFecha(fecha).toLocaleDateString('es-BO')
}

// ---------- Las tarjetas (chofer, entrega, documentos) y su ventana ----------
const TITULOS_VENTANA = { chofer: 'Ubicación en vivo del chofer', entrega: 'Entrega', documentos: 'Documentos de exportación' }
const ventana = reactive({ abierta: false, cual: 'chofer', loteId: null })
// Siempre el de la lista, que se pone al día sola
const loteVentana = computed(() => admin.lotesExportados.find(c => c.id === ventana.loteId) || null)
function abrirVentana (cual, c) {
  Object.assign(ventana, { abierta: true, cual, loteId: c.id })
}

// ---------- La entrega ----------
function entregaDe (c) {
  const x = c.exportacion
  const conCuenta = !!x.cuenta_comprador
  if (x.recibido_el) return { icono: 'verified', color: 'green-8', texto: `El comprador confirmó que le llegó (${fechaHoraBolivia(x.recibido_el)}).` }
  if (ultimoEstado(c) === 'entregado') {
    return conCuenta
      ? { icono: 'schedule', color: 'amber-9', texto: 'Lo marcaste como entregado. Falta que el comprador confirme desde su cuenta que le llegó.' }
      : { icono: 'check_circle', color: 'green-8', texto: 'Lo marcaste como entregado. Este comprador no tiene cuenta para confirmarlo: guarda una foto como prueba.' }
  }
  return conCuenta
    ? { icono: 'info', color: 'brown-6', texto: 'Cuando el comprador toque «Ya me llegó» en su cuenta, el envío pasa solo a Entregado y te avisamos en la campana.' }
    : { icono: 'info', color: 'brown-6', texto: 'Este comprador no tiene cuenta: cuando te avise que le llegó, agrega el estado «Entregado» con una foto de los sacos.' }
}
const misFotos = c => (c?.fotos_entrega || []).filter(f => f.subida_por === 'cooperativa').length

const dlgFotos = ref(false)
const loteFotos = ref(null)
const fotosNuevas = ref([])
const subiendoFotos = ref(false)
const errorFotos = ref('')
function abrirDialogoFotos (c) {
  loteFotos.value = c
  fotosNuevas.value = []
  errorFotos.value = ''
  dlgFotos.value = true
}
// Sube y las suma a la lista (que se pudo haber puesto al día mientras tanto)
async function mandarFotos (loteId, fotos) {
  const r = await subirFotos(`/administrador/lotes/${loteId}/fotos-entrega`, fotos)
  const lote = admin.lotesExportados.find(c => c.id === loteId)
  if (lote) {
    const tenia = lote.fotos_entrega || []
    lote.fotos_entrega = [...tenia, ...r.subidas.filter(s => !tenia.some(f => f.id === s.id))]
    if (loteFotos.value?.id === loteId) loteFotos.value = lote
  }
  return r
}
async function subirFotosNuevas () {
  subiendoFotos.value = true
  errorFotos.value = ''
  const { subidas, faltan, error } = await mandarFotos(loteFotos.value.id, fotosNuevas.value)
  subiendoFotos.value = false
  fotosNuevas.value = faltan
  if (error) {
    const motivo = error.response?.data?.message || 'Revisa tu conexión.'
    errorFotos.value = `${subidas.length ? `Se subieron ${subidas.length}, pero falta${faltan.length === 1 ? '' : 'n'} ${faltan.length}. ` : 'No se pudo subir. '}${motivo}`
    return
  }
  $q.notify({ type: 'positive', icon: 'photo_camera', message: subidas.length === 1 ? 'Foto subida.' : `${subidas.length} fotos subidas.` })
  dlgFotos.value = false
}

const dlgEnvio = ref(false)
const fotosEnvio = ref([])
const guardandoEnvio = ref(false)
const loteSeleccionado = ref(null)
const formEnvio = ref({ estado: 'listo_transporte', fecha: hoyISO(), nota: '', lugar: '', lat: null, lng: null, medio: 'camion' })
let mapaEnvio = null
let pinEnvio = null

// El mapa del dialogo arranca donde esta el lote ahora (GPS del chofer, ultima etapa o la parcela)
const centroDialogo = computed(() => {
  const c = loteSeleccionado.value
  const desde = seguimientos[c?.id]?.estimacion?.desde
  if (desde?.lat !== undefined && desde?.lat !== null) return [Number(desde.lat), Number(desde.lng)]
  const ultimo = [...(c?.envios || [])].reverse().find(e => e.lat !== null && e.lat !== undefined)
  if (ultimo) return [Number(ultimo.lat), Number(ultimo.lng)]
  const [lat, lng] = (c?.parcela?.ubicacion || '').split(',').map(x => parseFloat(x))
  return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : [-16.5, -66.5]
})

// Entregado y todavía sin ninguna etapa por mar: lo último que hizo fue el viaje en barco
function alElegirEstado (estado) {
  const c = loteSeleccionado.value
  if (estado === 'entregado' && c?.exportacion?.medio_transporte === 'barco' && !c.envios.some(e => tramosDe(e).some(t => t.medio === 'barco'))) {
    formEnvio.value.medio = 'barco'
  }
}

async function abrirDialogoEnvio (c) {
  loteSeleccionado.value = c
  const siguiente = { null: 'listo_transporte', listo_transporte: 'en_transito', en_transito: 'en_aduana', en_aduana: 'entregado' }
  formEnvio.value = {
    estado: siguiente[ultimoEstado(c)] || 'listo_transporte', fecha: hoyISO(), nota: '', lugar: '', lat: null, lng: null,
    medio: seguimientos[c.id]?.medio_sugerido || 'camion'
  }
  mapaEnvio = null
  pinEnvio = null
  fotosEnvio.value = []
  dlgEnvio.value = true
  // Si todavia no se habia pedido, se pregunta al servidor por donde va (camion o barco)
  if (!seguimientos[c.id] && c.exportacion?.medio_transporte === 'barco') {
    try {
      const { data } = await api.get(`/administrador/lotes/${c.id}/seguimiento`)
      seguimientos[c.id] = data
      formEnvio.value.medio = data.medio_sugerido || 'camion'
    } catch { /* se queda en camion */ }
  }
}

function alListoMapaEnvio (m) {
  mapaEnvio = m
  m.on('click', e => marcarPunto(e.latlng.lat, e.latlng.lng, true))
}

// Marca donde esta el lote: con el GPS, tocando el mapa o eligiendo un lugar del buscador.
// Si no se escribio el lugar, se completa solo con el nombre del punto.
async function marcarPunto (lat, lng, buscarNombre, nombre = '') {
  formEnvio.value.lat = lat
  formEnvio.value.lng = lng
  if (mapaEnvio) {
    if (pinEnvio) pinEnvio.setLatLng([lat, lng])
    else pinEnvio = L.marker([lat, lng], { icon: iconoPin }).addTo(mapaEnvio)
  }
  if (nombre) formEnvio.value.lugar = nombre
  else if (buscarNombre && !formEnvio.value.lugar) {
    const texto = await nombreDelPunto(lat, lng)
    if (texto && !formEnvio.value.lugar) formEnvio.value.lugar = texto
  }
}

function quitarPunto () {
  formEnvio.value.lat = null
  formEnvio.value.lng = null
  pinEnvio?.remove()
  pinEnvio = null
}

async function guardarEnvio () {
  guardandoEnvio.value = true
  try {
    const lote = loteSeleccionado.value
    const datos = { ...formEnvio.value }
    if (lote.exportacion?.medio_transporte !== 'barco') delete datos.medio
    const { envio } = await admin.agregarEstadoEnvio(lote.id, datos)
    delete seguimientos[lote.id]
    const recorrido = tramosDe(envio).map(textoTramo).join(' + ')
    $q.notify({ type: 'positive', message: recorrido ? `Estado agregado · ${recorrido}.` : 'Estado de envío agregado.' })
    if (datos.estado === 'entregado' && fotosEnvio.value.length) {
      const { faltan, error } = await mandarFotos(lote.id, fotosEnvio.value)
      if (error) {
        $q.notify({
          type: 'warning', timeout: 9000,
          message: `El estado quedó guardado, pero no se ${faltan.length === 1 ? 'subió 1 foto' : `subieron ${faltan.length} fotos`}: ${error.response?.data?.message || 'revisa tu conexión.'} Súbela en la tarjeta «Entrega».`
        })
      }
    }
    dlgEnvio.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo agregar el estado.' })
  } finally {
    guardandoEnvio.value = false
  }
}

// ---------- Enlace del chofer ----------
const ocupadoEnlace = ref(null)

function urlChofer (token) {
  return `${window.location.origin}${window.location.pathname}#/chofer/${token}`
}

async function tokenDe (c) {
  ocupadoEnlace.value = c.id
  try {
    return await admin.verEnlaceChofer(c.id)
  } finally {
    ocupadoEnlace.value = null
  }
}

async function crearEnlace (c) {
  ocupadoEnlace.value = c.id
  try {
    const token = await admin.crearEnlaceChofer(c.id)
    abrirVentana('chofer', c) // lo que sigue: mandárselo
    try {
      await copyToClipboard(urlChofer(token))
      $q.notify({ type: 'positive', message: 'Enlace creado y copiado. Mándaselo al chofer.' })
    } catch {
      $q.notify({ type: 'positive', message: 'Enlace creado. Mándaselo al chofer por WhatsApp.' })
    }
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo crear el enlace.' })
  } finally {
    ocupadoEnlace.value = null
  }
}

async function copiarEnlace (c) {
  try {
    const token = await tokenDe(c)
    if (!token) throw new Error()
    await copyToClipboard(urlChofer(token))
    $q.notify({ type: 'positive', message: 'Enlace copiado.' })
  } catch {
    $q.notify({ type: 'negative', message: 'No se pudo copiar el enlace.' })
  }
}

async function enviarWhatsapp (c) {
  // La ventana se abre antes de esperar al servidor: si no, el navegador la bloquea
  const ventana = window.open('', '_blank')
  try {
    const token = await tokenDe(c)
    if (!token) throw new Error()
    const texto = `Hola, para el envío del lote ${c.codigo_trazabilidad} abre este enlace en tu celular, lee lo que se comparte y toca "Acepto y empiezo". Déjalo abierto durante el viaje. Al entregar el café, desde ahí mismo mandas la foto de los sacos: ${urlChofer(token)}`
    const url = `https://wa.me/?text=${encodeURIComponent(texto)}`
    if (ventana) {
      ventana.opener = null
      ventana.location.href = url
    } else window.open(url, '_blank', 'noopener')
  } catch {
    ventana?.close()
    $q.notify({ type: 'negative', message: 'No se pudo obtener el enlace.' })
  }
}

function desactivarEnlace (c) {
  $q.dialog({
    title: 'Desactivar enlace del chofer',
    message: 'El celular del chofer va a dejar de mandar su ubicación. Si después quieres volver a seguirlo, tienes que crear un enlace nuevo.',
    cancel: { label: 'Cancelar', flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: 'Desactivar', unelevated: true, noCaps: true, color: 'negative' }
  }).onOk(async () => {
    try {
      await admin.quitarEnlaceChofer(c.id)
      $q.notify({ type: 'positive', message: 'Enlace desactivado.' })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo desactivar.' })
    }
  })
}

// ---------- Documentos de exportacion ----------
const TIPOS_DOCUMENTO = [
  { value: 'fitosanitario', label: 'Certificado fitosanitario (SENASAG)' },
  { value: 'certificado_origen', label: 'Certificado de origen (SENAVEX)' },
  { value: 'declaracion_aduana', label: 'Declaración de exportación (Aduana Nacional)' },
  { value: 'otro', label: 'Otro documento' }
]
const NOMBRES_DOCUMENTO = { fitosanitario: 'Certificado fitosanitario', certificado_origen: 'Certificado de origen', declaracion_aduana: 'Declaración de exportación' }
function nombreDocumento (d) {
  return d.nombre || NOMBRES_DOCUMENTO[d.tipo] || 'Documento'
}

const dlgDocumento = ref(false)
const subiendo = ref(false)
const loteDocumento = ref(null)
const formDocumento = ref({})

const documentosQueFaltan = c => TIPOS_DOCUMENTO.filter(t => t.value !== 'otro' && !(c.documentos || []).some(d => d.tipo === t.value))

function abrirDialogoDocumento (c, tipo = documentosQueFaltan(c)[0]?.value || 'otro') {
  loteDocumento.value = c
  // La declaración de aduana suele tener precios: por defecto no sale en el QR
  formDocumento.value = { tipo, nombre: '', numero: '', fecha_emision: '', publico: tipo !== 'declaracion_aduana', archivo: null }
  dlgDocumento.value = true
}

async function subirDocumento () {
  const f = formDocumento.value
  if (!f.archivo) {
    $q.notify({ type: 'negative', message: 'Elige el archivo del documento.' })
    return
  }
  if (f.tipo === 'otro' && !f.nombre) {
    $q.notify({ type: 'negative', message: 'Escribe el nombre del documento.' })
    return
  }
  subiendo.value = true
  try {
    await admin.subirDocumento(loteDocumento.value.id, { ...f, nombre: f.tipo === 'otro' ? f.nombre : null })
    $q.notify({ type: 'positive', message: 'Documento subido.' })
    dlgDocumento.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo subir el documento.' })
  } finally {
    subiendo.value = false
  }
}

async function descargar (d) {
  try {
    await admin.descargarDocumento(d)
  } catch (err) {
    $q.notify({ type: 'negative', message: await mensajeDeError(err, 'No se pudo descargar el documento.') })
  }
}

function eliminarDocumento (c, d) {
  $q.dialog({
    title: 'Eliminar documento',
    message: `¿Eliminar "${nombreDocumento(d)}" del lote ${c.codigo_trazabilidad}?`,
    cancel: { label: 'Cancelar', flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: 'Eliminar', unelevated: true, noCaps: true, color: 'negative' }
  }).onOk(async () => {
    try {
      await admin.eliminarDocumento(c.id, d.id)
      $q.notify({ type: 'positive', message: 'Documento eliminado.' })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo eliminar.' })
    }
  })
}

alCambiarDatos(() => Promise.all([admin.cargarLotesExportados(), admin.cargarLotesParaExportar()]))

// Desde la campana llega con ?ver=ID: se abre ese lote y se baja hasta él
const abiertos = reactive({})
async function verLote () {
  const id = Number(route.query.ver)
  if (!id) return
  // Se limpia la dirección: así otro aviso del mismo lote vuelve a funcionar
  await router.replace({ query: {} }).catch(() => {})
  if (!admin.lotesExportados.some(c => c.id === id)) await admin.cargarLotesExportados().catch(() => {})
  if (!admin.lotesExportados.some(c => c.id === id)) {
    $q.notify({ type: 'warning', message: 'Ese lote ya no está en la lista de exportados.' })
    return
  }
  abiertos[id] = true
  // Recién cuando terminó de abrirse; además, al limpiar la dirección el
  // sistema sube solo hasta arriba y le ganaba a esta bajada
  setTimeout(() => document.getElementById(`lote-${id}`)?.scrollIntoView({ behavior: 'smooth', block: 'start' }), 350)
}
watch(() => route.query.ver, verLote)

onMounted(async () => {
  const exportados = admin.cargarLotesExportados().catch(() => {})
  await admin.cargarLotesParaExportar().catch(() => {})
  if (route.query.ver) {
    await exportados
    verLote()
  }
  // Viene de "Venderle" en Pedidos: se abre la autorización de ese lote con su comprador
  const loteId = Number(route.query.lote)
  if (loteId) {
    const compradorId = Number(route.query.comprador) || null
    // Primero se limpia la dirección: Quasar cierra los diálogos al cambiar la ruta
    await router.replace({ query: {} }).catch(() => {})
    const c = admin.lotesParaExportar.find(x => x.id === loteId)
    if (c) abrirDialogoAutorizar(c, compradorId)
    else $q.notify({ type: 'warning', message: 'Ese lote ya no está esperando autorización (quizás ya se exportó).' })
  }
})
</script>

<style scoped>
.llegada {
  display: flex;
  gap: 6px;
  align-items: flex-start;
  padding: 6px 10px;
  border-radius: 8px;
  font-size: .82rem;
}
.llegada--bien {
  background: rgba(46, 125, 50, 0.1);
  color: #1b5e20;
}
.llegada--mal {
  background: rgba(198, 40, 40, 0.1);
  color: #b71c1c;
}
.lote-exportado {
  scroll-margin-top: 76px; /* que no quede tapado por la barra de arriba */
}
.entrega__estado {
  display: flex;
  gap: 8px;
  align-items: flex-start;
}
.entrega__estado .q-icon {
  margin-top: 1px;
}
.carga {
  display: flex;
  flex-wrap: wrap;
  gap: 8px 28px;
  margin: 6px 0 4px;
}
.carga__dato dt {
  font-size: 0.75rem;
  color: #6d4c41;
}
.carga__dato dd {
  margin: 0;
  font-weight: 600;
  color: #3e2723;
}
html[data-tema="oscuro"] .carga__dato dt {
  color: #cabfae;
}
html[data-tema="oscuro"] .carga__dato dd {
  color: #f3e9dc;
}
.enlace-pedidos {
  text-decoration: none;
}
.destino {
  padding: 12px 14px;
  border: 1px solid rgba(184, 132, 42, 0.35);
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.45);
}
.destino__fila {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  color: #4a3a2a;
}
.toggle-medio {
  border: 1px solid rgba(139, 69, 19, 0.35);
  border-radius: 12px;
}
.seccion {
  padding: 12px 14px;
  border: 1px solid rgba(184, 132, 42, 0.3);
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.35);
}
.seccion__titulo {
  display: flex;
  align-items: center;
  gap: 6px;
  margin-bottom: 4px;
  font-weight: 600;
  color: #4a3a2a;
}
html[data-tema="oscuro"] .destino,
html[data-tema="oscuro"] .seccion {
  background: rgba(255, 255, 255, 0.05);
  border-color: rgba(224, 168, 74, 0.25);
}
html[data-tema="oscuro"] .destino__fila,
html[data-tema="oscuro"] .seccion__titulo {
  color: #f0dfc0;
}
html[data-tema="oscuro"] .llegada--bien {
  background: rgba(102, 187, 106, 0.14);
  color: #a5d6a7;
}
html[data-tema="oscuro"] .llegada--mal {
  background: rgba(239, 83, 80, 0.16);
  color: #ef9a9a;
}
.ventana__botones {
  display: flex;
  flex-wrap: wrap;
  gap: 10px;
}
.lista-documentos {
  background: rgba(255, 255, 255, 0.55);
}
html[data-tema="oscuro"] .lista-documentos {
  background: rgba(255, 255, 255, 0.05);
}
.form-carga {
  display: grid;
  gap: 12px;
}
.form-carga__par {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 12px;
}
</style>
