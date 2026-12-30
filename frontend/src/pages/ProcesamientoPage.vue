<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">Procesamiento</div>
    <div class="text-caption text-grey-7 q-mb-md">Etapas post-cosecha y línea de tiempo del lote</div>

    <div v-if="produccion.parcelas.length === 0 && !cargandoParcelas" class="text-grey-7 q-pa-md text-center caja-tema rounded-borders">
      Todavía no tienes parcelas registradas. Ve a <b>Parcelas</b> primero para crear una.
    </div>

    <template v-else>
      <div class="row q-col-gutter-sm q-mb-md">
        <div class="col-12 col-sm-6">
          <q-select
            v-model="parcelaSeleccionada"
            :options="opcionesParcela"
            emit-value
            map-options
            label="Parcela"
            dense
            outlined
            bg-color="white"
          />
        </div>
        <div class="col-12 col-sm-6">
          <q-select
            v-model="loteSeleccionado"
            :options="opcionesLote"
            emit-value
            map-options
            label="Lote (cosecha)"
            dense
            outlined
            bg-color="white"
            :disable="opcionesLote.length === 0"
            :hint="opcionesLote.length === 0 && parcelaSeleccionada ? 'Esta parcela todavía no tiene lotes registrados' : ''"
          />
        </div>
      </div>

      <template v-if="loteSeleccionado">
        <!-- Beneficio: como se proceso el grano y cuanto rindio -->
        <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="text-h6 text-brown-8">Beneficio del lote</div>
          <div class="text-caption text-grey-7 q-mb-sm">
            Cómo se procesó el grano y cuánto rindió. En Bolivia el café se vende por quintal (46 kg) y se exporta en sacos de 69 kg.
          </div>
          <div class="text-caption text-grey-8 q-mb-xs">Tipo de proceso</div>
          <q-btn-toggle
            v-model="formBeneficio.tipo_proceso"
            spread no-caps unelevated
            toggle-color="brown-7" color="white" text-color="brown-8"
            class="toggle-proceso"
            :options="opcionesProceso"
            clearable
          />
          <div v-if="formBeneficio.tipo_proceso" class="text-caption text-grey-7 q-mt-xs">{{ PROCESOS[formBeneficio.tipo_proceso].ayuda }}</div>

          <div class="row q-col-gutter-sm q-mt-sm">
            <div class="col-12 col-sm-4">
              <div class="peso-fijo">
                <div class="text-caption text-grey-7">Café cereza (cosechado)</div>
                <div class="text-subtitle1 text-brown-9">{{ numero(loteActual?.cantidad) }} kg</div>
                <div class="text-caption text-grey-7">= {{ numero(aQuintales(loteActual?.cantidad)) }} qq</div>
              </div>
            </div>
            <div class="col-12 col-sm-4">
              <q-input
                v-model.number="formBeneficio.kg_pergamino"
                type="number" min="0" step="0.1"
                label="Pergamino seco" suffix="kg"
                dense outlined bg-color="white"
                :hint="formBeneficio.kg_pergamino ? `= ${numero(aQuintales(formBeneficio.kg_pergamino))} qq` : 'Después del secado'"
              />
            </div>
            <div class="col-12 col-sm-4">
              <q-input
                v-model.number="formBeneficio.kg_oro"
                type="number" min="0" step="0.1"
                label="Café oro (verde)" suffix="kg"
                dense outlined bg-color="white"
                :hint="formBeneficio.kg_oro ? `= ${numero(aQuintales(formBeneficio.kg_oro))} qq · ${numero(aSacos(formBeneficio.kg_oro))} sacos de 69 kg` : 'Después del trillado'"
              />
            </div>
          </div>
          <div v-if="rendimiento" class="text-caption text-brown-8 q-mt-md">
            <q-icon name="percent" size="14px" /> Rendimiento: {{ rendimiento }}
          </div>
          <div class="row justify-end q-mt-sm">
            <q-btn unelevated no-caps color="brown-8" icon="save" label="Guardar beneficio" :loading="guardandoBeneficio" @click="guardarBeneficio" />
          </div>
        </q-card>

        <div class="row items-center justify-between q-mb-sm">
          <div class="text-h6 text-brown-8">Línea de tiempo del lote</div>
          <q-btn
            unelevated
            color="brown-8"
            icon="add"
            label="Registrar etapa"
            :disable="etapasPendientes.length === 0"
            @click="abrirNuevaEtapa"
          />
        </div>

        <q-inner-loading :showing="procesamiento.cargandoEtapas" />

        <q-timeline color="brown-8" class="caja-tema q-pa-md rounded-borders">
          <q-timeline-entry
            v-for="etapa in lineaDeTiempo"
            :key="etapa.clave"
            :title="etapa.etiqueta"
            :subtitle="etapa.completada ? [formatearFecha(etapa.datos.fecha), textoDuracion(etapa.datos.duracion_horas), etapa.datos.responsable].filter(Boolean).join(' · ') : (noAplica(etapa.clave) ? 'No se hace en este proceso' : 'Pendiente')"
            :icon="etapa.icono"
            :color="etapa.completada ? 'brown-8' : 'grey-5'"
          >
            <div v-if="etapa.completada">
              <div v-if="etapa.datos.observaciones" class="text-caption text-grey-7 q-mb-xs">{{ etapa.datos.observaciones }}</div>
              <q-btn flat dense size="sm" icon="delete" color="negative" label="Eliminar" @click="confirmarEliminarEtapa(etapa.datos)" />
            </div>
            <div v-else-if="noAplica(etapa.clave)" class="text-caption text-grey-6">En el proceso {{ nombreProceso(loteActual?.tipo_proceso).toLowerCase() }} esta etapa normalmente no se hace.</div>
            <div v-else class="text-caption text-grey-6">Todavía no se registró esta etapa.</div>
          </q-timeline-entry>
        </q-timeline>
      </template>
    </template>

    <!-- Dialogo: registrar etapa -->
    <q-dialog v-model="dlgEtapa">
      <q-card style="min-width: 320px; max-width: 420px" class="caja-tema">
        <q-card-section class="text-h6">Registrar etapa</q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-select
            v-model="formEtapa.etapa"
            :options="opcionesEtapaPendiente"
            emit-value
            map-options
            label="Etapa"
            dense
            outlined
          />
          <q-input v-model="formEtapa.fecha" label="Fecha" dense outlined readonly>
            <template v-slot:append>
              <q-icon name="event" class="cursor-pointer">
                <q-popup-proxy cover transition-show="scale" transition-hide="scale">
                  <q-date v-model="formEtapa.fecha" mask="YYYY-MM-DD" color="brown-8" today-btn minimal :options="diasDelLote" :navigation-max-year-month="mesActual()">
                    <div class="row items-center justify-end">
                      <q-btn v-close-popup label="Cerrar" color="brown-8" flat />
                    </div>
                  </q-date>
                </q-popup-proxy>
              </q-icon>
            </template>
          </q-input>
          <q-input
            v-model.number="formEtapa.duracion_horas"
            label="Duración (horas, opcional)"
            type="number" min="0.5" max="2000" step="0.5"
            dense outlined
            :hint="formEtapa.duracion_horas ? `= ${textoDuracion(formEtapa.duracion_horas)}` : 'Ej. fermentación 24 h · secado 10 días = 240 h'"
            :rules="[v => v === null || v === '' || (v >= 0.5 && v <= 2000) || 'Escribe entre 0,5 y 2000 horas']"
            lazy-rules
          />
          <q-input v-model="formEtapa.responsable" label="Responsable" dense outlined placeholder="¿Quién hizo esta etapa?" />
          <q-input v-model="formEtapa.observaciones" label="Observaciones (opcional)" type="textarea" dense outlined />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" v-close-popup />
          <q-btn unelevated color="brown-8" label="Guardar" :loading="guardandoEtapa" @click="guardarEtapa" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useProduccionStore } from '@/stores/produccion'
import { useProcesamientoStore } from '@/stores/procesamiento'
import { aFecha, diasPermitidos, mesActual } from '@/utils/fechas'
import { textoDuracion } from '@/utils/duracion'
import { PROCESOS, nombreProceso, aQuintales, aSacos, formatoNumero } from '@/utils/cafe'
import { alCambiarDatos } from '@/utils/enVivo'

const $q = useQuasar()
const produccion = useProduccionStore()
const procesamiento = useProcesamientoStore()

const cargandoParcelas = ref(true)
const parcelaSeleccionada = ref(null)
const loteSeleccionado = ref(null)

// Mismo orden y mismas claves que el backend (EtapaProcesamiento::ORDEN_ETAPAS).
const ETAPAS = [
  { clave: 'despulpado', etiqueta: 'Despulpado', icono: 'grain' },
  { clave: 'fermentacion', etiqueta: 'Fermentación', icono: 'science' },
  { clave: 'lavado', etiqueta: 'Lavado', icono: 'water_drop' },
  { clave: 'secado', etiqueta: 'Secado', icono: 'wb_sunny' },
  { clave: 'trillado', etiqueta: 'Trillado (de pergamino a café oro)', icono: 'settings' },
  { clave: 'tostado', etiqueta: 'Tostado', icono: 'local_fire_department' },
  { clave: 'envasado', etiqueta: 'Envasado', icono: 'inventory_2' },
  { clave: 'embalaje', etiqueta: 'Embalaje', icono: 'inventory' }
]

const opcionesParcela = computed(() =>
  produccion.parcelas.map(p => ({ label: p.nombre_parcela, value: p.id }))
)

const cosechasDeParcela = computed(() =>
  produccion.cosechas.filter(c => c.parcela_id === parcelaSeleccionada.value)
)

// Una etapa no puede ser de antes de la cosecha del lote ni del futuro.
const diasDelLote = computed(() =>
  diasPermitidos(produccion.cosechas.find(c => c.id === loteSeleccionado.value)?.fecha)
)

const opcionesLote = computed(() =>
  cosechasDeParcela.value.map(c => ({
    label: `${c.variedad_cafe} · ${c.codigo_trazabilidad}`,
    value: c.id
  }))
)

// ---------- Beneficio del lote ----------
const loteActual = computed(() => produccion.cosechas.find(c => c.id === loteSeleccionado.value) || null)
const opcionesProceso = Object.entries(PROCESOS).map(([value, p]) => ({ value, label: p.es }))
const formBeneficio = ref({ tipo_proceso: null, kg_pergamino: null, kg_oro: null })
const guardandoBeneficio = ref(false)

watch(loteActual, (lote) => {
  formBeneficio.value = {
    tipo_proceso: lote?.tipo_proceso || null,
    kg_pergamino: lote?.kg_pergamino ?? null,
    kg_oro: lote?.kg_oro ?? null
  }
}, { immediate: true })

function numero (n) {
  return formatoNumero(n, 1)
}

// Cuantos kg de cereza hicieron falta para 1 kg de oro (y el porcentaje)
const rendimiento = computed(() => {
  const cereza = Number(loteActual.value?.cantidad)
  const oro = Number(formBeneficio.value.kg_oro)
  const pergamino = Number(formBeneficio.value.kg_pergamino)
  const partes = []
  if (cereza > 0 && pergamino > 0) partes.push(`${numero((pergamino / cereza) * 100)} % de la cereza quedó en pergamino`)
  if (cereza > 0 && oro > 0) partes.push(`${numero(cereza / oro)} kg de cereza por cada kg de oro (${numero((oro / cereza) * 100)} %)`)
  return partes.join(' · ')
})

async function guardarBeneficio () {
  const f = formBeneficio.value
  const vacio = v => v === null || v === '' || v === undefined
  const cereza = Number(loteActual.value?.cantidad)
  if (!vacio(f.kg_pergamino) && cereza && Number(f.kg_pergamino) > cereza) {
    $q.notify({ type: 'negative', message: 'El pergamino no puede pesar más que el café cereza cosechado.' })
    return
  }
  if (!vacio(f.kg_oro) && !vacio(f.kg_pergamino) && Number(f.kg_oro) > Number(f.kg_pergamino)) {
    $q.notify({ type: 'negative', message: 'El café oro no puede pesar más que el pergamino.' })
    return
  }
  guardandoBeneficio.value = true
  try {
    await produccion.guardarBeneficio(loteSeleccionado.value, {
      tipo_proceso: f.tipo_proceso || null,
      kg_pergamino: vacio(f.kg_pergamino) ? null : f.kg_pergamino,
      kg_oro: vacio(f.kg_oro) ? null : f.kg_oro
    })
    $q.notify({ type: 'positive', message: 'Beneficio guardado.' })
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar el beneficio.' })
  } finally {
    guardandoBeneficio.value = false
  }
}

// Etapas que normalmente no se hacen segun el proceso: en el natural se seca
// la cereza entera; en el honey se despulpa pero no se fermenta ni se lava.
const NO_SE_HACEN = { natural: ['despulpado', 'fermentacion', 'lavado'], honey: ['fermentacion', 'lavado'] }
function noAplica (clave) {
  return (NO_SE_HACEN[loteActual.value?.tipo_proceso] || []).includes(clave)
}

// Arma la linea de tiempo completa (todas las etapas siempre visibles, en orden),
// marcando cuales ya se registraron y cuales siguen pendientes (RF12).
const lineaDeTiempo = computed(() =>
  ETAPAS.map(e => {
    const datos = procesamiento.etapas.find(x => x.etapa === e.clave)
    return { ...e, completada: !!datos, datos }
  })
)

const etapasPendientes = computed(() => lineaDeTiempo.value.filter(e => !e.completada))
const opcionesEtapaPendiente = computed(() =>
  etapasPendientes.value.map(e => ({ label: e.etiqueta, value: e.clave }))
)

function formatearFecha (fecha) {
  if (!fecha) return ''
  return aFecha(fecha).toLocaleDateString('es-BO')
}

async function cargarLotesDeParcela (parcelaId) {
  if (!parcelaId) return
  if (produccion.cosechas.filter(c => c.parcela_id === parcelaId).length === 0) {
    await produccion.cargarCosechas(parcelaId)
  }
  loteSeleccionado.value = null
}

watch(parcelaSeleccionada, (id) => {
  cargarLotesDeParcela(id)
})

watch(loteSeleccionado, (id) => {
  if (id) procesamiento.cargarEtapas(id)
})

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(() => Promise.all([
  produccion.cargarParcelas(),
  parcelaSeleccionada.value ? produccion.cargarCosechas(parcelaSeleccionada.value) : null,
  loteSeleccionado.value ? procesamiento.cargarEtapas(loteSeleccionado.value) : null
]))

// --- Registrar etapa ---
const dlgEtapa = ref(false)
const guardandoEtapa = ref(false)
const formEtapa = ref({ etapa: null, fecha: '', duracion_horas: null, responsable: '', observaciones: '' })

function abrirNuevaEtapa () {
  formEtapa.value = { etapa: etapasPendientes.value[0]?.clave || null, fecha: '', duracion_horas: null, responsable: '', observaciones: '' }
  dlgEtapa.value = true
}

async function guardarEtapa () {
  if (!formEtapa.value.etapa || !formEtapa.value.fecha || !formEtapa.value.responsable) {
    $q.notify({ type: 'negative', message: 'Completa la etapa, la fecha y el responsable.' })
    return
  }
  guardandoEtapa.value = true
  try {
    await procesamiento.crearEtapa({
      cosecha_id: loteSeleccionado.value,
      ...formEtapa.value
    })
    $q.notify({ type: 'positive', message: 'Etapa registrada.' })
    dlgEtapa.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo registrar la etapa.' })
  } finally {
    guardandoEtapa.value = false
  }
}

function confirmarEliminarEtapa (etapa) {
  $q.dialog({
    title: 'Eliminar etapa',
    message: `¿Seguro que quieres eliminar el registro de "${ETAPAS.find(e => e.clave === etapa.etapa)?.etiqueta || etapa.etapa}"?`,
    cancel: true,
    persistent: true
  }).onOk(async () => {
    try {
      await procesamiento.eliminarEtapa(etapa.id)
      $q.notify({ type: 'positive', message: 'Etapa eliminada.' })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo eliminar.' })
    }
  })
}

onMounted(async () => {
  cargandoParcelas.value = true
  if (produccion.parcelas.length === 0) {
    await produccion.cargarParcelas()
  }
  cargandoParcelas.value = false
  if (produccion.parcelas.length > 0) {
    parcelaSeleccionada.value = produccion.parcelas[0].id
  }
})
</script>

<style scoped>
.toggle-proceso {
  border: 1px solid rgba(139, 69, 19, 0.35);
  border-radius: 12px;
}
.peso-fijo {
  padding: 4px 12px;
  border-left: 3px solid #b8842a;
}
</style>
