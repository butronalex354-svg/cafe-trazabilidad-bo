<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">{{ t.titulo }}</div>
    <div class="text-caption text-grey-7 q-mb-md">{{ t.ayuda }}</div>

    <div v-if="comprador.cargandoPedidos && !comprador.pedidos.length" class="row justify-center q-pa-xl">
      <q-spinner-dots size="40px" color="brown-7" />
    </div>

    <div v-else-if="!comprador.pedidos.length" class="caja-tema rounded-borders q-pa-lg text-center">
      <q-icon name="shopping_bag" size="40px" color="brown-6" />
      <div class="text-subtitle1 text-brown-9 q-mt-sm">{{ t.vacioTitulo }}</div>
      <div class="text-body2 text-grey-7">{{ t.vacioTexto }}</div>
      <q-btn unelevated no-caps color="brown-8" icon="local_cafe" :label="t.verCafe" class="q-mt-md" to="/comprador" />
    </div>

    <div v-else class="pedidos">
      <q-card v-for="p in comprador.pedidos" :key="p.id" flat bordered class="caja-tema pedido" :class="{ 'pedido--oferta': p.estado === 'ofertado' && !p.oferta?.vencida }">
        <q-card-section>
          <div class="row items-start no-wrap q-gutter-sm">
            <q-avatar :color="estado(p).color" text-color="white" :icon="estado(p).icono" size="38px" />
            <div class="col">
              <div class="row items-center q-gutter-x-sm">
                <div class="text-subtitle1 text-weight-medium text-brown-9">{{ p.lote?.variedad || t.cafe }}</div>
                <q-chip dense square :color="estado(p).color" text-color="white">{{ estado(p).nombre }}</q-chip>
                <q-chip v-if="p.tipo === 'muestra'" dense outline square color="brown-7" icon="science">{{ t.muestra }}</q-chip>
              </div>
              <div class="text-caption text-grey-7">
                {{ p.lote?.codigo }}<template v-if="lugar(p.lote)"> · {{ lugar(p.lote) }}</template>
                <template v-if="p.lote?.altitud_msnm"> · {{ num(p.lote.altitud_msnm, 0) }} {{ t.msnm }}</template>
              </div>
              <div class="text-caption text-grey-7">
                {{ t.pedido }} {{ fechaIdioma(p.creado_el, true) }}<template v-if="p.cantidad_qq"> · {{ cantidad(p.cantidad_qq) }}</template>
              </div>
            </div>
          </div>

          <div v-if="p.tipo === 'muestra' && p.direccion_envio" class="text-caption text-grey-8 q-mt-sm">
            <q-icon name="local_post_office" size="14px" /> {{ t.enviarA }}: {{ p.direccion_envio }}
          </div>

          <div v-if="p.mensaje" class="mensaje mensaje--mio">
            <div class="mensaje__quien">{{ t.tu }}</div>
            <div>{{ p.mensaje }}</div>
          </div>
          <div v-if="p.respuesta" class="mensaje mensaje--respuesta">
            <div class="mensaje__quien">{{ t.cooperativa }} · {{ fechaIdioma(p.respondido_el, true) }}</div>
            <div>{{ p.respuesta }}</div>
          </div>

          <!-- La oferta -->
          <div v-if="p.oferta" class="oferta" :class="{ 'oferta--vencida': p.oferta.vencida }">
            <div class="mensaje__quien">{{ t.oferta }}</div>
            <div class="oferta__precio">{{ textoPrecio(p.oferta, idioma).principal }}</div>
            <div v-if="textoPrecio(p.oferta, idioma).equivalencias" class="text-caption text-grey-8">{{ textoPrecio(p.oferta, idioma).equivalencias }}</div>
            <div class="oferta__datos">
              <div v-if="p.oferta.entrega">
                <q-icon name="local_shipping" size="15px" /> {{ ENTREGAS[p.oferta.entrega]?.[idioma] || p.oferta.entrega }}<template v-if="p.oferta.lugar_entrega"> · {{ p.oferta.lugar_entrega }}</template>
              </div>
              <div v-if="p.oferta.cantidad_qq"><q-icon name="scale" size="15px" /> {{ cantidad(p.oferta.cantidad_qq) }}</div>
              <div v-if="p.oferta.fecha_embarque"><q-icon name="event" size="15px" /> {{ t.embarque }}: {{ fechaIdioma(p.oferta.fecha_embarque) }}</div>
              <div v-if="p.oferta.valida_hasta" :class="{ 'text-negative': p.oferta.vencida }">
                <q-icon name="schedule" size="15px" /> {{ p.oferta.vencida ? t.vencio : t.validaHasta }} {{ fechaIdioma(p.oferta.valida_hasta) }}
              </div>
            </div>
            <div v-if="p.estado === 'aceptado'" class="text-caption text-green-9 q-mt-xs">
              <q-icon name="handshake" size="15px" /> {{ t.aceptaste(fechaIdioma(p.aceptado_el, true)) }}
            </div>
            <div v-else-if="p.oferta.vencida" class="text-caption text-grey-8 q-mt-xs">{{ t.vencidaAyuda }}</div>
          </div>

          <!-- Lo que dijo de la muestra -->
          <div v-if="p.tipo === 'muestra' && p.estado === 'recibida'" class="mensaje mensaje--mio">
            <div class="mensaje__quien">{{ t.tuCata }}</div>
            <div>
              <template v-if="p.puntaje_comprador !== null">{{ t.tuPuntaje(num(p.puntaje_comprador, 2)) }}</template>
              <template v-if="p.notas_comprador"><template v-if="p.puntaje_comprador !== null"> · </template>{{ p.notas_comprador }}</template>
              <template v-if="p.puntaje_comprador === null && !p.notas_comprador">{{ t.recibida(fechaIdioma(p.recibida_el)) }}</template>
            </div>
          </div>

          <div v-if="p.estado === 'cancelado' && p.motivo_comprador" class="text-caption text-grey-7 q-mt-sm">
            {{ t.tuMotivo }}: {{ p.motivo_comprador }}
          </div>
          <div v-else-if="p.estado === 'pendiente'" class="text-caption text-grey-7 q-mt-sm">
            <q-icon name="schedule" size="14px" /> {{ t.esperando }}
          </div>
        </q-card-section>

        <q-card-actions align="right" class="q-px-md q-pb-md q-pt-none acciones">
          <q-btn v-if="p.lote" flat no-caps color="brown-8" icon="travel_explore" :label="t.verHistoria" :to="`/trazabilidad/${p.lote.codigo}`" />
          <q-btn
            v-if="puedePedirMuestra(p)"
            flat
            no-caps
            color="brown-8"
            icon="science"
            :label="t.pedirMuestra"
            @click="pedirMuestra(p)"
          />
          <template v-if="p.estado === 'ofertado' && !p.oferta?.vencida">
            <q-btn outline no-caps color="grey-8" icon="thumb_down_off_alt" :label="t.noMeConviene" @click="rechazar(p)" />
            <q-btn unelevated no-caps color="green-8" icon="handshake" :label="t.aceptar" :loading="aceptando === p.id" @click="aceptar(p)" />
          </template>
          <q-btn v-if="p.tipo === 'muestra' && p.estado === 'enviada'" unelevated no-caps color="brown-8" icon="inventory" :label="t.yaLlego" @click="abrirMuestra(p)" />
          <q-btn v-if="p.tipo === 'muestra' && p.estado === 'recibida'" flat no-caps color="brown-8" icon="edit" :label="t.cambiarCata" @click="abrirMuestra(p)" />
          <q-btn v-if="p.estado === 'vendido'" unelevated no-caps color="green-8" icon="local_shipping" :label="t.seguir" to="/comprador/compras" />
          <q-btn v-if="sePuedeCancelar(p)" flat no-caps color="negative" icon="close" :label="t.cancelar" @click="cancelar(p)" />
        </q-card-actions>
      </q-card>
    </div>

    <!-- Pedir muestra de un lote que ya pidió -->
    <DialogoPedido v-model="dlgPedido" :lote="loteMuestra" tipo-inicial="muestra" />

    <!-- La muestra llegó: su propio puntaje -->
    <q-dialog v-model="dlgMuestra.abierto">
      <q-card class="caja-tema dialogo">
        <q-card-section class="row items-start no-wrap q-gutter-sm">
          <q-avatar color="brown-8" text-color="white" icon="science" size="40px" />
          <div class="col">
            <div class="text-h6 text-brown-9">{{ t.muestraTitulo }}</div>
            <div class="text-caption text-grey-7">{{ dlgMuestra.pedido?.lote?.codigo }}</div>
          </div>
        </q-card-section>
        <q-card-section class="q-pt-none">
          <div class="text-body2 text-grey-8 q-mb-md">{{ t.muestraAyuda }}</div>
          <q-input v-model.number="dlgMuestra.puntaje" type="number" min="0" max="100" step="0.25" outlined dense :label="t.puntajeLabel" :hint="t.puntajeHint" class="q-mb-md" />
          <q-input v-model="dlgMuestra.notas" type="textarea" autogrow outlined dense maxlength="1000" :label="t.notasLabel" :placeholder="t.notasEjemplo" />
          <div v-if="dlgMuestra.error" class="text-negative text-caption q-mt-sm" role="alert">{{ dlgMuestra.error }}</div>
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="grey-8" :label="t.volver" v-close-popup />
          <q-btn unelevated no-caps color="brown-8" icon="check" :label="t.guardar" :loading="dlgMuestra.guardando" @click="guardarMuestra" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useCompradorStore } from '@/stores/comprador'
import DialogoPedido from '@/components/DialogoPedido.vue'
import { formatoNumero, textoPrecio, ENTREGAS, KG_QUINTAL } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos, fechaIdioma } from '@/utils/idioma'
import { alCambiarDatos } from '@/utils/enVivo'

const $q = useQuasar()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Mis pedidos',
    ayuda: 'El café y las muestras que pediste, y lo que te contestó la cooperativa. Cuando te mandan una oferta, aquí la aceptas; cuando te venden el lote, pasa a "Mis compras".',
    vacioTitulo: 'Todavía no pediste ningún café',
    vacioTexto: 'En "Café disponible" aprieta "Me interesa" en el lote que te guste.',
    verCafe: 'Ver el café disponible',
    cafe: 'Café',
    muestra: 'Muestra',
    msnm: 'msnm',
    pedido: 'Pedido',
    enviarA: 'Enviar a',
    tu: 'Tú',
    cooperativa: 'La cooperativa',
    oferta: 'Oferta de la cooperativa',
    embarque: 'Embarque',
    validaHasta: 'Válida hasta el',
    vencio: 'Venció el',
    vencidaAyuda: 'Esta oferta ya venció. Si todavía te interesa, cancélala y pide el lote otra vez.',
    aceptaste: f => `Aceptaste la oferta el ${f}. La cooperativa prepara la venta y te avisa.`,
    tuCata: 'Tu cata de la muestra',
    tuPuntaje: p => `${p} puntos`,
    recibida: f => `La recibiste el ${f}.`,
    tuMotivo: 'Le dijiste',
    esperando: 'Esperando la respuesta de la cooperativa. Te avisamos en la campana y por correo.',
    verHistoria: 'Ver su historia',
    pedirMuestra: 'Pedir muestra',
    noMeConviene: 'No me conviene',
    aceptar: 'Aceptar oferta',
    yaLlego: 'Ya me llegó',
    cambiarCata: 'Cambiar mi cata',
    seguir: 'Seguir mi café',
    cancelar: 'Cancelar',
    cantidad: (kg, qq) => `${kg} kg (${qq} qq)`,
    aceptarTitulo: 'Aceptar la oferta',
    aceptarTexto: (precio, lote) => `Aceptas comprar el lote ${lote} a ${precio}. La cooperativa prepara la venta y te avisa cuando salga.`,
    siAcepto: 'Sí, acepto',
    no: 'No',
    rechazarTitulo: 'No me conviene',
    rechazarTexto: 'Si quieres, cuéntale a la cooperativa por qué (por ejemplo, el precio o la fecha). Así te puede mandar otra oferta.',
    rechazarEjemplo: 'Opcional',
    enviarRespuesta: 'Enviar',
    cancelarTitulo: 'Cancelar pedido',
    cancelarTexto: lote => `¿Cancelas tu pedido del lote ${lote}? La cooperativa ya no lo verá como pendiente.`,
    siCancelar: 'Sí, cancelar',
    muestraTitulo: '¿Cómo te pareció la muestra?',
    muestraAyuda: 'Anota tu propio puntaje de taza si la cataste. La cooperativa y el productor lo ven; te sirve para decidir si compras el lote.',
    puntajeLabel: 'Tu puntaje (opcional)',
    puntajeHint: 'Escala SCA de 0 a 100; desde 80 es café de especialidad',
    notasLabel: 'Notas (opcional)',
    notasEjemplo: 'Por ejemplo: floral, acidez brillante, cuerpo medio…',
    puntajeMal: 'El puntaje va de 0 a 100.',
    volver: 'Volver',
    guardar: 'Guardar',
    errorRed: 'No se pudo. Revisa tu conexión.',
    errorCarga: 'No se pudieron cargar tus pedidos. Revisa tu conexión.',
    estados: {
      pendiente: 'Esperando respuesta',
      respondido: 'Te respondieron',
      ofertado: 'Tienes una oferta',
      ofertaVencida: 'Oferta vencida',
      aceptado: 'Aceptaste la oferta',
      vendido: 'Es tuyo',
      enviada: 'Muestra en camino',
      recibida: 'Muestra recibida',
      cerrado: 'Cerrado',
      cancelado: 'Cancelado'
    }
  },
  en: {
    titulo: 'My requests',
    ayuda: 'The coffee and samples you asked for, and what the cooperative replied. When they send you an offer you accept it here; once they sell you the lot, it moves to "My purchases".',
    vacioTitulo: "You haven't requested any coffee yet",
    vacioTexto: 'In "Available coffee", press "I\'m interested" on the lot you like.',
    verCafe: 'See the available coffee',
    cafe: 'Coffee',
    muestra: 'Sample',
    msnm: 'masl',
    pedido: 'Requested',
    enviarA: 'Send to',
    tu: 'You',
    cooperativa: 'The cooperative',
    oferta: "The cooperative's offer",
    embarque: 'Shipment',
    validaHasta: 'Valid until',
    vencio: 'Expired on',
    vencidaAyuda: 'This offer has expired. If you are still interested, cancel it and request the lot again.',
    aceptaste: f => `You accepted the offer on ${f}. The cooperative is preparing the sale and will let you know.`,
    tuCata: 'Your cupping of the sample',
    tuPuntaje: p => `${p} points`,
    recibida: f => `You received it on ${f}.`,
    tuMotivo: 'You said',
    esperando: "Waiting for the cooperative's reply. We'll let you know in the bell and by email.",
    verHistoria: 'See its story',
    pedirMuestra: 'Request sample',
    noMeConviene: "It doesn't suit me",
    aceptar: 'Accept offer',
    yaLlego: 'It arrived',
    cambiarCata: 'Edit my cupping',
    seguir: 'Track my coffee',
    cancelar: 'Cancel',
    cantidad: (kg, qq) => `${kg} kg (${qq} quintals)`,
    aceptarTitulo: 'Accept the offer',
    aceptarTexto: (precio, lote) => `You agree to buy lot ${lote} at ${precio}. The cooperative will prepare the sale and let you know when it ships.`,
    siAcepto: 'Yes, I accept',
    no: 'No',
    rechazarTitulo: "It doesn't suit me",
    rechazarTexto: 'If you like, tell the cooperative why (for example the price or the date), so they can send you another offer.',
    rechazarEjemplo: 'Optional',
    enviarRespuesta: 'Send',
    cancelarTitulo: 'Cancel request',
    cancelarTexto: lote => `Cancel your request for lot ${lote}? The cooperative will no longer see it as pending.`,
    siCancelar: 'Yes, cancel',
    muestraTitulo: 'What did you think of the sample?',
    muestraAyuda: 'Record your own cupping score if you cupped it. The cooperative and the producer can see it; it helps you decide whether to buy the lot.',
    puntajeLabel: 'Your score (optional)',
    puntajeHint: 'SCA scale from 0 to 100; 80 and above is specialty coffee',
    notasLabel: 'Notes (optional)',
    notasEjemplo: 'For example: floral, bright acidity, medium body…',
    puntajeMal: 'The score goes from 0 to 100.',
    volver: 'Back',
    guardar: 'Save',
    errorRed: 'It did not work. Check your connection.',
    errorCarga: 'Your requests could not be loaded. Check your connection.',
    estados: {
      pendiente: 'Waiting for reply',
      respondido: 'Replied',
      ofertado: 'You have an offer',
      ofertaVencida: 'Offer expired',
      aceptado: 'Offer accepted',
      vendido: "It's yours",
      enviada: 'Sample on its way',
      recibida: 'Sample received',
      cerrado: 'Closed',
      cancelado: 'Cancelled'
    }
  }
})

const ESTILOS = {
  pendiente: { color: 'amber-8', icono: 'schedule' },
  respondido: { color: 'blue-7', icono: 'mark_chat_read' },
  ofertado: { color: 'green-7', icono: 'request_quote' },
  ofertaVencida: { color: 'grey-7', icono: 'timer_off' },
  aceptado: { color: 'teal-7', icono: 'handshake' },
  vendido: { color: 'green-8', icono: 'verified' },
  enviada: { color: 'indigo-6', icono: 'local_post_office' },
  recibida: { color: 'brown-7', icono: 'science' },
  cerrado: { color: 'grey-7', icono: 'block' },
  cancelado: { color: 'grey-6', icono: 'remove_shopping_cart' }
}

function estado (p) {
  const clave = p.estado === 'ofertado' && p.oferta?.vencida ? 'ofertaVencida' : p.estado
  return { ...(ESTILOS[clave] || ESTILOS.cerrado), nombre: t.value.estados[clave] || p.estado }
}

const num = (n, d = 1) => formatoNumero(n, d, localeIdioma.value)
const cantidad = qq => t.value.cantidad(num(qq * KG_QUINTAL, 0), num(qq))

function lugar (l) {
  if (!l) return ''
  return [l.municipio, l.provincia, l.departamento].filter(Boolean).filter((x, i, a) => a.indexOf(x) === i).join(', ')
}

function sePuedeCancelar (p) {
  if (p.tipo === 'muestra') return p.estado === 'pendiente'
  // la oferta vigente se contesta con "No me conviene"
  return ['pendiente', 'respondido', 'aceptado'].includes(p.estado) || (p.estado === 'ofertado' && p.oferta?.vencida)
}

// Un pedido de compra en curso, de un lote disponible, sin muestra pedida
function puedePedirMuestra (p) {
  return p.tipo !== 'muestra' && ['pendiente', 'respondido', 'ofertado'].includes(p.estado) &&
    p.lote?.disponible && !comprador.codigosMuestras.has(p.lote.codigo)
}

const dlgPedido = ref(false)
const loteMuestra = ref(null)
function pedirMuestra (p) {
  loteMuestra.value = {
    codigo: p.lote.codigo,
    variedad: p.lote.variedad,
    kg_disponibles: p.lote.kg_disponibles,
    origen: { municipio: p.lote.municipio, departamento: p.lote.departamento }
  }
  dlgPedido.value = true
}

const aceptando = ref(null)
function aceptar (p) {
  $q.dialog({
    title: t.value.aceptarTitulo,
    message: t.value.aceptarTexto(textoPrecio(p.oferta, idioma.value).principal, p.lote?.codigo),
    cancel: { label: t.value.no, flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: t.value.siAcepto, unelevated: true, noCaps: true, color: 'green-8' },
    class: 'caja-tema'
  }).onOk(async () => {
    aceptando.value = p.id
    try {
      const data = await comprador.aceptar(p.id)
      $q.notify({ type: 'positive', icon: 'handshake', message: data.message, timeout: 6000 })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.errorRed })
      comprador.cargarPedidos().catch(() => {})
    } finally {
      aceptando.value = null
    }
  })
}

function rechazar (p) {
  $q.dialog({
    title: t.value.rechazarTitulo,
    message: t.value.rechazarTexto,
    prompt: { model: '', type: 'textarea', outlined: true, maxlength: 500, placeholder: t.value.rechazarEjemplo },
    cancel: { label: t.value.volver, flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: t.value.enviarRespuesta, unelevated: true, noCaps: true, color: 'brown-8' },
    class: 'caja-tema'
  }).onOk(async (motivo) => {
    try {
      const data = await comprador.cancelar(p.id, (motivo || '').trim())
      $q.notify({ type: 'positive', message: data.message })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.errorRed })
    }
  })
}

function cancelar (p) {
  $q.dialog({
    title: t.value.cancelarTitulo,
    message: t.value.cancelarTexto(p.lote?.codigo),
    cancel: { label: t.value.no, flat: true, noCaps: true, color: 'grey-8' },
    ok: { label: t.value.siCancelar, unelevated: true, noCaps: true, color: 'negative' },
    class: 'caja-tema'
  }).onOk(async () => {
    try {
      const data = await comprador.cancelar(p.id)
      $q.notify({ type: 'positive', message: data.message })
    } catch (err) {
      $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.errorRed })
    }
  })
}

const dlgMuestra = reactive({ abierto: false, pedido: null, puntaje: null, notas: '', error: '', guardando: false })
function abrirMuestra (p) {
  Object.assign(dlgMuestra, { abierto: true, pedido: p, puntaje: p.puntaje_comprador, notas: p.notas_comprador || '', error: '', guardando: false })
}
async function guardarMuestra () {
  dlgMuestra.error = ''
  const pt = dlgMuestra.puntaje
  if (pt !== null && pt !== '' && (Number(pt) < 0 || Number(pt) > 100)) {
    dlgMuestra.error = t.value.puntajeMal
    return
  }
  dlgMuestra.guardando = true
  try {
    const data = await comprador.muestraRecibida(dlgMuestra.pedido.id, pt === '' ? null : pt, dlgMuestra.notas.trim())
    $q.notify({ type: 'positive', message: data.message })
    dlgMuestra.abierto = false
  } catch (err) {
    dlgMuestra.error = err.response?.data?.message || t.value.errorRed
  } finally {
    dlgMuestra.guardando = false
  }
}

onMounted(() => {
  comprador.cargarPedidos().catch(() => {
    $q.notify({ type: 'negative', message: t.value.errorCarga })
  })
})

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(() => comprador.cargarPedidos())

</script>

<style scoped>
.pedidos {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(340px, 1fr));
  gap: 14px;
}
@media (max-width: 420px) {
  .pedidos { grid-template-columns: 1fr; }
}
.pedido {
  border-radius: 14px;
}
.pedido--oferta {
  border-color: #43a047;
  box-shadow: 0 0 0 1px rgba(67, 160, 71, 0.35);
}
.mensaje {
  margin-top: 10px;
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
.mensaje--mio {
  background: rgba(138, 90, 30, 0.08);
}
.mensaje--respuesta {
  background: rgba(30, 136, 229, 0.1);
  border-left: 3px solid #1e88e5;
}
.oferta {
  margin-top: 10px;
  padding: 10px 12px;
  border-radius: 10px;
  background: rgba(67, 160, 71, 0.1);
  border-left: 3px solid #43a047;
}
.oferta--vencida {
  background: rgba(120, 120, 120, 0.1);
  border-left-color: #9e9e9e;
}
.oferta__precio {
  font-size: 1.15rem;
  font-weight: 700;
  color: #2e5e30;
}
html[data-tema='oscuro'] .oferta__precio {
  color: #a5d6a7;
}
.oferta--vencida .oferta__precio {
  color: #616161;
  text-decoration: line-through;
}
.oferta__datos {
  display: flex;
  flex-wrap: wrap;
  gap: 2px 14px;
  margin-top: 6px;
  font-size: .85rem;
}
.oferta__datos > div {
  display: inline-flex;
  align-items: center;
  gap: 4px;
}
.acciones {
  flex-wrap: wrap;
  gap: 6px;
}
.dialogo {
  width: 100%;
  max-width: 460px;
  border-radius: 16px;
}
</style>
