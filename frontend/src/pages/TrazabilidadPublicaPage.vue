<template>
  <div class="pagina-publica">
    <div class="encabezado-publico">
      <img :src="logoCafeAndino" alt="Café Andino" class="logo-publico" />
      <div class="col">
        <div class="text-h6 text-white">CaféTrace Bolivia</div>
        <div class="text-caption texto-suave">{{ t.subtitulo }}</div>
      </div>
      <!-- El comprador de otro pais puede leer la pagina en ingles -->
      <div class="idiomas" role="group" aria-label="Idioma / Language">
        <button type="button" class="idioma" :class="{ 'idioma--activo': idioma === 'es' }" :aria-pressed="idioma === 'es'" @click="cambiarIdioma('es')">ES</button>
        <button type="button" class="idioma" :class="{ 'idioma--activo': idioma === 'en' }" :aria-pressed="idioma === 'en'" @click="cambiarIdioma('en')">EN</button>
      </div>
    </div>

    <div class="contenido-publico">
      <q-inner-loading :showing="cargando" color="brown-8" />

      <div v-if="!cargando && error" class="caja-tema rounded-borders q-pa-xl text-center">
        <q-icon name="search_off" size="48px" color="brown-6" class="q-mb-sm" />
        <div class="text-subtitle1 text-brown-9">{{ t.noEncontrado }}</div>
        <div class="text-caption text-grey-7">{{ t.revisaCodigo }}</div>
      </div>

      <template v-else-if="!cargando && lote">
        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="row items-center justify-between q-mb-sm">
            <div class="text-h6 text-brown-9">{{ lote.codigo_trazabilidad }}</div>
            <q-badge :color="colorVerificacion" :label="etiquetaVerificacion" class="q-pa-sm" />
          </div>
          <div class="text-body2">
            {{ lote.variedad_cafe }} · {{ lote.cantidad }} kg · {{ t.cosechado }} {{ formatearFecha(lote.fecha) }}
          </div>
          <div class="text-caption text-grey-7 q-mt-xs">
            {{ t.productor }}: {{ lote.parcela?.productor?.nombre_completo }} · {{ lote.parcela?.nombre_parcela }}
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
                :title="e.etapa"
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
              <span class="text-grey-7">· {{ t.medios[lote.exportacion.medio_transporte] }}</span>
            </div>
            <div v-if="lote.exportacion.numero_guia" class="text-caption text-grey-7">{{ t.guia }}: {{ lote.exportacion.numero_guia }}</div>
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
            :key="idioma"
            height="300px"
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
              <div v-if="e.nota">{{ e.nota }}</div>
            </q-timeline-entry>
          </q-timeline>
        </q-card>

        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-subtitle2 text-brown-8 q-mb-sm">{{ t.calidad }}</div>
          <div v-if="lote.controles_calidad?.length === 0" class="text-grey-7 text-caption">
            {{ t.sinCalidad }}
          </div>
          <ListaVerMas v-else :items="lote.controles_calidad || []" :texto-mas="t.verMas" :texto-menos="t.verMenos" v-slot="{ items }">
            <q-list dense>
              <q-item v-for="c in items" :key="c.id">
                <q-item-section>{{ t.lineaCalidad(c) }}</q-item-section>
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

const route = useRoute()
const $q = useQuasar()

// ---------- Idioma (español / inglés) ----------
// Se recuerda en este navegador; la primera vez, el del navegador del comprador.
const TEXTOS = {
  es: {
    subtitulo: 'Verificación pública de origen y trazabilidad',
    verMas: 'Ver más',
    verMenos: 'Ver menos',
    noEncontrado: 'No encontramos ese lote',
    revisaCodigo: 'Revisá que el código de trazabilidad sea correcto.',
    cosechado: 'Cosechado el',
    productor: 'Productor',
    whatsapp: 'Contactar al productor por WhatsApp',
    origen: 'Origen (ubicación de la parcela)',
    sinGps: 'Esta parcela no tiene ubicación GPS registrada.',
    procesamiento: 'Procesamiento',
    sinProcesamiento: 'Todavía no se registraron etapas de procesamiento para este lote.',
    responsable: 'Responsable',
    duracion: 'Duración',
    exportacion: 'Exportación y seguimiento del envío',
    destino: 'Destino',
    medios: { barco: 'Barco', avion: 'Avión', camion: 'Camión' },
    guia: 'N° de contenedor o guía',
    seguirTransportista: 'Seguir el envío en la página del transportista',
    calidad: 'Calidad',
    sinCalidad: 'Todavía no se registraron controles de calidad para este lote.',
    lineaCalidad: c => `Humedad ${c.humedad}% · ${c.defectos} defectos · Clasificación: ${c.clasificacion}`,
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
      envio: 'Seguimiento de envío:', destino: 'Destino', generado: f => `Generado el ${f} desde CaféTrace Bolivia.`, archivo: 'certificado'
    },
    locale: 'es-BO'
  },
  en: {
    subtitulo: 'Public verification of origin and traceability',
    verMas: 'Show more',
    verMenos: 'Show less',
    noEncontrado: "We couldn't find that lot",
    revisaCodigo: 'Check that the traceability code is correct.',
    cosechado: 'Harvested on',
    productor: 'Producer',
    whatsapp: 'Contact the producer on WhatsApp',
    origen: 'Origin (farm location)',
    sinGps: 'This farm has no GPS location recorded.',
    procesamiento: 'Processing',
    sinProcesamiento: 'No processing stages have been recorded for this lot yet.',
    responsable: 'Responsible',
    duracion: 'Duration',
    exportacion: 'Export and shipment tracking',
    destino: 'Destination',
    medios: { barco: 'Ship', avion: 'Air freight', camion: 'Truck' },
    guia: 'Container or air waybill no.',
    seguirTransportista: "Track the shipment on the carrier's website",
    calidad: 'Quality',
    sinCalidad: 'No quality checks have been recorded for this lot yet.',
    lineaCalidad: c => `Moisture ${c.humedad}% · ${c.defectos} defects · Grade: ${c.clasificacion}`,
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
      envio: 'Shipment tracking:', destino: 'Destination', generado: f => `Generated on ${f} from CaféTrace Bolivia.`, archivo: 'certificate'
    },
    locale: 'en-US'
  }
}
function idiomaInicial () {
  try {
    const guardado = localStorage.getItem('idioma_qr')
    if (guardado === 'es' || guardado === 'en') return guardado
  } catch { /* sin almacenamiento */ }
  return (navigator.language || 'es').toLowerCase().startsWith('es') ? 'es' : 'en'
}
const idioma = ref(idiomaInicial())
const t = computed(() => TEXTOS[idioma.value])
function cambiarIdioma (nuevo) {
  idioma.value = nuevo
  try { localStorage.setItem('idioma_qr', nuevo) } catch { /* sin almacenamiento */ }
}

const cargando = ref(true)
const error = ref(false)
const lote = ref(null)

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

async function cargarLote () {
  cargando.value = true
  error.value = false
  try {
    const { data } = await api.get(`/trazabilidad/${route.params.codigo}`)
    lote.value = data
  } catch {
    error.value = true
  } finally {
    cargando.value = false
  }
}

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
  const linea = (texto) => { doc.text(texto, 20, y); y += 8 }

  linea(`${p.codigo}: ${lote.value.codigo_trazabilidad}`)
  linea(`${p.variedad}: ${lote.value.variedad_cafe}`)
  linea(`${p.cantidad}: ${lote.value.cantidad} kg`)
  linea(`${p.fecha}: ${formatearFecha(lote.value.fecha)}`)
  linea(`${p.parcela}: ${lote.value.parcela?.nombre_parcela}`)
  linea(`${p.productor}: ${lote.value.parcela?.productor?.nombre_completo}`)
  linea(`${p.estado}: ${etiquetaVerificacion.value}`)
  if (lote.value.exportacion) {
    linea(`${p.destino}: ${lote.value.exportacion.ciudad_destino}, ${lote.value.exportacion.pais_destino}`)
  }
  y += 4
  linea(p.etapas)
  if (lote.value.etapas_procesamiento?.length) {
    lote.value.etapas_procesamiento.forEach(e => linea(`  - ${e.etapa} (${formatearFecha(e.fecha)})`))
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
  y += 10
  doc.setFontSize(9)
  doc.text(p.generado(new Date().toLocaleString(t.value.locale)), 20, y)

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

onMounted(cargarLote)
</script>

<style scoped>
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
</style>
