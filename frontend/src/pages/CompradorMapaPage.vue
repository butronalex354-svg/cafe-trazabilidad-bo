<template>
  <!-- Mapa del café (panel del comprador), como el mapa de AutoMaster: el mapa
       ocupa toda la pantalla, el buscador y los filtros flotan arriba y lo que
       se toca se abre en un panel (al costado en la computadora, una hoja que
       sube desde abajo en el celular). Se actualiza solo: el café nuevo
       aparece sin recargar y el camión o el barco de sus compras se mueve. -->
  <q-page class="mapa-pagina" :style-fn="altoCompleto">
    <div class="mapa-pagina__mapa">
      <MapaCafe
        height="100%"
        :zoom="7"
        :idioma="idioma"
        :texto-volver="lotes.length ? t.verTodo : ''"
        @listo="alListoMapa"
        @volver="encuadrarTodo"
      />
    </div>

    <!-- Buscador -->
    <div class="barra-busqueda" role="search">
      <q-icon name="search" size="20px" class="barra-busqueda__icono" aria-hidden="true" />
      <input
        v-model="textoBuscar"
        type="search"
        class="barra-busqueda__input"
        :placeholder="t.buscar"
        :aria-label="t.buscarAria"
        @keydown.esc="textoBuscar = ''"
      />
      <q-spinner v-if="cargando" size="16px" color="amber-6" class="q-mr-sm" />
      <button v-else-if="textoBuscar" type="button" class="barra-busqueda__limpiar" :aria-label="t.limpiar" @click="textoBuscar = ''">
        <q-icon name="close" size="18px" />
      </button>
    </div>

    <!-- Filtros en botones, flotando arriba del mapa -->
    <div class="filtros">
      <div class="filtros__chips" role="group" :aria-label="t.filtrosAria">
        <button
          v-for="c in chips"
          :key="c.id"
          type="button"
          class="chip"
          :class="[{ 'chip--activo': c.activo }, c.clase]"
          :aria-pressed="c.activo ? 'true' : 'false'"
          @click="c.accion"
        >
          <q-icon v-if="c.icono" :name="c.icono" size="16px" aria-hidden="true" />
          <span>{{ c.label }}</span>
          <span v-if="c.cuenta !== undefined" class="chip__cuenta">{{ c.cuenta }}</span>
        </button>
      </div>
    </div>

    <!-- Avisos sobre el mapa -->
    <Transition name="aviso">
      <div v-if="error && !lotes.length" class="aviso-mapa" role="status">
        <q-icon name="cloud_off" size="18px" />
        <span>{{ error }}</span>
        <button type="button" class="aviso-mapa__boton" @click="cargar()">{{ t.reintentar }}</button>
      </div>
      <div v-else-if="!cargando && cargadoUnaVez && !lotes.length && !panelAbierto" class="aviso-mapa" role="status">
        <q-icon name="local_cafe" size="18px" />
        <span>{{ hayFiltros ? t.sinResultados : t.vacio }}</span>
        <button v-if="hayFiltros" type="button" class="aviso-mapa__boton" @click="quitarFiltros">{{ t.quitarFiltros }}</button>
      </div>
      <div v-else-if="!cargando && lotes.length && !grupos.length" class="aviso-mapa" role="status">
        <q-icon name="location_off" size="18px" />
        <span>{{ t.sinUbicacion }}</span>
      </div>
    </Transition>

    <!-- Se actualiza solo -->
    <div class="en-vivo" :class="{ 'en-vivo--oculto': panelAbierto && esCelular }" role="status">
      <span class="en-vivo__punto" aria-hidden="true" />
      <span>{{ t.enVivo }}</span>
    </div>

    <!-- Panel: detalle del lote elegido, o la lista (búsqueda / varios lotes en un mismo lugar) -->
    <aside
      v-if="panelAbierto"
      class="hoja caja-tema"
      :class="{ 'hoja--completa': completa && esCelular }"
      aria-live="polite"
    >
      <button
        v-if="esCelular"
        type="button"
        class="hoja__asa"
        :aria-label="completa ? t.achicar : t.agrandar"
        :aria-expanded="completa ? 'true' : 'false'"
        @click="completa = !completa"
      >
        <span />
      </button>

      <!-- ---------- Detalle de un lote ---------- -->
      <div v-if="elegido" class="hoja__cuerpo">
        <div class="hoja__arriba">
          <q-btn v-if="listaVolver.length" flat dense round icon="arrow_back" color="brown-8" :aria-label="t.volverLista" @click="volverALista" />
          <q-space />
          <BotonGuardar :lote="elegido" class="q-mr-xs" />
          <q-btn flat dense round icon="close" color="brown-8" :aria-label="t.cerrar" @click="cerrarPanel" />
        </div>

        <div class="ficha__portada" :class="`ficha__portada--${elegido.proceso || 'cafe'}`">
          <div class="ficha__nombre">
            <div class="ficha__variedad">{{ elegido.variedad || t.cafe }}</div>
            <div class="ficha__lugar"><q-icon name="place" size="15px" /> {{ lugarLote(elegido) || 'Bolivia' }}</div>
            <div class="ficha__etiquetas">
              <span class="estado" :class="elegido.disponible ? 'estado--si' : 'estado--no'">
                <q-icon :name="elegido.disponible ? 'check_circle' : 'sell'" size="14px" />
                {{ elegido.disponible ? t.disponible : t.vendido }}
              </span>
              <span v-if="elegido.proceso" class="proceso">{{ nombreProceso(elegido.proceso, idioma) }}</span>
              <span v-if="esEjemplo(elegido.codigo)" class="ejemplo">{{ t.ejemplo }}</span>
            </div>
          </div>
          <div v-if="elegido.puntaje_taza !== null" class="calidad">
            <div class="calidad__numero">{{ num(elegido.puntaje_taza, elegido.puntaje_taza % 1 ? 2 : 0) }}</div>
            <div class="calidad__texto">{{ t.puntos }}</div>
          </div>
        </div>

        <div v-if="elegido.puntaje_taza !== null" class="ficha__nivel" :class="`text-${nivelSca(elegido.puntaje_taza, idioma).color}`">
          <q-icon name="star" size="18px" /> {{ nivelSca(elegido.puntaje_taza, idioma).nombre }}
          <span class="text-caption text-grey-7 q-ml-xs">{{ t.escala }}</span>
        </div>

        <!-- Cómo va ahora -->
        <div class="ahora" :class="`ahora--${estadoAhora.tipo}`">
          <q-icon :name="estadoAhora.icono" size="20px" />
          <div>
            <div class="ahora__titulo">{{ estadoAhora.titulo }}</div>
            <div v-if="estadoAhora.texto" class="ahora__texto">{{ estadoAhora.texto }}</div>
          </div>
        </div>

        <div class="ficha__datos text-grey-8">
          <span v-if="elegido.origen.altitud_msnm"><q-icon name="terrain" size="16px" /> {{ num(elegido.origen.altitud_msnm, 0) }} {{ t.msnm }}</span>
          <span v-if="elegido.criba"><q-icon name="grain" size="16px" /> {{ t.criba }} {{ elegido.criba }}</span>
          <span v-if="elegido.disponible"><q-icon name="inventory_2" size="16px" /> {{ num(elegido.kg_disponibles, 0) }} kg</span>
          <span v-if="hectareas"><q-icon name="crop_free" size="16px" /> {{ hectareas }}</span>
        </div>

        <div v-if="notasCata(elegido).length" class="ficha__notas">
          <span v-for="n in notasCata(elegido)" :key="n" class="nota">{{ n }}</span>
        </div>
        <div v-else-if="elegido.notas_cata" class="ficha__frase text-grey-8">“{{ elegido.notas_cata }}”</div>

        <div v-if="elegido.certificaciones.length || elegido.deforestacion === 'sin_deforestacion'" class="ficha__sellos">
          <q-chip v-for="c in elegido.certificaciones" :key="c.tipo" dense outline color="green-8" icon="workspace_premium">{{ nombreCertificacion(c, idioma) }}</q-chip>
          <q-chip v-if="elegido.deforestacion === 'sin_deforestacion'" dense outline color="teal-8" icon="forest">{{ t.sinDeforestacion }}</q-chip>
        </div>

        <div v-if="elegido.productor" class="ficha__productor text-grey-8">
          <q-icon name="agriculture" size="16px" /> {{ t.productor }}:
          <router-link v-if="elegido.productor_id" :to="`/comprador/productores?ver=${elegido.productor_id}`" class="ficha__enlace"><b>{{ elegido.productor }}</b></router-link>
          <b v-else>{{ elegido.productor }}</b>
        </div>

        <!-- Su recorrido, desde la cosecha -->
        <div class="recorrido">
          <div class="recorrido__titulo text-brown-9">{{ t.recorrido }}</div>
          <div v-if="cargandoDetalle" class="q-py-sm">
            <q-skeleton type="text" width="80%" />
            <q-skeleton type="text" width="65%" />
            <q-skeleton type="text" width="70%" />
          </div>
          <ol v-else class="recorrido__lista">
            <li v-for="(p, i) in pasos" :key="i" class="paso" :class="{ 'paso--ultimo': i === pasos.length - 1 }">
              <span class="paso__punto" aria-hidden="true"><q-icon :name="p.icono" size="13px" /></span>
              <span class="paso__texto">
                <b>{{ p.titulo }}</b>
                <small v-if="p.fecha">{{ p.fecha }}</small>
              </span>
            </li>
          </ol>
          <div v-if="parcelaAproximada" class="text-caption text-grey-7 q-mt-xs">
            <q-icon name="info" size="13px" /> {{ t.parcelaAproximada }}
          </div>
        </div>

        <div class="ficha__botones">
          <q-btn outline no-caps color="brown-8" icon="travel_explore" :label="t.verRecorrido" :to="`/trazabilidad/${elegido.codigo}`" />
          <template v-if="elegido.disponible">
            <q-btn v-if="yaMuestra(elegido)" flat no-caps color="green-8" icon="task_alt" :label="t.muestraPedida" to="/comprador/pedidos" />
            <q-btn v-else outline no-caps color="brown-8" icon="science" :label="t.pedirMuestra" @click="pedir('muestra')" />
            <q-btn v-if="yaPedido(elegido)" flat no-caps color="green-8" icon="task_alt" :label="t.yaPediste" to="/comprador/pedidos" />
            <q-btn v-else unelevated no-caps color="brown-8" icon="shopping_bag" :label="t.meInteresa" @click="pedir('compra')" />
          </template>
        </div>
      </div>

      <!-- ---------- Lista ---------- -->
      <div v-else class="hoja__cuerpo">
        <div class="hoja__arriba">
          <div class="text-subtitle1 text-brown-9 text-weight-bold">{{ tituloLista }}</div>
          <q-space />
          <q-btn flat dense round icon="close" color="brown-8" :aria-label="t.cerrar" @click="cerrarPanel" />
        </div>
        <div v-if="!lista.length" class="text-body2 text-grey-7 q-py-md">{{ t.sinResultados }}</div>
        <button
          v-for="l in lista"
          :key="l.codigo"
          type="button"
          class="fila"
          @click="abrirLote(l, { desdeLista: true })"
        >
          <span class="fila__calidad" :style="{ '--pin': colorPin(l) }">{{ l.puntaje_taza !== null ? num(l.puntaje_taza, l.puntaje_taza % 1 ? 1 : 0) : '—' }}</span>
          <span class="fila__texto">
            <b>{{ l.variedad || t.cafe }}<template v-if="esEjemplo(l.codigo)"> ({{ t.ejemplo }})</template></b>
            <small>{{ lugarLote(l) || 'Bolivia' }}<template v-if="l.proceso"> · {{ nombreProceso(l.proceso, idioma) }}</template></small>
          </span>
          <span v-if="!l.disponible" class="fila__vendido">{{ t.vendido }}</span>
          <q-icon v-else-if="!coordenadas(l)" name="location_off" size="16px" color="grey-6"><q-tooltip>{{ t.sinPunto }}</q-tooltip></q-icon>
          <q-icon name="chevron_right" size="20px" color="grey-6" />
        </button>
      </div>
    </aside>

    <DialogoPedido v-model="dlgPedido" :lote="elegido" :tipo-inicial="tipoPedido" />
  </q-page>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRoute } from 'vue-router'
import { useQuasar } from 'quasar'
import L from 'leaflet'
import { api } from '@/boot/axios'
import { useCompradorStore } from '@/stores/comprador'
import MapaCafe from '@/components/mapa/MapaCafe.vue'
import DialogoPedido from '@/components/DialogoPedido.vue'
import BotonGuardar from '@/components/BotonGuardar.vue'
import { areaParcela, areaAproximada, iconoPin, iconoVehiculo, lineaGps, escapar } from '@/utils/capasMapa'
import { bordeValido, centro, formatoHa } from '@/utils/geo'
import { formatoNumero, nivelSca, nombreProceso, nombreEtapa, nombreCertificacion, lugarLote, notasCata, esEjemplo } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos, fechaIdioma } from '@/utils/idioma'
import { alCambiarDatos } from '@/utils/enVivo'

const $q = useQuasar()
const route = useRoute()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    buscar: 'Buscar: Caranavi, Geisha, productor…',
    buscarAria: 'Buscar café en el mapa',
    limpiar: 'Borrar la búsqueda',
    filtrosAria: 'Filtrar el café del mapa',
    todos: 'Todo el café',
    excelente: '85 o más',
    especialidad: 'Especialidad',
    disponibles: 'Disponibles',
    enCamino: 'Tu café en camino',
    verTodo: 'Ver todo el café',
    enVivo: 'En vivo: se actualiza solo',
    reintentar: 'Reintentar',
    vacio: 'Todavía no hay café verificado. Cuando el verificador apruebe un lote, aparece aquí solo.',
    sinResultados: 'No hay café con esos filtros.',
    quitarFiltros: 'Quitar filtros',
    sinUbicacion: 'Los lotes que hay todavía no tienen marcada su parcela en el mapa.',
    sinPunto: 'Su parcela no está marcada en el mapa',
    errorRed: 'No se pudo cargar el café. Revisa tu conexión.',
    muchasBusquedas: 'Muchas búsquedas seguidas. Espera un momento.',
    cerrar: 'Cerrar',
    volverLista: 'Volver a la lista',
    agrandar: 'Ver más grande',
    achicar: 'Ver más chico',
    cafe: 'Café',
    disponible: 'Disponible',
    vendido: 'Ya vendido',
    ejemplo: 'Ejemplo',
    puntos: 'puntos',
    escala: '(escala SCA)',
    msnm: 'msnm',
    criba: 'Criba',
    sinDeforestacion: 'Sin deforestación',
    productor: 'Productor',
    recorrido: 'Su recorrido',
    cosechado: 'Cosechado',
    verificado: 'Verificado: origen y calidad revisados',
    parcelaAproximada: 'La parcela no tiene su borde dibujado: el círculo muestra el tamaño registrado.',
    verRecorrido: 'Ver todo el recorrido',
    pedirMuestra: 'Pedir muestra',
    muestraPedida: 'Muestra pedida',
    meInteresa: 'Me interesa',
    yaPediste: 'Ya lo pediste',
    resultados: n => n === 1 ? '1 café encontrado' : `${n} cafés encontrados`,
    enEseLugar: n => `${n} cafés en este lugar`,
    ahoraDisponible: 'Listo para vender',
    ahoraDisponibleTexto: kg => `Está en el almacén: quedan ${kg} kg.`,
    ahoraVendido: 'Ya se vendió',
    ahoraVendidoTexto: 'Mira otro café de esta zona, o pide que te avisen cuando haya uno así.',
    ahoraEnvio: { listo_transporte: 'Listo para salir', en_transito: 'En camino', en_aduana: 'En la aduana', entregado: 'Entregado' },
    ahoraEnvioTexto: lugar => lugar ? `Último aviso: ${lugar}.` : '',
    cafeNuevo: (variedad, lugar) => `Llegó café nuevo: ${variedad}${lugar ? ' de ' + lugar : ''}`,
    ver: 'Ver',
    caminoTitulo: codigo => `Tu café ${codigo}`,
    caminoLlega: f => `Llega ≈ ${f}`,
    caminoEnVivo: 'GPS en vivo',
    caminoVer: 'Ver el viaje',
    camion: 'En camión',
    barco: 'En barco',
    sinEnvios: 'Ahora no tienes café en camino.'
  },
  en: {
    buscar: 'Search: Caranavi, Geisha, producer…',
    buscarAria: 'Search coffee on the map',
    limpiar: 'Clear search',
    filtrosAria: 'Filter the coffee on the map',
    todos: 'All coffee',
    excelente: '85 or more',
    especialidad: 'Specialty',
    disponibles: 'Available',
    enCamino: 'Your coffee on its way',
    verTodo: 'See all the coffee',
    enVivo: 'Live: updates by itself',
    reintentar: 'Try again',
    vacio: 'No verified coffee yet. When the verifier approves a lot, it shows up here by itself.',
    sinResultados: 'No coffee matches those filters.',
    quitarFiltros: 'Clear filters',
    sinUbicacion: 'The available lots do not have their farm marked on the map yet.',
    sinPunto: 'Its farm is not marked on the map',
    errorRed: 'The coffee could not be loaded. Check your connection.',
    muchasBusquedas: 'Too many searches in a row. Please wait a moment.',
    cerrar: 'Close',
    volverLista: 'Back to the list',
    agrandar: 'Make bigger',
    achicar: 'Make smaller',
    cafe: 'Coffee',
    disponible: 'Available',
    vendido: 'Sold',
    ejemplo: 'Example',
    puntos: 'points',
    escala: '(SCA scale)',
    msnm: 'masl',
    criba: 'Screen',
    sinDeforestacion: 'Deforestation-free',
    productor: 'Producer',
    recorrido: 'Its journey',
    cosechado: 'Harvested',
    verificado: 'Verified: origin and quality checked',
    parcelaAproximada: 'The farm has no outline drawn: the circle shows its registered size.',
    verRecorrido: 'See the whole journey',
    pedirMuestra: 'Request a sample',
    muestraPedida: 'Sample requested',
    meInteresa: "I'm interested",
    yaPediste: 'Already requested',
    resultados: n => n === 1 ? '1 coffee found' : `${n} coffees found`,
    enEseLugar: n => `${n} coffees in this place`,
    ahoraDisponible: 'Ready to sell',
    ahoraDisponibleTexto: kg => `It is in the warehouse: ${kg} kg left.`,
    ahoraVendido: 'Already sold',
    ahoraVendidoTexto: 'Look at another coffee from this area, or ask us to let you know when there is one like it.',
    ahoraEnvio: { listo_transporte: 'Ready to leave', en_transito: 'On its way', en_aduana: 'At customs', entregado: 'Delivered' },
    ahoraEnvioTexto: lugar => lugar ? `Last update: ${lugar}.` : '',
    cafeNuevo: (variedad, lugar) => `New coffee just arrived: ${variedad}${lugar ? ' from ' + lugar : ''}`,
    ver: 'See',
    caminoTitulo: codigo => `Your coffee ${codigo}`,
    caminoLlega: f => `Arrives ≈ ${f}`,
    caminoEnVivo: 'Live GPS',
    caminoVer: 'See the trip',
    camion: 'By truck',
    barco: 'By ship',
    sinEnvios: 'You have no coffee on its way right now.'
  }
})

const num = (n, d = 1) => formatoNumero(n, d, localeIdioma.value)
const esCelular = computed(() => $q.screen.lt.md)

// El mapa ocupa todo el alto libre (sin el encabezado ni la barra del celular;
// en la computadora, menos el margen del panel redondeado)
function altoCompleto (offset, alto) {
  const h = `${alto - offset - (esCelular.value ? 0 : 24)}px`
  return { height: h, minHeight: h }
}

// ---------- Filtros (los mismos del catálogo) ----------
const CLAVES = ['buscar', 'departamento', 'proceso', 'puntaje_min', 'altitud_min', 'certificacion']
const filtros = reactive({ buscar: '', departamento: null, proceso: null, puntaje_min: null, altitud_min: null, certificacion: null, disponibles: false })
const vacio = v => v === null || v === '' || v === undefined
const hayFiltros = computed(() => CLAVES.some(k => !vacio(filtros[k])) || filtros.disponibles)

// "Ver en el mapa" desde el catálogo trae sus filtros en la dirección
for (const k of CLAVES) {
  const v = route.query[k]
  if (!vacio(v)) filtros[k] = ['puntaje_min', 'altitud_min'].includes(k) ? Number(v) : String(v)
}
if (route.query.disponibles) filtros.disponibles = true

const textoBuscar = ref(filtros.buscar)
let esperaBuscar = null
watch(textoBuscar, v => {
  clearTimeout(esperaBuscar)
  esperaBuscar = setTimeout(() => { filtros.buscar = String(v || '').trim() }, 400)
})

function quitarFiltros () {
  Object.assign(filtros, { buscar: '', departamento: null, proceso: null, puntaje_min: null, altitud_min: null, certificacion: null, disponibles: false })
  textoBuscar.value = ''
}

const opciones = reactive({ departamentos: [], procesos: [] })
async function cargarFiltros () {
  try {
    const { data } = await api.get('/catalogo/filtros')
    opciones.departamentos = data.departamentos || []
    opciones.procesos = data.procesos || []
  } catch { /* sin chips extra: el mapa funciona igual */ }
}

const alternar = (k, valor) => () => { filtros[k] = filtros[k] === valor ? null : valor }

const chips = computed(() => [
  { id: 'todos', label: t.value.todos, cuenta: total.value, activo: !hayFiltros.value, accion: quitarFiltros },
  { id: 'excelente', icono: 'star', label: t.value.excelente, activo: filtros.puntaje_min === 85, accion: alternar('puntaje_min', 85) },
  { id: 'especialidad', icono: 'verified', label: t.value.especialidad, activo: filtros.puntaje_min === 80, accion: alternar('puntaje_min', 80) },
  ...opciones.procesos.map(p => ({ id: `p-${p}`, label: nombreProceso(p, idioma.value), activo: filtros.proceso === p, accion: alternar('proceso', p), clase: `chip--${p}` })),
  ...(opciones.departamentos.length > 1 ? opciones.departamentos.map(d => ({ id: `d-${d}`, icono: 'place', label: d, activo: filtros.departamento === d, accion: alternar('departamento', d) })) : []),
  { id: 'disponibles', icono: 'inventory_2', label: t.value.disponibles, activo: filtros.disponibles, accion: () => { filtros.disponibles = !filtros.disponibles } },
  ...(enCamino.value.length ? [{ id: 'camino', icono: 'local_shipping', label: t.value.enCamino, cuenta: enCamino.value.length, activo: false, accion: verEnvios, clase: 'chip--camino' }] : [])
])

// ---------- El café (todos los lotes de una vez, para el mapa) ----------
const lotes = ref([])
const total = ref(0)
const cargando = ref(false)
const cargadoUnaVez = ref(false)
const error = ref('')
const nuevos = ref(new Set()) // códigos que llegaron mientras miraba (el pin late un rato)
let vistos = null // códigos que ya estaban, para darse cuenta de los nuevos
let claveVistos = ''

function parametros () {
  const p = { mapa: 1 }
  for (const k of CLAVES) if (!vacio(filtros[k])) p[k] = filtros[k]
  if (filtros.disponibles) p.disponibles = 1
  return p
}

let pedidoActual = 0
async function cargar ({ silencioso = false } = {}) {
  const este = ++pedidoActual
  const clave = JSON.stringify(parametros())
  if (!silencioso) cargando.value = true
  try {
    const { data } = await api.get('/catalogo', { params: parametros() })
    if (este !== pedidoActual) return // llegó tarde: ya se pidió otra cosa
    error.value = ''
    // Café nuevo que se verificó mientras miraba (con los mismos filtros)
    if (vistos && claveVistos === clave) {
      const llegaron = data.items.filter(l => !vistos.has(l.codigo))
      if (llegaron.length) avisarNuevos(llegaron)
    }
    vistos = new Set(data.items.map(l => l.codigo))
    claveVistos = clave
    lotes.value = data.items
    total.value = data.total
    // Si el lote abierto cambió (se vendió, bajó el stock), el panel se actualiza
    if (elegido.value) {
      const fresco = data.items.find(l => l.codigo === elegido.value.codigo)
      if (fresco) elegido.value = fresco
    }
  } catch (err) {
    if (este !== pedidoActual) return
    if (!silencioso) error.value = err.response?.status === 429 ? t.value.muchasBusquedas : t.value.errorRed
  } finally {
    if (este === pedidoActual) {
      cargando.value = false
      cargadoUnaVez.value = true
    }
  }
}

function avisarNuevos (llegaron) {
  const marcados = new Set(nuevos.value)
  llegaron.forEach(l => marcados.add(l.codigo))
  nuevos.value = marcados
  setTimeout(() => {
    const s = new Set(nuevos.value)
    llegaron.forEach(l => s.delete(l.codigo))
    nuevos.value = s
  }, 90000)
  const l = llegaron[0]
  $q.notify({
    icon: 'local_cafe',
    color: 'brown-8',
    message: t.value.cafeNuevo(l.variedad || t.value.cafe, lugarCorto(l)),
    timeout: 8000,
    actions: [{ label: t.value.ver, color: 'amber-3', handler: () => abrirLote(l) }]
  })
}

let primeraCarga = true
watch(filtros, () => {
  cerrarPanel()
  primeraCarga = true // al cambiar los filtros, el mapa se acomoda a lo encontrado
  cargar()
}, { deep: true })

// ---------- Ayudas ----------
const lugarCorto = l => l.origen?.municipio || l.origen?.comunidad || l.origen?.departamento || ''

function coordenadas (l) {
  const partes = String(l.origen?.ubicacion || '').split(',').map(p => parseFloat(p.trim()))
  return partes.length === 2 && partes.every(Number.isFinite) ? partes : null
}

// Color del pin según la calidad en taza (escala SCA)
function colorPin (l) {
  if (!l.disponible) return '#9e9e9e'
  const p = Number(l.puntaje_taza)
  if (l.puntaje_taza === null || !Number.isFinite(p)) return '#e0a84a'
  if (p >= 90) return '#b39ddb'
  if (p >= 85) return '#81c784'
  if (p >= 80) return '#4db6ac'
  return '#bcaaa4'
}

const yaPedido = l => comprador.codigosPedidos.has(l.codigo)
const yaMuestra = l => comprador.codigosMuestras.has(l.codigo)

// ---------- Pines: los lotes de un mismo lugar van juntos en un pin ----------
const grupos = computed(() => {
  const porLugar = new Map()
  for (const l of lotes.value) {
    const c = coordenadas(l)
    if (!c) continue
    const clave = `${c[0]},${c[1]}`
    if (!porLugar.has(clave)) porLugar.set(clave, { clave, coords: c, lotes: [] })
    porLugar.get(clave).lotes.push(l)
  }
  return [...porLugar.values()]
})

function iconoGrupo (g) {
  // El pin muestra el mejor puntaje del lugar; si hay varios lotes, cuántos
  const mejor = [...g.lotes].sort((a, b) => (b.disponible - a.disponible) || ((b.puntaje_taza ?? -1) - (a.puntaje_taza ?? -1)))[0]
  const texto = mejor.puntaje_taza !== null ? num(mejor.puntaje_taza, mejor.puntaje_taza % 1 ? 1 : 0) : '☕'
  const nuevo = g.lotes.some(l => nuevos.value.has(l.codigo))
  const abierto = elegido.value && g.lotes.some(l => l.codigo === elegido.value.codigo)
  const clases = ['pin-lote', nuevo ? 'pin-lote--nuevo' : '', abierto ? 'pin-lote--elegido' : '', mejor.disponible ? '' : 'pin-lote--vendido'].join(' ')
  const cuenta = g.lotes.length > 1 ? `<i class="pin-lote__cuenta">${g.lotes.length}</i>` : ''
  return L.divIcon({
    html: `<span class="${clases}" style="--pin:${colorPin(mejor)}"><b>${escapar(texto)}</b>${cuenta}</span>`,
    className: 'pin-lote__contenedor',
    iconSize: [42, 42],
    iconAnchor: [21, 46],
    popupAnchor: [0, -40]
  })
}

let mapa = null
let capaPines = null
let capaParcela = null
let capaEnvios = null

let observador = null
function alListoMapa (m) {
  mapa = m
  observador = new ResizeObserver(() => mapa?.invalidateSize())
  observador.observe(m.getContainer())
  dibujarPines()
  dibujarEnvios()
}

function dibujarPines () {
  if (!mapa) return
  capaPines?.remove()
  capaPines = L.featureGroup()
  for (const g of grupos.value) {
    const titulo = g.lotes.length > 1 ? t.value.enEseLugar(g.lotes.length) : (g.lotes[0].variedad || t.value.cafe)
    L.marker(g.coords, { icon: iconoGrupo(g), title: titulo, riseOnHover: true, keyboard: true })
      .on('click', () => elegirGrupo(g))
      .addTo(capaPines)
  }
  capaPines.addTo(mapa)
  if (primeraCarga && capaPines.getLayers().length) {
    primeraCarga = false
    encuadrarTodo()
  }
}

function margenes () {
  // Lo que tapan el panel y los filtros, para que lo importante quede a la vista
  return esCelular.value
    ? { paddingTopLeft: [24, 130], paddingBottomRight: [24, panelAbierto.value ? Math.round(window.innerHeight * 0.45) : 60] }
    : { paddingTopLeft: [panelAbierto.value ? 420 : 40, 90], paddingBottomRight: [40, 40] }
}

// Encuadra el café (el barco en el mar alejaria tanto el mapa que los pines
// quedarian encimados: ese se ve con "Tu café en camino")
function encuadrarTodo () {
  if (!mapa) return
  const capa = capaPines?.getLayers().length ? capaPines : capaEnvios
  if (!capa?.getLayers().length) return
  mapa.fitBounds(capa.getBounds().pad(0.15), { ...margenes(), maxZoom: 12 })
}

// ---------- Panel ----------
const elegido = ref(null)
const detalle = ref(null)
const cargandoDetalle = ref(false)
const listaGrupo = ref(null) // varios lotes en un mismo pin
const listaVolver = ref([]) // para volver de un lote a la lista de donde salió
const completa = ref(false)

// Los pines se dibujan de nuevo si cambia el café, llega uno nuevo, el idioma o el lote abierto
watch([grupos, nuevos, idioma, elegido], dibujarPines)

const lista = computed(() => listaGrupo.value || (filtros.buscar ? lotes.value : []))
const panelAbierto = computed(() => !!elegido.value || lista.value.length > 0 || (!!filtros.buscar && cargadoUnaVez.value))
const tituloLista = computed(() => listaGrupo.value ? t.value.enEseLugar(listaGrupo.value.length) : t.value.resultados(lotes.value.length))

function elegirGrupo (g) {
  if (g.lotes.length === 1) {
    abrirLote(g.lotes[0])
    return
  }
  elegido.value = null
  listaGrupo.value = g.lotes
  completa.value = false
  mapa?.flyTo(g.coords, Math.max(mapa.getZoom(), 11), { duration: 0.6 })
}

function volverALista () {
  listaGrupo.value = listaVolver.value.length ? listaVolver.value : null
  listaVolver.value = []
  elegido.value = null
  detalle.value = null
  capaParcela?.remove()
}

function cerrarPanel () {
  elegido.value = null
  detalle.value = null
  listaGrupo.value = null
  listaVolver.value = []
  completa.value = false
  capaParcela?.remove()
  capaParcela = null
}

let detallePedido = 0
async function abrirLote (l, { desdeLista = false } = {}) {
  listaVolver.value = desdeLista ? lista.value : []
  listaGrupo.value = null
  elegido.value = l
  detalle.value = null
  completa.value = false
  const c = coordenadas(l)
  if (c && mapa) mapa.flyTo(c, Math.max(mapa.getZoom(), 12), { duration: 0.6 })

  // La página pública del lote trae su recorrido y el borde exacto de la parcela
  const este = ++detallePedido
  cargandoDetalle.value = true
  try {
    const { data } = await api.get(`/trazabilidad/${encodeURIComponent(l.codigo)}`)
    if (este !== detallePedido) return
    detalle.value = data
    dibujarParcela()
  } catch {
    // sin el detalle se ve igual lo del catálogo
  } finally {
    if (este === detallePedido) cargandoDetalle.value = false
  }
}

// El borde de la parcela (o un círculo de su tamaño, si no lo dibujaron)
const parcelaAproximada = ref(false)
function dibujarParcela () {
  capaParcela?.remove()
  capaParcela = null
  parcelaAproximada.value = false
  const p = detalle.value?.parcela
  if (!mapa || !p) return
  let punto = null
  const partes = String(p.ubicacion || '').split(',').map(x => parseFloat(x.trim()))
  if (partes.length === 2 && partes.every(Number.isFinite)) punto = partes
  if (bordeValido(p.poligono)) {
    capaParcela = areaParcela(p.poligono)
  } else if (punto) {
    const ha = Number(p.tamano_terreno)
    capaParcela = L.featureGroup()
    if (Number.isFinite(ha) && ha > 0) {
      areaAproximada(punto, Math.sqrt((ha * 10000) / Math.PI)).addTo(capaParcela)
      parcelaAproximada.value = true
    }
    L.marker(punto, { icon: iconoPin, interactive: false }).addTo(capaParcela)
  }
  if (!capaParcela) return
  capaParcela.addTo(mapa)
  mapa.fitBounds(capaParcela.getBounds().pad(0.6), { ...margenes(), maxZoom: 16 })
}

const hectareas = computed(() => {
  const ha = Number(detalle.value?.parcela?.tamano_terreno)
  return Number.isFinite(ha) && ha > 0 ? `${formatoHa(ha)} ha` : ''
})

// Su recorrido: cosecha, cada etapa y la verificación
const ICONOS_ETAPA = { despulpado: 'settings', fermentacion: 'science', lavado: 'water_drop', secado: 'wb_sunny', trillado: 'grain', tostado: 'local_fire_department', envasado: 'inventory', embalaje: 'inventory_2' }
const pasos = computed(() => {
  const d = detalle.value
  const l = elegido.value
  if (!l) return []
  const lista = [{ icono: 'agriculture', titulo: t.value.cosechado, fecha: fechaIdioma(d?.fecha || l.fecha_cosecha) }]
  for (const e of d?.etapas_procesamiento || []) {
    lista.push({ icono: ICONOS_ETAPA[e.etapa] || 'radio_button_checked', titulo: nombreEtapa(e.etapa, idioma.value), fecha: fechaIdioma(e.fecha) })
  }
  const verificado = d?.verificacion?.fecha_resolucion || l.verificado_el
  if (verificado) lista.push({ icono: 'verified', titulo: t.value.verificado, fecha: fechaIdioma(verificado) })
  for (const e of d?.envios || []) {
    lista.push({ icono: e.estado === 'entregado' ? 'check_circle' : 'local_shipping', titulo: t.value.ahoraEnvio[e.estado] || e.estado, fecha: [fechaIdioma(e.fecha), e.lugar].filter(Boolean).join(' · ') })
  }
  return lista
})

// Cómo va ahora el lote
const estadoAhora = computed(() => {
  const l = elegido.value
  const envio = [...(detalle.value?.envios || [])].pop()
  if (envio) {
    return {
      tipo: envio.estado === 'entregado' ? 'listo' : 'camino',
      icono: envio.estado === 'entregado' ? 'check_circle' : 'local_shipping',
      titulo: t.value.ahoraEnvio[envio.estado] || envio.estado,
      texto: t.value.ahoraEnvioTexto(envio.lugar)
    }
  }
  if (l?.disponible) {
    return { tipo: 'disponible', icono: 'storefront', titulo: t.value.ahoraDisponible, texto: t.value.ahoraDisponibleTexto(num(l.kg_disponibles, 0)) }
  }
  return { tipo: 'vendido', icono: 'sell', titulo: t.value.ahoraVendido, texto: t.value.ahoraVendidoTexto }
})

// Pedir el lote o una muestra
const dlgPedido = ref(false)
const tipoPedido = ref('compra')
function pedir (tipo) {
  tipoPedido.value = tipo
  dlgPedido.value = true
}

// ---------- Su café en camino: el camión o el barco, en vivo ----------
const seguimientos = ref({}) // codigo -> { estimacion, recorrido_gps }
const enCamino = computed(() => (comprador.compras || []).filter(c =>
  c.exportacion && !(c.envios || []).some(e => e.estado === 'entregado') && !seguimientos.value[c.codigo_trazabilidad]?.estimacion?.entregado
))

async function cargarEnvios () {
  if (!enCamino.value.length) return
  const datos = { ...seguimientos.value }
  await Promise.all(enCamino.value.map(async c => {
    try {
      const { data } = await api.get(`/trazabilidad/${encodeURIComponent(c.codigo_trazabilidad)}/seguimiento`)
      datos[c.codigo_trazabilidad] = data
    } catch { /* se queda con la última posición conocida */ }
  }))
  seguimientos.value = datos
  dibujarEnvios()
}

function dibujarEnvios () {
  if (!mapa) return
  capaEnvios?.remove()
  capaEnvios = L.featureGroup()
  for (const c of enCamino.value) {
    const s = seguimientos.value[c.codigo_trazabilidad]
    const desde = s?.estimacion?.desde
    if (!desde || !Number.isFinite(Number(desde.lat)) || !Number.isFinite(Number(desde.lng))) continue
    const ultimo = [...(c.envios || [])].reverse().find(e => e.medio)
    const medio = s.estimacion.tramos?.[0]?.medio || ultimo?.medio || (c.exportacion?.medio_transporte === 'maritimo' ? 'barco' : 'camion')
    const enVivo = desde.tipo === 'gps' && desde.hora && (Date.now() - new Date(desde.hora).getTime()) < 30 * 60000
    if ((s.recorrido_gps?.length || 0) >= 2) lineaGps(s.recorrido_gps).addTo(capaEnvios)
    const llega = s.estimacion.llegada_estimada ? t.value.caminoLlega(fechaIdioma(s.estimacion.llegada_estimada)) : ''
    const html = `<div class="popup-cafe">
      <div class="popup-cafe__nombre">${escapar(t.value.caminoTitulo(c.codigo_trazabilidad))}</div>
      <div>${escapar(medio === 'barco' ? t.value.barco : t.value.camion)}${desde.lugar ? ' · ' + escapar(desde.lugar) : ''}</div>
      ${llega ? `<div class="popup-cafe__calidad">${escapar(llega)}</div>` : ''}
      ${enVivo ? `<div class="popup-cafe__vivo">● ${escapar(t.value.caminoEnVivo)}</div>` : ''}
      <a class="popup-cafe__enlace" href="#/comprador/compras">${escapar(t.value.caminoVer)} →</a>
    </div>`
    L.marker([Number(desde.lat), Number(desde.lng)], { icon: iconoVehiculo(medio, { enVivo }), zIndexOffset: 1000 })
      .bindPopup(html)
      .addTo(capaEnvios)
  }
  capaEnvios.addTo(mapa)
}

function verEnvios () {
  cerrarPanel()
  if (!mapa || !capaEnvios?.getLayers().length) {
    $q.notify({ message: t.value.sinEnvios, color: 'brown-8' })
    return
  }
  mapa.fitBounds(capaEnvios.getBounds().pad(0.4), { ...margenes(), maxZoom: 9 })
  // Abre el globo del primero
  const primero = capaEnvios.getLayers().find(capa => capa instanceof L.Marker)
  primero?.openPopup()
}

// ---------- En vivo: se vuelve a preguntar cada tanto ----------
let relojCafe = null
let relojEnvios = null
const visible = () => !document.hidden

function alVolverALaPestana () {
  if (!visible()) return
  cargar({ silencioso: true })
  cargarEnvios()
}

// Apenas alguien guarda algo (un lote nuevo, una etapa del envío), sin esperar la vuelta de 45 segundos
alCambiarDatos(() => Promise.all([cargar({ silencioso: true }), cargarEnvios()]))

onMounted(async () => {
  cargarFiltros()
  cargar()
  comprador.cargarPedidos().catch(() => {})
  try {
    await comprador.cargarCompras()
    await cargarEnvios()
  } catch { /* sin compras: solo el café */ }

  relojCafe = setInterval(() => { if (visible()) cargar({ silencioso: true }) }, 45000)
  relojEnvios = setInterval(() => { if (visible()) cargarEnvios() }, 30000)
  document.addEventListener('visibilitychange', alVolverALaPestana)
})

onBeforeUnmount(() => {
  clearInterval(relojCafe)
  clearInterval(relojEnvios)
  clearTimeout(esperaBuscar)
  document.removeEventListener('visibilitychange', alVolverALaPestana)
  observador?.disconnect()
  mapa = null
})
</script>

<style scoped>
.mapa-pagina {
  position: relative;
  overflow: hidden;
}
/* En la computadora el panel tiene las esquinas redondeadas: el mapa también */
:global(.q-layout.con-panel-redondo .q-page-container > .q-page.mapa-pagina) {
  min-height: 0 !important;
}
.mapa-pagina__mapa {
  position: absolute;
  inset: 0;
  z-index: 0;
}
.mapa-pagina__mapa :deep(.mapa-cafe) {
  display: block;
  height: 100%;
}
.mapa-pagina__mapa :deep(.mapa-ubicacion) {
  border: 0;
  border-radius: 0;
}
/* El + / − del zoom va abajo a la derecha, sobre "mi ubicación": arriba a la
   izquierda lo tapaban el buscador y el panel */
.mapa-pagina__mapa :deep(.leaflet-top.leaflet-left) {
  top: auto;
  left: auto;
  right: 12px;
  bottom: 84px;
}
.mapa-pagina__mapa :deep(.leaflet-top.leaflet-left .leaflet-control) {
  margin: 0;
}

/* ---------- Buscador ---------- */
.barra-busqueda {
  position: absolute;
  z-index: 700;
  display: flex;
  align-items: center;
  height: 50px;
  padding: 0 6px 0 14px;
  border: 1px solid rgb(224 168 74 / 0.35);
  border-radius: 999px;
  background: rgb(30 22 16 / 0.9);
  backdrop-filter: blur(12px);
  box-shadow: 0 10px 28px -12px rgb(0 0 0 / 0.6);
}
.barra-busqueda:focus-within {
  border-color: #e0a84a;
}
.barra-busqueda__icono {
  color: #e0a84a;
  margin-right: 8px;
}
.barra-busqueda__input {
  flex: 1;
  min-width: 0;
  height: 100%;
  border: 0;
  outline: 0;
  background: transparent;
  color: #fff6e8;
  font: inherit;
  font-size: 0.95rem;
}
.barra-busqueda__input::placeholder {
  color: #b9a58a;
}
.barra-busqueda__input::-webkit-search-cancel-button {
  display: none;
}
.barra-busqueda__limpiar {
  display: grid;
  place-items: center;
  width: 38px;
  height: 38px;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: #c9b79a;
  cursor: pointer;
}
.barra-busqueda__limpiar:hover {
  color: #fff;
  background: rgb(255 255 255 / 0.08);
}

/* ---------- Filtros ---------- */
.filtros {
  position: absolute;
  z-index: 500;
  pointer-events: none;
}
.filtros__chips {
  display: flex;
  gap: 8px;
  overflow-x: auto;
  padding: 2px;
  scrollbar-width: none;
  pointer-events: auto;
}
.filtros__chips::-webkit-scrollbar {
  display: none;
}
.chip {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 6px;
  height: 38px;
  padding: 0 14px;
  border: 1px solid rgb(224 168 74 / 0.3);
  border-radius: 999px;
  background: rgb(30 22 16 / 0.86);
  backdrop-filter: blur(12px);
  color: #f0e2c8;
  font: inherit;
  font-size: 0.86rem;
  font-weight: 600;
  white-space: nowrap;
  cursor: pointer;
  transition: background-color 150ms ease, color 150ms ease, border-color 150ms ease, transform 150ms ease;
}
.chip:hover {
  border-color: #e0a84a;
}
.chip:active {
  transform: scale(0.97);
}
.chip:focus-visible {
  outline: 2px solid #e0a84a;
  outline-offset: 2px;
}
.chip--activo {
  background: #e0a84a;
  border-color: #e0a84a;
  color: #2a1f18;
}
.chip__cuenta {
  min-width: 22px;
  padding: 1px 7px;
  border-radius: 999px;
  background: rgb(255 255 255 / 0.14);
  font-size: 0.75rem;
  text-align: center;
}
.chip--activo .chip__cuenta {
  background: rgb(42 31 24 / 0.18);
}
.chip--camino {
  border-color: rgb(30 136 229 / 0.6);
  color: #bbdefb;
}
.chip--camino .chip__cuenta {
  background: #1e88e5;
  color: #fff;
}

/* ---------- Avisos ---------- */
.aviso-mapa {
  position: absolute;
  z-index: 550;
  left: 50%;
  transform: translateX(-50%);
  display: flex;
  align-items: center;
  gap: 10px;
  max-width: min(560px, calc(100% - 24px));
  padding: 10px 16px;
  border: 1px solid rgb(224 168 74 / 0.35);
  border-radius: 16px;
  background: rgb(30 22 16 / 0.92);
  backdrop-filter: blur(12px);
  color: #f0e2c8;
  font-size: 0.9rem;
  box-shadow: 0 10px 28px -12px rgb(0 0 0 / 0.6);
}
.aviso-mapa .q-icon {
  flex: none;
  color: #e0a84a;
}
.aviso-mapa__boton {
  flex: none;
  padding: 6px 12px;
  border: 0;
  border-radius: 999px;
  background: #e0a84a;
  color: #2a1f18;
  font: inherit;
  font-weight: 700;
  font-size: 0.82rem;
  cursor: pointer;
}
.aviso-enter-active,
.aviso-leave-active {
  transition: opacity 200ms ease, transform 200ms ease;
}
.aviso-enter-from,
.aviso-leave-to {
  opacity: 0;
  transform: translate(-50%, -8px);
}

/* ---------- En vivo ---------- */
.en-vivo {
  position: absolute;
  z-index: 450;
  left: 12px;
  bottom: 30px;
  display: inline-flex;
  align-items: center;
  gap: 8px;
  padding: 6px 12px;
  border-radius: 999px;
  background: rgb(30 22 16 / 0.85);
  backdrop-filter: blur(10px);
  color: #e8dcc6;
  font-size: 0.78rem;
  font-weight: 600;
}
.en-vivo--oculto {
  display: none;
}
/* El aviso del GPS ("Ubicación aproximada…") sale en la misma esquina: sube encima de "En vivo" */
.mapa-pagina__mapa :deep(.aviso-gps) {
  bottom: 70px;
}
.en-vivo__punto {
  position: relative;
  width: 9px;
  height: 9px;
  border-radius: 50%;
  background: #66bb6a;
}
.en-vivo__punto::after {
  content: '';
  position: absolute;
  inset: -4px;
  border-radius: 50%;
  border: 2px solid #66bb6a;
  animation: latido 2s ease-out infinite;
}
@keyframes latido {
  from { opacity: 0.9; transform: scale(0.6); }
  to { opacity: 0; transform: scale(1.6); }
}

/* ---------- Panel / hoja ---------- */
.hoja {
  position: absolute;
  z-index: 600;
  display: flex;
  flex-direction: column;
  box-shadow: 0 18px 40px -18px rgb(0 0 0 / 0.6);
  animation: hojaEntra 260ms cubic-bezier(0.2, 0.8, 0.2, 1);
}
@keyframes hojaEntra {
  from { opacity: 0; transform: translateY(10px); }
}
.hoja__cuerpo {
  display: flex;
  flex-direction: column;
  gap: 12px;
  min-height: 0;
  overflow-y: auto;
  overscroll-behavior: contain;
  padding: 10px 16px 16px;
}
.hoja__arriba {
  display: flex;
  align-items: center;
  gap: 4px;
  margin: 0 -6px -4px;
}
.hoja__asa {
  display: grid;
  place-items: center;
  flex: none;
  height: 22px;
  padding: 0;
  border: 0;
  background: none;
  cursor: pointer;
}
.hoja__asa span {
  width: 42px;
  height: 4px;
  border-radius: 999px;
  background: rgb(120 100 80 / 0.5);
}

/* Ficha del lote */
.ficha__portada {
  position: relative;
  display: flex;
  align-items: flex-end;
  justify-content: space-between;
  gap: 10px;
  min-height: 118px;
  padding: 14px 16px;
  border-radius: 16px;
  color: #fff6e8;
  background: linear-gradient(135deg, #2b1d14 0%, #4a3324 55%, #6d4c33 100%);
  overflow: hidden;
}
.ficha__portada--lavado { background: linear-gradient(135deg, #1f2a1f 0%, #3b4a2e 50%, #6b5a33 100%); }
.ficha__portada--natural { background: linear-gradient(135deg, #3a1414 0%, #6e2522 50%, #a2452f 100%); }
.ficha__portada--honey { background: linear-gradient(135deg, #3d2a0c 0%, #7a5414 50%, #b8862a 100%); }
.ficha__portada::after {
  content: '';
  position: absolute;
  inset: 0;
  background: radial-gradient(circle at 85% 10%, rgb(255 220 150 / 0.22), transparent 55%);
  pointer-events: none;
}
.ficha__nombre {
  position: relative;
  z-index: 1;
  min-width: 0;
}
.ficha__variedad {
  font-size: 1.35rem;
  font-weight: 700;
  line-height: 1.2;
}
.ficha__lugar {
  display: flex;
  align-items: center;
  gap: 3px;
  margin-top: 2px;
  font-size: 0.85rem;
  color: #f0e2c8;
}
.ficha__etiquetas {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin-top: 10px;
}
.estado {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 600;
}
.estado--si { background: rgb(76 175 80 / 0.9); color: #fff; }
.estado--no { background: rgb(158 158 158 / 0.85); color: #fff; }
.proceso {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 0.75rem;
  background: rgb(255 246 232 / 0.16);
  border: 1px solid rgb(255 246 232 / 0.3);
}
.ejemplo {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 0.75rem;
  font-weight: 700;
  background: #fff6e8;
  color: #5a3a12;
}
.ficha__enlace {
  color: inherit;
  text-underline-offset: 3px;
}
.calidad {
  position: relative;
  z-index: 1;
  flex: none;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  width: 70px;
  height: 70px;
  border-radius: 50%;
  background: radial-gradient(circle at 35% 30%, #f7d77a, #d4a62f 55%, #8a6a1c);
  color: #1a1108;
  box-shadow: 0 6px 18px rgb(0 0 0 / 0.35), inset 0 0 0 3px rgb(255 246 232 / 0.45);
  line-height: 1;
}
.calidad__numero { font-size: 1.35rem; font-weight: 800; }
.calidad__texto { font-size: 0.6rem; text-transform: uppercase; letter-spacing: 0.6px; margin-top: 3px; }

.ficha__nivel {
  display: flex;
  align-items: center;
  gap: 4px;
  font-weight: 600;
}

.ahora {
  display: flex;
  align-items: flex-start;
  gap: 10px;
  padding: 10px 12px;
  border-radius: 12px;
  border: 1px solid rgb(184 132 42 / 0.35);
  background: rgb(212 166 47 / 0.1);
  color: #5d4037;
}
.ahora__titulo { font-weight: 700; }
.ahora__texto { font-size: 0.85rem; opacity: 0.85; }
.ahora--disponible { border-color: rgb(67 160 71 / 0.45); background: rgb(67 160 71 / 0.1); color: #2e7d32; }
.ahora--camino { border-color: rgb(30 136 229 / 0.45); background: rgb(30 136 229 / 0.1); color: #1565c0; }
.ahora--vendido { border-color: rgb(158 158 158 / 0.5); background: rgb(158 158 158 / 0.1); color: #616161; }
html[data-tema="oscuro"] .ahora { color: #f0e2c8; }
html[data-tema="oscuro"] .ahora--disponible { color: #a5d6a7; }
html[data-tema="oscuro"] .ahora--camino { color: #90caf9; }
html[data-tema="oscuro"] .ahora--vendido { color: #cfcfcf; }

.ficha__datos {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  font-size: 0.87rem;
}
.ficha__datos span,
.ficha__productor {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.ficha__productor { font-size: 0.87rem; }
.ficha__notas {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
}
.nota {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: 0.8rem;
  background: rgb(212 166 47 / 0.14);
  border: 1px solid rgb(212 166 47 / 0.4);
  color: #6d4c1f;
}
html[data-tema="oscuro"] .nota { color: #f3dfa0; }
.ficha__frase { font-style: italic; font-size: 0.88rem; }
.ficha__sellos { margin-left: -4px; }

/* Su recorrido */
.recorrido__titulo {
  font-weight: 700;
  margin-bottom: 6px;
}
.recorrido__lista {
  margin: 0;
  padding: 0;
  list-style: none;
}
.paso {
  position: relative;
  display: flex;
  gap: 10px;
  padding-bottom: 10px;
}
.paso::before {
  content: '';
  position: absolute;
  left: 11px;
  top: 24px;
  bottom: 0;
  width: 2px;
  background: rgb(184 132 42 / 0.4);
}
.paso--ultimo::before { display: none; }
.paso__punto {
  flex: none;
  display: grid;
  place-items: center;
  width: 24px;
  height: 24px;
  border-radius: 50%;
  background: #e0a84a;
  color: #2a1f18;
}
.paso--ultimo .paso__punto {
  box-shadow: 0 0 0 4px rgb(224 168 74 / 0.3);
}
.paso__texto {
  display: flex;
  flex-direction: column;
  font-size: 0.88rem;
  line-height: 1.3;
}
.paso__texto small { opacity: 0.7; }

.ficha__botones {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}
.ficha__botones > :first-child {
  grid-column: 1 / -1;
}

/* Lista */
.fila {
  display: flex;
  align-items: center;
  gap: 12px;
  width: 100%;
  padding: 10px 8px;
  border: 0;
  border-bottom: 1px solid rgb(184 132 42 / 0.25);
  background: transparent;
  color: inherit;
  font: inherit;
  text-align: left;
  cursor: pointer;
  border-radius: 10px;
}
.fila:hover { background: rgb(212 166 47 / 0.1); }
.fila__calidad {
  flex: none;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border-radius: 50%;
  border: 2px solid #2a1f18;
  background: var(--pin, #e0a84a);
  color: #1a1108;
  font-weight: 800;
  font-size: 0.85rem;
}
.fila__texto {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.fila__texto b { color: #4e342e; }
html[data-tema="oscuro"] .fila__texto b { color: #f0e2c8; }
.fila__texto small { opacity: 0.75; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.fila__vendido {
  flex: none;
  padding: 2px 8px;
  border-radius: 999px;
  background: rgb(158 158 158 / 0.2);
  font-size: 0.72rem;
}

/* ---------- Posiciones: computadora ---------- */
@media (min-width: 1024px) {
  .barra-busqueda { top: 16px; left: 16px; width: 380px; }
  .filtros { top: 22px; left: 412px; right: 16px; }
  /* el tipo de mapa baja, para dejar la fila de filtros libre */
  .mapa-pagina__mapa :deep(.capas) { top: 70px; }
  /* debajo del tipo de mapa: en las laptops se le encimaba y no dejaba tocarlo */
  .aviso-mapa { top: 124px; }
  .hoja {
    top: 80px;
    left: 16px;
    width: 380px;
    max-height: calc(100% - 96px);
    border-radius: 20px;
    overflow: hidden;
  }
}

/* ---------- Posiciones: celular y tablet ---------- */
@media (max-width: 1023px) {
  .barra-busqueda { top: 12px; left: 12px; right: 12px; }
  .filtros { top: 70px; left: 12px; right: 12px; }
  /* el aviso del GPS no llega hasta los botones + y − del zoom */
  .mapa-pagina__mapa :deep(.aviso-gps) { right: 60px; }
  .mapa-pagina__mapa :deep(.capas) { top: 120px; }
  .aviso-mapa { top: 168px; }
  /* abajo, lo que sube la curva de la barra del celular */
  .hoja__cuerpo {
    padding-bottom: 36px;
  }
  .hoja {
    left: 0;
    right: 0;
    bottom: 0;
    max-height: 58%;
    border-radius: 24px 24px 0 0;
    transition: max-height 300ms cubic-bezier(0.2, 0.8, 0.2, 1);
  }
  .hoja--completa {
    z-index: 800;
    max-height: calc(100% - 8px);
    height: calc(100% - 8px);
  }
}

@media (prefers-reduced-motion: reduce) {
  .hoja { animation: none; transition: none; }
  .en-vivo__punto::after { animation: none; }
  .chip { transition: none; }
}
</style>

<!-- Los pines y los globos los crea Leaflet fuera del componente: sin "scoped" -->
<style>
.pin-lote__contenedor {
  width: 100%;
  height: 100%;
}
.pin-lote {
  position: relative;
  display: grid;
  place-items: center;
  width: 42px;
  height: 42px;
  border: 3px solid #2a1f18;
  border-radius: 50% 50% 50% 0;
  background: var(--pin, #e0a84a);
  box-shadow: 0 0 0 2px rgb(255 246 232 / 0.55), 0 6px 14px rgb(0 0 0 / 0.4);
  transform: rotate(-45deg);
  transition: transform 160ms ease;
  cursor: pointer;
}
.pin-lote b {
  transform: rotate(45deg);
  font: 800 12px/1 'Poppins', sans-serif;
  color: #1a1108;
}
.pin-lote:hover,
.pin-lote--elegido {
  transform: rotate(-45deg) scale(1.15);
}
.pin-lote--elegido {
  box-shadow: 0 0 0 4px #e0a84a, 0 8px 18px rgb(0 0 0 / 0.45);
}
.pin-lote--vendido {
  opacity: 0.8;
}
.pin-lote__cuenta {
  position: absolute;
  top: -8px;
  right: -8px;
  display: grid;
  place-items: center;
  min-width: 20px;
  height: 20px;
  padding: 0 5px;
  border-radius: 999px;
  background: #2a1f18;
  color: #e0a84a;
  font: 700 11px/1 'Poppins', sans-serif;
  font-style: normal;
  transform: rotate(45deg);
}
/* Café nuevo: late un rato para que se note */
.pin-lote--nuevo::after {
  content: '';
  position: absolute;
  inset: -8px;
  border: 3px solid #e0a84a;
  border-radius: 50% 50% 50% 0;
  animation: pinNuevo 1.6s ease-out infinite;
}
@keyframes pinNuevo {
  from { opacity: 0.9; transform: scale(0.85); }
  to { opacity: 0; transform: scale(1.45); }
}
@media (prefers-reduced-motion: reduce) {
  .pin-lote { transition: none; }
  .pin-lote--nuevo::after { animation: none; }
}
.popup-cafe {
  font-family: 'Poppins', sans-serif;
  font-size: 0.85rem;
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
.popup-cafe__vivo {
  margin-top: 2px;
  color: #43a047;
  font-weight: 600;
}
.popup-cafe__enlace {
  display: inline-block;
  margin-top: 6px;
  font-weight: 600;
  color: #6d4c41;
}
</style>
