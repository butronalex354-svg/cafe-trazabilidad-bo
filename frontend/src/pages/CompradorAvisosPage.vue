<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="row items-start q-col-gutter-sm q-mb-md">
      <div class="col-12 col-sm">
        <div class="text-h5 text-brown-9 text-weight-bold">{{ t.titulo }}</div>
        <div class="text-body2 text-grey-7">{{ t.ayuda }}</div>
      </div>
      <div v-if="comprador.avisos.length" class="col-12 col-sm-auto">
        <q-btn unelevated no-caps color="brown-8" icon="add_alert" :label="t.nuevo" :disable="comprador.avisos.length >= MAXIMO" @click="abrir()" />
      </div>
    </div>

    <div v-if="comprador.cargandoAvisos && !comprador.avisos.length" class="row justify-center q-pa-xl">
      <q-spinner-dots size="40px" color="brown-7" />
    </div>

    <div v-else-if="error && !comprador.avisos.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="cloud_off" size="36px" color="brown-6" />
      <div class="text-body2 text-grey-8 q-mt-sm">{{ t.errorRed }}</div>
      <q-btn flat no-caps color="brown-8" :label="t.reintentar" class="q-mt-sm" @click="cargar" />
    </div>

    <div v-else-if="!comprador.avisos.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="notifications_active" size="40px" color="brown-6" />
      <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.vacioTitulo }}</div>
      <div class="text-body2 text-grey-7">{{ t.vacioTexto }}</div>
      <q-btn unelevated no-caps color="brown-8" icon="add_alert" :label="t.nuevo" class="q-mt-md" @click="abrir()" />
    </div>

    <div v-else class="avisos">
      <article v-for="a in comprador.avisos" :key="a.id" class="aviso caja-tema">
        <q-avatar color="brown-8" text-color="white" icon="notifications_active" size="42px" />
        <div class="aviso__texto">
          <div class="aviso__que text-brown-9">{{ describirAviso(a.filtros, idioma) }}</div>
          <div class="text-caption text-grey-8">
            {{ t.desde }} {{ fechaIdioma(a.created_at) }} · {{ a.lotes_count ? t.encontrados(a.lotes_count) : t.ninguno }}
          </div>
        </div>
        <div class="aviso__botones">
          <q-btn flat dense no-caps color="brown-8" icon="local_cafe" :label="t.ver" :to="{ path: '/comprador', query: a.filtros }" />
          <q-btn flat dense no-caps color="brown-8" icon="edit" :label="t.cambiar" @click="abrir(a)" />
          <q-btn flat dense no-caps color="red-8" icon="delete" :label="t.borrar" :aria-label="`${t.borrar}: ${describirAviso(a.filtros, idioma)}`" @click="borrar(a)" />
        </div>
      </article>
      <div class="text-caption text-grey-7">{{ t.cuantos(comprador.avisos.length, MAXIMO) }}</div>
    </div>

    <!-- Nuevo o cambiar -->
    <q-dialog v-model="dlg">
      <q-card class="caja-tema formulario">
        <q-card-section>
          <div class="text-h6 text-brown-9">{{ editando ? t.cambiarTitulo : t.nuevo }}</div>
          <div class="text-body2 text-grey-8">{{ t.formAyuda }}</div>
        </q-card-section>
        <q-card-section class="formulario__campos q-pt-none">
          <q-select v-model="form.departamento" :options="opDepartamentos" outlined dense emit-value map-options :label="t.departamento" />
          <q-select v-model="form.proceso" :options="opProcesos" outlined dense emit-value map-options :label="t.proceso" />
          <q-select v-model="form.puntaje_min" :options="opPuntajes" outlined dense emit-value map-options :label="t.calidad" />
          <q-select v-model="form.altitud_min" :options="opAlturas" outlined dense emit-value map-options :label="t.altura" />
          <q-select v-model="form.certificacion" :options="opCertificaciones" outlined dense emit-value map-options :label="t.certificacion" />
          <q-input v-model="form.buscar" outlined dense clearable maxlength="80" :label="t.palabra" :placeholder="t.palabraEjemplo" />
        </q-card-section>
        <q-card-section class="q-pt-none">
          <div class="resumen text-brown-9" role="status">
            <q-icon name="notifications_active" size="18px" color="brown-7" />
            <span>{{ resumen ? t.teAvisamos(resumen) : t.eligeAlgo }}</span>
          </div>
          <div v-if="errorForm" class="text-negative text-caption q-mt-sm" role="alert">{{ errorForm }}</div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn v-close-popup flat no-caps color="brown-8" :label="t.cancelar" :disable="guardando" />
          <q-btn unelevated no-caps color="brown-8" icon="check" :label="t.guardar" :loading="guardando" :disable="!resumen" @click="guardar" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useCompradorStore } from '@/stores/comprador'
import { describirAviso, formatoNumero, nombreProceso, PROCESOS, CERTIFICACIONES } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos, fechaIdioma } from '@/utils/idioma'
import { alCambiarDatos } from '@/utils/enVivo'

const MAXIMO = 10 // el mismo tope que pone el servidor (AvisoCafe)
// Departamentos de Bolivia donde se cultiva café
const DEPARTAMENTOS = ['La Paz', 'Cochabamba', 'Santa Cruz', 'Tarija', 'Beni', 'Pando']

const $q = useQuasar()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Mis avisos',
    ayuda: 'Dinos qué café buscas. Cuando el verificador apruebe uno así, te avisamos en la campana y en tu correo.',
    nuevo: 'Nuevo aviso',
    vacioTitulo: 'Todavía no tienes avisos',
    vacioTexto: 'Por ejemplo: "Geisha de La Paz con 85 puntos o más". Tú eliges qué te importa.',
    errorRed: 'No se pudieron cargar tus avisos. Revisa tu conexión.',
    reintentar: 'Reintentar',
    desde: 'Desde el',
    encontrados: n => n === 1 ? '1 café encontrado' : `${n} cafés encontrados`,
    ninguno: 'todavía no llegó ninguno',
    ver: 'Ver café así',
    cambiar: 'Cambiar',
    borrar: 'Borrar',
    cuantos: (n, max) => `${n} de ${max} avisos`,
    cambiarTitulo: 'Cambiar aviso',
    formAyuda: 'Elige solo lo que te importa; lo demás déjalo en "Cualquiera".',
    cualquiera: 'Cualquiera',
    departamento: 'Departamento',
    proceso: 'Proceso',
    calidad: 'Calidad en taza',
    altura: 'Altura',
    certificacion: 'Certificación',
    palabra: 'Palabra (opcional)',
    palabraEjemplo: 'Geisha, Caranavi…',
    puntos: n => `${n} puntos o más`,
    msnm: n => `${n} msnm o más`,
    teAvisamos: que => `Te avisamos cuando haya: ${que}`,
    eligeAlgo: 'Elige al menos una cosa.',
    cancelar: 'Cancelar',
    guardar: 'Guardar',
    errorGuardar: 'No se pudo guardar. Revisa tu conexión.',
    confirmar: 'Borrar este aviso',
    confirmarTexto: que => `Ya no te avisaremos cuando haya: ${que}`,
    noSeBorro: 'No se pudo borrar el aviso.'
  },
  en: {
    titulo: 'My alerts',
    ayuda: 'Tell us what coffee you want. When the verifier approves one like that, we let you know in the bell and by email.',
    nuevo: 'New alert',
    vacioTitulo: "You don't have any alerts yet",
    vacioTexto: 'For example: "Geisha from La Paz with 85 points or more". You choose what matters to you.',
    errorRed: 'Your alerts could not be loaded. Check your connection.',
    reintentar: 'Try again',
    desde: 'Since',
    encontrados: n => n === 1 ? '1 coffee found' : `${n} coffees found`,
    ninguno: 'none so far',
    ver: 'See coffee like this',
    cambiar: 'Edit',
    borrar: 'Delete',
    cuantos: (n, max) => `${n} of ${max} alerts`,
    cambiarTitulo: 'Edit alert',
    formAyuda: 'Choose only what matters to you; leave the rest on "Any".',
    cualquiera: 'Any',
    departamento: 'Region',
    proceso: 'Process',
    calidad: 'Cup quality',
    altura: 'Altitude',
    certificacion: 'Certification',
    palabra: 'Word (optional)',
    palabraEjemplo: 'Geisha, Caranavi…',
    puntos: n => `${n} points or more`,
    msnm: n => `${n} masl or higher`,
    teAvisamos: que => `We will let you know when there is: ${que}`,
    eligeAlgo: 'Choose at least one thing.',
    cancelar: 'Cancel',
    guardar: 'Save',
    errorGuardar: 'It could not be saved. Check your connection.',
    confirmar: 'Delete this alert',
    confirmarTexto: que => `We will no longer let you know when there is: ${que}`,
    noSeBorro: 'The alert could not be deleted.'
  }
})

const num = (n, d = 0) => formatoNumero(n, d, localeIdioma.value)

// Si el aviso tiene un valor que no está en la lista (se guardó desde el
// catálogo), también se ofrece: al cambiar otra cosa no se pierde.
function opciones (valores, nombre, actual) {
  const todos = actual && !valores.includes(actual) ? [...valores, actual] : valores
  return [{ label: t.value.cualquiera, value: null }, ...todos.map(v => ({ label: nombre(v), value: v }))]
}
const opDepartamentos = computed(() => opciones(DEPARTAMENTOS, d => d, form.departamento))
const opProcesos = computed(() => opciones(Object.keys(PROCESOS), p => nombreProceso(p, idioma.value), form.proceso))
const opPuntajes = computed(() => opciones([80, 85, 90], p => t.value.puntos(num(p, 2)), form.puntaje_min))
const opAlturas = computed(() => opciones([1000, 1400, 1700], m => t.value.msnm(num(m)), form.altitud_min))
const opCertificaciones = computed(() => opciones(Object.keys(CERTIFICACIONES), c => CERTIFICACIONES[c][idioma.value], form.certificacion))

// ---------- Nuevo o cambiar ----------
const VACIO = { buscar: '', departamento: null, proceso: null, variedad: null, puntaje_min: null, altitud_min: null, certificacion: null }
const form = reactive({ ...VACIO })
const dlg = ref(false)
const editando = ref(null)
const guardando = ref(false)
const errorForm = ref('')

const filtros = computed(() => {
  const f = { ...form, buscar: String(form.buscar || '').trim() }
  return Object.fromEntries(Object.entries(f).filter(([, v]) => v !== null && v !== ''))
})
const resumen = computed(() => describirAviso(filtros.value, idioma.value))

function abrir (a = null) {
  editando.value = a?.id ?? null
  Object.assign(form, VACIO, a?.filtros)
  errorForm.value = ''
  dlg.value = true
}

async function guardar () {
  guardando.value = true
  errorForm.value = ''
  try {
    const data = editando.value
      ? await comprador.cambiarAviso(editando.value, filtros.value)
      : await comprador.crearAviso(filtros.value)
    dlg.value = false
    $q.notify({ type: 'positive', icon: 'notifications_active', message: data.message, timeout: 4000 })
  } catch (err) {
    errorForm.value = err.response?.data?.message || t.value.errorGuardar
  } finally {
    guardando.value = false
  }
}

function borrar (a) {
  $q.dialog({
    title: t.value.confirmar,
    message: t.value.confirmarTexto(describirAviso(a.filtros, idioma.value)),
    class: 'caja-tema',
    cancel: { label: t.value.cancelar, flat: true, noCaps: true, color: 'brown-8' },
    ok: { label: t.value.borrar, unelevated: true, noCaps: true, color: 'red-8' }
  }).onOk(async () => {
    try {
      const data = await comprador.borrarAviso(a.id)
      $q.notify({ type: 'positive', message: data.message })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.noSeBorro })
    }
  })
}

const error = ref(false)
async function cargar () {
  error.value = false
  try {
    await comprador.cargarAvisos()
  } catch {
    error.value = true
  }
}
alCambiarDatos(() => comprador.cargarAvisos())
onMounted(cargar)
</script>

<style scoped>
.avisos {
  display: grid;
  gap: 12px;
  max-width: 900px;
}
.aviso {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px 14px;
  padding: 14px 16px;
  border: 1px solid;
  border-radius: 16px;
}
.aviso__texto {
  flex: 1 1 240px;
  min-width: 0;
}
.aviso__que {
  font-size: 1.02rem;
  font-weight: 600;
  line-height: 1.3;
  overflow-wrap: anywhere;
}
.aviso__botones {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 10px;
}
.formulario {
  width: 100%;
  max-width: 560px;
  border-radius: 16px;
}
.formulario__campos {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(210px, 1fr));
  gap: 12px;
}
.resumen {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 10px 12px;
  border-radius: 12px;
  background: rgb(212 166 47 / 0.16);
}
</style>
