<template>
  <q-page class="q-pa-md pagina-tema">
    <!-- ---------- Un productor ---------- -->
    <template v-if="elegido">
      <q-btn flat dense no-caps color="brown-8" icon="arrow_back" :label="t.volver" class="q-mb-sm" to="/comprador/productores" />

      <section class="ficha caja-tema">
        <div class="row items-center no-wrap q-gutter-x-md">
          <q-avatar size="64px" color="brown-8" text-color="white" class="text-weight-bold">{{ iniciales(elegido) }}</q-avatar>
          <div class="col">
            <h1 class="ficha__nombre text-brown-9">{{ elegido.nombre }}</h1>
            <div class="text-body2 text-grey-8"><q-icon name="place" size="16px" /> {{ zonas(elegido) || 'Bolivia' }}</div>
          </div>
        </div>

        <dl class="numeros">
          <div v-for="n in numeros(elegido)" :key="n.nombre" class="numeros__uno">
            <dt class="text-grey-8">{{ n.nombre }}</dt>
            <dd class="text-brown-9">{{ n.valor }}</dd>
          </div>
        </dl>

        <div v-if="elegido.certificaciones.length" class="q-mt-sm">
          <q-chip v-for="c in elegido.certificaciones" :key="c.tipo" dense outline color="green-8" icon="workspace_premium">{{ nombreCertificacion(c, idioma) }}</q-chip>
        </div>

        <div class="text-subtitle2 text-brown-9 q-mt-md">{{ t.parcelas }}</div>
        <ul class="parcelas">
          <li v-for="(p, i) in elegido.parcelas" :key="i">
            <q-icon name="terrain" size="18px" color="brown-6" />
            <span>
              <b class="text-brown-9">{{ lugarParcela(p) || 'Bolivia' }}</b>
              <span class="text-grey-8 q-ml-xs">{{ detalleParcela(p) }}</span>
            </span>
          </li>
        </ul>

        <div class="row q-gutter-sm q-mt-sm">
          <q-btn outline no-caps color="brown-8" icon="map" :label="t.verMapa" :to="{ path: '/comprador/mapa', query: { buscar: elegido.nombre } }" />
        </div>
        <div class="text-caption text-grey-8 q-mt-md"><q-icon name="info" size="15px" /> {{ t.contacto }}</div>
      </section>

      <h2 class="titulo-lotes text-brown-9">{{ t.susLotes(elegido.lotes.length) }}</h2>
      <div class="grilla">
        <TarjetaCafe v-for="(l, i) in elegido.lotes" :key="l.codigo" :lote="l" :indice="i" :ver-productor="false" @pedir="pedir" />
      </div>
    </template>

    <!-- ---------- Todos ---------- -->
    <template v-else>
      <div class="text-h5 text-brown-9 text-weight-bold">{{ t.titulo }}</div>
      <div class="text-body2 text-grey-7 q-mb-md">{{ t.ayuda }}</div>

      <div v-if="comprador.cargandoProductores && !comprador.productores.length" class="row justify-center q-pa-xl">
        <q-spinner-dots size="40px" color="brown-7" />
      </div>
      <div v-else-if="error && !comprador.productores.length" class="caja-tema rounded-borders q-pa-lg text-center">
        <q-icon name="cloud_off" size="36px" color="brown-6" />
        <div class="text-body2 text-grey-8 q-mt-sm">{{ t.errorRed }}</div>
        <q-btn flat no-caps color="brown-8" :label="t.reintentar" class="q-mt-sm" @click="cargar" />
      </div>
      <div v-else-if="!comprador.productores.length" class="caja-tema rounded-borders q-pa-lg text-center">
        <q-icon name="agriculture" size="40px" color="brown-6" />
        <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.vacioTitulo }}</div>
        <div class="text-body2 text-grey-7">{{ t.vacioTexto }}</div>
      </div>

      <template v-else>
        <q-input v-model="buscar" outlined clearable :placeholder="t.buscar" :aria-label="t.buscarAria" class="buscador q-mb-md">
          <template #prepend><q-icon name="search" /></template>
        </q-input>
        <div v-if="!lista.length" class="caja-tema rounded-borders q-pa-lg text-center text-body2 text-grey-8">{{ t.sinResultados }}</div>
        <div class="grilla">
          <router-link v-for="p in lista" :key="p.id" :to="`/comprador/productores?ver=${p.id}`" class="productor caja-tema">
            <div class="row items-center no-wrap q-gutter-x-md">
              <q-avatar size="48px" color="brown-8" text-color="white" class="text-weight-bold">{{ iniciales(p) }}</q-avatar>
              <div class="col">
                <div class="productor__nombre text-brown-9">{{ p.nombre }}</div>
                <div class="text-caption text-grey-8"><q-icon name="place" size="14px" /> {{ zonas(p) || 'Bolivia' }}</div>
              </div>
              <q-icon name="chevron_right" size="22px" color="brown-6" />
            </div>
            <div class="productor__datos text-grey-8">
              <span v-if="p.mejor_puntaje !== null"><q-icon name="star" size="16px" color="amber-8" /> {{ t.hasta(num(p.mejor_puntaje, 2)) }}</span>
              <span v-if="altura(p)"><q-icon name="terrain" size="16px" /> {{ altura(p) }}</span>
              <span><q-icon name="inventory_2" size="16px" /> {{ p.disponibles ? t.lotes(p.disponibles) : t.sinCafe }}</span>
            </div>
            <div class="text-caption text-grey-8">{{ variedades(p) }}</div>
            <div v-if="p.certificaciones.length">
              <q-chip v-for="c in p.certificaciones" :key="c.tipo" dense outline color="green-8" icon="workspace_premium">{{ nombreCertificacion(c, idioma) }}</q-chip>
            </div>
          </router-link>
        </div>
      </template>
    </template>

    <DialogoPedido v-model="dlgPedido" :lote="loteElegido" />
  </q-page>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute } from 'vue-router'
import TarjetaCafe from '@/components/TarjetaCafe.vue'
import DialogoPedido from '@/components/DialogoPedido.vue'
import { useCompradorStore } from '@/stores/comprador'
import { formatoNumero, nombreCertificacion, lugarParcela } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos } from '@/utils/idioma'
import { alCambiarDatos } from '@/utils/enVivo'

const route = useRoute()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Productores',
    ayuda: 'Quién cultiva el café: su zona, sus parcelas, sus certificaciones y todos sus lotes verificados.',
    buscar: 'Buscar: nombre, municipio, variedad…',
    buscarAria: 'Buscar productor',
    sinResultados: 'No hay productores con esa búsqueda.',
    vacioTitulo: 'Todavía no hay productores con café verificado',
    vacioTexto: 'Cuando el verificador apruebe un lote, quien lo cultivó aparece aquí.',
    errorRed: 'No se pudieron cargar los productores. Revisa tu conexión.',
    reintentar: 'Reintentar',
    volver: 'Todos los productores',
    hasta: p => `hasta ${p} puntos`,
    lotes: n => n === 1 ? '1 lote disponible' : `${n} lotes disponibles`,
    sinCafe: 'Sin café disponible ahora',
    disponibles: 'Lotes disponibles',
    kilos: 'Kilos disponibles',
    puntaje: 'Mejor puntaje',
    altura: 'Altura',
    msnm: 'msnm',
    ha: 'ha',
    parcelas: 'Sus parcelas de café',
    sinDeforestacion: 'sin deforestación',
    verMapa: 'Ver en el mapa',
    contacto: 'Para hablar con este productor, pide uno de sus cafés: la cooperativa te contesta por aquí. Sus datos personales no se muestran.',
    susLotes: n => n === 1 ? 'Su café' : `Sus ${n} cafés`
  },
  en: {
    titulo: 'Producers',
    ayuda: 'Who grows the coffee: their area, farms, certifications and all their verified lots.',
    buscar: 'Search: name, town, variety…',
    buscarAria: 'Search producer',
    sinResultados: 'No producers match that search.',
    vacioTitulo: 'No producers with verified coffee yet',
    vacioTexto: 'When the verifier approves a lot, whoever grew it shows up here.',
    errorRed: 'The producers could not be loaded. Check your connection.',
    reintentar: 'Try again',
    volver: 'All producers',
    hasta: p => `up to ${p} points`,
    lotes: n => n === 1 ? '1 lot available' : `${n} lots available`,
    sinCafe: 'No coffee available now',
    disponibles: 'Lots available',
    kilos: 'Kilos available',
    puntaje: 'Best score',
    altura: 'Altitude',
    msnm: 'masl',
    ha: 'ha',
    parcelas: 'Their coffee farms',
    sinDeforestacion: 'deforestation-free',
    verMapa: 'See on the map',
    contacto: 'To talk to this producer, request one of their coffees: the cooperative replies here. Their personal details are not shown.',
    susLotes: n => n === 1 ? 'Their coffee' : `Their ${n} coffees`
  }
})

const num = (n, d = 0) => formatoNumero(n, d, localeIdioma.value)
const unicos = lista => [...new Set(lista.filter(Boolean))]

// "Ejemplo: Productor de Caranavi" -> PC; "Juana Quispe" -> JQ
function iniciales (p) {
  const palabras = p.nombre.replace(/^Ejemplo:\s*/, '').split(/\s+/).filter(x => /^\p{Lu}/u.test(x))
  return (palabras.length > 1 ? palabras[0][0] + palabras.at(-1)[0] : p.nombre.slice(0, 2)).toUpperCase()
}
const zonas = p => unicos([...p.parcelas.map(x => x.municipio || x.comunidad), ...p.parcelas.map(x => x.departamento)]).join(', ')
const variedades = p => unicos(p.lotes.map(l => l.variedad)).join(', ')

// "1.450 msnm", o "1.450 a 1.700 msnm" si sus parcelas están a distinta altura
function altura (p) {
  const a = p.parcelas.map(x => x.altitud_msnm).filter(Boolean)
  if (!a.length) return ''
  const [min, max] = [Math.min(...a), Math.max(...a)]
  return `${num(min)}${max > min ? `–${num(max)}` : ''} ${t.value.msnm}`
}
function numeros (p) {
  return [
    { nombre: t.value.disponibles, valor: num(p.disponibles) },
    { nombre: t.value.kilos, valor: `${num(p.kg_disponibles)} kg` },
    p.mejor_puntaje !== null && { nombre: t.value.puntaje, valor: num(p.mejor_puntaje, 2) },
    altura(p) && { nombre: t.value.altura, valor: altura(p) }
  ].filter(Boolean)
}
function detalleParcela (p) {
  return [
    p.altitud_msnm && `${num(p.altitud_msnm)} ${t.value.msnm}`,
    p.hectareas && `${num(p.hectareas, 2)} ${t.value.ha}`,
    p.sin_deforestacion && t.value.sinDeforestacion
  ].filter(Boolean).map(x => `· ${x}`).join(' ')
}

// Buscar sin fijarse en mayúsculas ni tildes
const buscar = ref('')
const plano = s => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase()
const lista = computed(() => {
  const q = plano(buscar.value).trim()
  if (!q) return comprador.productores
  return comprador.productores.filter(p => plano([
    p.nombre, variedades(p), ...p.parcelas.flatMap(x => [x.comunidad, x.municipio, x.provincia, x.departamento])
  ].join(' ')).includes(q))
})

// Se abre con ?ver=ID: así funciona "atrás" y se puede entrar desde una tarjeta
const elegido = computed(() => (route.query.ver ? comprador.productores.find(p => String(p.id) === String(route.query.ver)) : null))

const dlgPedido = ref(false)
const loteElegido = ref(null)
function pedir (l) {
  loteElegido.value = l
  dlgPedido.value = true
}

const error = ref(false)
async function cargar () {
  error.value = false
  try {
    await comprador.cargarProductores()
  } catch {
    error.value = true
  }
}
alCambiarDatos(() => comprador.cargarProductores())
onMounted(cargar)
</script>

<style scoped>
.buscador {
  max-width: 520px;
}
.grilla {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(290px, 1fr));
  gap: 16px;
}
.productor {
  display: flex;
  flex-direction: column;
  gap: 10px;
  padding: 16px;
  border: 1px solid;
  border-radius: 18px;
  color: inherit;
  text-decoration: none;
  transition: transform .2s ease, box-shadow .2s ease;
}
.productor:hover {
  transform: translateY(-3px);
  box-shadow: 0 12px 26px rgb(74 58 42 / 0.2);
}
.productor:focus-visible {
  outline: 3px solid #d4a62f;
  outline-offset: 2px;
}
.productor__nombre {
  overflow-wrap: anywhere;
  font-size: 1.05rem;
  font-weight: 700;
  line-height: 1.25;
}
.productor__datos {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 14px;
  font-size: .87rem;
}
.productor__datos span {
  display: inline-flex;
  align-items: center;
  gap: 3px;
}

.ficha {
  padding: 18px;
  border: 1px solid;
  border-radius: 18px;
}
.ficha__nombre {
  margin: 0;
  font-size: 1.4rem;
  font-weight: 700;
  line-height: 1.2;
}
.numeros {
  display: flex;
  flex-wrap: wrap;
  gap: 12px 32px;
  margin: 16px 0 0;
}
.numeros dt {
  font-size: .8rem;
}
.numeros dd {
  margin: 0;
  font-size: 1.2rem;
  font-weight: 700;
}
.parcelas {
  margin: 6px 0 0;
  padding: 0;
  list-style: none;
}
.parcelas li {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding: 4px 0;
}
.titulo-lotes {
  margin: 22px 0 12px;
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.3;
}
@media (prefers-reduced-motion: reduce) {
  .productor { transition: none; }
  .productor:hover { transform: none; }
}
</style>
