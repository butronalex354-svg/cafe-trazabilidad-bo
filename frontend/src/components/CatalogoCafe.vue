<template>
  <!-- Vitrina del café verificado (panel del comprador), como en AutoMaster:
       buscar arriba, los filtros guardados en un botón y el café en tarjetas
       o en el mapa de las parcelas. Solo datos públicos (GET /catalogo). -->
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
      <q-btn-toggle
        v-model="vista"
        no-caps
        unelevated
        text-color="brown-8"
        toggle-color="brown-8"
        toggle-text-color="white"
        class="catalogo__vista"
        :options="[
          { label: t.lista, value: 'lista', icon: 'grid_view' },
          { label: t.mapa, value: 'mapa', icon: 'map' }
        ]"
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
      <q-card v-for="i in 3" :key="i" flat bordered class="caja-tema tarjeta">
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

    <!-- Mapa: dónde están las parcelas de cada café -->
    <div v-else-if="vista === 'mapa'" class="catalogo__mapa caja-tema">
      <MapaCafe height="480px" :zoom="8" :idioma="idioma" @listo="alListoMapa" />
      <div class="text-caption text-grey-7 q-px-md q-py-sm">
        <q-icon name="info" size="14px" /> {{ t.mapaAyuda(conUbicacion.length) }}
      </div>
    </div>

    <!-- Tarjetas -->
    <div v-else class="catalogo__grilla">
      <q-card
        v-for="(l, i) in lotes"
        :key="l.codigo"
        flat
        bordered
        class="caja-tema tarjeta"
        :class="{ 'tarjeta--vendido': !l.disponible }"
        :style="{ '--i': i % POR_PAGINA }"
      >
        <!-- Portada: el color va con el proceso, y la calidad bien grande -->
        <div class="portada" :class="`portada--${l.proceso || 'cafe'}`">
          <q-icon name="local_cafe" class="portada__grano" aria-hidden="true" />
          <div class="portada__arriba">
            <span class="estado" :class="l.disponible ? 'estado--si' : 'estado--no'">
              <q-icon :name="l.disponible ? 'check_circle' : 'sell'" size="14px" />
              {{ l.disponible ? t.disponible : t.vendido }}
            </span>
            <span v-if="l.proceso" class="proceso">{{ nombreProceso(l.proceso, idioma) }}</span>
          </div>
          <div class="portada__abajo">
            <div class="portada__nombre">
              <div class="portada__variedad">{{ l.variedad || t.cafe }}</div>
              <div class="portada__lugar"><q-icon name="place" size="15px" /> {{ lugar(l) || 'Bolivia' }}</div>
            </div>
            <div v-if="l.puntaje_taza !== null" class="calidad">
              <div class="calidad__numero">{{ num(l.puntaje_taza, l.puntaje_taza % 1 ? 2 : 0) }}</div>
              <div class="calidad__texto">{{ t.puntos }}</div>
              <q-tooltip>{{ t.escala(nivelSca(l.puntaje_taza, idioma).nombre) }}</q-tooltip>
            </div>
          </div>
        </div>

        <q-card-section class="tarjeta__cuerpo">
          <div v-if="l.puntaje_taza !== null" class="nivel" :class="`text-${nivelSca(l.puntaje_taza, idioma).color}`">
            <q-icon name="star" size="18px" /> {{ nivelSca(l.puntaje_taza, idioma).nombre }}
          </div>

          <div class="tarjeta__datos text-grey-8">
            <span v-if="l.origen.altitud_msnm"><q-icon name="terrain" size="16px" /> {{ num(l.origen.altitud_msnm, 0) }} {{ t.msnm }}</span>
            <span v-if="l.criba"><q-icon name="grain" size="16px" /> {{ t.criba }} {{ l.criba }}</span>
            <span v-if="l.disponible"><q-icon name="inventory_2" size="16px" /> {{ num(l.kg_disponibles, 0) }} kg</span>
          </div>

          <!-- Notas de cata: en etiquetas si son cortas -->
          <div v-if="notas(l).length" class="tarjeta__notas">
            <span v-for="n in notas(l)" :key="n" class="nota">{{ n }}</span>
          </div>
          <div v-else-if="l.notas_cata" class="tarjeta__frase text-grey-8">“{{ l.notas_cata }}”</div>

          <div v-if="l.certificaciones.length || l.deforestacion === 'sin_deforestacion'" class="tarjeta__sellos">
            <q-chip v-for="c in l.certificaciones" :key="c.tipo" dense outline color="green-8" icon="workspace_premium">{{ nombreCertificacion(c, idioma) }}</q-chip>
            <q-chip v-if="l.deforestacion === 'sin_deforestacion'" dense outline color="teal-8" icon="forest">{{ t.sinDeforestacion }}</q-chip>
          </div>

          <div v-if="l.productor" class="text-caption text-grey-7 ellipsis q-mt-sm">
            <q-icon name="agriculture" size="14px" /> {{ l.productor }}
          </div>
        </q-card-section>

        <q-card-actions class="tarjeta__pie">
          <q-btn
            outline
            no-caps
            color="brown-8"
            icon="travel_explore"
            :label="t.verMasLote"
            class="col"
            :to="`/trazabilidad/${l.codigo}`"
          />
          <template v-if="l.disponible && puedePedir">
            <q-btn
              v-if="yaPedido(l)"
              flat
              no-caps
              color="green-8"
              icon="task_alt"
              :label="t.yaPediste"
              class="col"
              to="/comprador/pedidos"
            />
            <q-btn
              v-else
              unelevated
              no-caps
              color="brown-8"
              icon="shopping_bag"
              :label="t.meInteresa"
              class="col"
              @click="meInteresa(l)"
            />
          </template>
          <div v-else-if="!l.disponible" class="col text-center text-caption text-grey-7">{{ t.seExporto }}</div>
        </q-card-actions>
      </q-card>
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
import L from 'leaflet'
import DialogoPedido from '@/components/DialogoPedido.vue'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import { iconoPin, escapar } from '@/utils/capasMapa'
import { formatoNumero, nivelSca, nombreProceso, nombreCertificacion, PROCESOS, CERTIFICACIONES } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos } from '@/utils/idioma'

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
    lista: 'Lista',
    mapa: 'Mapa',
    mapaAyuda: n => n === 1 ? 'En el mapa está la parcela de 1 café. Toca el pin para ver su calidad.' : `En el mapa están las parcelas de ${n} cafés. Toca un pin para ver su calidad.`,
    verMasLote: 'Ver más',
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
    disponible: 'Disponible',
    vendido: 'Ya vendido',
    puntos: 'puntos',
    escala: nivel => `${nivel} (escala SCA de 0 a 100; desde 80 es café de especialidad)`,
    cafe: 'Café',
    msnm: 'msnm',
    criba: 'Criba',
    sinDeforestacion: 'Sin deforestación',
    qq: 'qq',
    seExporto: 'Se exportó',
    verHistoria: 'Ver su historia',
    yaPediste: 'Ya lo pediste',
    meInteresa: 'Me interesa',
    verMas: 'Ver más café',
    cuentaTitulo: 'Crea tu cuenta de comprador',
    cuentaTexto: 'Es gratis y entras al momento. Con tu cuenta pides este café (o una muestra), ves la respuesta de la cooperativa y, cuando lo compras, sigues su viaje hasta tu puerta con todos sus documentos.',
    cuentaTextoAviso: 'Es gratis y entras al momento. Con tu cuenta guardas esta búsqueda y te avisamos cuando se verifique un café así.',
    yaTengoCuenta: 'Ya tengo cuenta',
    crearCuenta: 'Crear cuenta',
    muchasBusquedas: 'Muchas búsquedas seguidas. Espera un momento.',
    errorRed: 'No se pudo cargar el café. Revisa tu conexión.',
    errorAviso: 'No se pudo guardar el aviso.'
  },
  en: {
    buscar: 'Search: Caranavi, Geisha, producer, code…',
    buscarAria: 'Search coffee',
    filtrar: 'Filter',
    lista: 'List',
    mapa: 'Map',
    mapaAyuda: n => n === 1 ? 'The map shows the farm of 1 coffee. Tap the pin to see its quality.' : `The map shows the farms of ${n} coffees. Tap a pin to see its quality.`,
    verMasLote: 'See more',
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
    disponible: 'Available',
    vendido: 'Sold',
    puntos: 'points',
    escala: nivel => `${nivel} (SCA scale from 0 to 100; 80 and above is specialty coffee)`,
    cafe: 'Coffee',
    msnm: 'masl',
    criba: 'Screen',
    sinDeforestacion: 'Deforestation-free',
    qq: 'quintals',
    seExporto: 'Exported',
    verHistoria: 'See its story',
    yaPediste: 'Already requested',
    meInteresa: "I'm interested",
    verMas: 'Show more coffee',
    cuentaTitulo: 'Create your buyer account',
    cuentaTexto: 'It is free and you get in right away. With your account you request this coffee (or a sample), see the cooperative\'s reply and, once you buy it, follow its journey to your door with all its documents.',
    cuentaTextoAviso: 'It is free and you get in right away. With your account you save this search and we let you know when a coffee like this is verified.',
    yaTengoCuenta: 'I already have an account',
    crearCuenta: 'Create account',
    muchasBusquedas: 'Too many searches in a row. Please wait a moment.',
    errorRed: 'The coffee could not be loaded. Check your connection.',
    errorAviso: 'The alert could not be saved.'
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

function lugar (l) {
  const o = l.origen || {}
  return [o.municipio || o.comunidad, o.provincia, o.departamento].filter(Boolean).filter((x, i, a) => a.indexOf(x) === i).join(', ')
}

// Lista o mapa, y los filtros escondidos hasta tocar "Filtrar"
const vista = ref('lista')
const verFiltros = ref(false)
const cuantosFiltros = computed(() =>
  ['departamento', 'proceso', 'puntaje_min', 'altitud_min', 'certificacion'].filter(k => !vacio(filtros[k])).length + (filtros.disponibles ? 1 : 0)
)

// "Chocolate, frutos rojos, panela" -> etiquetas. Si es una frase larga, se muestra entera.
function notas (l) {
  const partes = String(l.notas_cata || '').split(/[,;]/).map(s => s.trim()).filter(Boolean)
  return partes.length && partes.every(p => p.length <= 28) ? partes.slice(0, 5) : []
}

// ---------- Mapa de las parcelas ----------
function coordenadas (l) {
  const partes = String(l.origen?.ubicacion || '').split(',').map(p => parseFloat(p.trim()))
  return partes.length === 2 && partes.every(Number.isFinite) ? partes : null
}
const conUbicacion = computed(() => lotes.value.filter(l => coordenadas(l)))

let mapa = null
let pines = null
function alListoMapa (m) {
  mapa = m
  dibujarPines()
}
function dibujarPines () {
  if (!mapa) return
  pines?.remove()
  pines = L.featureGroup()
  for (const l of conUbicacion.value) {
    const nivel = l.puntaje_taza !== null ? nivelSca(l.puntaje_taza, idioma.value) : null
    const calidad = nivel ? `<div class="popup-cafe__calidad"><b>${escapar(num(l.puntaje_taza, 2))}</b> ${escapar(t.value.puntos)} · ${escapar(nivel.nombre)}</div>` : ''
    const html = `<div class="popup-cafe">
      <div class="popup-cafe__nombre">${escapar(l.variedad || t.value.cafe)}</div>
      <div>${escapar(lugar(l) || 'Bolivia')}</div>
      ${calidad}
      <a class="popup-cafe__enlace" href="#/trazabilidad/${encodeURIComponent(l.codigo)}">${escapar(t.value.verMasLote)} →</a>
    </div>`
    L.marker(coordenadas(l), { icon: iconoPin, title: l.variedad || l.codigo }).bindPopup(html).addTo(pines)
  }
  pines.addTo(mapa)
  if (pines.getLayers().length) mapa.fitBounds(pines.getBounds().pad(0.3), { maxZoom: 12 })
}
watch([lotes, idioma], dibujarPines)
watch(vista, v => {
  // el mapa se desarma al volver a la lista; se dibuja de nuevo al abrirlo
  if (v !== 'mapa') {
    mapa = null
    pines = null
  }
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
    $q.notify({ type: 'positive', icon: 'notifications_active', message: data.message, timeout: 5000 })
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
  cargando.value = true
  error.value = ''
  try {
    const { data } = await api.get('/catalogo', { params: parametros(numero) })
    if (este !== pedidoActual) return // llegó tarde: ya se pidió otra cosa
    lotes.value = numero === 1 ? data.items : [...lotes.value, ...data.items]
    total.value = data.total
    pagina.value = numero
  } catch (err) {
    if (este !== pedidoActual) return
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
          $q.notify({ type: 'positive', icon: 'notifications_active', message: data.message, timeout: 6000 })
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
.catalogo__vista {
  height: 56px;
  border-radius: 12px;
  border: 1px solid rgba(93, 64, 55, 0.45);
  overflow: hidden;
}
.catalogo__vista :deep(.q-btn) {
  padding: 0 16px;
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

/* ---------- Mapa ---------- */
.catalogo__mapa {
  border-radius: 16px;
  overflow: hidden;
}

/* ---------- Tarjetas ---------- */
.catalogo__grilla {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
  gap: 18px;
}

.tarjeta {
  display: flex;
  flex-direction: column;
  border-radius: 18px;
  overflow: hidden;
  transition: transform .2s ease, box-shadow .2s ease;
  animation: tarjetaEntra .45s cubic-bezier(.2, .8, .2, 1) backwards;
  animation-delay: calc(var(--i, 0) * 40ms);
}
.tarjeta:hover {
  transform: translateY(-4px);
  box-shadow: 0 14px 30px rgba(74, 58, 42, 0.22);
}
@keyframes tarjetaEntra {
  from { opacity: 0; transform: translateY(14px); }
}
.tarjeta--vendido {
  opacity: .8;
}
.tarjeta--vendido .portada {
  filter: grayscale(.55);
}

/* Portada: el color va con el proceso */
.portada {
  position: relative;
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  min-height: 150px;
  padding: 14px 16px;
  color: #fff6e8;
  background: linear-gradient(135deg, #2b1d14 0%, #4a3324 55%, #6d4c33 100%);
}
.portada--lavado {
  background: linear-gradient(135deg, #1f2a1f 0%, #3b4a2e 50%, #6b5a33 100%);
}
.portada--natural {
  background: linear-gradient(135deg, #3a1414 0%, #6e2522 50%, #a2452f 100%);
}
.portada--honey {
  background: linear-gradient(135deg, #3d2a0c 0%, #7a5414 50%, #b8862a 100%);
}
.portada::after {
  /* brillo suave arriba a la derecha */
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(circle at 85% 10%, rgba(255, 220, 150, 0.22), transparent 55%);
  pointer-events: none;
}
.portada__grano {
  position: absolute;
  right: -22px;
  bottom: -26px;
  font-size: 150px;
  color: rgba(255, 246, 232, 0.08);
  transform: rotate(-18deg);
  pointer-events: none;
}
.portada__arriba,
.portada__abajo {
  position: relative;
  z-index: 1;
  display: flex;
  align-items: center;
  gap: 8px;
}
.portada__abajo {
  align-items: flex-end;
  justify-content: space-between;
  margin-top: 18px;
}
.estado {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: .75rem;
  font-weight: 600;
}
.estado--si {
  background: rgba(76, 175, 80, 0.9);
  color: #fff;
}
.estado--no {
  background: rgba(158, 158, 158, 0.85);
  color: #fff;
}
.proceso {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: .75rem;
  background: rgba(255, 246, 232, 0.16);
  border: 1px solid rgba(255, 246, 232, 0.3);
}
.portada__nombre {
  min-width: 0;
}
.portada__variedad {
  font-size: 1.35rem;
  font-weight: 700;
  line-height: 1.2;
  text-shadow: 0 2px 8px rgba(0, 0, 0, 0.35);
}
.portada__lugar {
  display: flex;
  align-items: center;
  gap: 3px;
  font-size: .85rem;
  color: #f0e2c8;
  margin-top: 2px;
}

/* La calidad, en grande */
.calidad {
  flex: 0 0 auto;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  width: 74px;
  height: 74px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 30%, #f7d77a, #d4a62f 55%, #8a6a1c);
  color: #1a1108;
  box-shadow: 0 6px 18px rgba(0, 0, 0, 0.35), inset 0 0 0 3px rgba(255, 246, 232, 0.45);
  line-height: 1;
}
.calidad__numero {
  font-size: 1.45rem;
  font-weight: 800;
}
.calidad__texto {
  font-size: .62rem;
  text-transform: uppercase;
  letter-spacing: .6px;
  margin-top: 3px;
}

.tarjeta__cuerpo {
  flex: 1;
}
.nivel {
  display: flex;
  align-items: center;
  gap: 4px;
  font-weight: 600;
  font-size: .95rem;
}
.tarjeta__datos {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  font-size: .87rem;
  margin-top: 8px;
}
.tarjeta__datos span {
  display: inline-flex;
  align-items: center;
  gap: 3px;
}
.tarjeta__notas {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}
.nota {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: .8rem;
  background: rgba(212, 166, 47, 0.14);
  border: 1px solid rgba(212, 166, 47, 0.4);
  color: #6d4c1f;
}
:global(html[data-tema="oscuro"]) .nota {
  color: #f3dfa0;
}
:global(html[data-tema="oscuro"]) .catalogo__vista {
  border-color: rgba(212, 166, 47, 0.4);
}
.tarjeta__frase {
  font-style: italic;
  font-size: .88rem;
  margin-top: 8px;
}
.tarjeta__sellos {
  margin: 8px 0 0 -4px;
}
.tarjeta__pie {
  padding: 0 16px 16px;
  gap: 8px;
}

.dialogo-cuenta {
  width: 100%;
  max-width: 460px;
  border-radius: 16px;
}

@media (max-width: 599px) {
  .catalogo__boton,
  .catalogo__vista {
    flex: 1 1 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .tarjeta { animation: none; transition: none; }
  .tarjeta:hover { transform: none; }
}
</style>

<!-- El globo del pin lo crea Leaflet fuera del componente: sin "scoped" -->
<style>
.popup-cafe {
  font-family: 'Poppins', sans-serif;
  font-size: .85rem;
  line-height: 1.45;
  min-width: 170px;
}
.popup-cafe__nombre {
  font-weight: 700;
  font-size: 1rem;
  color: #4e342e;
}
.popup-cafe__calidad {
  margin-top: 4px;
  color: #2e7d32;
}
.popup-cafe__enlace {
  display: inline-block;
  margin-top: 6px;
  font-weight: 600;
  color: #6d4c41;
}
</style>
