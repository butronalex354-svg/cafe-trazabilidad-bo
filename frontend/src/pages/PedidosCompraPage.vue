<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="row items-end q-mb-md q-col-gutter-sm">
      <div class="col-12 col-sm">
        <div class="text-h5 text-brown-9">Pedidos de compradores</div>
        <div class="text-caption text-grey-7">
          Lo que piden los compradores desde el catálogo: compras y muestras. Contéstales, hazles una oferta con precio
          o mándales la muestra. Cuando aceptan la oferta, véndeles el lote desde Exportación.
        </div>
      </div>
      <div class="col-12 col-sm-auto">
        <q-btn-toggle
          v-model="filtro"
          no-caps
          unelevated
          toggle-color="brown-8"
          color="white"
          text-color="brown-8"
          :options="[{ label: 'En curso', value: 'abiertos' }, { label: 'Todos', value: 'todos' }]"
        />
      </div>
    </div>

    <div v-if="cargando && !admin.pedidos.length" class="row justify-center q-pa-xl">
      <q-spinner-dots size="40px" color="brown-7" />
    </div>

    <div v-else-if="!admin.pedidos.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="shopping_bag" size="40px" color="brown-6" />
      <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ filtro === 'abiertos' ? 'No hay pedidos en curso' : 'Todavía no hay pedidos' }}</div>
      <div class="text-body2 text-grey-7">Cuando un comprador pide un lote o una muestra en el catálogo, aparece aquí y en la campana.</div>
    </div>

    <div v-else class="pedidos">
      <q-card
        v-for="p in admin.pedidos"
        :key="p.id"
        flat
        bordered
        class="caja-tema pedido"
        :class="{ 'pedido--nuevo': p.estado === 'pendiente', 'pedido--aceptado': p.estado === 'aceptado' }"
      >
        <q-card-section>
          <div class="row items-start no-wrap q-gutter-sm">
            <q-avatar :color="estado(p).color" text-color="white" :icon="estado(p).icono" size="38px" />
            <div class="col">
              <div class="row items-center q-gutter-x-sm">
                <div class="text-subtitle1 text-weight-medium text-brown-9">{{ p.comprador?.nombre_mostrar || 'Comprador' }}</div>
                <q-chip dense square :color="estado(p).color" text-color="white">{{ estado(p).nombre }}</q-chip>
                <q-chip v-if="p.tipo === 'muestra'" dense square outline color="purple-7" icon="science">Muestra</q-chip>
              </div>
              <div class="text-caption text-grey-7">
                <template v-if="p.comprador?.empresa && p.comprador?.nombre">{{ p.comprador.nombre }} · </template>
                {{ [p.comprador?.ciudad, p.comprador?.pais].filter(Boolean).join(', ') || 'Sin país' }}
              </div>
              <div class="text-caption">
                <a :href="`mailto:${p.comprador?.email}`" class="enlace">{{ p.comprador?.email }}</a>
                <template v-if="whatsapp(p)"> · <a :href="whatsapp(p)" target="_blank" rel="noopener" class="enlace">WhatsApp {{ p.comprador.telefono }}</a></template>
              </div>
            </div>
          </div>

          <div class="lote q-mt-sm">
            <q-icon name="local_cafe" size="18px" color="brown-7" />
            <div class="col">
              <div class="text-body2 text-brown-9">
                <b>{{ p.lote?.variedad || 'Lote' }}</b> · {{ p.lote?.codigo }}
              </div>
              <div class="text-caption text-grey-7">
                {{ [p.lote?.municipio, p.lote?.departamento].filter(Boolean).join(', ') }}
                <template v-if="p.lote?.disponible"> · quedan {{ formatoNumero(p.lote.kg_disponibles, 0) }} kg ({{ formatoNumero(aQuintales(p.lote.kg_disponibles)) }} qq)</template>
                <template v-else> · ya exportado</template>
              </div>
            </div>
          </div>

          <div class="text-caption text-grey-7 q-mt-sm">
            {{ p.tipo === 'muestra' ? 'Pidió una muestra' : 'Pidió' }} {{ cuando(p.creado_el) }}<template v-if="p.cantidad_qq && p.tipo !== 'muestra'"> · <b>{{ formatoNumero(p.cantidad_qq) }} qq</b> ({{ formatoNumero(p.cantidad_qq * KG_QUINTAL, 0) }} kg)</template>
          </div>

          <!-- Muestra: a dónde mandarla -->
          <div v-if="p.tipo === 'muestra' && p.direccion_envio" class="mensaje mensaje--direccion">
            <div class="mensaje__quien"><q-icon name="place" size="14px" /> Mandarla a</div>
            {{ p.direccion_envio }}
          </div>
          <div v-if="p.mensaje" class="mensaje mensaje--comprador">{{ p.mensaje }}</div>

          <!-- La oferta que se le hizo -->
          <div v-if="p.oferta" class="oferta q-mt-sm" :class="{ 'oferta--vencida': p.oferta.vencida }">
            <div class="mensaje__quien">Tu oferta</div>
            <div class="text-body1 text-weight-bold text-brown-9">{{ textoPrecio(p.oferta, 'es').principal }}</div>
            <div class="text-caption text-grey-7">{{ textoPrecio(p.oferta, 'es').equivalencias }}</div>
            <div class="text-caption text-grey-8 q-mt-xs">
              <template v-if="p.oferta.entrega">{{ ENTREGAS[p.oferta.entrega]?.es || p.oferta.entrega }}<template v-if="p.oferta.lugar_entrega">, {{ p.oferta.lugar_entrega }}</template> · </template>
              <template v-if="p.oferta.cantidad_qq">{{ formatoNumero(p.oferta.cantidad_qq) }} qq · </template>
              <template v-if="p.oferta.fecha_embarque">embarque {{ fechaCorta(p.oferta.fecha_embarque) }} · </template>
              <template v-if="p.oferta.valida_hasta">
                <span :class="p.oferta.vencida ? 'text-negative text-weight-medium' : ''">{{ p.oferta.vencida ? 'venció el' : 'vale hasta el' }} {{ fechaCorta(p.oferta.valida_hasta) }}</span>
              </template>
            </div>
          </div>

          <div v-if="p.estado === 'aceptado'" class="aviso-aceptado q-mt-sm">
            <q-icon name="verified" size="20px" />
            <div>
              <b>Aceptó tu oferta</b> ({{ cuando(p.aceptado_el) }}). Véndele el lote desde Exportación:
              el comprador lo ve al momento y puede seguir su envío.
            </div>
          </div>

          <div v-if="p.respuesta" class="mensaje mensaje--respuesta">
            <div class="mensaje__quien">Tu respuesta · {{ cuando(p.respondido_el) }}</div>
            {{ p.respuesta }}
          </div>

          <div v-if="p.tipo === 'muestra' && p.enviada_el" class="text-caption text-grey-7 q-mt-sm">
            <q-icon name="local_shipping" size="14px" /> La mandaste {{ cuando(p.enviada_el) }}
            <template v-if="p.recibida_el"> · le llegó {{ cuando(p.recibida_el) }}</template>
          </div>
          <div v-if="tienePuntaje(p) || p.notas_comprador" class="mensaje mensaje--cata">
            <div class="mensaje__quien">Su cata de la muestra</div>
            <b v-if="tienePuntaje(p)">{{ formatoNumero(p.puntaje_comprador) }} puntos</b>
            <span v-if="p.notas_comprador"><template v-if="tienePuntaje(p)"> · </template>{{ p.notas_comprador }}</span>
          </div>

          <div v-if="p.motivo_comprador" class="mensaje mensaje--motivo">
            <div class="mensaje__quien">{{ p.estado === 'cancelado' ? 'Por qué lo dejó' : 'Lo que dijo el comprador' }}</div>
            {{ p.motivo_comprador }}
          </div>
        </q-card-section>

        <q-card-actions v-if="acciones(p).length" align="right" class="q-px-md q-pb-md q-pt-none acciones">
          <template v-for="a in acciones(p)" :key="a.clave">
            <q-btn
              v-if="a.clave === 'vender'"
              unelevated
              no-caps
              color="green-8"
              icon="handshake"
              :label="a.label"
              :to="{ path: '/administrador/exportacion', query: { lote: p.cosecha_id, comprador: p.comprador?.id } }"
            />
            <q-btn
              v-else
              :flat="a.estilo === 'flat'"
              :outline="a.estilo === 'outline'"
              :unelevated="a.estilo === 'lleno'"
              no-caps
              :color="a.color"
              :icon="a.icono"
              :label="a.label"
              @click="abrir(p, a.clave)"
            />
          </template>
        </q-card-actions>
      </q-card>
    </div>

    <!-- Responder / cerrar / mandar la muestra -->
    <q-dialog v-model="dlg.abierto">
      <q-card class="caja-tema" style="width: 100%; max-width: 480px; border-radius: 16px">
        <q-card-section>
          <div class="text-h6 text-brown-9">{{ TITULOS[dlg.accion] }}</div>
          <div class="text-caption text-grey-7">
            {{ dlg.pedido?.comprador?.nombre_mostrar }} · lote {{ dlg.pedido?.lote?.codigo }}.
            {{ AYUDAS[dlg.accion] }}
          </div>
        </q-card-section>
        <q-card-section class="q-pt-none">
          <q-input
            v-model="dlg.respuesta"
            type="textarea"
            outlined
            autogrow
            maxlength="1000"
            :label="dlg.accion === 'responder' ? 'Tu respuesta' : 'Mensaje (opcional)'"
            :placeholder="EJEMPLOS[dlg.accion]"
            autofocus
          />
          <div v-if="dlg.error" class="text-negative text-caption q-mt-sm" role="alert">{{ dlg.error }}</div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="grey-8" label="Cancelar" v-close-popup :disable="dlg.enviando" />
          <q-btn unelevated no-caps :color="dlg.accion === 'cerrar' ? 'negative' : 'brown-8'" :label="BOTONES[dlg.accion]" :loading="dlg.enviando" @click="enviar" />
        </q-card-actions>
      </q-card>
    </q-dialog>

    <!-- Oferta con precio -->
    <q-dialog v-model="of.abierto">
      <q-card class="caja-tema" style="width: 100%; max-width: 560px; border-radius: 16px">
        <q-card-section>
          <div class="text-h6 text-brown-9">{{ of.pedido?.oferta ? 'Cambiar la oferta' : 'Hacer una oferta' }}</div>
          <div class="text-caption text-grey-7">
            {{ of.pedido?.comprador?.nombre_mostrar }} · lote {{ of.pedido?.lote?.codigo }}.
            El comprador la ve con un botón para aceptarla. Le llega también por correo, en su idioma.
          </div>
        </q-card-section>

        <q-card-section class="q-pt-none">
          <div class="row q-col-gutter-sm">
            <div class="col-12 col-sm-5">
              <q-input v-model.number="of.precio" type="number" min="0" step="0.01" outlined dense label="Precio *" autofocus />
            </div>
            <div class="col-6 col-sm-3">
              <q-select v-model="of.moneda" :options="MONEDAS" outlined dense emit-value map-options label="Moneda" />
            </div>
            <div class="col-6 col-sm-4">
              <q-select v-model="of.unidad" :options="UNIDADES" outlined dense emit-value map-options label="Por" />
            </div>
            <div class="col-12 col-sm-7">
              <q-select v-model="of.entrega" :options="opcionesEntrega" outlined dense emit-value map-options clearable label="Dónde se entrega" />
            </div>
            <div class="col-12 col-sm-5">
              <q-input v-model="of.lugar" outlined dense maxlength="120" label="Lugar" placeholder="Ej. Arica" />
            </div>
            <div class="col-12 col-sm-4">
              <q-input v-model.number="of.cantidad" type="number" min="0.5" step="0.5" outlined dense label="Quintales" :hint="of.cantidad ? `${formatoNumero(of.cantidad * KG_QUINTAL, 0)} kg` : ''" />
            </div>
            <div class="col-6 col-sm-4">
              <q-input v-model="of.embarque" type="date" outlined dense stack-label label="Embarque" />
            </div>
            <div class="col-6 col-sm-4">
              <q-input v-model="of.validaHasta" type="date" :min="hoy" outlined dense stack-label label="Vale hasta" />
            </div>
            <div class="col-12">
              <q-input v-model="of.mensaje" type="textarea" outlined autogrow maxlength="1000" label="Mensaje (opcional)" placeholder="Por ejemplo: precio con el café ya seleccionado y ensacado en yute de 69 kg." />
            </div>
          </div>

          <div v-if="Number(of.precio) > 0" class="vista-previa q-mt-md">
            <div class="mensaje__quien">El comprador verá</div>
            <div class="text-body1 text-weight-bold">{{ previa.es.principal }}</div>
            <div class="text-caption text-grey-7">{{ previa.es.equivalencias }}</div>
            <div class="text-caption text-grey-6 q-mt-xs">En inglés: {{ previa.en.principal }}</div>
          </div>
          <div v-if="of.error" class="text-negative text-caption q-mt-sm" role="alert">{{ of.error }}</div>
        </q-card-section>

        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="grey-8" label="Cancelar" v-close-popup :disable="of.enviando" />
          <q-btn unelevated no-caps color="brown-8" icon="send" label="Mandar la oferta" :loading="of.enviando" @click="mandarOferta" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useAdministradorStore } from '@/stores/administrador'
import { aQuintales, formatoNumero, KG_QUINTAL, ENTREGAS, textoPrecio } from '@/utils/cafe'
import { alCambiarDatos, enSilencio } from '@/utils/enVivo'

const $q = useQuasar()
const admin = useAdministradorStore()

const ESTADOS = {
  pendiente: { nombre: 'Sin responder', color: 'amber-8', icono: 'mark_chat_unread' },
  respondido: { nombre: 'Respondido', color: 'blue-7', icono: 'mark_chat_read' },
  ofertado: { nombre: 'Con oferta', color: 'indigo-6', icono: 'request_quote' },
  aceptado: { nombre: 'Aceptó la oferta', color: 'green-8', icono: 'verified' },
  vendido: { nombre: 'Vendido', color: 'green-7', icono: 'handshake' },
  enviada: { nombre: 'Muestra enviada', color: 'purple-6', icono: 'local_shipping' },
  recibida: { nombre: 'Le llegó la muestra', color: 'purple-8', icono: 'inventory' },
  cerrado: { nombre: 'Cerrado', color: 'grey-7', icono: 'block' },
  cancelado: { nombre: 'Lo canceló', color: 'grey-6', icono: 'remove_shopping_cart' }
}
const estado = p => {
  if (p.estado === 'ofertado' && p.oferta?.vencida) return { nombre: 'Oferta vencida', color: 'orange-9', icono: 'event_busy' }
  return ESTADOS[p.estado] || ESTADOS.cerrado
}
const tienePuntaje = p => p.puntaje_comprador !== null && p.puntaje_comprador !== undefined

const MONEDAS = [{ label: 'USD', value: 'USD' }, { label: 'EUR', value: 'EUR' }, { label: 'Bs', value: 'BOB' }]
const UNIDADES = [{ label: 'quintal (46 kg)', value: 'qq' }, { label: 'kg', value: 'kg' }, { label: 'libra', value: 'lb' }]
const opcionesEntrega = Object.entries(ENTREGAS).map(([value, t]) => ({ value, label: t.es }))

const TITULOS = { responder: 'Responder al comprador', cerrar: 'No se puede', enviar: 'Ya mandé la muestra' }
const BOTONES = { responder: 'Enviar respuesta', cerrar: 'Cerrar pedido', enviar: 'Avisarle' }
const AYUDAS = {
  responder: 'Lo ve en "Mis pedidos", en su campana y por correo.',
  cerrar: 'El pedido se cierra; si quieres, dile por qué.',
  enviar: 'Le avisamos que va en camino; cuando le llegue, nos dice qué puntaje le dio.'
}
const EJEMPLOS = {
  responder: 'Por ejemplo: cuándo se puede despachar, cómo se ensaca, qué certificados tiene…',
  cerrar: 'Por ejemplo: ese lote ya está comprometido.',
  enviar: 'Por ejemplo: va por DHL, guía 1234567890, 250 g de café verde.'
}

// Botones de cada pedido según en qué está
function acciones (p) {
  const no = { clave: 'cerrar', label: 'No se puede', icono: 'block', color: 'grey-8', estilo: 'flat' }
  const resp = { clave: 'responder', label: p.respuesta ? 'Responder otra vez' : 'Responder', icono: 'reply', color: 'brown-8', estilo: 'outline' }
  if (p.tipo === 'muestra') {
    if (p.estado === 'pendiente') return [no, resp, { clave: 'enviar', label: 'Ya la mandé', icono: 'local_shipping', color: 'purple-7', estilo: 'lleno' }]
    if (p.estado === 'enviada') return [resp]
    return []
  }
  if (!['pendiente', 'respondido', 'ofertado', 'aceptado'].includes(p.estado)) return []
  const lista = [no, resp]
  if (p.lote?.disponible && p.estado !== 'aceptado') {
    lista.push({ clave: 'ofertar', label: p.oferta ? 'Cambiar oferta' : 'Hacer oferta', icono: 'request_quote', color: 'indigo-7', estilo: p.estado === 'ofertado' ? 'outline' : 'lleno' })
  }
  if (p.lote?.disponible) lista.push({ clave: 'vender', label: p.estado === 'aceptado' ? 'Venderle ahora' : 'Venderle' })
  return lista
}

const filtro = ref('abiertos')
const cargando = ref(false)

async function cargar () {
  const silencioso = enSilencio()
  if (!silencioso) cargando.value = true
  try {
    await admin.cargarPedidos(filtro.value)
  } catch {
    if (!silencioso) $q.notify({ type: 'negative', message: 'No se pudieron cargar los pedidos.' })
  } finally {
    cargando.value = false
  }
}
watch(filtro, cargar)
onMounted(cargar)

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(cargar)

function cuando (iso) {
  if (!iso) return ''
  return new Date(iso).toLocaleString('es-BO', { timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

// '2026-12-20' → 20/12/2026 (sin pasarla por la hora, que la corría un día)
function fechaCorta (f) {
  const m = String(f || '').match(/^(\d{4})-(\d{2})-(\d{2})/)
  return m ? `${m[3]}/${m[2]}/${m[1]}` : ''
}

// Hoy y dentro de n días, en Bolivia (AAAA-MM-DD)
function diaBolivia (n = 0) {
  return new Date(Date.now() + n * 86400000).toLocaleDateString('en-CA', { timeZone: 'America/La_Paz' })
}
const hoy = diaBolivia()

function whatsapp (p) {
  const n = (p.comprador?.telefono || '').replace(/\D/g, '')
  return n.length >= 7 ? `https://wa.me/${n}` : null
}

const dlg = reactive({ abierto: false, pedido: null, accion: 'responder', respuesta: '', error: '', enviando: false })

function abrir (p, accion) {
  if (accion === 'ofertar') return abrirOferta(p)
  Object.assign(dlg, { abierto: true, pedido: p, accion, respuesta: '', error: '', enviando: false })
}

async function enviar () {
  dlg.error = ''
  if (dlg.accion === 'responder' && !dlg.respuesta.trim()) {
    dlg.error = 'Escribe la respuesta para el comprador.'
    return
  }
  dlg.enviando = true
  try {
    const data = await admin.accionPedido(dlg.pedido.id, dlg.accion, { respuesta: dlg.respuesta.trim() || null })
    $q.notify({ type: 'positive', message: data.message })
    dlg.abierto = false
    if (filtro.value === 'abiertos' && dlg.accion === 'cerrar') cargar()
  } catch (err) {
    dlg.error = err.response?.data?.message || 'No se pudo guardar.'
  } finally {
    dlg.enviando = false
  }
}

// ---- Oferta ----
const of = reactive({
  abierto: false, pedido: null, precio: null, moneda: 'USD', unidad: 'qq', entrega: null, lugar: '',
  cantidad: null, embarque: '', validaHasta: '', mensaje: '', error: '', enviando: false
})

function abrirOferta (p) {
  const o = p.oferta
  Object.assign(of, {
    abierto: true,
    pedido: p,
    precio: o?.precio ?? null,
    moneda: o?.moneda || 'USD',
    unidad: o?.unidad || 'qq',
    entrega: o?.entrega || null,
    lugar: o?.lugar_entrega || '',
    cantidad: o?.cantidad_qq ?? p.cantidad_qq ?? null,
    embarque: o?.fecha_embarque || '',
    // una oferta vencida se renueva por una semana más
    validaHasta: o?.valida_hasta && o.valida_hasta >= hoy ? o.valida_hasta : diaBolivia(7),
    mensaje: '',
    error: '',
    enviando: false
  })
}

const previa = computed(() => {
  const oferta = { precio: of.precio, moneda: of.moneda, unidad: of.unidad }
  return { es: textoPrecio(oferta, 'es'), en: textoPrecio(oferta, 'en') }
})

async function mandarOferta () {
  of.error = ''
  if (!(Number(of.precio) > 0)) {
    of.error = 'Escribe el precio de la oferta.'
    return
  }
  if (of.validaHasta && of.validaHasta < hoy) {
    of.error = 'La oferta no puede vencer antes de hoy.'
    return
  }
  of.enviando = true
  try {
    const data = await admin.accionPedido(of.pedido.id, 'ofertar', {
      precio: Number(of.precio),
      moneda: of.moneda,
      unidad_precio: of.unidad,
      entrega: of.entrega || null,
      lugar_entrega: of.lugar.trim() || null,
      cantidad_oferta_qq: of.cantidad || null,
      fecha_embarque: of.embarque || null,
      oferta_valida_hasta: of.validaHasta || null,
      respuesta: of.mensaje.trim() || null
    })
    $q.notify({ type: 'positive', message: data.message })
    of.abierto = false
  } catch (err) {
    of.error = err.response?.data?.message || 'No se pudo mandar la oferta.'
  } finally {
    of.enviando = false
  }
}
</script>

<style scoped>
.pedidos {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
  gap: 14px;
}
@media (max-width: 440px) {
  .pedidos { grid-template-columns: 1fr; }
}
.pedido {
  border-radius: 14px;
}
.pedido--nuevo {
  box-shadow: 0 0 0 2px rgba(255, 160, 0, 0.45);
}
.pedido--aceptado {
  box-shadow: 0 0 0 2px rgba(46, 125, 50, 0.55);
}
.lote {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  padding: 8px 10px;
  border-radius: 10px;
  background: rgba(138, 90, 30, 0.07);
}
.mensaje {
  margin-top: 8px;
  padding: 8px 12px;
  border-radius: 10px;
  font-size: .9rem;
  white-space: pre-line;
}
.mensaje__quien {
  font-size: .72rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: .4px;
  opacity: .7;
  margin-bottom: 2px;
}
.mensaje--comprador {
  background: rgba(138, 90, 30, 0.08);
}
.mensaje--direccion {
  background: rgba(123, 31, 162, 0.07);
}
.mensaje--respuesta {
  background: rgba(30, 136, 229, 0.1);
  border-left: 3px solid #1e88e5;
}
.mensaje--cata {
  background: rgba(123, 31, 162, 0.08);
  border-left: 3px solid #8e24aa;
}
.mensaje--motivo {
  background: rgba(120, 120, 120, 0.1);
  border-left: 3px solid #9e9e9e;
}
.oferta {
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(63, 81, 181, 0.08);
  border-left: 3px solid #3f51b5;
}
.oferta--vencida {
  background: rgba(230, 81, 0, 0.08);
  border-left-color: #e65100;
}
.aviso-aceptado {
  display: flex;
  gap: 8px;
  align-items: flex-start;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(46, 125, 50, 0.12);
  color: #1b5e20;
  font-size: .9rem;
}
html[data-tema='oscuro'] .aviso-aceptado {
  color: #a5d6a7;
}
.vista-previa {
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(63, 81, 181, 0.08);
}
.acciones {
  flex-wrap: wrap;
  gap: 6px;
}
.enlace {
  color: #8d5a1e;
}
html[data-tema='oscuro'] .enlace {
  color: #e0b070;
}
</style>
