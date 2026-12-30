<template>
  <!-- Vitrina del café verificado (panel del comprador), como en AutoMaster:
       buscar arriba, los filtros guardados en un botón y el café en tarjetas.
       "Mapa" abre el mapa del café (/comprador/mapa) con los mismos filtros.
       Solo datos públicos (GET /catalogo). -->
  <div class="catalogo">
    <!-- Buscar, filtrar y ver en lista o en mapa -->
    <div class="catalogo__barra">
      <q-input
        v-model="filtros.buscar"
        outlined
        clearable
        debounce="400"
        :placeholder="t.buscar"
        class="catalogo__buscar"
        :aria-label="t.buscarAria"
      >
        <template #prepend><q-icon name="search" /></template>
      </q-input>
      <q-btn
        outline
        no-caps
        color="brown-8"
        icon="tune"
        :label="t.filtrar"
        class="catalogo__boton"
        :aria-expanded="verFiltros ? 'true' : 'false'"
        @click="verFiltros = !verFiltros"
      >
        <q-badge v-if="cuantosFiltros" color="brown-8" floating rounded>{{ cuantosFiltros }}</q-badge>
      </q-btn>
      <q-btn
        outline
        no-caps
        color="brown-8"
        icon="map"
        :label="t.mapa"
        class="catalogo__boton"
        :to="{ path: '/comprador/mapa', query: filtrosMapa }"
      />
    </div>

    <!-- Filtros: escondidos hasta tocar "Filtrar" -->
    <q-slide-transition>
      <div v-show="verFiltros" class="catalogo__filtros caja-tema">
        <q-select v-model="filtros.departamento" :options="opcionesDepartamento" outlined dense emit-value map-options :label="t.departamento" class="filtro" />
        <q-select v-model="filtros.proceso" :options="opcionesProceso" outlined dense emit-value map-options :label="t.proceso" class="filtro" />
        <q-select v-model="filtros.puntaje_min" :options="opcionesPuntaje" outlined dense emit-value map-options :label="t.calidad" class="filtro" />
        <q-select v-model="filtros.altitud_min" :options="opcionesAltitud" outlined dense emit-value map-options :label="t.altura" class="filtro" />
        <q-select v-if="opcionesCertificacion.length > 1" v-model="filtros.certificacion" :options="opcionesCertificacion" outlined dense emit-value map-options :label="t.certificacion" class="filtro" />
        <q-select v-model="filtros.orden" :options="opcionesOrden" outlined dense emit-value map-options :label="t.ordenar" class="filtro" />
        <q-toggle v-model="filtros.disponibles" :label="t.soloDisponibles" color="brown-8" class="filtro-toggle text-brown-9" />
      </div>
    </q-slide-transition>

    <div class="row items-center justify-between q-mb-sm q-gutter-y-xs">
      <div class="text-caption text-grey-7" aria-live="polite">
        <template v-if="cargando && !lotes.length">{{ t.buscando }}</template>
        <template v-else>{{ t.cuantos(total, hayFiltros) }}</template>
      </div>
      <div class="row items-center q-gutter-x-sm">
        <!-- Guardar la búsqueda: aviso cuando se verifique un café así -->
        <q-btn
          v-if="hayFiltrosAviso && puedePedir"
          flat
          dense
          no-caps
          color="brown-8"
          icon="notifications_active"
          :label="t.avisame"
          :loading="guardandoAviso"
          @click="avisame"
        >
          <q-tooltip class="bg-brown-9 text-body2" max-width="260px">{{ t.avisameAyuda }}</q-tooltip>
        </q-btn>
        <q-btn v-if="hayFiltros" flat dense no-caps color="brown-8" icon="filter_alt_off" :label="t.quitarFiltros" @click="quitarFiltros" />
      </div>
    </div>

    <!-- Error -->
    <div v-if="error" class="caja-tema rounded-borders q-pa-md text-center">
      <q-icon name="cloud_off" size="32px" color="grey-6" />
      <div class="text-body2 text-grey-8 q-mt-sm">{{ error }}</div>
      <q-btn flat no-caps color="brown-8" :label="t.reintentar" class="q-mt-sm" @click="cargar()" />
    </div>

    <!-- Cargando la primera vez -->
    <div v-else-if="cargando && !lotes.length" class="catalogo__grilla">
      <q-card v-for="i in 3" :key="i" flat bordered class="caja-tema tarjeta-cargando">
        <q-skeleton type="rect" height="150px" square />
        <q-card-section>
          <q-skeleton type="text" width="70%" />
          <q-skeleton type="text" width="55%" />
          <q-skeleton type="rect" height="40px" class="q-mt-md" />
        </q-card-section>
      </q-card>
    </div>

    <!-- Sin resultados -->
    <div v-else-if="!lotes.length" class="caja-tema rounded-borders q-pa-lg text-center catalogo__vacio">
      <q-icon name="local_cafe" size="40px" color="brown-6" />
      <template v-if="hayFiltros">
        <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.sinResultados }}</div>
        <div class="text-body2 text-grey-7">{{ hayFiltrosAviso && puedePedir ? t.sinResultadosAviso : t.menosFiltros }}</div>
        <div class="row justify-center q-gutter-sm q-mt-md">
          <q-btn v-if="hayFiltrosAviso && puedePedir" unelevated no-caps color="brown-8" icon="notifications_active" :label="t.avisame" :loading="guardandoAviso" @click="avisame" />
          <q-btn outline no-caps color="brown-8" :label="t.quitarFiltros" @click="quitarFiltros" />
        </div>
      </template>
      <template v-else>
        <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.vacioTitulo }}</div>
        <div class="text-body2 text-grey-7">{{ t.vacioTexto }}</div>
      </template>
    </div>

    <!-- Tarjetas -->
    <div v-else class="catalogo__grilla">
      <TarjetaCafe v-for="(l, i) in lotes" :key="l.codigo" :lote="l" :indice="i % POR_PAGINA" @pedir="meInteresa" />
    </div>

    <div v-if="lotes.length < total" class="text-center q-mt-lg">
      <q-btn outline no-caps color="brown-8" icon="expand_more" :label="t.verMas" :loading="cargando" @click="cargar(pagina + 1)" />
    </div>

    <DialogoPedido v-model="dlgPedido" :lote="loteElegido" />

    <!-- Sin cuenta: para pedir (o guardar un aviso) hay que crear la cuenta de comprador -->
    <q-dialog v-model="dlgCuenta">
      <q-card class="caja-tema dialogo-cuenta">
        <q-card-section class="row items-start no-wrap q-gutter-sm">
          <q-avatar color="brown-8" text-color="white" icon="person_add" size="40px" />
          <div class="col">
            <div class="text-h6 text-brown-9">{{ t.cuentaTitulo }}</div>
            <div class="text-body2 text-grey-8 q-mt-xs">{{ paraAviso ? t.cuentaTextoAviso : t.cuentaTexto }}</div>
          </div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="brown-8" :label="t.yaTengoCuenta" :to="{ path: '/login', query: { redirect: rutaDespues } }" />
          <q-btn unelevated no-caps color="brown-8" :label="t.crearCuenta" :to="{ path: '/registro', query: { tipo: 'comprador', redirect: rutaDespues } }" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </div>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { useCompradorStore } from '@/stores/comprador'
import DialogoPedido from '@/components/DialogoPedido.vue'
import TarjetaCafe from '@/components/TarjetaCafe.vue'
import { formatoNumero, nombreProceso, PROCESOS, CERTIFICACIONES } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos } from '@/utils/idioma'
import { alCambiarDatos, enSilencio } from '@/utils/enVivo'

const emit = defineEmits(['resumen'])

const $q = useQuasar()
const route = useRoute()
const router = useRouter()
const auth = useAuthStore()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    buscar: 'Buscar: Caranavi, Geisha, productor, código…',
    buscarAria: 'Buscar café',
    filtrar: 'Filtrar',
    mapa: 'Mapa',
    departamento: 'Departamento',
    proceso: 'Proceso',
    calidad: 'Calidad en taza',
    altura: 'Altura',
    certificacion: 'Certificación',
    ordenar: 'Ordenar',
    soloDisponibles: 'Solo disponibles',
    todos: 'Todos',
    todas: 'Todas',
    toda: 'Toda',
    especialidad: 'Especialidad (80 o más)',
    excelente: 'Excelente (85 o más)',
    excepcional: 'Excepcional (90 o más)',
    alturaMin: m => `${m} msnm o más`,
    recientes: 'Más recientes',
    mejorPuntaje: 'Mejor puntaje',
    masAltura: 'Más altura',
    buscando: 'Buscando café…',
    cuantos: (n, filtros) => `${n === 1 ? '1 lote' : `${n} lotes`}${filtros ? ' con esos filtros' : ' verificados'}`,
    avisame: 'Avísame cuando haya café así',
    avisameAyuda: 'Guarda esta búsqueda: cuando el verificador apruebe un lote así, te llega un aviso a la campana y a tu correo.',
    quitarFiltros: 'Quitar filtros',
    reintentar: 'Reintentar',
    sinResultados: 'No hay café con esos filtros',
    menosFiltros: 'Prueba con menos filtros.',
    sinResultadosAviso: 'Prueba con menos filtros, o pide que te avisemos cuando haya.',
    vacioTitulo: 'Todavía no hay café verificado',
    vacioTexto: 'Cuando el verificador apruebe un lote, aparece aquí con su origen y su calidad.',
    verMas: 'Ver más café',
    cuentaTitulo: 'Crea tu cuenta de comprador',
    cuentaTexto: 'Es gratis y entras al momento. Con tu cuenta pides este café (o una muestra), ves la respuesta de la cooperativa y, cuando lo compras, sigues su viaje hasta tu puerta con todos sus documentos.',
    cuentaTextoAviso: 'Es gratis y entras al momento. Con tu cuenta guardas esta búsqueda y te avisamos cuando se verifique un café así.',
    yaTengoCuenta: 'Ya tengo cuenta',
    crearCuenta: 'Crear cuenta',
    muchasBusquedas: 'Muchas búsquedas seguidas. Espera un momento.',
    errorRed: 'No se pudo cargar el café. Revisa tu conexión.',
    errorAviso: 'No se pudo guardar el aviso.',
    verAvisos: 'Ver mis avisos'
  },
  en: {
    buscar: 'Search: Caranavi, Geisha, producer, code…',
    buscarAria: 'Search coffee',
    filtrar: 'Filter',
    mapa: 'Map',
    departamento: 'Region',
    proceso: 'Process',
    calidad: 'Cup quality',
    altura: 'Altitude',
    certificacion: 'Certification',
    ordenar: 'Sort by',
    soloDisponibles: 'Available only',
    todos: 'All',
    todas: 'All',
    toda: 'Any',
    especialidad: 'Specialty (80+)',
    excelente: 'Excellent (85+)',
    excepcional: 'Outstanding (90+)',
    alturaMin: m => `${m} masl or higher`,
    recientes: 'Newest',
    mejorPuntaje: 'Best score',
    masAltura: 'Highest altitude',
    buscando: 'Looking for coffee…',
    cuantos: (n, filtros) => `${n === 1 ? '1 lot' : `${n} lots`}${filtros ? ' matching those filters' : ' verified'}`,
    avisame: 'Alert me when there is coffee like this',
    avisameAyuda: 'Save this search: when the verifier approves a lot like this, you get a notice in the bell and by email.',
    quitarFiltros: 'Clear filters',
    reintentar: 'Try again',
    sinResultados: 'No coffee matches those filters',
    menosFiltros: 'Try with fewer filters.',
    sinResultadosAviso: 'Try with fewer filters, or ask us to let you know when there is.',
    vacioTitulo: 'No verified coffee yet',
    vacioTexto: 'When the verifier approves a lot, it shows up here with its origin and quality.',
    verMas: 'Show more coffee',
    cuentaTitulo: 'Create your buyer account',
    cuentaTexto: 'It is free and you get in right away. With your account you request this coffee (or a sample), see the cooperative\'s reply and, once you buy it, follow its journey to your door with all its documents.',
    cuentaTextoAviso: 'It is free and you get in right away. With your account you save this search and we let you know when a coffee like this is verified.',
    yaTengoCuenta: 'I already have an account',
    crearCuenta: 'Create account',
    muchasBusquedas: 'Too many searches in a row. Please wait a moment.',
    errorRed: 'The coffee could not be loaded. Check your connection.',
    errorAviso: 'The alert could not be saved.',
    verAvisos: 'See my alerts'
  }
})

const num = (n, d = 1) => formatoNumero(n, d, localeIdioma.value)

const POR_PAGINA = 24
const opcionesPuntaje = computed(() => [
  { label: t.value.toda, value: null },
  { label: t.value.especialidad, value: 80 },
  { label: t.value.excelente, value: 85 },
  { label: t.value.excepcional, value: 90 }
])
const opcionesAltitud = computed(() => [
  { label: t.value.toda, value: null },
  ...[1000, 1400, 1700].map(m => ({ label: t.value.alturaMin(num(m, 0)), value: m }))
])
const opcionesOrden = computed(() => [
  { label: t.value.recientes, value: 'recientes' },
  { label: t.value.mejorPuntaje, value: 'puntaje' },
  { label: t.value.masAltura, value: 'altitud' }
])
const VACIOS = { buscar: '', departamento: null, proceso: null, puntaje_min: null, altitud_min: null, certificacion: null, disponibles: false, orden: 'recientes' }
// Lo que se guarda en un aviso (no el orden ni "solo disponibles")
const FILTROS_AVISO = ['buscar', 'departamento', 'proceso', 'puntaje_min', 'altitud_min', 'certificacion']

const filtros = reactive({ ...VACIOS })
// "Ver café así" (Mis avisos) trae los filtros en la dirección, igual que el mapa
for (const k of FILTROS_AVISO) {
  const v = route.query[k]
  if (v) filtros[k] = ['puntaje_min', 'altitud_min'].includes(k) ? Number(v) : String(v)
}
const opciones = reactive({ departamentos: [], procesos: [], certificaciones: [] })
const lotes = ref([])
const total = ref(0)
const pagina = ref(1)
const cargando = ref(false)
const error = ref('')

const opcionesDepartamento = computed(() => [{ label: t.value.todos, value: null }, ...opciones.departamentos.map(d => ({ label: d, value: d }))])
const opcionesProceso = computed(() => [
  { label: t.value.todos, value: null },
  ...Object.keys(PROCESOS).map(p => ({ label: nombreProceso(p, idioma.value), value: p, disable: opciones.procesos.length > 0 && !opciones.procesos.includes(p) }))
])
const opcionesCertificacion = computed(() => [
  { label: t.value.todas, value: null },
  ...opciones.certificaciones.map(c => ({ label: (c.valor === 'otra' ? c.nombre : CERTIFICACIONES[c.valor]?.[idioma.value]) || c.nombre || c.valor, value: c.valor }))
])

const vacio = v => v === null || v === '' || v === undefined
const hayFiltros = computed(() => Object.keys(VACIOS).some(k => k !== 'orden' && filtros[k] !== VACIOS[k] && !vacio(filtros[k])))
const hayFiltrosAviso = computed(() => FILTROS_AVISO.some(k => !vacio(filtros[k]) && (k !== 'buscar' || String(filtros.buscar).trim())))

// Solo el comprador (o alguien sin cuenta, que primero la crea) pide café
const puedePedir = computed(() => !auth.isAuthenticated || auth.rol === 'comprador')
const dlgPedido = ref(false)
const dlgCuenta = ref(false)
const paraAviso = ref(false)
const loteElegido = ref(null)
const rutaDespues = ref('/comprador')

// Los filtros escondidos hasta tocar "Filtrar"
const verFiltros = ref(false)
const cuantosFiltros = computed(() =>
  ['departamento', 'proceso', 'puntaje_min', 'altitud_min', 'certificacion'].filter(k => !vacio(filtros[k])).length + (filtros.disponibles ? 1 : 0)
)

// "Mapa" abre el mapa del café con los mismos filtros puestos
const filtrosMapa = computed(() => {
  const q = filtrosDelAviso()
  if (filtros.disponibles) q.disponibles = 1
  return q
})

// Ya tiene un pedido de compra en curso de este lote (la muestra se pide aparte)
function yaPedido (l) {
  return auth.rol === 'comprador' && comprador.codigosPedidos.has(l.codigo)
}

function meInteresa (l) {
  loteElegido.value = l
  if (auth.rol === 'comprador') {
    dlgPedido.value = true
    return
  }
  // Al volver con la cuenta creada, se abre el pedido de este mismo lote
  paraAviso.value = false
  rutaDespues.value = `/comprador?pedir=${encodeURIComponent(l.codigo)}`
  dlgCuenta.value = true
}

function filtrosDelAviso () {
  const f = {}
  for (const k of FILTROS_AVISO) {
    if (!vacio(filtros[k]) && (k !== 'buscar' || String(filtros.buscar).trim())) f[k] = k === 'buscar' ? String(filtros.buscar).trim() : filtros[k]
  }
  return f
}

function avisoGuardado (message) {
  $q.notify({
    type: 'positive',
    icon: 'notifications_active',
    message,
    timeout: 6000,
    actions: [{ label: t.value.verAvisos, color: 'white', noCaps: true, handler: () => router.push('/comprador/avisos') }]
  })
}

const guardandoAviso = ref(false)
async function avisame () {
  const f = filtrosDelAviso()
  if (auth.rol !== 'comprador') {
    // Sin cuenta: la crea y vuelve con los filtros para guardar el aviso
    paraAviso.value = true
    rutaDespues.value = `/comprador?aviso=${encodeURIComponent(JSON.stringify(f))}`
    dlgCuenta.value = true
    return
  }
  guardandoAviso.value = true
  try {
    const data = await comprador.crearAviso(f)
    avisoGuardado(data.message)
  } catch (err) {
    $q.notify({ type: 'warning', message: err.response?.data?.message || t.value.errorAviso })
  } finally {
    guardandoAviso.value = false
  }
}

function quitarFiltros () {
  Object.assign(filtros, { ...VACIOS, orden: filtros.orden })
}

function parametros (numero) {
  const p = { pagina: numero, orden: filtros.orden }
  for (const k of ['buscar', 'departamento', 'proceso', 'puntaje_min', 'altitud_min', 'certificacion']) {
    if (!vacio(filtros[k])) p[k] = filtros[k]
  }
  if (filtros.disponibles) p.disponibles = 1
  return p
}

let pedidoActual = 0
async function cargar (numero = 1) {
  const este = ++pedidoActual
  const silencioso = enSilencio() && lotes.value.length > 0
  if (!silencioso) {
    cargando.value = true
    error.value = ''
  }
  try {
    const { data } = await api.get('/catalogo', { params: parametros(numero) })
    if (este !== pedidoActual) return // llegó tarde: ya se pidió otra cosa
    lotes.value = numero === 1 ? data.items : [...lotes.value, ...data.items]
    total.value = data.total
    pagina.value = numero
  } catch (err) {
    if (este !== pedidoActual || silencioso) return
    error.value = err.response?.status === 429 ? t.value.muchasBusquedas : t.value.errorRed
  } finally {
    if (este === pedidoActual) cargando.value = false
  }
}

async function cargarFiltros () {
  try {
    const { data } = await api.get('/catalogo/filtros')
    opciones.departamentos = data.departamentos
    opciones.procesos = data.procesos
    opciones.certificaciones = data.certificaciones
    emit('resumen', data.resumen)
  } catch {
    // sin filtros extra: el catálogo funciona igual
  }
}

watch(filtros, () => cargar(1), { deep: true })

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
// (si ya abrió "Ver más" no se le mueve la lista)
alCambiarDatos(() => { if (pagina.value <= 1) return cargar(1) })

onMounted(async () => {
  cargarFiltros()
  await cargar(1)
  if (auth.rol === 'comprador') {
    try { await comprador.cargarPedidos() } catch { /* se marca igual al pedir */ }

    // Viene de "Avísame" sin cuenta: ya la creó, se guarda el aviso que quería
    const aviso = route.query.aviso
    if (aviso) {
      await router.replace({ query: { ...route.query, aviso: undefined } }).catch(() => {})
      try {
        const f = JSON.parse(aviso)
        if (f && typeof f === 'object') {
          Object.assign(filtros, { ...VACIOS, ...Object.fromEntries(Object.entries(f).filter(([k]) => FILTROS_AVISO.includes(k))) })
          const data = await comprador.crearAviso(filtrosDelAviso())
          avisoGuardado(data.message)
        }
      } catch (err) {
        if (err?.response) $q.notify({ type: 'warning', message: err.response.data?.message || t.value.errorAviso })
      }
    }

    // Viene de "Me interesa" sin cuenta: ya la creó, se abre el pedido de ese lote
    const pedir = route.query.pedir
    if (pedir) {
      // Primero se quita "?pedir" de la dirección: si se abre antes, el
      // diálogo se cierra solo (Quasar cierra los diálogos al cambiar la ruta)
      await router.replace({ query: { ...route.query, pedir: undefined } }).catch(() => {})
      let l = lotes.value.find(x => x.codigo === pedir)
      if (!l) {
        // No está en la primera página: se busca por su código
        try {
          const { data } = await api.get('/catalogo', { params: { buscar: pedir } })
          l = (data.items || []).find(x => x.codigo === pedir)
        } catch { /* sin el lote, no se abre nada */ }
      }
      if (l?.disponible && !yaPedido(l)) {
        loteElegido.value = l
        dlgPedido.value = true
      }
    }
  }
})
</script>

<style scoped>
/* ---------- Buscar, filtrar, lista o mapa ---------- */
.catalogo__barra {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  margin-bottom: 12px;
}
.catalogo__buscar {
  flex: 1 1 320px;
}
.catalogo__buscar :deep(.q-field__control) {
  border-radius: 12px;
}
.catalogo__boton {
  height: 56px;
  border-radius: 12px;
  padding: 0 18px;
}

.catalogo__filtros {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 10px;
  padding: 14px;
  margin-bottom: 12px;
  border-radius: 14px;
}
.filtro {
  flex: 1 1 170px;
  min-width: 150px;
}
.filtro-toggle {
  flex: 0 0 auto;
}

/* ---------- Tarjetas ---------- */
.catalogo__grilla {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
  gap: 18px;
}
.tarjeta-cargando {
  border-radius: 18px;
  overflow: hidden;
}

.dialogo-cuenta {
  width: 100%;
  max-width: 460px;
  border-radius: 16px;
}

@media (max-width: 599px) {
  .catalogo__boton {
    flex: 1 1 0;
  }
}
</style>
