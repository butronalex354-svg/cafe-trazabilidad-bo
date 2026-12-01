<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">Exportación</div>
    <div class="text-caption text-grey-7 q-mb-md">Autorizá la exportación final de los lotes ya verificados, indicando a qué país va</div>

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
          <q-item-label caption>
            <q-badge color="positive" label="Verificado" />
          </q-item-label>
        </q-item-section>
        <q-item-section side>
          <q-btn unelevated no-caps color="brown-8" icon="task_alt" label="Autorizar exportación" @click="abrirDialogoAutorizar(c)" />
        </q-item-section>
      </q-item>
    </q-list>

    <div class="text-h5 text-brown-9 q-mb-xs q-mt-xl">Seguimiento de envío</div>
    <div class="text-caption text-grey-7 q-mb-md">Actualizá dónde está cada lote exportado (con el GPS del celular o marcándolo en el mapa) hasta que llegue al comprador</div>

    <div v-if="!admin.cargando && admin.lotesExportados.length === 0" class="caja-tema rounded-borders q-pa-xl text-center">
      <q-icon name="flight_takeoff" size="48px" color="brown-6" class="q-mb-sm" />
      <div class="text-subtitle1 text-brown-9">Todavía no hay lotes exportados</div>
      <div class="text-caption text-grey-7">Acá vas a poder ir cargando el seguimiento una vez que autorices alguna exportación.</div>
    </div>

    <q-list v-else bordered separator class="rounded-borders caja-tema">
      <q-expansion-item v-for="c in admin.lotesExportados" :key="c.id" expand-separator>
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
            <q-badge :color="colorEstado(ultimoEstado(c))" :label="etiquetaEstado(ultimoEstado(c)) || 'Sin envío cargado'" />
          </q-item-section>
        </template>

        <q-card flat class="caja-tema">
          <q-card-section>
            <!-- A donde va -->
            <div v-if="c.exportacion" class="destino q-mb-md">
              <div class="destino__fila">
                <q-icon :name="iconoMedio(c.exportacion.medio_transporte)" size="20px" color="brown-7" />
                <b>{{ c.exportacion.ciudad_destino }}, {{ c.exportacion.pais_destino }}</b>
                <span class="text-grey-7">· {{ etiquetaMedio(c.exportacion.medio_transporte) }}</span>
              </div>
              <div class="text-caption text-grey-8">
                Comprador: {{ c.exportacion.comprador }}
                <template v-if="c.exportacion.numero_guia"> · N° {{ c.exportacion.numero_guia }}</template>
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

            <!-- Ruta en el mapa -->
            <MapaRutaEnvio
              :parcela="c.parcela"
              :envios="c.envios"
              :exportacion="c.exportacion"
              :etiqueta-estado="etiquetaEstado"
              :formatear-fecha="formatearFecha"
              height="320px"
              class="q-mb-md"
              :key="c.envios.length"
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
                <div v-if="e.nota">{{ e.nota }}</div>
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
      <q-card class="caja-tema" style="width: 100%; max-width: 520px">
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
          />
          <q-input v-model="formDestino.ciudad_destino" label="Ciudad o puerto de destino (ej. Hamburgo)" outlined dense bg-color="white" />
          <q-input v-model="formDestino.comprador" label="Comprador (empresa)" hint="No se muestra en la página pública del QR" outlined dense bg-color="white" />
          <div>
            <div class="text-caption text-grey-8 q-mb-xs">Medio de transporte</div>
            <q-btn-toggle
              v-model="formDestino.medio_transporte"
              spread no-caps unelevated
              toggle-color="brown-7" color="white" text-color="brown-8"
              class="toggle-medio"
              :options="[
                { label: 'Barco', value: 'barco', icon: 'directions_boat' },
                { label: 'Avión', value: 'avion', icon: 'flight' },
                { label: 'Camión', value: 'camion', icon: 'local_shipping' }
              ]"
            />
          </div>
          <q-input v-model="formDestino.numero_guia" label="N° de contenedor o guía aérea (opcional)" outlined dense bg-color="white" />
          <q-input
            v-model="formDestino.enlace_seguimiento"
            label="Enlace de seguimiento de la naviera o aerolínea (opcional)"
            hint="Ej. la página de rastreo del contenedor. El comprador la verá en el QR."
            type="url" outlined dense bg-color="white"
          />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" icon="task_alt" label="Autorizar" no-caps :loading="autorizando" @click="autorizar" />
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
          />
          <q-input v-model="formEnvio.fecha" label="Fecha" type="date" dense outlined bg-color="white" />
          <div class="text-caption text-grey-8">¿Dónde está el lote ahora? Si estás con él, toca "Usar mi ubicación actual"; si no, búscalo o marca el punto en el mapa.</div>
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
          <q-input v-model="formEnvio.nota" label="Nota (opcional)" type="textarea" rows="2" dense outlined bg-color="white" />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" label="Guardar" no-caps :loading="guardandoEnvio" @click="guardarEnvio" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import L from 'leaflet'
import { useAdministradorStore } from '@/stores/administrador'
import { aFecha, hoyISO } from '@/utils/fechas'
import { buscarLugares, nombreDelPunto } from '@/utils/nominatim'
import { iconoPin } from '@/utils/capasMapa'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import MapaRutaEnvio from '@/components/mapa/MapaRutaEnvio.vue'

const $q = useQuasar()
const admin = useAdministradorStore()

// ---------- Autorizar: a donde va el lote ----------
// Paises que suelen comprar cafe boliviano de especialidad (se puede escribir otro)
const PAISES = ['Alemania', 'Estados Unidos', 'Bélgica', 'Países Bajos', 'Francia', 'Reino Unido', 'Italia', 'España', 'Suiza', 'Suecia', 'Noruega', 'Dinamarca', 'Japón', 'Corea del Sur', 'China', 'Taiwán', 'Australia', 'Canadá', 'Chile', 'Perú', 'Argentina', 'Brasil']
const paisesFiltrados = ref(PAISES)
function filtrarPaises (texto, actualizar) {
  actualizar(() => {
    const t = texto.toLowerCase()
    paisesFiltrados.value = PAISES.filter(p => p.toLowerCase().includes(t))
  })
}

const dlgAutorizar = ref(false)
const autorizando = ref(false)
const loteAutorizar = ref(null)
const formDestino = ref({})

function abrirDialogoAutorizar (c) {
  loteAutorizar.value = c
  formDestino.value = { pais_destino: '', ciudad_destino: '', comprador: '', medio_transporte: 'barco', numero_guia: '', enlace_seguimiento: '' }
  dlgAutorizar.value = true
}

async function autorizar () {
  const f = formDestino.value
  if (!f.pais_destino || !f.ciudad_destino || !f.comprador) {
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
    await admin.autorizarExportacion(loteAutorizar.value.id, {
      ...f,
      numero_guia: f.numero_guia || null,
      enlace_seguimiento: f.enlace_seguimiento || null,
      ...punto
    })
    $q.notify({ type: 'positive', message: `Exportación autorizada hacia ${f.ciudad_destino}, ${f.pais_destino}.` })
    dlgAutorizar.value = false
    admin.cargarLotesExportados()
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo autorizar la exportación.' })
  } finally {
    autorizando.value = false
  }
}

// ---------- Estados del envio ----------
const etiquetasEstado = { listo_transporte: 'Listo para transporte', en_transito: 'En tránsito', en_aduana: 'En aduana', entregado: 'Entregado al comprador' }
const coloresEstado = { listo_transporte: 'grey-7', en_transito: 'blue-7', en_aduana: 'orange-8', entregado: 'positive' }
const iconosEstado = { listo_transporte: 'inventory_2', en_transito: 'local_shipping', en_aduana: 'fact_check', entregado: 'check_circle' }
const opcionesEstado = Object.entries(etiquetasEstado).map(([value, label]) => ({ value, label }))
const MEDIOS = { barco: ['Barco', 'directions_boat'], avion: ['Avión', 'flight'], camion: ['Camión', 'local_shipping'] }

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
function etiquetaMedio (medio) {
  return MEDIOS[medio]?.[0] || medio
}
function iconoMedio (medio) {
  return MEDIOS[medio]?.[1] || 'local_shipping'
}
function formatearFecha (fecha) {
  if (!fecha) return ''
  return aFecha(fecha).toLocaleDateString('es-BO')
}

const dlgEnvio = ref(false)
const guardandoEnvio = ref(false)
const loteSeleccionado = ref(null)
const formEnvio = ref({ estado: 'listo_transporte', fecha: hoyISO(), nota: '', lugar: '', lat: null, lng: null })
let mapaEnvio = null
let pinEnvio = null

// El mapa del dialogo arranca en el ultimo punto conocido del envio (o en la parcela)
const centroDialogo = computed(() => {
  const c = loteSeleccionado.value
  const ultimo = [...(c?.envios || [])].reverse().find(e => e.lat !== null && e.lat !== undefined)
  if (ultimo) return [Number(ultimo.lat), Number(ultimo.lng)]
  const [lat, lng] = (c?.parcela?.ubicacion || '').split(',').map(x => parseFloat(x))
  return Number.isFinite(lat) && Number.isFinite(lng) ? [lat, lng] : [-16.5, -66.5]
})

function abrirDialogoEnvio (c) {
  loteSeleccionado.value = c
  const siguiente = { null: 'listo_transporte', listo_transporte: 'en_transito', en_transito: 'en_aduana', en_aduana: 'entregado' }
  formEnvio.value = { estado: siguiente[ultimoEstado(c)] || 'listo_transporte', fecha: hoyISO(), nota: '', lugar: '', lat: null, lng: null }
  mapaEnvio = null
  pinEnvio = null
  dlgEnvio.value = true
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
    await admin.agregarEstadoEnvio(loteSeleccionado.value.id, formEnvio.value)
    $q.notify({ type: 'positive', message: 'Estado de envío agregado.' })
    dlgEnvio.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo agregar el estado.' })
  } finally {
    guardandoEnvio.value = false
  }
}

onMounted(() => {
  admin.cargarLotesParaExportar()
  admin.cargarLotesExportados()
})
</script>

<style scoped>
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
</style>
