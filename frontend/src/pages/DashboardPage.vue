<template>
  <q-page class="q-pa-md dashboard-page pagina-tema">
    <template v-if="auth.rol === 'productor'">
      <div class="saludo q-mb-md">
        <div class="text-h5 text-brown-9">Hola, {{ primerNombre }} 👋</div>
        <div class="text-caption text-grey-7">{{ fechaHoy }} · aquí tu resumen de hoy</div>
      </div>

      <q-banner v-if="perfilIncompleto" class="bg-amber-1 text-brown-9 q-mb-md" rounded>
        <template v-slot:avatar><q-icon name="badge" color="amber-8" /></template>
        Te falta completar tus datos personales (CI, teléfono, dirección). La trazabilidad de tus lotes los necesita.
        <template v-slot:action>
          <q-btn unelevated color="orange-9" label="Completar" @click="router.push('/productor/parcelas')" />
        </template>
      </q-banner>

      <div v-if="!cargando && produccion.parcelas.length === 0" class="empty-state q-mb-md">
        <q-icon name="eco" size="40px" color="brown-6" />
        <div class="text-subtitle1 text-brown-8 q-mt-sm">Todavía no tienes parcelas registradas</div>
        <div class="text-caption text-grey-7 q-mb-md">Registra tu primera parcela para empezar a llevar el control de tu producción.</div>
        <q-btn unelevated color="brown-8" icon="add" label="Registrar mi primera parcela" @click="router.push('/productor/parcelas')" />
      </div>

      <template v-else>
        <div class="row q-col-gutter-md q-mb-md items-stretch">
          <div class="col-6 col-sm-3">
            <q-card flat bordered class="stat-card full-height">
              <q-card-section>
                <div class="stat-icono"><q-icon name="map" color="white" size="20px" /></div>
                <div class="stat-numero">{{ produccion.parcelas.length }}</div>
                <div class="stat-label">Parcelas</div>
              </q-card-section>
            </q-card>
          </div>
          <div class="col-6 col-sm-3">
            <q-card flat bordered class="stat-card full-height">
              <q-card-section>
                <div class="stat-icono"><q-icon name="agriculture" color="white" size="20px" /></div>
                <div class="stat-numero">{{ produccion.cosechas.length }}</div>
                <div class="stat-label">Cosechas registradas</div>
              </q-card-section>
            </q-card>
          </div>
          <div class="col-6 col-sm-3">
            <q-card flat bordered class="stat-card full-height">
              <q-card-section>
                <div class="stat-icono"><q-icon name="scale" color="white" size="20px" /></div>
                <div class="stat-numero">{{ totalKg }}</div>
                <div class="stat-label">Kg cosechados</div>
              </q-card-section>
            </q-card>
          </div>
          <div class="col-6 col-sm-3">
            <q-card flat bordered class="stat-card full-height">
              <q-card-section>
                <div class="stat-icono"><q-icon name="event" color="white" size="20px" /></div>
                <div class="stat-numero stat-numero--fecha">{{ ultimaCosechaFecha }}</div>
                <div class="stat-label">Última cosecha</div>
              </q-card-section>
            </q-card>
          </div>
        </div>

        <div class="row q-col-gutter-sm q-mb-md">
          <div class="col-12 col-sm-6">
            <q-btn unelevated color="brown-8" icon="add" label="Nueva parcela" class="full-width" @click="router.push('/productor/parcelas')" />
          </div>
          <div class="col-12 col-sm-6">
            <q-btn unelevated color="brown-6" icon="add" label="Registrar cosecha" class="full-width" @click="router.push('/productor/produccion')" />
          </div>
        </div>

        <div v-if="parcelasSinCosechas.length" class="text-subtitle2 text-brown-8 q-mb-sm">Qué está pasando</div>
        <q-list v-if="parcelasSinCosechas.length" bordered separator class="rounded-borders lista-avisos">
          <q-item v-for="p in parcelasSinCosechas" :key="p.id" clickable @click="router.push({ path: '/productor/produccion', query: { parcela: p.id } })">
            <q-item-section avatar><q-icon name="info" color="amber-8" /></q-item-section>
            <q-item-section>
              <q-item-label>{{ p.nombre_parcela }} todavía no tiene cosechas registradas</q-item-label>
              <q-item-label caption>Toca para registrar la primera</q-item-label>
            </q-item-section>
            <q-item-section side><q-icon name="chevron_right" /></q-item-section>
          </q-item>
        </q-list>

        <!-- Compradores interesados en su café (sin nombres ni contactos) -->
        <div id="compradores" ref="seccionCompradores" class="q-mt-lg">
          <div class="text-subtitle2 text-brown-8 q-mb-xs">Compradores interesados en tu café</div>
          <div class="text-caption text-grey-7 q-mb-sm">
            Cuántos compradores pidieron tus lotes o una muestra, de qué países, y qué dijeron al recibirlo.
            La cooperativa es la que vende: aquí solo ves cómo le va a tu café.
          </div>

          <div v-if="cargandoInteres" class="row justify-center q-pa-md"><q-spinner-dots size="30px" color="brown-6" /></div>
          <div v-else-if="!interes.length" class="empty-state empty-state--chico">
            <q-icon name="storefront" size="30px" color="brown-6" />
            <div class="text-caption text-grey-8 q-mt-xs">
              Todavía ningún comprador pidió tus lotes. Cuando un lote tuyo esté verificado aparece en el catálogo
              y los compradores pueden pedirlo.
            </div>
          </div>
          <div v-else class="interes">
            <q-card v-for="l in interes" :key="l.id" flat bordered class="interes__lote">
              <q-card-section class="q-pa-sm">
                <div class="row items-center no-wrap q-gutter-x-sm">
                  <q-icon name="local_cafe" color="brown-7" size="22px" />
                  <div class="col">
                    <div class="text-body2 text-weight-medium text-brown-9">{{ l.variedad }} · {{ l.codigo }}</div>
                    <div class="text-caption text-grey-7">{{ l.parcela }}</div>
                  </div>
                </div>
                <div class="row q-gutter-xs q-mt-xs">
                  <q-badge v-if="l.pedidos" color="amber-8">
                    <q-icon name="shopping_bag" size="12px" class="q-mr-xs" />{{ l.pedidos === 1 ? '1 pedido' : `${l.pedidos} pedidos` }}<template v-if="l.pedidos_abiertos"> ({{ l.pedidos_abiertos }} en curso)</template>
                  </q-badge>
                  <q-badge v-if="l.muestras" color="purple-6">
                    <q-icon name="science" size="12px" class="q-mr-xs" />{{ l.muestras === 1 ? '1 muestra' : `${l.muestras} muestras` }}
                  </q-badge>
                  <q-badge v-for="pais in l.paises" :key="pais" outline color="brown-7">{{ pais }}</q-badge>
                </div>
                <div v-if="l.puntajes_muestras?.length" class="text-caption text-grey-8 q-mt-xs">
                  <q-icon name="emoji_events" size="14px" color="amber-8" />
                  Puntaje que le dieron a la muestra: <b>{{ l.puntajes_muestras.map(n => formatoPuntaje(n)).join(', ') }}</b>
                </div>
                <div v-if="l.exportado" class="llegada q-mt-xs" :class="l.exportado.llegada === 'con_problemas' ? 'llegada--mal' : (l.exportado.recibido_el ? 'llegada--bien' : '')">
                  <q-icon :name="!l.exportado.recibido_el ? 'local_shipping' : (l.exportado.llegada === 'con_problemas' ? 'report_problem' : 'thumb_up')" size="16px" />
                  <span>
                    Vendido a {{ [l.exportado.ciudad, l.exportado.pais].filter(Boolean).join(', ') }}.
                    <template v-if="!l.exportado.recibido_el">Va en camino.</template>
                    <template v-else-if="l.exportado.llegada === 'con_problemas'">Le llegó con problemas: la cooperativa lo está viendo.</template>
                    <template v-else>¡Le llegó bien!</template>
                    <template v-if="l.exportado.puntaje_comprador !== null && l.exportado.puntaje_comprador !== undefined"> Su cata: <b>{{ formatoPuntaje(l.exportado.puntaje_comprador) }} puntos</b>.</template>
                    <template v-if="l.exportado.comentario"> «{{ l.exportado.comentario }}»</template>
                  </span>
                </div>
                <div v-if="l.exportado?.fotos?.length" class="q-mt-sm">
                  <div class="text-caption text-grey-8 q-mb-xs">Así le llegó tu café:</div>
                  <FotosEntrega :fotos="l.exportado.fotos" ruta="/productor/fotos-entrega" />
                </div>
              </q-card-section>
            </q-card>
          </div>
        </div>
      </template>
    </template>

    <template v-else>
      <div class="text-h5 q-mb-md">Dashboard del {{ etiquetaRol }}</div>
      <q-banner class="bg-green-1 text-green-10" rounded>
        Bienvenido, {{ auth.user?.nombre }}. Iniciaste sesión correctamente como <b>{{ auth.user?.rol }}</b>.
      </q-banner>
    </template>
  </q-page>
</template>

<script setup>
import { computed, onMounted, ref, watch, nextTick } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { api } from '@/boot/axios'
import { useAuthStore } from '@/stores/auth'
import { useProduccionStore } from '@/stores/produccion'
import { aFecha } from '@/utils/fechas'
import { alCambiarDatos, enSilencio } from '@/utils/enVivo'
import FotosEntrega from '@/components/FotosEntrega.vue'

const auth = useAuthStore()
const produccion = useProduccionStore()
const router = useRouter()
const route = useRoute()
const cargando = ref(true)

// Lo que piden los compradores de sus lotes
const interes = ref([])
const cargandoInteres = ref(false)
const seccionCompradores = ref(null)

async function cargarInteres () {
  const silencioso = enSilencio()
  if (!silencioso) cargandoInteres.value = true
  try {
    const { data } = await api.get('/productor/compradores')
    interes.value = data
  } catch {
    if (!silencioso) interes.value = []
  } finally {
    cargandoInteres.value = false
  }
}

alCambiarDatos(() => {
  if (auth.rol !== 'productor') return
  return Promise.all([produccion.cargarPerfil(), produccion.cargarParcelas(), produccion.cargarCosechas(), cargarInteres()])
})

const formatoPuntaje = n => Number(n).toLocaleString('es-BO', { maximumFractionDigits: 2 })

// Desde la campana llega con ?seccion=compradores: se baja hasta ahí
async function irASeccion () {
  if (route.query.seccion !== 'compradores') return
  await nextTick()
  seccionCompradores.value?.scrollIntoView({ behavior: 'smooth', block: 'start' })
}
watch(() => route.query.seccion, irASeccion)

const etiquetaRol = computed(() => {
  const nombres = { productor: 'Productor', verificador: 'Verificador', administrador: 'Administrador', comprador: 'Comprador' }
  return nombres[auth.rol] || ''
})

const primerNombre = computed(() => (auth.user?.nombre || '').split(' ')[0])

const fechaHoy = computed(() => new Date().toLocaleDateString('es-BO', { weekday: 'long', day: 'numeric', month: 'long' }))

const perfilIncompleto = computed(() => {
  const p = produccion.perfil
  return !p || !p.ci || !p.telefono || !p.direccion
})

const totalKg = computed(() => {
  const suma = produccion.cosechas.reduce((acc, c) => acc + Number(c.cantidad || 0), 0)
  return suma % 1 === 0 ? suma : suma.toFixed(2)
})

const ultimaCosechaFecha = computed(() => {
  if (produccion.cosechas.length === 0) return '—'
  const masReciente = [...produccion.cosechas].sort((a, b) => (a.fecha < b.fecha ? 1 : -1))[0]
  return aFecha(masReciente.fecha).toLocaleDateString('es-BO')
})

const parcelasSinCosechas = computed(() => produccion.parcelas.filter(p => !p.cosechas_count))

onMounted(async () => {
  if (auth.rol === 'productor') {
    cargando.value = true
    await Promise.all([produccion.cargarPerfil(), produccion.cargarParcelas(), produccion.cargarCosechas(), cargarInteres()])
    cargando.value = false
    irASeccion()
  }
})
</script>

<style scoped>
/* El fondo con degradado ahora lo pone la clase compartida "pagina-tema"
   (app.scss), asi se ve igual en Inicio, Parcelas y Producción. */

.stat-card {
  background: linear-gradient(165deg, #fff6e6 0%, #f7e4bf 100%);
  border: 1px solid rgba(224, 168, 74, 0.4) !important;
  text-align: center;
}
.stat-icono {
  width: 2.625rem;
  height: 2.625rem;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
  margin: 0 auto 0.5rem;
  background: var(--gradiente-icono);
  box-shadow: 0 3px 8px rgba(138, 90, 30, 0.35);
}
.stat-numero {
  font-size: 1.625rem;
  font-weight: 700;
  color: #4a3a2a;
  line-height: 1.3;
  min-height: 2.125rem;
  display: flex;
  align-items: center;
  justify-content: center;
}
.stat-numero--fecha {
  font-size: 1rem;
}
.stat-label {
  font-size: 0.75rem;
  color: #8a7458;
}

.lista-avisos {
  background: linear-gradient(135deg, #fffaf0 0%, #fbe9cc 100%);
  border-color: rgba(224, 168, 74, 0.4) !important;
}

.interes {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
  gap: 10px;
}
.interes__lote {
  border-radius: 12px;
  background: linear-gradient(135deg, #fffaf0 0%, #fbe9cc 100%);
  border-color: rgba(224, 168, 74, 0.4) !important;
}
.llegada {
  display: flex;
  gap: 6px;
  align-items: flex-start;
  padding: 6px 8px;
  border-radius: 8px;
  font-size: .8rem;
  background: rgba(138, 90, 30, 0.08);
  color: #5d4037;
}
.llegada--bien {
  background: rgba(46, 125, 50, 0.12);
  color: #1b5e20;
}
.llegada--mal {
  background: rgba(198, 40, 40, 0.1);
  color: #b71c1c;
}
.empty-state.empty-state--chico {
  padding: 16px;
}

.empty-state {
  background: linear-gradient(160deg, #fdf1d9 0%, #f6dfab 100%);
  border: 1px dashed rgba(224, 168, 74, 0.4);
  border-radius: 12px;
  padding: 32px 16px;
  text-align: center;
}
html[data-tema="oscuro"] .llegada {
  background: rgba(255, 255, 255, 0.06);
  color: #e0d3bf;
}
html[data-tema="oscuro"] .llegada--bien {
  background: rgba(102, 187, 106, 0.14);
  color: #a5d6a7;
}
html[data-tema="oscuro"] .llegada--mal {
  background: rgba(239, 83, 80, 0.16);
  color: #ef9a9a;
}
</style>
