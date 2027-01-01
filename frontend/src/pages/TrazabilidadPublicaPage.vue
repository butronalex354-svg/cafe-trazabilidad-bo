<template>
  <div class="pagina-publica">
    <div class="encabezado-publico">
      <router-link to="/" class="marca-publica" :aria-label="t.irInicio">
        <img :src="logoCafeAndino" alt="Café Andino" class="logo-publico" />
      </router-link>
      <div class="col">
        <router-link to="/" class="marca-publica text-h6 text-white">CaféTrace Bolivia</router-link>
        <div class="text-caption texto-suave">{{ t.subtitulo }}</div>
      </div>
      <q-btn flat dense no-caps color="white" icon="storefront" :label="$q.screen.gt.xs ? t.masCafe : undefined" :aria-label="t.masCafe" :to="auth.isAuthenticated && auth.rol === 'comprador' ? '/comprador' : '/registro'" class="q-mr-xs" />
      <!-- El comprador de otro pais puede leer la pagina en ingles -->
      <div class="idiomas" role="group" aria-label="Idioma / Language">
        <button type="button" class="idioma" :class="{ 'idioma--activo': idioma === 'es' }" :aria-pressed="idioma === 'es'" @click="cambiarIdioma('es')">ES</button>
        <button type="button" class="idioma" :class="{ 'idioma--activo': idioma === 'en' }" :aria-pressed="idioma === 'en'" @click="cambiarIdioma('en')">EN</button>
      </div>
    </div>

    <div class="contenido-publico">
      <q-inner-loading :showing="cargando" color="brown-8" />

      <div v-if="!cargando && error" class="caja-tema rounded-borders q-pa-xl text-center">
        <!-- Sin internet no se puede decir que el lote no existe: parecería café falso -->
        <template v-if="error === 'conexion'">
          <q-icon name="cloud_off" size="48px" color="brown-6" class="q-mb-sm" />
          <div class="text-subtitle1 text-brown-9">{{ t.sinConexion }}</div>
          <div class="text-caption text-grey-7">{{ t.sinConexionAyuda }}</div>
          <q-btn unelevated no-caps color="brown-8" icon="refresh" :label="t.reintentar" class="q-mt-md" @click="cargarLote" />
        </template>
        <template v-else>
          <q-icon name="search_off" size="48px" color="brown-6" class="q-mb-sm" />
          <div class="text-subtitle1 text-brown-9">{{ t.noEncontrado }}</div>
          <div class="text-caption text-grey-7">{{ t.revisaCodigo }}</div>
        </template>
      </div>

      <template v-else-if="!cargando && lote">
        <div v-if="esEjemplo(lote.codigo_trazabilidad)" class="aviso-ejemplo" role="note">
          <q-icon name="info" size="22px" /> <span>{{ t.esEjemplo }}</span>
        </div>
        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="row items-center justify-between q-mb-sm">
            <div class="text-h6 text-brown-9">{{ lote.codigo_trazabilidad }}</div>
            <div class="row items-center q-gutter-x-sm">
              <q-badge :color="colorVerificacion" :label="etiquetaVerificacion" class="q-pa-sm" />
              <BotonGuardar v-if="auth.rol === 'comprador' && lote.verificacion?.estado === 'verificado'" :lote="{ codigo: lote.codigo_trazabilidad }" />
            </div>
          </div>
          <div class="text-body2">
            {{ lote.variedad_cafe }} · {{ lote.cantidad }} kg · {{ t.cosechado }} {{ formatearFecha(lote.fecha) }}
          </div>
          <div class="text-caption text-grey-7 q-mt-xs">
            {{ t.productor }}: {{ lote.parcela?.productor?.nombre_completo }} · {{ lote.parcela?.nombre_parcela }}
          </div>
          <div v-if="lote.tipo_proceso || lote.kg_pergamino || lote.kg_oro" class="text-caption text-grey-8 q-mt-xs">
            <template v-if="lote.tipo_proceso">{{ t.proceso }}: <b>{{ nombreProceso(lote.tipo_proceso, idioma) }}</b></template>
            <template v-if="lote.kg_pergamino">{{ lote.tipo_proceso ? ' · ' : '' }}{{ t.pergamino }}: {{ numero(lote.kg_pergamino) }} kg</template>
            <template v-if="lote.kg_oro"> · {{ t.oro }}: {{ numero(lote.kg_oro) }} kg ({{ numero(aQuintales(lote.kg_oro)) }} {{ t.quintales }})</template>
          </div>
          <div v-if="mejorCata" class="row items-center q-gutter-xs q-mt-sm">
            <q-badge :color="nivelSca(mejorCata.puntaje_taza, idioma).color" class="q-pa-sm text-body2">
              <q-icon name="emoji_events" size="16px" class="q-mr-xs" />
              {{ t.puntajeTaza(numero(mejorCata.puntaje_taza, 2)) }} · {{ nivelSca(mejorCata.puntaje_taza, idioma).nombre }}
            </q-badge>
            <span v-if="nivelSca(mejorCata.puntaje_taza).especialidad" class="text-caption text-green-9">{{ t.especialidad }}</span>
          </div>
          <div v-if="mejorCata?.notas_cata" class="text-caption text-grey-8 q-mt-xs">
            <q-icon name="local_cafe" size="14px" /> {{ t.notasCata }}: {{ mejorCata.notas_cata }}
          </div>

          <q-btn
            v-if="numeroWhatsapp"
            class="q-mt-md"
            unelevated
            no-caps
            color="positive"
            icon="chat"
            :label="t.whatsapp"
            type="a"
            :href="`https://wa.me/591${numeroWhatsapp}`"
            target="_blank"
          />

          <!-- Café verificado que todavía no se vendió: el comprador lo puede pedir -->
          <div v-if="sePuedePedir" class="caja-pedir q-mt-md">
            <div class="col">
              <div class="text-subtitle2 text-brown-9">{{ t.pedirTitulo }}</div>
              <div class="text-caption text-grey-8">
                {{ t.pedirTexto(numero(aQuintales(lote.inventario.cantidad_disponible))) }}
              </div>
            </div>
            <q-btn
              v-if="yaLoPidio"
              flat
              no-caps
              color="green-8"
              icon="task_alt"
              :label="t.yaPediste"
              to="/comprador/pedidos"
            />
            <q-btn
              v-else
              unelevated
              no-caps
              color="brown-8"
              icon="shopping_bag"
              :label="t.meInteresa"
              @click="meInteresa"
            />
          </div>
        </q-card>

        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle2 text-brown-8 q-mb-sm">{{ t.origen }}</div>
          <ParcelaMapView
            v-if="lote.parcela?.ubicacion || lote.parcela?.poligono"
            :ubicacion="lote.parcela.ubicacion"
            :poligono="lote.parcela.poligono"
            :hectareas="lote.parcela.tamano_terreno"
            :etiqueta="lote.parcela.nombre_parcela"
            :height="260"
            :idioma="idioma"
            fill
          />
          <div v-else class="text-grey-7 text-caption">{{ t.sinGps }}</div>
          <div v-if="lote.parcela?.altitud_msnm || lugarParcela(lote.parcela)" class="text-body2 text-brown-9 q-mt-sm">
            <q-icon name="terrain" color="brown-6" size="18px" />
            <template v-if="lote.parcela.altitud_msnm"><b>{{ numero(lote.parcela.altitud_msnm, 0) }} {{ t.msnm }}</b></template>
            <template v-if="lugarParcela(lote.parcela)">{{ lote.parcela.altitud_msnm ? ' · ' : '' }}{{ lugarParcela(lote.parcela) }}</template>
          </div>
          <div v-if="lote.parcela?.deforestacion" class="q-mt-sm">
            <q-chip
              dense square
              :icon="lote.parcela.deforestacion === 'sin_deforestacion' ? 'forest' : 'warning'"
              :color="lote.parcela.deforestacion === 'sin_deforestacion' ? 'green-1' : 'orange-1'"
              :text-color="lote.parcela.deforestacion === 'sin_deforestacion' ? 'green-10' : 'deep-orange-10'"
            >
              {{ t.deforestacion[lote.parcela.deforestacion] }}
            </q-chip>
            <div class="text-caption text-grey-7">
              {{ t.deforestacionNota }}<template v-if="lote.parcela.deforestacion_revisada_el"> ({{ formatearFecha(lote.parcela.deforestacion_revisada_el) }})</template>.
            </div>
          </div>
        </q-card>

        <!-- Certificaciones del productor (organico, comercio justo...) -->
        <q-card v-if="certificaciones.length" flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle2 text-brown-8 q-mb-sm">{{ t.certificaciones }}</div>
          <q-list dense separator>
            <q-item v-for="c in certificaciones" :key="c.id" class="q-px-none">
              <q-item-section avatar><q-icon name="verified" :color="c.vigente ? 'green-7' : 'grey-6'" /></q-item-section>
              <q-item-section>
                <q-item-label>{{ nombreCertificacion(c, idioma) }}</q-item-label>
                <q-item-label caption>
                  {{ [c.entidad, c.codigo, c.vence_el ? t.vence(formatearFecha(c.vence_el)) : ''].filter(Boolean).join(' · ') }}
                </q-item-label>
              </q-item-section>
              <q-item-section side>
                <div class="row items-center no-wrap q-gutter-xs">
                  <q-badge :color="c.vigente ? 'positive' : 'grey-6'" :label="c.vigente ? t.vigente : t.vencida" />
                  <q-btn v-if="c.tiene_archivo" flat round dense icon="download" color="brown-8" :aria-label="t.descargar" @click="descargarCertificacion(c)">
                    <q-tooltip>{{ t.descargar }}</q-tooltip>
                  </q-btn>
                </div>
              </q-item-section>
            </q-item>
          </q-list>
        </q-card>

        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle2 text-brown-8 q-mb-sm">{{ t.procesamiento }}</div>
          <div v-if="lote.etapas_procesamiento?.length === 0" class="text-grey-7 text-caption">
            {{ t.sinProcesamiento }}
          </div>
          <ListaVerMas v-else :items="lote.etapas_procesamiento || []" :texto-mas="t.verMas" :texto-menos="t.verMenos" v-slot="{ items }">
            <q-timeline color="brown-7">
              <q-timeline-entry
                v-for="e in items"
                :key="e.id"
                :title="nombreEtapa(e.etapa, idioma)"
                :subtitle="formatearFecha(e.fecha)"
              >
                <div v-if="e.duracion_horas">{{ t.duracion }}: {{ textoDuracion(e.duracion_horas, idioma) }}</div>
                <div v-if="e.responsable">{{ t.responsable }}: {{ e.responsable }}</div>
                <div v-if="e.observaciones">{{ e.observaciones }}</div>
              </q-timeline-entry>
            </q-timeline>
          </ListaVerMas>
        </q-card>

        <!-- Exportacion: a donde va, por donde va (mapa con la ruta) y el enlace del transportista -->
        <q-card v-if="lote.exportacion || lote.envios?.length" flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle2 text-brown-8 q-mb-sm">{{ t.exportacion }}</div>
          <div v-if="lote.exportacion" class="q-mb-md">
            <div class="row items-center q-gutter-xs text-body2 text-brown-9">
              <q-icon :name="iconoMedio(lote.exportacion.medio_transporte)" size="20px" color="brown-7" />
              <span>{{ t.destino }}: <b>{{ lote.exportacion.ciudad_destino }}, {{ lote.exportacion.pais_destino }}</b></span>
              <span class="text-grey-7">· {{ t.medios[lote.exportacion.medio_transporte] || lote.exportacion.medio_transporte }}</span>
            </div>
            <div v-if="lote.exportacion.medio_transporte === 'barco' && lote.exportacion.puerto_embarque" class="text-caption text-grey-8">
              <q-icon name="anchor" size="14px" /> {{ t.puerto(lote.exportacion.puerto_embarque) }}
            </div>
            <div v-if="lote.exportacion.kg || lote.exportacion.sacos" class="text-caption text-grey-8">
              <q-icon name="inventory_2" size="14px" /> {{ t.carga(lote.exportacion.kg ? numero(lote.exportacion.kg, 0) : '', lote.exportacion.sacos) }}
            </div>
            <div v-if="lote.exportacion.numero_guia" class="text-caption text-grey-7">{{ t.guia }}: {{ lote.exportacion.numero_guia }}</div>
            <div v-if="lote.exportacion.precio_productor_bs" class="precio q-mt-sm">
              <q-icon name="handshake" color="green-8" size="20px" />
              <div>
                <div class="text-caption text-grey-8">{{ t.precioProductor }}</div>
                <b>{{ t.precioPorQuintal(numero(lote.exportacion.precio_productor_bs, 2)) }}</b>
              </div>
            </div>
            <q-btn
              v-if="lote.exportacion.enlace_seguimiento"
              class="q-mt-sm" unelevated no-caps color="brown-8" icon="open_in_new"
              :label="t.seguirTransportista"
              type="a" :href="lote.exportacion.enlace_seguimiento" target="_blank" rel="noopener noreferrer"
            />
          </div>
          <MapaRutaEnvio
            :parcela="lote.parcela"
            :envios="lote.envios || []"
            :exportacion="lote.exportacion"
            :etiqueta-estado="etiquetaEnvio"
            :formatear-fecha="formatearFecha"
            :idioma="idioma"
            :url-seguimiento="lote.exportacion ? `/trazabilidad/${encodeURIComponent(lote.codigo_trazabilidad)}/seguimiento` : ''"
            :key="idioma"
            height="380px"
            class="q-mb-md"
          />
          <q-timeline v-if="lote.envios?.length" color="brown-7">
            <q-timeline-entry
              v-for="(e, i) in lote.envios"
              :key="e.id"
              :title="`${i + 1}. ${etiquetaEnvio(e.estado)}`"
              :subtitle="formatearFecha(e.fecha)"
              :icon="iconoEnvio(e.estado)"
              :color="colorEnvio(e.estado)"
            >
              <div v-if="e.lugar"><q-icon name="place" size="16px" color="brown-6" /> {{ e.lugar }}</div>
              <div v-for="(tramo, n) in tramosDe(e)" :key="n" class="text-caption text-grey-7">
                <q-icon :name="tramo.medio === 'barco' ? 'directions_boat' : 'local_shipping'" size="14px" />
                {{ t.tramo(tramo.medio, numero(tramo.km, 0), n === 0) }}
              </div>
              <div v-if="e.nota">{{ e.nota }}</div>
              <q-badge v-if="e.confirmado" color="green-8" class="q-mt-xs">
                <q-icon name="verified" size="13px" class="q-mr-xs" />{{ t.confirmado }}
              </q-badge>
            </q-timeline-entry>
          </q-timeline>

          <!-- Documentos de exportacion (los publicos se pueden descargar) -->
          <template v-if="lote.documentos?.length">
            <div class="text-subtitle2 text-brown-8 q-mt-md q-mb-xs">{{ t.documentos }}</div>
            <q-list dense separator>
              <q-item v-for="d in lote.documentos" :key="d.id" class="q-px-none">
                <q-item-section avatar><q-icon name="description" color="brown-7" /></q-item-section>
                <q-item-section>
                  <q-item-label>{{ d.nombre || t.tiposDocumento[d.tipo] || d.tipo }}</q-item-label>
                  <q-item-label caption>
                    {{ [d.entidad, d.numero ? 'N° ' + d.numero : '', d.fecha_emision ? formatearFecha(d.fecha_emision) : ''].filter(Boolean).join(' · ') }}
                  </q-item-label>
                </q-item-section>
                <q-item-section side>
                  <q-btn v-if="d.publico" flat dense no-caps icon="download" color="brown-8" :label="t.descargar" @click="descargarDocumento(d)" />
                  <span v-else class="text-caption text-grey-6">{{ t.noPublico }}</span>
                </q-item-section>
              </q-item>
            </q-list>
          </template>
        </q-card>

        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle2 text-brown-8 q-mb-sm">{{ t.calidad }}</div>
          <div v-if="lote.controles_calidad?.length === 0" class="text-grey-7 text-caption">
            {{ t.sinCalidad }}
          </div>
          <ListaVerMas v-else :items="lote.controles_calidad || []" :texto-mas="t.verMas" :texto-menos="t.verMenos" v-slot="{ items }">
            <q-list dense>
              <q-item v-for="c in items" :key="c.id">
                <q-item-section>
                  <q-item-label>{{ t.lineaCalidad(c) }}</q-item-label>
                  <q-item-label v-if="c.puntaje_taza !== null && c.puntaje_taza !== undefined" caption>
                    {{ t.puntajeTaza(numero(c.puntaje_taza, 2)) }} · {{ nivelSca(c.puntaje_taza, idioma).nombre }}<template v-if="c.notas_cata"> · {{ c.notas_cata }}</template>
                  </q-item-label>
                </q-item-section>
              </q-item>
            </q-list>
          </ListaVerMas>
        </q-card>

        <div class="row q-col-gutter-sm q-mb-md">
          <div class="col-12 col-sm-6">
            <q-btn unelevated no-caps color="brown-8" icon="picture_as_pdf" :label="t.certificado" class="full-width" @click="descargarCertificado" />
          </div>
          <div class="col-12 col-sm-6">
            <q-btn outline no-caps color="brown-8" icon="report" :label="t.reclamo" class="full-width" @click="dlgReclamo = true" />
          </div>
        </div>
      </template>
    </div>

    <DialogoPedido v-model="dlgPedido" :lote="lotePedido" />

    <!-- Sin cuenta: para pedir el café primero se crea la cuenta de comprador -->
    <q-dialog v-model="dlgCuenta">
      <q-card class="caja-tema" style="width: 100%; max-width: 440px; border-radius: 16px">
        <q-card-section class="row items-start no-wrap q-gutter-sm">
          <q-avatar color="brown-8" text-color="white" icon="person_add" size="40px" />
          <div class="col">
            <div class="text-h6 text-brown-9">{{ t.cuentaTitulo }}</div>
            <div class="text-body2 text-grey-8 q-mt-xs">{{ t.cuentaTexto }}</div>
          </div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="brown-8" :label="t.yaTengoCuenta" :to="{ path: '/login', query: { redirect: rutaDespues } }" />
          <q-btn unelevated no-caps color="brown-8" :label="t.crearCuenta" :to="{ path: '/registro', query: { tipo: 'comprador', redirect: rutaDespues } }" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Dialogo de reclamo -->
    <q-dialog v-model="dlgReclamo">
      <q-card class="caja-tema" style="min-width: 320px; max-width: 420px; width: 100%">
        <q-card-section>
          <div class="text-h6 text-brown-9">{{ t.reclamo }}</div>
          <div class="text-caption text-grey-7">{{ t.sobreLote }} {{ lote?.codigo_trazabilidad }}</div>
        </q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-input v-model="formReclamo.nombre_comprador" :label="t.tuNombre" dense outlined bg-color="white" />
          <q-input v-model="formReclamo.contacto_comprador" :label="t.contacto" dense outlined bg-color="white" />
          <q-input v-model="formReclamo.mensaje" :label="t.describe" type="textarea" rows="4" dense outlined bg-color="white" />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat :label="t.cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" :label="t.enviarReclamo" no-caps :loading="enviandoReclamo" @click="enviarReclamo" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import ParcelaMapView from '@/components/ParcelaMapView.vue'
import MapaRutaEnvio from '@/components/mapa/MapaRutaEnvio.vue'
import ListaVerMas from '@/components/ListaVerMas.vue'
import logoCafeAndino from '@/assets/logo-cafe-andino-badge.png'
import { aFecha } from '@/utils/fechas'
import { textoDuracion } from '@/utils/duracion'
import { tramosDe } from '@/utils/transporte'
import { esEjemplo, aQuintales, nivelSca, nombreProceso, nombreEtapa, nombreCertificacion, lugarParcela } from '@/utils/cafe'
import { descargarDesdeApi, mensajeDeError } from '@/utils/descargas'
import { useAuthStore } from '@/stores/auth'
import { useCompradorStore } from '@/stores/comprador'
import DialogoPedido from '@/components/DialogoPedido.vue'
import BotonGuardar from '@/components/BotonGuardar.vue'
import { idioma, cambiarIdioma } from '@/utils/idioma'
import { alCambiarDatos, enSilencio } from '@/utils/enVivo'

const route = useRoute()
const $q = useQuasar()

// ---------- Idioma (español / inglés) ----------
// Se recuerda en este navegador; la primera vez, el del navegador del comprador.
const TEXTOS = {
  es: {
    esEjemplo: 'Este café es un EJEMPLO: no existe. Sus datos son inventados, solo para mostrar cómo se ve el sistema.',
    subtitulo: 'Verificación pública de origen y trazabilidad',
    verMas: 'Ver más',
    verMenos: 'Ver menos',
    noEncontrado: 'No encontramos ese lote',
    sinConexion: 'No se pudo consultar el lote',
    sinConexionAyuda: 'Revisa tu internet y prueba otra vez.',
    reintentar: 'Reintentar',
    revisaCodigo: 'Revisa que el código de trazabilidad sea correcto.',
    cosechado: 'Cosechado el',
    productor: 'Productor',
    whatsapp: 'Contactar al productor por WhatsApp',
    irInicio: 'Ir al inicio de CaféTrace',
    masCafe: 'Ver más café',
    pedirTitulo: '¿Te interesa este café?',
    pedirTexto: (qq) => `Está verificado y todavía hay ${qq} quintales disponibles. Pídelo y la cooperativa te responde con el precio.`,
    meInteresa: 'Me interesa',
    yaPediste: 'Ya lo pediste',
    cuentaTitulo: 'Crea tu cuenta de comprador',
    cuentaTexto: 'Es gratis y entras al momento. Con tu cuenta pides este café, ves la respuesta de la cooperativa y, cuando lo compras, sigues su viaje con todos sus documentos.',
    yaTengoCuenta: 'Ya tengo cuenta',
    crearCuenta: 'Crear cuenta',
    origen: 'Origen (ubicación de la parcela)',
    sinGps: 'Esta parcela no tiene ubicación GPS registrada.',
    procesamiento: 'Procesamiento',
    sinProcesamiento: 'Todavía no se registraron etapas de procesamiento para este lote.',
    responsable: 'Responsable',
    duracion: 'Duración',
    exportacion: 'Exportación y seguimiento del envío',
    destino: 'Destino',
    medios: { barco: 'Camión y barco', avion: 'Avión', camion: 'Camión' },
    puerto: p => `Sale de Bolivia en camión y se embarca en el ${p}`,
    precioProductor: 'Precio pagado al productor',
    precioPorQuintal: p => `${p} Bs por quintal (46 kg)`,
    tramo: (medio, km, primero) => `${medio === 'barco' ? 'Por mar' : 'Por carretera'} · ${km} km${primero ? ' desde el punto anterior' : ''}`,
    confirmado: 'Confirmado por el comprador',
    documentos: 'Documentos de exportación',
    tiposDocumento: { fitosanitario: 'Certificado fitosanitario', certificado_origen: 'Certificado de origen', declaracion_aduana: 'Declaración de exportación', otro: 'Documento' },
    noPublico: 'Emitido (no publicado)',
    descargar: 'Descargar',
    descargaError: 'No se pudo descargar el archivo.',
    proceso: 'Proceso',
    pergamino: 'Pergamino',
    oro: 'Café oro',
    quintales: 'quintales',
    puntajeTaza: p => `Puntaje de taza ${p} (SCA)`,
    especialidad: 'Café de especialidad',
    notasCata: 'Notas de cata',
    msnm: 'm s. n. m.',
    deforestacion: { sin_deforestacion: 'Revisado: sin deforestación', con_deforestacion: 'Revisado: con deforestación' },
    deforestacionNota: 'Un verificador revisó el borde de la parcela en el mapa satelital',
    certificaciones: 'Certificaciones del productor',
    vence: f => `vence el ${f}`,
    vigente: 'Vigente',
    vencida: 'Vencida',
    guia: 'N° de contenedor o guía',
    carga: (kg, sacos) => [kg ? `${kg} kg` : '', sacos ? (sacos === 1 ? '1 saco' : `${sacos} sacos`) : ''].filter(Boolean).join(' · '),
    seguirTransportista: 'Seguir el envío en la página del transportista',
    calidad: 'Calidad',
    sinCalidad: 'Todavía no se registraron controles de calidad para este lote.',
    lineaCalidad: c => `Humedad ${c.humedad}% · ${c.defectos} defectos${c.criba ? ' · criba ' + c.criba : ''} · Clasificación: ${c.clasificacion}`,
    certificado: 'Descargar certificado (PDF)',
    reclamo: 'Registrar un reclamo',
    sobreLote: 'Sobre el lote',
    tuNombre: 'Tu nombre (opcional)',
    contacto: 'Email o teléfono de contacto (opcional)',
    describe: 'Describe el problema',
    cancelar: 'Cancelar',
    enviarReclamo: 'Enviar reclamo',
    faltaProblema: 'Describe el problema antes de enviar.',
    reclamoEnviado: 'Reclamo enviado. Gracias por avisarnos.',
    reclamoError: 'No se pudo enviar el reclamo.',
    verificacion: { pendiente: 'En revisión', observado: 'Observado', verificado: 'Origen verificado', rechazado: 'Rechazado', ninguna: 'Sin verificación todavía' },
    envio: { listo_transporte: 'Listo para transporte', en_transito: 'En tránsito', en_aduana: 'En aduana', entregado: 'Entregado al comprador' },
    pdf: {
      titulo: 'Certificado de Trazabilidad', codigo: 'Código de trazabilidad', variedad: 'Variedad', cantidad: 'Cantidad',
      fecha: 'Fecha de cosecha', parcela: 'Parcela', productor: 'Productor', estado: 'Estado de verificación',
      etapas: 'Etapas de procesamiento registradas:', sinRegistros: '  Sin registros.', calidad: 'Controles de calidad:',
      lineaCalidad: c => `  - Humedad ${c.humedad}%, ${c.defectos} defectos, clasificación ${c.clasificacion}`,
      envio: 'Seguimiento de envío:', destino: 'Destino', generado: f => `Generado el ${f} desde CaféTrace Bolivia.`, archivo: 'certificado',
      origen: 'Origen', altitud: 'Altitud', proceso: 'Proceso', taza: 'Puntaje de taza (SCA)', puerto: 'Puerto de embarque',
      precio: 'Precio pagado al productor', certificaciones: 'Certificaciones del productor:', deforestacion: 'Deforestación'
    },
    locale: 'es-BO'
  },
  en: {
    esEjemplo: 'This coffee is an EXAMPLE: it does not exist. Its data is made up, only to show what the system looks like.',
    subtitulo: 'Public verification of origin and traceability',
    verMas: 'Show more',
    verMenos: 'Show less',
    noEncontrado: "We couldn't find that lot",
    sinConexion: 'The lot could not be checked',
    sinConexionAyuda: 'Check your internet connection and try again.',
    reintentar: 'Try again',
    revisaCodigo: 'Check that the traceability code is correct.',
    cosechado: 'Harvested on',
    productor: 'Producer',
    whatsapp: 'Contact the producer on WhatsApp',
    irInicio: 'Go to the CaféTrace home page',
    masCafe: 'See more coffee',
    pedirTitulo: 'Interested in this coffee?',
    pedirTexto: (qq) => `It is verified and ${qq} quintals (46 kg each) are still available. Send a request and the cooperative will reply with the price.`,
    meInteresa: "I'm interested",
    yaPediste: 'Already requested',
    cuentaTitulo: 'Create your buyer account',
    cuentaTexto: 'It is free and you are in right away. With your account you request this coffee, see the cooperative\'s reply and, once you buy it, follow its journey with all its documents.',
    yaTengoCuenta: 'I have an account',
    crearCuenta: 'Create account',
    origen: 'Origin (farm location)',
    sinGps: 'This farm has no GPS location recorded.',
    procesamiento: 'Processing',
    sinProcesamiento: 'No processing stages have been recorded for this lot yet.',
    responsable: 'Responsible',
    duracion: 'Duration',
    exportacion: 'Export and shipment tracking',
    destino: 'Destination',
    medios: { barco: 'Truck and ship', avion: 'Air freight', camion: 'Truck' },
    puerto: p => `Leaves Bolivia by truck and is shipped from ${p}`,
    precioProductor: 'Price paid to the producer',
    precioPorQuintal: p => `Bs ${p} per quintal (46 kg)`,
    tramo: (medio, km, primero) => `${medio === 'barco' ? 'By sea' : 'By road'} · ${km} km${primero ? ' from the previous point' : ''}`,
    confirmado: 'Confirmed by the buyer',
    documentos: 'Export documents',
    tiposDocumento: { fitosanitario: 'Phytosanitary certificate', certificado_origen: 'Certificate of origin', declaracion_aduana: 'Export declaration', otro: 'Document' },
    noPublico: 'Issued (not published)',
    descargar: 'Download',
    descargaError: 'The file could not be downloaded.',
    proceso: 'Process',
    pergamino: 'Parchment',
    oro: 'Green coffee',
    quintales: 'quintals',
    puntajeTaza: p => `Cup score ${p} (SCA)`,
    especialidad: 'Specialty coffee',
    notasCata: 'Tasting notes',
    msnm: 'm above sea level',
    deforestacion: { sin_deforestacion: 'Checked: no deforestation', con_deforestacion: 'Checked: deforestation found' },
    deforestacionNota: 'A verifier checked the farm boundary on the satellite map',
    certificaciones: "Producer's certifications",
    vence: f => `expires ${f}`,
    vigente: 'Valid',
    vencida: 'Expired',
    guia: 'Container or air waybill no.',
    carga: (kg, sacos) => [kg ? `${kg} kg` : '', sacos ? (sacos === 1 ? '1 bag' : `${sacos} bags`) : ''].filter(Boolean).join(' · '),
    seguirTransportista: "Track the shipment on the carrier's website",
    calidad: 'Quality',
    sinCalidad: 'No quality checks have been recorded for this lot yet.',
    lineaCalidad: c => `Moisture ${c.humedad}% · ${c.defectos} defects${c.criba ? ' · screen ' + c.criba : ''} · Grade: ${c.clasificacion}`,
    certificado: 'Download certificate (PDF)',
    reclamo: 'File a claim',
    sobreLote: 'About lot',
    tuNombre: 'Your name (optional)',
    contacto: 'Contact email or phone (optional)',
    describe: 'Describe the problem',
    cancelar: 'Cancel',
    enviarReclamo: 'Send claim',
    faltaProblema: 'Describe the problem before sending.',
    reclamoEnviado: 'Claim sent. Thank you for letting us know.',
    reclamoError: 'The claim could not be sent.',
    verificacion: { pendiente: 'Under review', observado: 'With observations', verificado: 'Origin verified', rechazado: 'Rejected', ninguna: 'Not verified yet' },
    envio: { listo_transporte: 'Ready for shipment', en_transito: 'In transit', en_aduana: 'In customs', entregado: 'Delivered to the buyer' },
    pdf: {
      titulo: 'Traceability Certificate', codigo: 'Traceability code', variedad: 'Variety', cantidad: 'Quantity',
      fecha: 'Harvest date', parcela: 'Farm plot', productor: 'Producer', estado: 'Verification status',
      etapas: 'Recorded processing stages:', sinRegistros: '  No records.', calidad: 'Quality checks:',
      lineaCalidad: c => `  - Moisture ${c.humedad}%, ${c.defectos} defects, grade ${c.clasificacion}`,
      envio: 'Shipment tracking:', destino: 'Destination', generado: f => `Generated on ${f} from CaféTrace Bolivia.`, archivo: 'certificate',
      origen: 'Origin', altitud: 'Altitude', proceso: 'Process', taza: 'Cup score (SCA)', puerto: 'Port of shipment',
      precio: 'Price paid to the producer', certificaciones: "Producer's certifications:", deforestacion: 'Deforestation'
    },
    locale: 'en-US'
  }
}
// El idioma es el mismo del inicio y del panel del comprador
const t = computed(() => TEXTOS[idioma.value])

const cargando = ref(true)
const error = ref(false)
const lote = ref(null)

// ---------- "Me interesa": pedir este café ----------
const auth = useAuthStore()
const comprador = useCompradorStore()
const dlgPedido = ref(false)
const dlgCuenta = ref(false)
const rutaDespues = computed(() => `/comprador?pedir=${encodeURIComponent(lote.value?.codigo_trazabilidad || '')}`)
// Solo café verificado que todavía no se vendió; y solo lo pide un comprador
// (o alguien sin cuenta, que primero la crea). Productor, verificador y
// administrador no ven el botón.
const sePuedePedir = computed(() => {
  const inv = lote.value?.inventario
  return lote.value?.verificacion?.estado === 'verificado' &&
    !lote.value?.exportacion &&
    inv && inv.estado !== 'exportado' && Number(inv.cantidad_disponible) > 0 &&
    (!auth.isAuthenticated || auth.rol === 'comprador')
})
const yaLoPidio = computed(() => auth.rol === 'comprador' && comprador.codigosPedidos.has(lote.value?.codigo_trazabilidad))
const lotePedido = computed(() => lote.value && {
  codigo: lote.value.codigo_trazabilidad,
  variedad: lote.value.variedad_cafe,
  kg_disponibles: Number(lote.value.inventario?.cantidad_disponible || 0),
  origen: { municipio: lote.value.parcela?.municipio, departamento: lote.value.parcela?.departamento }
})
function meInteresa () {
  if (auth.rol === 'comprador') dlgPedido.value = true
  else dlgCuenta.value = true
}

const numeroWhatsapp = computed(() => lote.value?.parcela?.productor?.whatsapp?.replace(/\D/g, '') || null)

const coloresVerificacion = { pendiente: 'amber-8', observado: 'orange-9', verificado: 'positive', rechazado: 'negative' }
const etiquetaVerificacion = computed(() => t.value.verificacion[lote.value?.verificacion?.estado] || t.value.verificacion.ninguna)
const colorVerificacion = computed(() => coloresVerificacion[lote.value?.verificacion?.estado] || 'grey-7')

const coloresEnvio = { listo_transporte: 'grey-7', en_transito: 'blue-7', en_aduana: 'orange-8', entregado: 'positive' }
const iconosEnvio = { listo_transporte: 'inventory_2', en_transito: 'local_shipping', en_aduana: 'fact_check', entregado: 'check_circle' }
const etiquetaEnvio = (estado) => t.value.envio[estado] || estado
const colorEnvio = (estado) => coloresEnvio[estado] || 'grey-6'
const iconoEnvio = (estado) => iconosEnvio[estado] || 'local_shipping'
const iconoMedio = (medio) => ({ barco: 'directions_boat', avion: 'flight', camion: 'local_shipping' }[medio] || 'local_shipping')

function formatearFecha (fecha) {
  if (!fecha) return ''
  return aFecha(fecha).toLocaleDateString(t.value.locale)
}
function numero (n, decimales = 1) {
  return Number(n || 0).toLocaleString(t.value.locale, { minimumFractionDigits: 0, maximumFractionDigits: decimales })
}

// La mejor cata del lote (puntaje de taza SCA), para destacarla arriba
const mejorCata = computed(() => {
  const catas = (lote.value?.controles_calidad || []).filter(c => c.puntaje_taza !== null && c.puntaje_taza !== undefined)
  return catas.length ? catas.reduce((a, b) => (Number(b.puntaje_taza) > Number(a.puntaje_taza) ? b : a)) : null
})
// Primero las vigentes
const certificaciones = computed(() => [...(lote.value?.parcela?.productor?.certificaciones || [])].sort((a, b) => Number(b.vigente) - Number(a.vigente)))

async function descargarCertificacion (c) {
  try {
    await descargarDesdeApi(`/trazabilidad/${encodeURIComponent(lote.value.codigo_trazabilidad)}/certificaciones/${c.id}`, c.nombre_archivo || 'certificacion')
  } catch (err) {
    $q.notify({ type: 'negative', message: await mensajeDeError(err, t.value.descargaError) })
  }
}
async function descargarDocumento (d) {
  try {
    await descargarDesdeApi(`/trazabilidad/${encodeURIComponent(lote.value.codigo_trazabilidad)}/documentos/${d.id}`, d.nombre_archivo || 'documento')
  } catch (err) {
    $q.notify({ type: 'negative', message: await mensajeDeError(err, t.value.descargaError) })
  }
}

async function cargarLote () {
  // Al ponerse al día sola no se tapa la página ni se borra lo que ya se ve
  const silencioso = enSilencio() && !!lote.value
  if (!silencioso) {
    cargando.value = true
    error.value = false
  }
  try {
    const { data } = await api.get(`/trazabilidad/${encodeURIComponent(route.params.codigo)}`)
    lote.value = data
  } catch (err) {
    if (!silencioso) error.value = err.response?.status === 404 ? 'no_existe' : 'conexion'
  } finally {
    cargando.value = false
  }
}

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(cargarLote)

async function descargarCertificado () {
  const { jsPDF } = await import('jspdf')
  const doc = new jsPDF()
  const p = t.value.pdf

  doc.setFontSize(16)
  doc.text(p.titulo, 20, 20)
  doc.setFontSize(10)
  doc.text('CaféTrace Bolivia', 20, 27)

  doc.setFontSize(12)
  let y = 42
  // Lineas largas se parten y, si no entra, sigue en otra hoja
  const linea = (texto) => {
    for (const parte of doc.splitTextToSize(texto, 170)) {
      if (y > 280) { doc.addPage(); y = 20 }
      doc.text(parte, 20, y)
      y += 7
    }
  }
  const x = lote.value.exportacion
  const parcela = lote.value.parcela

  // Un certificado de ejemplo no debe poder pasar por uno de verdad
  if (esEjemplo(lote.value.codigo_trazabilidad)) {
    doc.setTextColor(198, 40, 40)
    linea(t.value.esEjemplo)
    doc.setTextColor(0, 0, 0)
    y += 4
  }
  linea(`${p.codigo}: ${lote.value.codigo_trazabilidad}`)
  linea(`${p.variedad}: ${lote.value.variedad_cafe}`)
  linea(`${p.cantidad}: ${lote.value.cantidad} kg`)
  linea(`${p.fecha}: ${formatearFecha(lote.value.fecha)}`)
  linea(`${p.parcela}: ${parcela?.nombre_parcela}`)
  if (lugarParcela(parcela)) linea(`${p.origen}: ${lugarParcela(parcela)}, Bolivia`)
  if (parcela?.altitud_msnm) linea(`${p.altitud}: ${numero(parcela.altitud_msnm, 0)} ${t.value.msnm}`)
  if (parcela?.deforestacion) linea(`${p.deforestacion}: ${t.value.deforestacion[parcela.deforestacion]}`)
  linea(`${p.productor}: ${parcela?.productor?.nombre_completo}`)
  linea(`${p.estado}: ${etiquetaVerificacion.value}`)
  if (lote.value.tipo_proceso) linea(`${p.proceso}: ${nombreProceso(lote.value.tipo_proceso, idioma.value)}`)
  if (mejorCata.value) linea(`${p.taza}: ${numero(mejorCata.value.puntaje_taza, 2)} (${nivelSca(mejorCata.value.puntaje_taza, idioma.value).nombre})`)
  if (x) {
    linea(`${p.destino}: ${x.ciudad_destino}, ${x.pais_destino} (${t.value.medios[x.medio_transporte] || x.medio_transporte})`)
    if (x.medio_transporte === 'barco' && x.puerto_embarque) linea(`${p.puerto}: ${x.puerto_embarque}`)
    if (x.precio_productor_bs) linea(`${p.precio}: ${t.value.precioPorQuintal(numero(x.precio_productor_bs, 2))}`)
  }
  if (certificaciones.value.length) {
    y += 4
    linea(p.certificaciones)
    certificaciones.value.forEach(c => linea(`  - ${nombreCertificacion(c, idioma.value)}${c.entidad ? ' (' + c.entidad + ')' : ''}${c.vence_el ? ', ' + t.value.vence(formatearFecha(c.vence_el)) : ''}`))
  }
  y += 4
  linea(p.etapas)
  if (lote.value.etapas_procesamiento?.length) {
    lote.value.etapas_procesamiento.forEach(e => linea(`  - ${nombreEtapa(e.etapa, idioma.value)} (${formatearFecha(e.fecha)})`))
  } else {
    linea(p.sinRegistros)
  }
  y += 4
  linea(p.calidad)
  if (lote.value.controles_calidad?.length) {
    lote.value.controles_calidad.forEach(c => linea(p.lineaCalidad(c)))
  } else {
    linea(p.sinRegistros)
  }
  if (lote.value.envios?.length) {
    y += 4
    linea(p.envio)
    lote.value.envios.forEach(e => linea(`  - ${etiquetaEnvio(e.estado)} (${formatearFecha(e.fecha)})${e.lugar ? ' - ' + e.lugar : ''}`))
  }
  y += 6
  doc.setFontSize(9)
  linea(p.generado(new Date().toLocaleString(t.value.locale)))

  doc.save(`${p.archivo}-${lote.value.codigo_trazabilidad}.pdf`)
}

const dlgReclamo = ref(false)
const enviandoReclamo = ref(false)
const formReclamo = ref({ nombre_comprador: '', contacto_comprador: '', mensaje: '' })

async function enviarReclamo () {
  if (!formReclamo.value.mensaje) {
    $q.notify({ type: 'negative', message: t.value.faltaProblema })
    return
  }
  enviandoReclamo.value = true
  try {
    await api.post(`/trazabilidad/${route.params.codigo}/reclamos`, formReclamo.value)
    $q.notify({ type: 'positive', message: t.value.reclamoEnviado })
    dlgReclamo.value = false
    formReclamo.value = { nombre_comprador: '', contacto_comprador: '', mensaje: '' }
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.reclamoError })
  } finally {
    enviandoReclamo.value = false
  }
}

onMounted(() => {
  cargarLote()
  if (auth.rol === 'comprador') {
    comprador.cargarPedidos().catch(() => { /* se marca igual al pedir */ })
    comprador.cargarGuardados().catch(() => { /* el corazón se marca al tocarlo */ })
  }
})
</script>

<style scoped>
.aviso-ejemplo {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-bottom: 14px;
  padding: 12px 16px;
  border-radius: 12px;
  border: 1px solid #d4a62f;
  background: #5a3a12;
  color: #fff6e8;
  font-weight: 600;
}
.pagina-publica {
  min-height: 100vh;
  background: var(--gradiente-fondo-pagina);
}
.encabezado-publico {
  display: flex;
  align-items: center;
  gap: 0.75rem;
  padding: 1rem 1.25rem;
  background: var(--gradiente-oscuro);
}
.marca-publica {
  color: inherit;
  text-decoration: none;
  display: inline-flex;
}
.caja-pedir {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px 16px;
  padding: 12px 14px;
  border-radius: 12px;
  background: rgba(212, 166, 47, 0.12);
  border: 1px solid rgba(212, 166, 47, 0.45);
}
.caja-pedir > .col {
  flex: 1 1 240px;
  min-width: 0;
}
@media (max-width: 599px) {
  /* En el celular el botón va abajo, a todo lo ancho */
  .caja-pedir .q-btn {
    width: 100%;
  }
  .encabezado-publico {
    gap: 0.5rem;
    padding: 0.85rem 0.9rem;
  }
  .encabezado-publico .marca-publica.text-h6 {
    font-size: 1.05rem;
    line-height: 1.4;
  }
}
.logo-publico {
  width: 44px;
  height: 44px;
  object-fit: contain;
}
.texto-suave {
  color: rgba(255, 255, 255, 0.7);
}
.idiomas {
  display: flex;
  gap: 2px;
  padding: 3px;
  border: 1px solid rgb(255 255 255 / 0.14);
  border-radius: 999px;
  background: rgb(0 0 0 / 0.25);
}
.idioma {
  min-width: 38px;
  height: 30px;
  border: 0;
  border-radius: 999px;
  background: transparent;
  color: #c9b79a;
  font-family: inherit;
  font-size: 12px;
  font-weight: 700;
  letter-spacing: .5px;
  cursor: pointer;
}
.idioma--activo {
  background: #e0a84a;
  color: #2a1f18;
}
.contenido-publico {
  max-width: 640px;
  margin: 0 auto;
  padding: 1.25rem;
}
.precio {
  display: inline-flex;
  align-items: center;
  gap: 10px;
  padding: 8px 12px;
  border: 1px solid rgba(67, 160, 71, 0.35);
  border-radius: 12px;
  background: rgba(232, 245, 233, 0.7);
  color: #1b5e20;
}
html[data-tema='oscuro'] .precio {
  background: rgba(67, 160, 71, 0.14);
  color: #a5d6a7;
}
</style>
