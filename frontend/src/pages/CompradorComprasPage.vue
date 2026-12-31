<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">{{ t.titulo }}</div>
    <div class="text-caption text-grey-7 q-mb-md">{{ t.ayuda }}</div>

    <div v-if="comprador.cargandoCompras && !comprador.compras.length" class="row justify-center q-pa-xl">
      <q-spinner-dots size="40px" color="brown-7" />
    </div>

    <div v-else-if="!comprador.compras.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="local_shipping" size="40px" color="brown-6" />
      <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.vacioTitulo }}</div>
      <div class="text-body2 text-grey-7">{{ t.vacioTexto }}</div>
      <q-btn unelevated no-caps color="brown-8" icon="local_cafe" :label="t.verCafe" class="q-mt-md" to="/comprador" />
    </div>

    <q-card v-for="l in comprador.compras" v-else :key="l.id" flat bordered class="caja-tema compra q-mb-lg">
      <q-card-section class="row items-start q-col-gutter-sm">
        <div class="col-12 col-sm">
          <div class="row items-center q-gutter-x-sm">
            <div class="text-h6 text-brown-9">{{ l.variedad_cafe || t.cafe }}</div>
            <q-chip dense square :color="estado(l).color" text-color="white" :icon="estado(l).icono">{{ estado(l).nombre }}</q-chip>
          </div>
          <div class="text-caption text-grey-7">
            {{ l.codigo_trazabilidad }}<template v-if="lugarParcela(l.parcela)"> · {{ lugarParcela(l.parcela) }}</template>
            <template v-if="l.parcela?.altitud_msnm"> · {{ num(l.parcela.altitud_msnm, 0) }} {{ t.msnm }}</template>
          </div>
          <div class="text-body2 text-grey-8 q-mt-xs">
            <q-icon :name="l.exportacion?.medio_transporte === 'barco' ? 'directions_boat' : 'local_shipping'" size="18px" />
            {{ t.medios[l.exportacion?.medio_transporte] || t.transporte }} {{ t.a }}
            <b>{{ [l.exportacion?.ciudad_destino, l.exportacion?.pais_destino].filter(Boolean).join(', ') }}</b>
            <template v-if="l.exportacion?.puerto_embarque"> · {{ t.salePor }} {{ l.exportacion.puerto_embarque }}</template>
          </div>
          <!-- Cuánto viene, quién lo lleva y cómo va cerrado -->
          <div class="carga q-mt-sm">
            <span v-if="cuanto(l)" class="carga__dato carga__dato--fuerte"><q-icon name="inventory_2" size="16px" />{{ cuanto(l) }}</span>
            <span v-if="quienLleva(l)" class="carga__dato"><q-icon name="badge" size="16px" />{{ t.loLleva }}: {{ quienLleva(l) }}</span>
            <span v-if="l.exportacion?.precinto" class="carga__dato"><q-icon name="lock" size="16px" />{{ t.precinto }}: {{ l.exportacion.precinto }}</span>
            <span v-if="l.exportacion?.numero_guia" class="carga__dato"><q-icon name="view_in_ar" size="16px" />{{ t.contenedor }}: {{ l.exportacion.numero_guia }}</span>
          </div>
        </div>
        <div class="col-12 col-sm-auto row q-gutter-sm items-start">
          <q-btn v-if="l.exportacion?.enlace_seguimiento" outline no-caps color="brown-8" icon="open_in_new" :label="t.naviera" :href="l.exportacion.enlace_seguimiento" target="_blank" rel="noopener" />
          <q-btn outline no-caps color="brown-8" icon="travel_explore" :label="t.verHistoria" :to="`/trazabilidad/${l.codigo_trazabilidad}`" />
        </div>
      </q-card-section>

      <!-- ¿Cómo te llegó? -->
      <q-card-section v-if="!l.exportacion?.recibido_el" class="q-pt-none">
        <div class="llegada" :class="{ 'llegada--resaltada': entregado(l) }">
          <q-icon :name="entregado(l) ? 'where_to_vote' : 'inventory'" size="26px" :color="entregado(l) ? 'green-8' : 'brown-6'" />
          <div class="col">
            <div class="text-subtitle2 text-brown-9">{{ entregado(l) ? t.llegoTitulo : t.cuandoLlegue }}</div>
            <div class="text-caption text-grey-8">{{ entregado(l) ? t.llegoAyuda : t.cuandoLlegueAyuda }}</div>
          </div>
          <q-btn :unelevated="entregado(l)" :outline="!entregado(l)" no-caps color="green-8" icon="task_alt" :label="t.yaMeLlego" @click="abrirRecibido(l)" />
        </div>
      </q-card-section>
      <q-card-section v-else class="q-pt-none">
        <div class="llegada" :class="l.exportacion.llegada === 'bien' ? 'llegada--bien' : 'llegada--problema'">
          <q-icon :name="l.exportacion.llegada === 'bien' ? 'sentiment_satisfied' : 'report_problem'" size="26px" :color="l.exportacion.llegada === 'bien' ? 'green-8' : 'orange-9'" />
          <div class="col">
            <div class="text-subtitle2 text-brown-9">
              {{ l.exportacion.llegada === 'bien' ? t.llegoBien : t.llegoProblemas }} · {{ fechaIdioma(l.exportacion.recibido_el) }}
            </div>
            <div class="text-caption text-grey-8">
              <template v-if="l.exportacion.puntaje_comprador !== null">{{ t.tuPuntaje(num(l.exportacion.puntaje_comprador, 2)) }}</template>
              <template v-if="l.exportacion.comentario_comprador"><template v-if="l.exportacion.puntaje_comprador !== null"> · </template>"{{ l.exportacion.comentario_comprador }}"</template>
            </div>
            <div v-if="contado(l)" class="text-caption" :class="noCoincide(l) ? 'no-coincide' : 'text-grey-8'">
              <q-icon v-if="noCoincide(l)" name="report_problem" size="15px" /> {{ contado(l) }}
            </div>
          </div>
          <div class="row items-center">
            <q-btn flat no-caps color="brown-8" icon="edit" :label="misFotos(l) < MAX_FOTOS ? t.cambiarFotos : t.cambiar" @click="abrirRecibido(l)" />
            <q-btn v-if="puedeDeshacer(l)" flat no-caps color="grey-8" icon="undo" :label="t.meEquivoque" :loading="deshaciendo === l.id" @click="deshacer(l)" />
          </div>
        </div>
      </q-card-section>

      <q-card-section v-if="l.fotos_entrega?.length" class="q-pt-none">
        <div class="text-subtitle2 text-brown-8 q-mb-xs">{{ t.fotos }}</div>
        <FotosEntrega :fotos="l.fotos_entrega" ruta="/comprador/fotos-entrega" yo="comprador" :borrables="['comprador']" :idioma="idioma" @borrada="comprador.cargarCompras()" />
      </q-card-section>

      <q-separator />

      <q-card-section class="row q-col-gutter-lg">
        <div class="col-12 col-md-7">
          <MapaRutaEnvio
            :parcela="l.parcela"
            :envios="l.envios || []"
            :exportacion="l.exportacion"
            :etiqueta-estado="e => t.envios[e]?.nombre || e"
            :formatear-fecha="f => fechaIdioma(f)"
            :url-seguimiento="`/comprador/compras/${l.id}/seguimiento`"
            :idioma="idioma"
            :mostrar-pasos="false"
            quien="comprador"
            height="400px"
            @seguimiento="d => (viajes[l.id] = d.viaje)"
          />
        </div>

        <div class="col-12 col-md-5">
          <PasosViaje v-if="viajes[l.id]" :viaje="viajes[l.id]" :exportacion="l.exportacion" :idioma="idioma" quien="comprador" class="q-mb-md" />
          <q-expansion-item v-if="l.envios?.length" dense dense-toggle icon="edit_note" :label="t.registro(l.envios.length)" header-class="registro__titulo" class="registro">
          <q-timeline color="brown-7" class="q-mt-none">
            <q-timeline-entry
              v-for="e in l.envios"
              :key="e.id"
              :title="t.envios[e.estado]?.nombre || e.estado"
              :subtitle="fechaIdioma(e.fecha)"
              :icon="ESTILO_ENVIO[e.estado]?.icono || 'local_shipping'"
              :color="ESTILO_ENVIO[e.estado]?.color || 'grey-6'"
            >
              <div v-if="e.lugar" class="text-body2"><q-icon name="place" size="15px" color="brown-6" /> {{ e.lugar }}</div>
              <div v-for="(tramo, i) in tramosDe(e)" :key="i" class="text-caption text-grey-7">
                <q-icon :name="tramo.medio === 'barco' ? 'directions_boat' : 'local_shipping'" size="14px" />
                {{ tramo.medio === 'barco' ? t.porMar : t.porCarretera }}: {{ num(tramo.km, 0) }} km
              </div>
              <q-badge v-if="e.confirmado" color="green-8" class="q-mt-xs">
                <q-icon name="verified" size="13px" class="q-mr-xs" />{{ t.loConfirmaste }}
              </q-badge>
              <div v-if="e.nota" class="text-body2">{{ e.nota }}</div>
            </q-timeline-entry>
          </q-timeline>
          </q-expansion-item>
          <div v-else-if="!viajes[l.id]" class="text-body2 text-grey-7 q-mb-md">{{ t.sinViaje }}</div>

          <div class="text-subtitle2 text-brown-8 q-mt-md q-mb-xs">{{ t.documentos }}</div>
          <q-list dense separator class="rounded-borders">
            <!-- La ubicación de la parcela para la norma europea contra la deforestación -->
            <q-item v-if="l.parcela?.ubicacion || l.parcela?.poligono" class="q-px-none">
              <q-item-section avatar><q-icon name="map" color="teal-8" /></q-item-section>
              <q-item-section>
                <q-item-label>{{ t.parcelaArchivo }}</q-item-label>
                <q-item-label caption>
                  {{ t.parcelaAyuda }}
                  <template v-if="l.parcela?.deforestacion === 'sin_deforestacion'"> · <span class="text-teal-8">{{ t.sinDeforestacion }}</span></template>
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <q-btn flat dense no-caps icon="download" color="teal-8" :label="t.bajar" :loading="bajandoParcela === l.id" @click="bajarParcela(l)" />
              </q-item-section>
            </q-item>
            <q-item v-for="d in l.documentos || []" :key="d.id" class="q-px-none">
              <q-item-section avatar><q-icon name="description" color="brown-7" /></q-item-section>
              <q-item-section>
                <q-item-label>{{ d.nombre || t.tiposDocumento[d.tipo] || d.tipo }}</q-item-label>
                <q-item-label caption>
                  {{ [d.entidad, d.numero ? 'N° ' + d.numero : '', d.fecha_emision ? fechaIdioma(d.fecha_emision) : ''].filter(Boolean).join(' · ') }}
                  <q-badge v-if="!d.publico" color="brown-6" class="q-ml-xs">{{ t.soloParaTi }}</q-badge>
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <q-btn flat dense no-caps icon="download" color="brown-8" :label="t.bajar" :loading="bajando === d.id" @click="bajar(l, d)" />
              </q-item-section>
            </q-item>
          </q-list>
          <div v-if="!l.documentos?.length" class="text-caption text-grey-7 q-mt-xs">{{ t.sinDocumentos }}</div>

          <!-- Reclamos -->
          <div class="row items-center q-mt-md q-mb-xs">
            <div class="text-subtitle2 text-brown-8">{{ t.reclamos }}</div>
            <q-space />
            <q-btn flat dense no-caps color="orange-9" icon="support_agent" :label="t.tengoProblema" @click="abrirReclamo(l)" />
          </div>
          <div v-if="!l.reclamos?.length" class="text-caption text-grey-7">{{ t.sinReclamos }}</div>
          <div v-for="r in l.reclamos || []" :key="r.id" class="reclamo">
            <div class="row items-center no-wrap">
              <div class="text-caption text-grey-7 col">{{ fechaIdioma(r.created_at, true) }}</div>
              <q-badge :color="r.estado === 'atendido' ? 'green-7' : 'amber-8'">{{ r.estado === 'atendido' ? t.atendido : t.pendiente }}</q-badge>
            </div>
            <div class="text-body2">{{ r.mensaje }}</div>
            <div v-if="r.respuesta" class="reclamo__respuesta">
              <div class="mensaje__quien">{{ t.cooperativa }}</div>
              {{ r.respuesta }}
            </div>
          </div>

          <div v-if="l.exportacion?.precio_productor_bs" class="text-caption text-grey-7 q-mt-md">
            <q-icon name="payments" size="15px" /> {{ t.precioProductor(num(l.exportacion.precio_productor_bs, 2)) }}
          </div>
        </div>
      </q-card-section>
    </q-card>

    <!-- "Ya me llegó" -->
    <q-dialog v-model="dlgRecibido.abierto" :persistent="dlgRecibido.guardando">
      <q-card class="caja-tema dialogo">
        <q-card-section class="row items-start no-wrap q-gutter-sm">
          <q-avatar color="green-8" text-color="white" icon="task_alt" size="40px" />
          <div class="col">
            <div class="text-h6 text-brown-9">{{ t.recibidoTitulo }}</div>
            <div class="text-caption text-grey-7">{{ dlgRecibido.lote?.codigo_trazabilidad }}</div>
          </div>
        </q-card-section>
        <q-card-section class="q-pt-none">
          <div class="column q-gutter-xs q-mb-md">
            <q-radio v-model="dlgRecibido.llegada" val="bien" color="green-8" :label="t.opcionBien" />
            <q-radio v-model="dlgRecibido.llegada" val="con_problemas" color="orange-9" :label="t.opcionProblemas" />
          </div>
          <q-input
            v-if="dlgRecibido.pideFecha"
            v-model="dlgRecibido.fecha"
            type="date" stack-label outlined dense
            :max="hoyISO()"
            :label="t.queDia"
            class="q-mb-md"
          />
          <!-- ¿Llegó lo mismo que salió? -->
          <q-input
            v-model.number="dlgRecibido.sacos"
            type="number" min="0" step="1" inputmode="numeric" outlined dense
            :label="t.sacosLabel"
            :hint="loteRecibido?.exportacion?.sacos ? t.sacosSalieron(loteRecibido.exportacion.sacos) : undefined"
            class="q-mb-md"
          />
          <div v-if="faltanSacos" class="aviso-diferencia q-mb-md" role="status">
            <q-icon name="report_problem" size="18px" /> {{ t.sacosDistintos(loteRecibido.exportacion.sacos, Number(dlgRecibido.sacos)) }}
          </div>
          <div v-if="loteRecibido?.exportacion?.precinto" class="q-mb-md">
            <div class="text-body2 text-brown-9">{{ t.precintoPregunta(loteRecibido.exportacion.precinto) }}</div>
            <div class="column q-gutter-xs">
              <q-radio v-for="o in ['ok', 'mal', 'no_vi']" :key="o" v-model="dlgRecibido.precinto" :val="o" dense :color="o === 'mal' ? 'orange-9' : 'green-8'" :label="t.precintoOpciones[o]" />
            </div>
          </div>
          <div class="text-body2 text-brown-9 q-mb-xs">{{ t.fotosLabel }}</div>
          <ElegirFotos v-model="dlgRecibido.fotos" :ya="misFotos(loteRecibido)" :ocupado="dlgRecibido.guardando" :idioma="idioma" class="q-mb-md" />
          <q-input v-model.number="dlgRecibido.puntaje" type="number" min="0" max="100" step="0.25" outlined dense :label="t.puntajeLabel" :hint="t.puntajeHint" class="q-mb-md" />
          <q-input
            v-model="dlgRecibido.comentario"
            type="textarea"
            autogrow
            outlined
            dense
            maxlength="1000"
            :label="dlgRecibido.llegada === 'con_problemas' ? t.queProblema : t.comentarioLabel"
            :placeholder="dlgRecibido.llegada === 'con_problemas' ? t.problemaEjemplo : t.comentarioEjemplo"
          />
          <div class="text-caption text-grey-7 q-mt-xs">
            {{ dlgRecibido.llegada === 'con_problemas' ? t.seVuelveReclamo : t.loVen }}
          </div>
          <div v-if="loteRecibido && !entregado(loteRecibido)" class="text-caption text-grey-8 q-mt-xs">
            <q-icon name="where_to_vote" size="15px" color="green-8" /> {{ t.pasaSolo }}
          </div>
          <div v-if="dlgRecibido.error" class="text-negative text-caption q-mt-sm" role="alert">{{ dlgRecibido.error }}</div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <span class="text-caption text-grey-8 q-mr-auto" role="status">{{ dlgRecibido.guardando ? (dlgRecibido.avance || t.guardando) : '' }}</span>
          <q-btn flat no-caps color="grey-8" :label="t.volver" :disable="dlgRecibido.guardando" v-close-popup />
          <q-btn unelevated no-caps color="green-8" icon="check" :label="t.guardar" :loading="dlgRecibido.guardando" @click="guardarRecibido" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- "Tengo un problema" -->
    <q-dialog v-model="dlgReclamo.abierto">
      <q-card class="caja-tema dialogo">
        <q-card-section class="row items-start no-wrap q-gutter-sm">
          <q-avatar color="orange-9" text-color="white" icon="support_agent" size="40px" />
          <div class="col">
            <div class="text-h6 text-brown-9">{{ t.reclamoTitulo }}</div>
            <div class="text-caption text-grey-7">{{ dlgReclamo.lote?.codigo_trazabilidad }}</div>
          </div>
        </q-card-section>
        <q-card-section class="q-pt-none">
          <q-input v-model="dlgReclamo.mensaje" type="textarea" autogrow outlined dense maxlength="1000" :label="t.queProblema" :placeholder="t.problemaEjemplo" />
          <div class="text-caption text-grey-7 q-mt-xs">{{ t.reclamoAyuda }}</div>
          <div v-if="dlgReclamo.error" class="text-negative text-caption q-mt-sm" role="alert">{{ dlgReclamo.error }}</div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="grey-8" :label="t.volver" v-close-popup />
          <q-btn unelevated no-caps color="orange-9" icon="send" :label="t.enviar" :loading="dlgReclamo.guardando" @click="enviarReclamo" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useCompradorStore } from '@/stores/comprador'
import MapaRutaEnvio from '@/components/mapa/MapaRutaEnvio.vue'
import ElegirFotos from '@/components/ElegirFotos.vue'
import FotosEntrega from '@/components/FotosEntrega.vue'
import PasosViaje from '@/components/PasosViaje.vue'
import { formatoNumero, lugarParcela } from '@/utils/cafe'
import { mensajeDeError } from '@/utils/descargas'
import { idioma, localeIdioma, useTextos, fechaIdioma } from '@/utils/idioma'
import { alCambiarDatos } from '@/utils/enVivo'
import { hoyISO } from '@/utils/fechas'
import { MAX_FOTOS, subirFotos } from '@/utils/fotos'
import { tramosDe } from '@/utils/transporte'

const $q = useQuasar()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Mis compras',
    ayuda: 'El café que te vendieron: dónde está ahora, cuándo llega, todos sus documentos y cómo te llegó.',
    vacioTitulo: 'Todavía no tienes compras',
    vacioTexto: 'Cuando la cooperativa te venda un lote, aparece aquí con su viaje en vivo y sus documentos.',
    verCafe: 'Ver el café disponible',
    cafe: 'Café',
    msnm: 'msnm',
    medios: { camion: 'En camión', barco: 'En camión y barco' },
    transporte: 'Transporte',
    a: 'a',
    salePor: 'sale por',
    contenedor: 'Contenedor',
    loLleva: 'Lo lleva',
    placa: p => `placa ${p}`,
    precinto: 'Precinto',
    sacos: n => n === 1 ? '1 saco' : `${n} sacos`,
    llegaronSacos: (llegaron, salieron) => salieron ? `Contaste ${llegaron} de ${salieron} sacos` : `Contaste ${llegaron} sacos`,
    precintoLlego: { ok: 'el precinto llegó bien', mal: 'el precinto llegó roto o con otro número', no_vi: 'no revisaste el precinto' },
    registro: n => n === 1 ? 'Lo que registró la cooperativa (1)' : `Lo que registró la cooperativa (${n})`,
    naviera: 'Naviera',
    verHistoria: 'Ver su historia',
    autorizada: 'Exportación autorizada',
    llegoTitulo: 'Tu café llegó: ¿cómo lo recibiste?',
    cuandoLlegue: 'Cuando te llegue, cuéntanos cómo vino',
    llegoAyuda: 'La cooperativa y el productor ven si llegó bien y el puntaje que le diste.',
    cuandoLlegueAyuda: 'Toca «Ya me llegó»: el envío pasa solo a Entregado y le avisamos a la cooperativa.',
    yaMeLlego: 'Ya me llegó',
    llegoBien: 'Llegó bien',
    llegoProblemas: 'Llegó con problemas',
    tuPuntaje: p => `Tu puntaje: ${p}`,
    cambiar: 'Cambiar',
    cambiarFotos: 'Cambiar o agregar fotos',
    meEquivoque: 'Me equivoqué, no llegó',
    deshacerTitulo: '¿Todavía no te llegó?',
    deshacerTexto: 'Se quitan tu confirmación, tu puntaje y tus fotos, y el envío vuelve a como estaba.',
    deshacerSi: 'Sí, todavía no llegó',
    fotos: 'Fotos de la entrega',
    loConfirmaste: 'Lo confirmaste tú',
    porMar: 'Por mar',
    porCarretera: 'Por carretera',
    sinViaje: 'La exportación ya está autorizada. Cuando el camión salga, aquí ves cada paso.',
    documentos: 'Documentos',
    parcelaArchivo: 'Ubicación de la parcela (EUDR)',
    parcelaAyuda: 'Archivo GeoJSON para la declaración de la norma europea contra la deforestación',
    sinDeforestacion: 'Sin deforestación',
    soloParaTi: 'Solo para ti',
    bajar: 'Bajar',
    sinDocumentos: 'Todavía no se subió ningún otro documento.',
    reclamos: 'Reclamos',
    tengoProblema: 'Tengo un problema',
    sinReclamos: 'Si algo no está bien con este lote, cuéntaselo a la cooperativa aquí.',
    atendido: 'Atendido',
    pendiente: 'Pendiente',
    cooperativa: 'La cooperativa',
    precioProductor: p => `Al productor se le pagó ${p} Bs por quintal.`,
    tiposDocumento: {
      fitosanitario: 'Certificado fitosanitario',
      certificado_origen: 'Certificado de origen',
      declaracion_aduana: 'Declaración de exportación',
      otro: 'Documento'
    },
    envios: {
      listo_transporte: { nombre: 'Listo para viajar' },
      en_transito: { nombre: 'En camino' },
      en_aduana: { nombre: 'En aduana' },
      entregado: { nombre: 'Entregado' }
    },
    recibidoTitulo: '¿Cómo te llegó el café?',
    queDia: '¿Qué día llegó?',
    faltaDia: 'Pon el día en que llegó.',
    sacosLabel: '¿Cuántos sacos llegaron? (opcional)',
    sacosSalieron: n => `Salieron ${n === 1 ? '1 saco' : `${n} sacos`}`,
    sacosDistintos: (salieron, llegaron) => `Salieron ${salieron} y contaste ${llegaron}: le avisamos a la cooperativa.`,
    sacosMal: 'Los sacos tienen que ser un número entero.',
    precintoPregunta: n => `Salió cerrado con el precinto ${n}. ¿Llegó igual?`,
    precintoOpciones: { ok: 'Sí, el mismo número y sin romper', mal: 'No, está roto o tiene otro número', no_vi: 'No lo revisé' },
    fotosLabel: 'Fotos de los sacos (opcional)',
    pasaSolo: 'Al guardar, el envío pasa a Entregado y le avisamos a la cooperativa.',
    guardando: 'Guardando…',
    subiendoFoto: (i, n) => `Subiendo foto ${i} de ${n}…`,
    fotosFaltan: (n, motivo) => `Ya quedó guardado que te llegó, pero ${n === 1 ? 'falta 1 foto' : `faltan ${n} fotos`}: ${motivo} Toca Guardar para intentar otra vez.`,
    opcionBien: 'Llegó bien',
    opcionProblemas: 'Llegó con problemas',
    puntajeLabel: 'Tu puntaje de taza (opcional)',
    puntajeHint: 'Escala SCA de 0 a 100',
    comentarioLabel: 'Comentario (opcional)',
    comentarioEjemplo: 'Por ejemplo: muy buen café, lo volvemos a pedir',
    queProblema: '¿Qué pasó?',
    problemaEjemplo: 'Por ejemplo: dos sacos llegaron mojados',
    loVen: 'Lo que escribas y tus fotos los ven la cooperativa y el productor. Las fotos no salen en la página del QR.',
    seVuelveReclamo: 'Le llega a la cooperativa como reclamo y te responde aquí. El productor también lo ve. Las fotos no salen en la página del QR.',
    reclamoTitulo: 'Tengo un problema con este lote',
    reclamoAyuda: 'Le llega a la cooperativa; te responde aquí y por correo.',
    faltaProblema: 'Cuéntanos qué problema tuvo.',
    faltaMensaje: 'Cuéntanos qué pasó.',
    puntajeMal: 'El puntaje va de 0 a 100.',
    volver: 'Volver',
    guardar: 'Guardar',
    enviar: 'Enviar',
    errorRed: 'No se pudo. Revisa tu conexión.',
    errorBajar: 'No se pudo bajar el archivo.',
    errorCarga: 'No se pudieron cargar tus compras. Revisa tu conexión.'
  },
  en: {
    titulo: 'My purchases',
    ayuda: 'The coffee you bought: where it is now, when it arrives, all its documents and how it arrived.',
    vacioTitulo: 'You have no purchases yet',
    vacioTexto: 'When the cooperative sells you a lot, it shows up here with its live journey and its documents.',
    verCafe: 'See the available coffee',
    cafe: 'Coffee',
    msnm: 'masl',
    medios: { camion: 'By truck', barco: 'By truck and ship' },
    transporte: 'Transport',
    a: 'to',
    salePor: 'ships from',
    contenedor: 'Container',
    loLleva: 'Carried by',
    placa: p => `plate ${p}`,
    precinto: 'Seal',
    sacos: n => n === 1 ? '1 bag' : `${n} bags`,
    llegaronSacos: (llegaron, salieron) => salieron ? `You counted ${llegaron} of ${salieron} bags` : `You counted ${llegaron} bags`,
    precintoLlego: { ok: 'the seal arrived intact', mal: 'the seal arrived broken or with another number', no_vi: 'you did not check the seal' },
    registro: n => `What the cooperative recorded (${n})`,
    naviera: 'Shipping line',
    verHistoria: 'See its story',
    autorizada: 'Export authorized',
    llegoTitulo: 'Your coffee arrived: how did you receive it?',
    cuandoLlegue: 'When it arrives, tell us how it came',
    llegoAyuda: 'The cooperative and the producer see whether it arrived well and the score you gave it.',
    cuandoLlegueAyuda: 'Tap “It arrived”: the shipment changes to Delivered by itself and we let the cooperative know.',
    yaMeLlego: 'It arrived',
    llegoBien: 'Arrived well',
    llegoProblemas: 'Arrived with problems',
    tuPuntaje: p => `Your score: ${p}`,
    cambiar: 'Edit',
    cambiarFotos: 'Edit or add photos',
    meEquivoque: 'My mistake, it has not arrived',
    deshacerTitulo: 'It has not arrived yet?',
    deshacerTexto: 'Your confirmation, your score and your photos are removed, and the shipment goes back to how it was.',
    deshacerSi: 'Yes, it has not arrived',
    fotos: 'Delivery photos',
    loConfirmaste: 'Confirmed by you',
    porMar: 'By sea',
    porCarretera: 'By road',
    sinViaje: 'The export is authorized. When the truck leaves, you will see each step here.',
    documentos: 'Documents',
    parcelaArchivo: 'Plot location (EUDR)',
    parcelaAyuda: 'GeoJSON file for the EU Deforestation Regulation due diligence statement',
    sinDeforestacion: 'Deforestation-free',
    soloParaTi: 'Only for you',
    bajar: 'Download',
    sinDocumentos: 'No other documents have been uploaded yet.',
    reclamos: 'Claims',
    tengoProblema: 'I have a problem',
    sinReclamos: 'If something is wrong with this lot, tell the cooperative here.',
    atendido: 'Answered',
    pendiente: 'Pending',
    cooperativa: 'The cooperative',
    precioProductor: p => `The producer was paid Bs ${p} per quintal.`,
    tiposDocumento: {
      fitosanitario: 'Phytosanitary certificate',
      certificado_origen: 'Certificate of origin',
      declaracion_aduana: 'Export declaration',
      otro: 'Document'
    },
    envios: {
      listo_transporte: { nombre: 'Ready to ship' },
      en_transito: { nombre: 'On its way' },
      en_aduana: { nombre: 'In customs' },
      entregado: { nombre: 'Delivered' }
    },
    recibidoTitulo: 'How did the coffee arrive?',
    queDia: 'What day did it arrive?',
    faltaDia: 'Enter the day it arrived.',
    sacosLabel: 'How many bags arrived? (optional)',
    sacosSalieron: n => `${n === 1 ? '1 bag was' : `${n} bags were`} shipped`,
    sacosDistintos: (salieron, llegaron) => `${salieron} were shipped and you counted ${llegaron}: we will tell the cooperative.`,
    sacosMal: 'Bags must be a whole number.',
    precintoPregunta: n => `It left closed with seal ${n}. Did it arrive the same?`,
    precintoOpciones: { ok: 'Yes, same number and unbroken', mal: 'No, it is broken or has another number', no_vi: 'I did not check it' },
    fotosLabel: 'Photos of the bags (optional)',
    pasaSolo: 'When you save, the shipment changes to Delivered and we let the cooperative know.',
    guardando: 'Saving…',
    subiendoFoto: (i, n) => `Uploading photo ${i} of ${n}…`,
    fotosFaltan: (n, motivo) => `Your confirmation is saved, but ${n === 1 ? '1 photo is' : `${n} photos are`} missing: ${motivo} Tap Save to try again.`,
    opcionBien: 'It arrived well',
    opcionProblemas: 'It arrived with problems',
    puntajeLabel: 'Your cupping score (optional)',
    puntajeHint: 'SCA scale from 0 to 100',
    comentarioLabel: 'Comment (optional)',
    comentarioEjemplo: 'For example: great coffee, we will order again',
    queProblema: 'What happened?',
    problemaEjemplo: 'For example: two bags arrived wet',
    loVen: 'What you write and your photos are seen by the cooperative and the producer. The photos are not on the QR page.',
    seVuelveReclamo: 'It reaches the cooperative as a claim and they reply here. The producer sees it too. The photos are not on the QR page.',
    reclamoTitulo: 'I have a problem with this lot',
    reclamoAyuda: 'It reaches the cooperative; they reply here and by email.',
    faltaProblema: 'Tell us what the problem was.',
    faltaMensaje: 'Tell us what happened.',
    puntajeMal: 'The score goes from 0 to 100.',
    volver: 'Back',
    guardar: 'Save',
    enviar: 'Send',
    errorRed: 'It did not work. Check your connection.',
    errorBajar: 'The file could not be downloaded.',
    errorCarga: 'Your purchases could not be loaded. Check your connection.'
  }
})

const ESTILO_ENVIO = {
  listo_transporte: { color: 'grey-7', icono: 'inventory_2' },
  en_transito: { color: 'blue-7', icono: 'local_shipping' },
  en_aduana: { color: 'orange-8', icono: 'fact_check' },
  entregado: { color: 'positive', icono: 'check_circle' }
}

const num = (n, d = 1) => formatoNumero(n, d, localeIdioma.value)

function entregado (l) {
  return (l.envios || []).some(e => e.estado === 'entregado')
}

function estado (l) {
  const ultimo = l.envios?.[l.envios.length - 1]
  if (!ultimo) return { nombre: t.value.autorizada, color: 'teal-7', icono: 'task_alt' }
  return { ...(ESTILO_ENVIO[ultimo.estado] || { color: 'grey-6', icono: 'local_shipping' }), nombre: t.value.envios[ultimo.estado]?.nombre || ultimo.estado }
}

// ---------- La carga: cuánto viene, quién lo lleva y si llegó lo mismo ----------
const viajes = reactive({}) // id del lote → pasos y situación (los trae el mapa)
function cuanto (l) {
  const x = l.exportacion || {}
  const kg = x.kg ?? l.cantidad
  return [kg ? `${num(kg, 2)} kg` : '', x.sacos ? t.value.sacos(x.sacos) : ''].filter(Boolean).join(' · ')
}
function quienLleva (l) {
  const x = l.exportacion || {}
  return [x.chofer_nombre, x.placa ? t.value.placa(x.placa) : '', x.transportista].filter(Boolean).join(' · ')
}
function noCoincide (l) {
  const x = l.exportacion || {}
  return x.precinto_llegada === 'mal' || (!!x.sacos && x.sacos_recibidos !== null && x.sacos_recibidos !== undefined && x.sacos_recibidos !== x.sacos)
}
function contado (l) {
  const x = l.exportacion || {}
  const partes = [
    x.sacos_recibidos !== null && x.sacos_recibidos !== undefined ? t.value.llegaronSacos(x.sacos_recibidos, x.sacos) : '',
    x.precinto_llegada ? t.value.precintoLlego[x.precinto_llegada] : ''
  ].filter(Boolean).join(' · ')
  return partes.charAt(0).toUpperCase() + partes.slice(1)
}

const bajando = ref(null)
async function bajar (l, d) {
  bajando.value = d.id
  try {
    await comprador.descargarDocumento(l.id, d)
  } catch (err) {
    $q.notify({ type: 'negative', message: await mensajeDeError(err, t.value.errorBajar) })
  } finally {
    bajando.value = null
  }
}

const bajandoParcela = ref(null)
async function bajarParcela (l) {
  bajandoParcela.value = l.id
  try {
    await comprador.descargarParcela(l)
  } catch (err) {
    $q.notify({ type: 'negative', message: await mensajeDeError(err, t.value.errorBajar) })
  } finally {
    bajandoParcela.value = null
  }
}

const dlgRecibido = reactive({ abierto: false, lote: null, llegada: 'bien', pideFecha: true, fecha: '', sacos: null, precinto: null, fotos: [], puntaje: null, comentario: '', error: '', avance: '', guardando: false })
// El mismo lote, pero como está ahora en la lista (se pone al día sola)
const loteRecibido = computed(() => comprador.compras.find(l => l.id === dlgRecibido.lote?.id) || dlgRecibido.lote)
const pusoSacos = computed(() => dlgRecibido.sacos !== null && dlgRecibido.sacos !== '')
const faltanSacos = computed(() => {
  const salieron = loteRecibido.value?.exportacion?.sacos
  return !!salieron && pusoSacos.value && Number(dlgRecibido.sacos) !== salieron
})
const misFotos = l => (l?.fotos_entrega || []).filter(f => f.subida_por === 'comprador').length

function abrirRecibido (l) {
  const x = l.exportacion || {}
  const entrega = (l.envios || []).find(e => e.estado === 'entregado')
  Object.assign(dlgRecibido, {
    abierto: true,
    lote: l,
    llegada: x.llegada || 'bien',
    // Si la cooperativa ya puso el día de la entrega, no se vuelve a preguntar
    pideFecha: !entrega || entrega.origen === 'comprador',
    fecha: entrega?.fecha?.slice(0, 10) || hoyISO(),
    sacos: x.sacos_recibidos ?? null,
    precinto: x.precinto_llegada ?? null,
    fotos: [],
    avance: '',
    puntaje: x.puntaje_comprador ?? null,
    comentario: x.comentario_comprador || '',
    error: '',
    guardando: false
  })
}
async function guardarRecibido () {
  dlgRecibido.error = ''
  const pt = dlgRecibido.puntaje
  if (pt !== null && pt !== '' && (Number(pt) < 0 || Number(pt) > 100)) {
    dlgRecibido.error = t.value.puntajeMal
    return
  }
  if (pusoSacos.value && (!Number.isInteger(Number(dlgRecibido.sacos)) || Number(dlgRecibido.sacos) < 0)) {
    dlgRecibido.error = t.value.sacosMal
    return
  }
  if (dlgRecibido.llegada === 'con_problemas' && !dlgRecibido.comentario.trim()) {
    dlgRecibido.error = t.value.faltaProblema
    return
  }
  if (dlgRecibido.pideFecha && !dlgRecibido.fecha) {
    dlgRecibido.error = t.value.faltaDia
    return
  }
  dlgRecibido.guardando = true
  dlgRecibido.avance = ''
  const id = dlgRecibido.lote.id
  try {
    const data = await comprador.recibido(id, {
      llegada: dlgRecibido.llegada,
      fecha: dlgRecibido.pideFecha ? dlgRecibido.fecha : null,
      sacos_recibidos: pusoSacos.value ? Number(dlgRecibido.sacos) : null,
      precinto_llegada: dlgRecibido.precinto,
      puntaje: pt === '' ? null : pt,
      comentario: dlgRecibido.comentario.trim()
    })
    // La confirmación ya quedó guardada; las fotos van después, de a una
    if (dlgRecibido.fotos.length) {
      const { faltan, error } = await subirFotos(`/comprador/compras/${id}/fotos`, dlgRecibido.fotos, (i, n) => {
        dlgRecibido.avance = t.value.subiendoFoto(i, n)
      })
      await comprador.cargarCompras().catch(() => {})
      dlgRecibido.fotos = faltan
      if (error) {
        dlgRecibido.error = t.value.fotosFaltan(faltan.length, error.response?.data?.message || t.value.errorRed)
        return
      }
    }
    $q.notify({ type: 'positive', icon: 'task_alt', message: data.message, timeout: 6000 })
    dlgRecibido.abierto = false
  } catch (err) {
    dlgRecibido.error = err.response?.data?.message || t.value.errorRed
  } finally {
    dlgRecibido.guardando = false
  }
}

// "Me equivoqué": se puede deshacer por 2 días (el servidor cuida el plazo)
const puedeDeshacer = l => Date.now() - new Date(l.exportacion.recibido_el).getTime() < 48 * 3600 * 1000
const deshaciendo = ref(null)
function deshacer (l) {
  $q.dialog({
    title: t.value.deshacerTitulo,
    message: t.value.deshacerTexto,
    cancel: { label: t.value.volver, flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: t.value.deshacerSi, unelevated: true, noCaps: true, color: 'brown-8' }
  }).onOk(async () => {
    deshaciendo.value = l.id
    try {
      const data = await comprador.deshacerRecibido(l.id)
      $q.notify({ type: 'positive', icon: 'undo', message: data.message, timeout: 5000 })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.errorRed })
    } finally {
      deshaciendo.value = null
    }
  })
}

const dlgReclamo = reactive({ abierto: false, lote: null, mensaje: '', error: '', guardando: false })
function abrirReclamo (l) {
  Object.assign(dlgReclamo, { abierto: true, lote: l, mensaje: '', error: '', guardando: false })
}
async function enviarReclamo () {
  dlgReclamo.error = ''
  if (!dlgReclamo.mensaje.trim()) {
    dlgReclamo.error = t.value.faltaMensaje
    return
  }
  dlgReclamo.guardando = true
  try {
    const data = await comprador.reclamar(dlgReclamo.lote.id, dlgReclamo.mensaje.trim())
    $q.notify({ type: 'positive', icon: 'support_agent', message: data.message, timeout: 6000 })
    dlgReclamo.abierto = false
  } catch (err) {
    dlgReclamo.error = err.response?.data?.message || t.value.errorRed
  } finally {
    dlgReclamo.guardando = false
  }
}

onMounted(() => {
  comprador.cargarCompras().catch(() => {
    $q.notify({ type: 'negative', message: t.value.errorCarga })
  })
})

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(() => comprador.cargarCompras())
</script>

<style scoped>
.compra {
  border-radius: 16px;
}
.carga {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 8px;
}
.carga__dato {
  display: inline-flex;
  gap: 5px;
  align-items: center;
  padding: 3px 10px;
  border: 1px solid rgba(138, 90, 30, 0.3);
  border-radius: 999px;
  font-size: 0.82rem;
  color: #4e342e;
}
.carga__dato--fuerte {
  background: rgba(224, 168, 74, 0.2);
  font-weight: 700;
}
.no-coincide {
  color: #b23c00;
  font-weight: 600;
}
.aviso-diferencia {
  padding: 8px 12px;
  border-radius: 10px;
  background: #ffe0cc;
  color: #a33200;
  font-size: 0.85rem;
  font-weight: 600;
}
.registro {
  border: 1px solid rgba(138, 90, 30, 0.25);
  border-radius: 12px;
}
.registro :deep(.registro__titulo) {
  border-radius: 12px;
  color: #5d4037;
}
.registro .q-timeline {
  padding: 0 14px;
}
html[data-tema="oscuro"] .carga__dato {
  border-color: rgba(224, 168, 74, 0.35);
  color: #e9dcc6;
}
html[data-tema="oscuro"] .no-coincide {
  color: #ffab91;
}
html[data-tema="oscuro"] .aviso-diferencia {
  background: rgba(255, 112, 67, 0.22);
  color: #ffccbc;
}
html[data-tema="oscuro"] .registro :deep(.registro__titulo) {
  color: #e9dcc6;
}
.llegada {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
  padding: 10px 14px;
  border-radius: 12px;
  background: rgba(138, 90, 30, 0.06);
  border: 1px dashed rgba(138, 90, 30, 0.35);
}
.llegada > .col {
  flex: 1 1 220px;
}
.llegada--resaltada {
  background: rgba(67, 160, 71, 0.1);
  border: 1px solid rgba(67, 160, 71, 0.5);
}
.llegada--bien {
  background: rgba(67, 160, 71, 0.08);
  border: 1px solid rgba(67, 160, 71, 0.3);
}
.llegada--problema {
  background: rgba(239, 108, 0, 0.08);
  border: 1px solid rgba(239, 108, 0, 0.35);
}
.reclamo {
  padding: 8px 10px;
  border-radius: 10px;
  background: rgba(239, 108, 0, 0.06);
  margin-bottom: 8px;
  white-space: pre-line;
}
.reclamo__respuesta {
  margin-top: 6px;
  padding: 6px 10px;
  border-radius: 8px;
  background: rgba(30, 136, 229, 0.1);
  border-left: 3px solid #1e88e5;
  font-size: .9rem;
}
.mensaje__quien {
  font-size: .72rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: .4px;
  opacity: .7;
}
.dialogo {
  width: 100%;
  max-width: 460px;
  border-radius: 16px;
}
</style>
