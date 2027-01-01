<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="row items-center justify-between q-mb-md">
      <div>
        <div class="text-h5 text-brown-9 q-mb-xs">{{ tituloSeccion }}</div>
        <div class="text-caption text-grey-7">Revisa el origen, procesamiento y calidad de cada lote antes de verificarlo</div>
      </div>
      <div class="contador-solicitudes">{{ verificacion.solicitudes.length }}</div>
    </div>

    <q-inner-loading :showing="verificacion.cargando" />

    <div v-if="!verificacion.cargando && verificacion.solicitudes.length === 0" class="caja-tema rounded-borders q-pa-xl text-center estado-vacio">
      <q-icon :name="iconoVacio" size="48px" color="brown-6" class="q-mb-sm" />
      <div class="text-subtitle1 text-brown-9">{{ tituloVacio }}</div>
      <div class="text-caption text-grey-7 q-mt-xs" style="max-width: 420px; margin: 0 auto">{{ mensajeVacio }}</div>
    </div>

    <q-list v-else bordered separator class="rounded-borders caja-tema">
      <q-item v-for="s in verificacion.solicitudes" :key="s.id" clickable @click="abrirDetalle(s)">
        <q-item-section avatar>
          <q-icon :name="iconoEstado(s.estado)" :color="colorEstado(s.estado)" size="28px" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ s.cosecha?.codigo_trazabilidad }} · {{ s.cosecha?.variedad_cafe }}</q-item-label>
          <q-item-label caption>
            {{ s.cosecha?.parcela?.productor?.nombre_completo }} · {{ s.cosecha?.parcela?.nombre_parcela }}
          </q-item-label>
          <q-item-label caption>Solicitado: {{ formatearFecha(s.fecha_solicitud) }}</q-item-label>
        </q-item-section>
        <q-item-section side>
          <div class="column items-end q-gutter-xs">
            <q-badge :color="colorEstado(s.estado)" :label="etiquetaEstado(s.estado)" />
            <q-btn
              unelevated
              no-caps
              dense
              size="sm"
              color="brown-8"
              icon="rate_review"
              label="Revisar"
              @click.stop="abrirDetalle(s)"
            />
          </div>
        </q-item-section>
      </q-item>
    </q-list>

    <!-- Dialogo de detalle / resolucion -->
    <q-dialog v-model="dlgDetalle" @hide="verificacion.detalle = null">
      <q-card class="caja-tema" style="min-width: 320px; max-width: 640px; width: 100%">
        <q-card-section v-if="!verificacion.detalle" class="text-center q-pa-lg">
          <q-spinner color="brown-8" size="2em" />
        </q-card-section>

        <template v-else>
          <q-card-section>
            <div class="text-h6 text-brown-9">{{ verificacion.detalle.verificacion.cosecha.codigo_trazabilidad }}</div>
            <div class="text-caption text-grey-7">
              {{ verificacion.detalle.verificacion.cosecha.parcela.productor?.nombre_completo }} ·
              {{ verificacion.detalle.verificacion.cosecha.parcela.nombre_parcela }}
            </div>
          </q-card-section>

          <q-separator />

          <q-card-section>
            <div class="text-subtitle2 text-brown-8 q-mb-xs">Origen (ubicación de la parcela)</div>
            <ParcelaMapView
              v-if="verificacion.detalle.verificacion.cosecha.parcela.ubicacion || verificacion.detalle.verificacion.cosecha.parcela.poligono"
              :ubicacion="verificacion.detalle.verificacion.cosecha.parcela.ubicacion"
              :poligono="verificacion.detalle.verificacion.cosecha.parcela.poligono"
              :hectareas="verificacion.detalle.verificacion.cosecha.parcela.tamano_terreno"
              :etiqueta="verificacion.detalle.verificacion.cosecha.parcela.nombre_parcela"
              :height="220"
              :perdida-bosque="verBosque"
              fill
            />
            <div v-else class="text-grey-7 text-caption">Esta parcela no tiene ubicación GPS registrada.</div>
            <div v-if="parcelaDetalle?.altitud_msnm || lugarParcela(parcelaDetalle)" class="text-caption text-grey-8 q-mt-xs">
              <q-icon name="terrain" size="14px" />
              {{ [parcelaDetalle.altitud_msnm ? Number(parcelaDetalle.altitud_msnm).toLocaleString('es-BO') + ' m s. n. m.' : '', lugarParcela(parcelaDetalle)].filter(Boolean).join(' · ') }}
            </div>
          </q-card-section>

          <q-separator />

          <!-- Deforestacion: lo piden los compradores de Europa (fecha de corte 31/12/2020) -->
          <q-card-section v-if="parcelaDetalle">
            <div class="text-subtitle2 text-brown-8 q-mb-xs">Deforestación</div>
            <q-toggle v-model="verBosque" dense color="red-7" label="Mostrar en el mapa el bosque perdido (Global Forest Watch)" class="q-mb-xs" />
            <div class="text-caption text-grey-7 q-mb-sm">
              Mira en el mapa satelital si dentro del borde de la parcela hay bosque perdido desde 2021 (en rojo).
              Los compradores de Europa piden café de tierras que no se deforestaron después del 31/12/2020.
            </div>
            <div v-if="parcelaDetalle.deforestacion" class="q-mb-sm">
              <q-chip
                dense square
                :icon="parcelaDetalle.deforestacion === 'sin_deforestacion' ? 'forest' : 'warning'"
                :color="parcelaDetalle.deforestacion === 'sin_deforestacion' ? 'green-1' : 'orange-1'"
                :text-color="parcelaDetalle.deforestacion === 'sin_deforestacion' ? 'green-10' : 'deep-orange-10'"
              >
                {{ parcelaDetalle.deforestacion === 'sin_deforestacion' ? 'Sin deforestación' : 'Con deforestación' }}
                <template v-if="parcelaDetalle.deforestacion_revisada_el"> · revisada el {{ formatearDia(parcelaDetalle.deforestacion_revisada_el) }}</template>
              </q-chip>
            </div>
            <div v-if="!bordeValido(parcelaDetalle.poligono)" class="text-caption text-orange-9">
              <q-icon name="info" size="14px" /> La parcela no tiene el borde dibujado: pídeselo al productor marcando el lote como "Observado".
            </div>
            <div v-else class="row q-gutter-sm">
              <q-btn outline no-caps dense color="green-8" icon="forest" label="Sin deforestación" :loading="revisandoBosque === 'sin_deforestacion'" @click="revisarBosque('sin_deforestacion')" />
              <q-btn outline no-caps dense color="deep-orange-8" icon="warning" label="Con deforestación" :loading="revisandoBosque === 'con_deforestacion'" @click="revisarBosque('con_deforestacion')" />
            </div>
          </q-card-section>

          <q-separator />

          <q-card-section>
            <div class="text-subtitle2 text-brown-8 q-mb-xs">Producción</div>
            <div class="text-body2">
              {{ verificacion.detalle.verificacion.cosecha.cantidad }} kg ·
              {{ verificacion.detalle.verificacion.cosecha.variedad_cafe }} ·
              Cosechado: {{ formatearFecha(verificacion.detalle.verificacion.cosecha.fecha) }}
            </div>
            <div v-if="cosechaDetalle?.tipo_proceso || cosechaDetalle?.kg_oro" class="text-caption text-grey-8">
              <template v-if="cosechaDetalle.tipo_proceso">Proceso {{ nombreProceso(cosechaDetalle.tipo_proceso).toLowerCase() }}</template>
              <template v-if="cosechaDetalle.kg_pergamino"> · {{ cosechaDetalle.kg_pergamino }} kg pergamino</template>
              <template v-if="cosechaDetalle.kg_oro"> · {{ cosechaDetalle.kg_oro }} kg oro</template>
            </div>
          </q-card-section>

          <q-separator />

          <q-card-section>
            <div class="text-subtitle2 text-brown-8 q-mb-xs">Procesamiento</div>
            <div v-if="verificacion.detalle.verificacion.cosecha.etapas_procesamiento?.length === 0" class="text-grey-7 text-caption">
              No se registraron etapas de procesamiento.
            </div>
            <ListaVerMas v-else :items="verificacion.detalle.verificacion.cosecha.etapas_procesamiento || []" v-slot="{ items }">
              <q-list dense>
                <q-item v-for="e in items" :key="e.id">
                  <q-item-section>{{ [nombreEtapa(e.etapa), formatearFecha(e.fecha), textoDuracion(e.duracion_horas), e.responsable].filter(Boolean).join(' · ') }}</q-item-section>
                </q-item>
              </q-list>
            </ListaVerMas>
          </q-card-section>

          <q-separator />

          <q-card-section>
            <div class="text-subtitle2 text-brown-8 q-mb-xs">Calidad</div>
            <div v-if="verificacion.detalle.verificacion.cosecha.controles_calidad?.length === 0 && verificacion.detalle.diagnosticos_parcela.length === 0" class="text-grey-7 text-caption">
              No hay controles de calidad ni diagnósticos recientes de la parcela.
            </div>
            <!-- Primero los controles de calidad y despues los diagnosticos; se ven 3 y el resto con "Ver más" -->
            <ListaVerMas v-else :items="itemsCalidad" v-slot="{ items }">
              <q-list dense>
                <q-item v-for="i in items" :key="i.clave">
                  <q-item-section>{{ i.texto }}</q-item-section>
                </q-item>
              </q-list>
            </ListaVerMas>
          </q-card-section>

          <q-separator />

          <q-card-section>
            <div class="text-subtitle2 text-brown-8 q-mb-sm">Resolución</div>
            <q-select
              v-model="formResolver.estado"
              :options="opcionesResolucion"
              emit-value
              map-options
              label="Nuevo estado"
              dense
              outlined
              bg-color="white"
              class="q-mb-sm"
            />
            <q-input
              v-model="formResolver.observaciones"
              label="Observaciones / incidencias (para el productor)"
              type="textarea"
              rows="3"
              dense
              outlined
              bg-color="white"
            />
          </q-card-section>

          <q-card-actions align="right" class="q-pb-md q-px-md">
            <q-btn flat label="Cerrar" color="grey-8" no-caps v-close-popup />
            <q-btn unelevated color="brown-8" label="Guardar resolución" no-caps :loading="resolviendo" @click="guardarResolucion" />
          </q-card-actions>
        </template>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, watch } from 'vue'
import { useQuasar } from 'quasar'
import { useRoute } from 'vue-router'
import { useVerificacionStore } from '@/stores/verificacion'
import ParcelaMapView from '@/components/ParcelaMapView.vue'
import ListaVerMas from '@/components/ListaVerMas.vue'
import { textoDuracion } from '@/utils/duracion'
import { bordeValido } from '@/utils/geo'
import { lugarParcela, nombreProceso, nombreEtapa, nivelSca } from '@/utils/cafe'
import { aFecha } from '@/utils/fechas'
import { alCambiarDatos } from '@/utils/enVivo'

const $q = useQuasar()
const route = useRoute()
const verificacion = useVerificacionStore()

const titulosPorEstado = {
  pendiente: 'Pendientes',
  observado: 'Observados',
  verificado: 'Verificados',
  rechazado: 'Rechazados'
}
const tituloSeccion = computed(() => titulosPorEstado[route.meta.estadoFiltro] || 'Todas las solicitudes')

const vaciosPorEstado = {
  pendiente: {
    icono: 'inbox',
    titulo: 'No hay solicitudes pendientes',
    mensaje: 'Esta bandeja se llena cuando un productor hace clic en "Solicitar verificación" sobre uno de sus lotes, en la sección Producción.'
  },
  observado: {
    icono: 'visibility',
    titulo: 'No hay lotes observados',
    mensaje: 'Acá aparecen los lotes a los que les pediste una corrección. En cuanto marques una solicitud como "Observado", va a salir en esta lista.'
  },
  verificado: {
    icono: 'check_circle',
    titulo: 'Todavía no verificaste ningún lote',
    mensaje: 'En cuanto apruebes una solicitud como "Verificado", el lote va a aparecer acá.'
  },
  rechazado: {
    icono: 'cancel',
    titulo: 'No hay lotes rechazados',
    mensaje: 'Los lotes que marques como "Rechazado" van a aparecer en esta lista.'
  }
}
const vacioPorDefecto = {
  icono: 'inbox',
  titulo: 'Todavía no hay solicitudes de verificación',
  mensaje: 'Van a aparecer acá apenas un productor solicite verificar uno de sus lotes desde la sección Producción.'
}
const iconoVacio = computed(() => (vaciosPorEstado[route.meta.estadoFiltro] || vacioPorDefecto).icono)
const tituloVacio = computed(() => (vaciosPorEstado[route.meta.estadoFiltro] || vacioPorDefecto).titulo)
const mensajeVacio = computed(() => (vaciosPorEstado[route.meta.estadoFiltro] || vacioPorDefecto).mensaje)

// Recarga la lista cada vez que se navega entre Todas/Pendientes/Observados/etc,
// ya que las 5 rutas comparten este mismo componente (Vue lo reutiliza en vez
// de recrearlo, asi que un simple onMounted no alcanza para las siguientes).
watch(() => route.meta.estadoFiltro, (estado) => {
  verificacion.cargarSolicitudes(estado)
}, { immediate: true })

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(() => verificacion.cargarSolicitudes(route.meta.estadoFiltro))

const opcionesResolucion = [
  { label: 'Verificado', value: 'verificado' },
  { label: 'Observado (pide correcciones)', value: 'observado' },
  { label: 'Rechazado', value: 'rechazado' }
]

function etiquetaEstado (estado) {
  return { pendiente: 'Pendiente', observado: 'Observado', verificado: 'Verificado', rechazado: 'Rechazado' }[estado] || estado
}

function iconoEstado (estado) {
  return { pendiente: 'schedule', observado: 'visibility', verificado: 'check_circle', rechazado: 'cancel' }[estado] || 'help'
}

function colorEstado (estado) {
  return { pendiente: 'amber-8', observado: 'orange-9', verificado: 'positive', rechazado: 'negative' }[estado] || 'grey'
}

function formatearFecha (fecha) {
  if (!fecha) return ''
  return new Date(fecha).toLocaleString('es-BO', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

// Controles de calidad del lote + diagnosticos de IA de la parcela, en una sola lista
const itemsCalidad = computed(() => {
  const d = verificacion.detalle
  if (!d) return []
  return [
    ...(d.verificacion?.cosecha?.controles_calidad || []).map(c => ({
      clave: 'cc-' + c.id,
      texto: `Control de calidad: humedad ${c.humedad}%, ${c.defectos} defectos, clasificación ${c.clasificacion}` +
        (c.puntaje_taza != null ? `, taza ${c.puntaje_taza} pts SCA (${nivelSca(c.puntaje_taza).nombre.toLowerCase()})` : '') +
        (c.notas_cata ? `, notas: ${c.notas_cata}` : '')
    })),
    ...(d.diagnosticos_parcela || []).map(x => ({
      clave: 'd-' + x.id,
      texto: `Diagnóstico IA (${formatearFecha(x.fecha)}): ${x.resultado} (${x.confianza}%)`
    }))
  ]
})

const cosechaDetalle = computed(() => verificacion.detalle?.verificacion?.cosecha || null)
const parcelaDetalle = computed(() => cosechaDetalle.value?.parcela || null)
const verBosque = ref(true)
const revisandoBosque = ref(null)

function formatearDia (fecha) {
  return fecha ? aFecha(fecha).toLocaleDateString('es-BO') : ''
}

async function revisarBosque (resultado) {
  revisandoBosque.value = resultado
  try {
    const data = await verificacion.revisarDeforestacion(parcelaDetalle.value.id, resultado)
    $q.notify({ type: 'positive', message: data.message || 'Revisión guardada.' })
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar la revisión.' })
  } finally {
    revisandoBosque.value = null
  }
}

const dlgDetalle = ref(false)
const resolviendo = ref(false)
const formResolver = ref({ estado: 'verificado', observaciones: '' })
const solicitudActual = ref(null)

async function abrirDetalle (s) {
  solicitudActual.value = s
  formResolver.value = { estado: 'verificado', observaciones: '' }
  dlgDetalle.value = true
  await verificacion.cargarDetalle(s.id)
}

async function guardarResolucion () {
  resolviendo.value = true
  try {
    await verificacion.resolver(solicitudActual.value.id, formResolver.value)
    $q.notify({ type: 'positive', message: 'Verificación actualizada.' })
    dlgDetalle.value = false
  } catch (err) {
    const cambio = err.response?.data?.cambio === true
    $q.notify({ type: cambio ? 'warning' : 'negative', timeout: cambio ? 9000 : 5000, message: err.response?.data?.message || 'No se pudo guardar la resolución.' })
    // Se vuelve a cargar lo que cambio, sin perder lo que ya escribio
    if (cambio) verificacion.cargarDetalle(solicitudActual.value.id).catch(() => {})
  } finally {
    resolviendo.value = false
  }
}

</script>

<style scoped>
.estado-vacio {
  display: flex;
  flex-direction: column;
  align-items: center;
}
.contador-solicitudes {
  min-width: 2.75rem;
  height: 2.75rem;
  padding: 0 0.5rem;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 1.25rem;
  font-weight: 700;
  color: #fff;
  background: var(--gradiente-icono);
  box-shadow: 0 3px 8px rgba(138, 90, 30, 0.35);
}
</style>
