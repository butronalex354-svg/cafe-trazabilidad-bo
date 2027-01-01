<template>
  <q-page class="q-pa-md produccion-page pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-md">Parcelas</div>

    <q-banner v-if="perfilIncompleto" class="bg-amber-1 text-brown-9 q-mb-md" rounded>
      <template v-slot:avatar><q-icon name="info" color="amber-8" /></template>
      Completa tu CI, teléfono y dirección en tu registro de productor antes de registrar parcelas.
    </q-banner>

    <div class="text-h6 text-brown-8 q-mb-sm">Mi registro de productor</div>
    <q-table
      flat
      :bordered="!$q.screen.lt.sm"
      class="q-mb-lg"
      :class="{ 'tarjeta-perfil': !$q.screen.lt.sm }"
      :rows="filasProductor"
      :columns="columnasProductor"
      row-key="id"
      hide-bottom
      :pagination="{ rowsPerPage: 0 }"
      :grid="$q.screen.lt.sm"
    >
      <!-- En celular (grid) cada dato se ve apilado en una tarjeta, sin scroll horizontal -->
      <template v-slot:item="props">
        <q-card flat bordered class="full-width q-mb-sm tarjeta-perfil">
          <q-card-section>
            <div v-for="col in props.cols.filter(c => c.name !== 'acciones')" :key="col.name" class="row justify-between q-py-xs">
              <span class="text-caption text-grey-7">{{ col.label }}</span>
              <span class="text-weight-medium">{{ col.value }}</span>
            </div>
            <q-btn flat dense color="brown-7" icon="edit" label="Editar" class="full-width q-mt-sm" @click="abrirPerfil" />
          </q-card-section>
        </q-card>
      </template>

      <template v-slot:body-cell-acciones="props">
        <q-td :props="props">
          <q-btn flat dense round icon="edit" color="brown-7" @click="abrirPerfil" />
        </q-td>
      </template>
    </q-table>

    <!-- Certificaciones: el comprador las ve en el QR de cada lote -->
    <div class="row items-center justify-between q-mb-sm">
      <div>
        <div class="text-h6 text-brown-8">Mis certificaciones</div>
        <div class="text-caption text-grey-7">Orgánico, comercio justo u otras. El comprador las ve en el QR de tus lotes.</div>
      </div>
      <q-btn outline color="brown-8" icon="workspace_premium" label="Agregar" no-caps @click="abrirCertificacion" />
    </div>
    <div v-if="!produccion.certificaciones.length" class="text-grey-7 q-pa-md text-center caja-tema rounded-borders q-mb-lg">
      Todavía no registraste ninguna certificación.
    </div>
    <q-list v-else bordered separator class="rounded-borders caja-tema q-mb-lg">
      <q-item v-for="c in produccion.certificaciones" :key="c.id">
        <q-item-section avatar><q-icon name="verified" :color="c.vigente ? 'green-7' : 'grey-6'" /></q-item-section>
        <q-item-section>
          <q-item-label>{{ nombreCertificacion(c) }}</q-item-label>
          <q-item-label caption>{{ [c.entidad, c.codigo, c.vence_el ? 'vence el ' + formatearFecha(c.vence_el) : 'sin fecha de vencimiento'].filter(Boolean).join(' · ') }}</q-item-label>
        </q-item-section>
        <q-item-section side>
          <div class="row items-center no-wrap q-gutter-xs">
            <q-badge :color="c.vigente ? 'positive' : 'grey-6'" :label="c.vigente ? 'Vigente' : 'Vencida'" />
            <q-btn v-if="c.tiene_archivo" flat round dense icon="download" color="brown-8" @click="descargarCertificacion(c)"><q-tooltip>Descargar</q-tooltip></q-btn>
            <q-btn flat round dense icon="delete" color="negative" @click="eliminarCertificacion(c)"><q-tooltip>Eliminar</q-tooltip></q-btn>
          </div>
        </q-item-section>
      </q-item>
    </q-list>

    <div class="row items-center justify-between q-mb-sm">
      <div class="text-h6 text-brown-8">Mis parcelas</div>
      <q-btn unelevated color="brown-8" icon="add" label="Nueva parcela" @click="abrirNuevaParcela" />
    </div>

    <q-input
      v-if="produccion.parcelas.length > 0"
      v-model="busqueda"
      dense
      outlined
      clearable
      bg-color="white"
      :placeholder="$q.screen.lt.sm ? 'Buscar parcela...' : 'Buscar por nombre, ubicación o tipo de suelo...'"
      class="q-mb-md buscador-parcelas"
    >
      <template v-slot:prepend><q-icon name="search" /></template>
    </q-input>

    <q-inner-loading :showing="produccion.cargando" />

    <div v-if="!produccion.cargando && produccion.parcelas.length === 0" class="text-grey-7 q-pa-md text-center caja-tema rounded-borders">
      Todavía no registraste ninguna parcela. Usa "Nueva parcela" para empezar.
    </div>

    <div v-if="produccion.parcelas.length > 0 && parcelasFiltradas.length === 0" class="text-grey-7 q-pa-md text-center caja-tema rounded-borders">
      Ninguna parcela coincide con "{{ busqueda }}".
    </div>

    <q-list v-if="parcelasFiltradas.length > 0" bordered separator class="rounded-borders caja-tema">
      <q-expansion-item
        v-for="parcela in parcelasFiltradas"
        :key="parcela.id"
        group="parcelas"
        class="parcela-expansion"
        :ripple="false"
      >
        <template v-slot:header>
          <q-item-section avatar>
            <q-icon name="eco" color="brown-7" />
          </q-item-section>
          <q-item-section>
            <div class="parcela-titulo">{{ parcela.nombre_parcela }}</div>
            <div class="parcela-subtitulo">{{ cabeceraParcela(parcela) }}</div>
          </q-item-section>
        </template>

        <q-card class="parcela-detalle caja-tema">
          <q-card-section class="row q-col-gutter-md items-stretch">
            <div class="col-12 col-sm-6">
              <div class="datos-parcela">
                <div v-if="parcela.ubicacion" class="dato-fila">
                  <q-icon name="place" size="18px" color="brown-6" />
                  <span>{{ parcela.ubicacion }}</span>
                </div>
                <div v-if="parcela.tipo_suelo" class="dato-fila">
                  <q-icon name="grass" size="18px" color="brown-6" />
                  <span>Suelo {{ parcela.tipo_suelo }}</span>
                </div>
                <div v-if="parcela.tamano_terreno" class="dato-fila">
                  <q-icon name="straighten" size="18px" color="brown-6" />
                  <span>{{ parcela.tamano_terreno }} ha</span>
                </div>
                <div v-if="parcela.altitud_msnm" class="dato-fila">
                  <q-icon name="terrain" size="18px" color="brown-6" />
                  <span>{{ Number(parcela.altitud_msnm).toLocaleString('es-BO') }} m s. n. m.</span>
                </div>
                <div v-if="lugarParcela(parcela)" class="dato-fila">
                  <q-icon name="map" size="18px" color="brown-6" />
                  <span>{{ lugarParcela(parcela) }}</span>
                </div>
                <div class="dato-fila">
                  <q-icon name="forest" size="18px" :color="parcela.deforestacion === 'sin_deforestacion' ? 'green-7' : parcela.deforestacion ? 'deep-orange-7' : 'grey-6'" />
                  <span v-if="parcela.deforestacion === 'sin_deforestacion'" class="text-green-9">Revisada por el verificador: sin deforestación</span>
                  <span v-else-if="parcela.deforestacion === 'con_deforestacion'" class="text-deep-orange-9">Revisada por el verificador: con deforestación</span>
                  <span v-else-if="bordeValido(parcela.poligono)" class="text-grey-7">Falta que el verificador revise la deforestación</span>
                  <span v-else class="text-grey-7">Dibuja el borde de la parcela para que el verificador revise la deforestación (lo piden los compradores de Europa)</span>
                </div>
              </div>

              <div class="q-mt-md row q-gutter-sm">
                <q-btn outline dense color="brown-7" icon="edit" label="Editar" @click="abrirEditarParcela(parcela)" />
                <q-btn outline dense color="negative" icon="delete" label="Eliminar" @click="confirmarEliminarParcela(parcela)" />
                <q-btn dense unelevated color="brown-6" icon="agriculture" label="Ver lotes" @click="verLotes(parcela)" />
              </div>
            </div>

            <div class="col-12 col-sm-6">
              <ParcelaMapView :key="JSON.stringify([parcela.ubicacion, parcela.poligono, parcela.tamano_terreno])" :ubicacion="parcela.ubicacion" :poligono="parcela.poligono" :hectareas="parcela.tamano_terreno" :etiqueta="parcela.nombre_parcela" :height="170" fill />
            </div>
          </q-card-section>
        </q-card>
      </q-expansion-item>
    </q-list>

    <!-- Dialogo: perfil del productor -->
    <q-dialog v-model="dlgPerfil">
      <q-card style="min-width: 320px; max-width: 420px" class="caja-tema">
        <q-card-section class="text-h6">Mi perfil de productor</q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-input v-model="formPerfil.nombre_completo" label="Nombre completo" dense outlined />
          <q-input v-model="formPerfil.ci" label="CI" dense outlined />
          <q-input v-model="formPerfil.telefono" label="Teléfono" dense outlined />
          <q-input v-model="formPerfil.whatsapp" label="WhatsApp" dense outlined />
          <q-input v-model="formPerfil.direccion" label="Dirección" dense outlined />
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" v-close-popup />
          <q-btn unelevated color="brown-8" label="Guardar" :loading="guardando" @click="guardarPerfil" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Dialogo: parcela (nueva / editar) -->
    <q-dialog v-model="dlgParcela">
      <q-card style="min-width: 320px; max-width: 460px" class="caja-tema">
        <q-card-section class="text-h6">{{ parcelaEditando ? 'Editar parcela' : 'Nueva parcela' }}</q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-input v-model="formParcela.nombre_parcela" label="Nombre de la parcela" dense outlined />

          <ParcelaMapPicker v-model="formParcela.ubicacion" v-model:poligono="formParcela.poligono" />
          <q-input v-model="formParcela.ubicacion" label="Ubicación (lat, lng)" dense outlined hint="Se llena solo al marcar en el mapa, o edítala a mano">
            <template v-slot:append>
              <q-btn flat dense round icon="my_location" color="brown-7" @click="usarUbicacionActual" />
            </template>
          </q-input>

          <q-select
            v-model="formParcela.tipo_suelo"
            label="Tipo de suelo"
            dense
            outlined
            use-input
            new-value-mode="add-unique"
            :options="opcionesTipoSuelo"
          />

          <q-input v-model.number="formParcela.tamano_terreno" type="number" step="0.01" label="Tamaño de terreno (ha)" dense outlined />

          <div class="origen-caja">
            <div class="text-caption text-weight-medium text-brown-9">Origen</div>
            <div v-if="!formParcela.origen_manual" class="text-caption text-grey-8">
              <template v-if="parcelaEditando && (parcelaEditando.altitud_msnm || lugarParcela(parcelaEditando))">
                {{ [parcelaEditando.altitud_msnm ? parcelaEditando.altitud_msnm + ' m s. n. m.' : '', lugarParcela(parcelaEditando)].filter(Boolean).join(' · ') }}.
                Si cambias la ubicación, se vuelve a calcular.
              </template>
              <template v-else>
                La altitud, la comunidad, el municipio y la provincia se completan solos con la ubicación del mapa.
              </template>
            </div>
            <q-toggle v-model="formParcela.origen_manual" dense color="brown-7" label="Corregir a mano" class="q-mt-xs" />
            <div v-if="formParcela.origen_manual" class="row q-col-gutter-sm q-mt-xs">
              <q-input v-model.number="formParcela.altitud_msnm" class="col-12 col-sm-6" type="number" min="0" max="7000" label="Altitud" suffix="m s. n. m." dense outlined />
              <q-input v-model="formParcela.comunidad" class="col-12 col-sm-6" label="Comunidad" dense outlined />
              <q-input v-model="formParcela.municipio" class="col-12 col-sm-6" label="Municipio" dense outlined />
              <q-input v-model="formParcela.provincia" class="col-12 col-sm-6" label="Provincia" dense outlined />
              <q-input v-model="formParcela.departamento" class="col-12" label="Departamento" dense outlined />
            </div>
          </div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" v-close-popup />
          <q-btn unelevated color="brown-8" label="Guardar" :loading="guardando" @click="guardarParcela" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Dialogo: nueva certificacion -->
    <q-dialog v-model="dlgCertificacion">
      <q-card style="min-width: 320px; max-width: 440px; width: 100%" class="caja-tema">
        <q-card-section class="text-h6">Agregar certificación</q-card-section>
        <q-card-section class="q-gutter-sm">
          <q-select v-model="formCertificacion.tipo" :options="TIPOS_CERTIFICACION" emit-value map-options label="Certificación" dense outlined />
          <q-input v-if="formCertificacion.tipo === 'otra'" v-model="formCertificacion.nombre" label="Nombre de la certificación" dense outlined />
          <q-input v-model="formCertificacion.entidad" label="Entidad que la otorgó" hint="Ej. BOLICERT, FLOCERT, Control Union" dense outlined />
          <q-input v-model="formCertificacion.codigo" label="Código o N° de certificado (opcional)" dense outlined />
          <q-input v-model="formCertificacion.vence_el" type="date" label="Vence el (opcional)" stack-label dense outlined />
          <q-file
            v-model="formCertificacion.archivo"
            label="Certificado escaneado (opcional)"
            accept=".pdf,.jpg,.jpeg,.png"
            :max-file-size="5 * 1024 * 1024"
            dense outlined
            @rejected="() => $q.notify({ type: 'negative', message: 'El certificado tiene que ser PDF, JPG o PNG de hasta 5 MB.' })"
          >
            <template #prepend><q-icon name="attach_file" /></template>
          </q-file>
          <div class="text-caption text-grey-7">Si subes el certificado, el comprador lo puede descargar desde el QR.</div>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" v-close-popup />
          <q-btn unelevated color="brown-8" label="Guardar" :loading="guardando" @click="guardarCertificacion" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useRouter } from 'vue-router'
import { useProduccionStore } from '@/stores/produccion'
import ParcelaMapPicker from '@/components/ParcelaMapPicker.vue'
import ParcelaMapView from '@/components/ParcelaMapView.vue'
import { bordeValido } from '@/utils/geo'
import { lugarParcela, nombreCertificacion } from '@/utils/cafe'
import { aFecha } from '@/utils/fechas'
import { mensajeDeError } from '@/utils/descargas'
import { alCambiarDatos } from '@/utils/enVivo'

const $q = useQuasar()
const router = useRouter()
const produccion = useProduccionStore()

const guardando = ref(false)

// Buscador: util cuando ya hay muchas parcelas registradas (RF02).
const busqueda = ref('')
const parcelasFiltradas = computed(() => {
  const texto = busqueda.value?.trim().toLowerCase()
  if (!texto) return produccion.parcelas
  return produccion.parcelas.filter(p =>
    [p.nombre_parcela, p.ubicacion, p.tipo_suelo, p.comunidad, p.municipio, p.provincia].some(campo => campo?.toLowerCase().includes(texto))
  )
})

// --- Perfil (RF01: vista de listado y edición de Productores) ---
const dlgPerfil = ref(false)
const formPerfil = ref({ nombre_completo: '', ci: '', telefono: '', whatsapp: '', direccion: '' })

const perfilIncompleto = computed(() => {
  const p = produccion.perfil
  return !p || !p.ci || !p.telefono || !p.direccion
})

const columnasProductor = [
  { name: 'nombre_completo', label: 'Nombre completo', field: 'nombre_completo', align: 'left' },
  { name: 'ci', label: 'CI', field: 'ci', align: 'left' },
  { name: 'telefono', label: 'Teléfono', field: 'telefono', align: 'left' },
  { name: 'whatsapp', label: 'WhatsApp', field: 'whatsapp', align: 'left' },
  { name: 'direccion', label: 'Dirección', field: 'direccion', align: 'left' },
  { name: 'acciones', label: 'Acciones', field: 'acciones', align: 'center' }
]

// Cada productor solo administra su propio registro (no hay listado de
// otros productores, eso sería una vista aparte del rol Administrador),
// asi que la tabla siempre muestra una sola fila: la del usuario autenticado.
const filasProductor = computed(() => produccion.perfil ? [produccion.perfil] : [])

const opcionesTipoSuelo = ['Franco', 'Franco-arcilloso', 'Franco-arenoso', 'Arcilloso', 'Arenoso', 'Volcánico']

async function abrirPerfil () {
  if (!produccion.perfil) await produccion.cargarPerfil()
  formPerfil.value = { ...produccion.perfil }
  dlgPerfil.value = true
}

async function guardarPerfil () {
  guardando.value = true
  try {
    await produccion.actualizarPerfil(formPerfil.value)
    $q.notify({ type: 'positive', message: 'Perfil actualizado.' })
    dlgPerfil.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar el perfil.' })
  } finally {
    guardando.value = false
  }
}

// --- Parcelas ---
const dlgParcela = ref(false)
const parcelaEditando = ref(null)
const ORIGEN_VACIO = { origen_manual: false, altitud_msnm: null, comunidad: '', municipio: '', provincia: '', departamento: '' }
const formParcela = ref({ nombre_parcela: '', ubicacion: '', poligono: null, tipo_suelo: null, tamano_terreno: null, ...ORIGEN_VACIO })

function abrirNuevaParcela () {
  parcelaEditando.value = null
  formParcela.value = { nombre_parcela: '', ubicacion: '', poligono: null, tipo_suelo: null, tamano_terreno: null, ...ORIGEN_VACIO }
  dlgParcela.value = true
}

function abrirEditarParcela (parcela) {
  parcelaEditando.value = parcela
  formParcela.value = {
    nombre_parcela: parcela.nombre_parcela,
    ubicacion: parcela.ubicacion,
    poligono: parcela.poligono || null,
    tipo_suelo: parcela.tipo_suelo,
    tamano_terreno: parcela.tamano_terreno,
    origen_manual: false,
    altitud_msnm: parcela.altitud_msnm,
    comunidad: parcela.comunidad || '',
    municipio: parcela.municipio || '',
    provincia: parcela.provincia || '',
    departamento: parcela.departamento || ''
  }
  dlgParcela.value = true
}

function usarUbicacionActual () {
  if (!navigator.geolocation) {
    $q.notify({ type: 'warning', message: 'Tu navegador no soporta geolocalización.' })
    return
  }
  navigator.geolocation.getCurrentPosition(
    (pos) => {
      formParcela.value.ubicacion = `${pos.coords.latitude.toFixed(6)}, ${pos.coords.longitude.toFixed(6)}`
    },
    () => $q.notify({ type: 'negative', message: 'No se pudo obtener tu ubicación.' })
  )
}

async function guardarParcela () {
  guardando.value = true
  try {
    const datos = { ...formParcela.value }
    // Sin "Corregir a mano", el origen lo calcula el servidor con la ubicacion
    if (!datos.origen_manual) {
      for (const campo of ['altitud_msnm', 'comunidad', 'municipio', 'provincia', 'departamento']) delete datos[campo]
    } else if (datos.altitud_msnm === '') datos.altitud_msnm = null
    const guardada = parcelaEditando.value
      ? await produccion.editarParcela(parcelaEditando.value.id, datos)
      : await produccion.crearParcela(datos)
    $q.notify({ type: 'positive', message: 'Parcela guardada.' })
    if (guardada?.ubicacion && !datos.origen_manual && !guardada.altitud_msnm && !guardada.municipio) {
      $q.notify({ type: 'warning', message: 'No se pudo completar la altitud y el municipio (sin conexión con el mapa). Puedes escribirlos con "Corregir a mano".' })
    }
    dlgParcela.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar la parcela.' })
  } finally {
    guardando.value = false
  }
}

function confirmarEliminarParcela (parcela) {
  $q.dialog({
    title: 'Eliminar parcela',
    message: `¿Seguro que quieres eliminar "${parcela.nombre_parcela}"?`,
    cancel: true,
    persistent: true
  }).onOk(async () => {
    try {
      await produccion.eliminarParcela(parcela.id)
      $q.notify({ type: 'positive', message: 'Parcela eliminada.' })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo eliminar.' })
    }
  })
}

function cabeceraParcela (parcela) {
  const partes = []
  if (parcela.tamano_terreno) partes.push(`${parcela.tamano_terreno} ha`)
  partes.push(`${parcela.cosechas_count ?? 0} cosecha(s)`)
  return partes.join(' · ')
}

// --- Certificaciones ---
const TIPOS_CERTIFICACION = [
  { value: 'organico', label: 'Orgánico' },
  { value: 'comercio_justo', label: 'Comercio justo (Fairtrade)' },
  { value: 'rainforest', label: 'Rainforest Alliance' },
  { value: 'otra', label: 'Otra' }
]
const dlgCertificacion = ref(false)
const formCertificacion = ref({})

function formatearFecha (fecha) {
  return fecha ? aFecha(fecha).toLocaleDateString('es-BO') : ''
}

function abrirCertificacion () {
  formCertificacion.value = { tipo: 'organico', nombre: '', entidad: '', codigo: '', vence_el: '', archivo: null }
  dlgCertificacion.value = true
}

async function guardarCertificacion () {
  const f = formCertificacion.value
  if (!f.entidad?.trim()) {
    $q.notify({ type: 'negative', message: 'Escribe qué entidad otorgó la certificación.' })
    return
  }
  if (f.tipo === 'otra' && !f.nombre?.trim()) {
    $q.notify({ type: 'negative', message: 'Escribe el nombre de la certificación.' })
    return
  }
  guardando.value = true
  try {
    await produccion.crearCertificacion({ ...f, nombre: f.tipo === 'otra' ? f.nombre : null })
    $q.notify({ type: 'positive', message: 'Certificación guardada.' })
    dlgCertificacion.value = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar la certificación.' })
  } finally {
    guardando.value = false
  }
}

async function descargarCertificacion (c) {
  try {
    await produccion.descargarCertificacion(c)
  } catch (err) {
    $q.notify({ type: 'negative', message: await mensajeDeError(err, 'No se pudo descargar el certificado.') })
  }
}

function eliminarCertificacion (c) {
  $q.dialog({
    title: 'Eliminar certificación',
    message: `¿Eliminar "${nombreCertificacion(c)}"? Ya no se va a ver en el QR de tus lotes.`,
    cancel: true,
    persistent: true
  }).onOk(async () => {
    try {
      await produccion.eliminarCertificacion(c.id)
      $q.notify({ type: 'positive', message: 'Certificación eliminada.' })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo eliminar.' })
    }
  })
}

function verLotes (parcela) {
  router.push({ path: '/productor/produccion', query: { parcela: parcela.id } })
}

onMounted(async () => {
  await Promise.all([produccion.cargarPerfil(), produccion.cargarParcelas(), produccion.cargarCertificaciones().catch(() => {})])
})

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(() => Promise.all([produccion.cargarPerfil(), produccion.cargarParcelas(), produccion.cargarCertificaciones()]))
</script>

<style scoped>
/* El fondo con degradado ahora lo pone la clase compartida "pagina-tema"
   (app.scss), asi se ve igual en Inicio, Parcelas y Producción. */

.buscador-parcelas {
  max-width: 420px;
}

/* Tarjeta de "Mi registro de productor": color mas vivo, no blanco/suavecito. */
.tarjeta-perfil {
  background: linear-gradient(160deg, #fbe6bb 0%, #f3cd83 100%) !important;
  border: 1px solid rgba(184, 132, 42, 0.5) !important;
}
/* En celular (modo grid) el contenedor de la tabla no debe tener su propio
   fondo/caja - solo la tarjeta de adentro, para no verse como caja doble. */
:deep(.q-table__grid-content) {
  background: transparent;
  box-shadow: none;
}
:deep(.tarjeta-perfil thead th),
:deep(.tarjeta-perfil tbody td) {
  background: transparent !important;
}

.origen-caja {
  padding: 8px 10px;
  border: 1px dashed rgba(139, 69, 19, 0.35);
  border-radius: 10px;
}

.datos-parcela {
  display: flex;
  flex-direction: column;
  gap: 8px;
}
.dato-fila {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 14px;
  color: var(--color-texto-oscuro);
}

.parcela-titulo {
  font-weight: 600;
  font-size: 15px;
  line-height: 1.5;
  color: var(--color-texto-oscuro);
}
.parcela-subtitulo {
  font-size: 13px;
  line-height: 1.5;
  color: #6b5641;
}
html[data-tema='oscuro'] .parcela-subtitulo {
  color: #cabfae;
}

/* La fila del encabezado (icono + titulo + subtitulo) traia una altura fija
   pensada para una sola linea de texto; con titulo+subtitulo (2 lineas) el
   contenido no entraba y la segunda linea se cortaba. Se le da altura libre. */
:deep(.parcela-expansion > .q-expansion-item__container > .q-item) {
  min-height: 64px;
  height: auto;
  overflow: visible;
  padding-top: 10px;
  padding-bottom: 10px;
}
</style>
