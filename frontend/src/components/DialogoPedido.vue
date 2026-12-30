<template>
  <!-- "Me interesa este café" o "Primero quiero una muestra": le llega al Administrador -->
  <q-dialog :model-value="modelValue" @update:model-value="v => emit('update:modelValue', v)" @before-show="preparar" @hide="limpiar">
    <q-card class="caja-tema dialogo-pedido">
      <q-card-section class="row items-start no-wrap q-gutter-sm">
        <q-avatar color="brown-8" text-color="white" :icon="tipo === 'muestra' ? 'science' : 'shopping_bag'" size="40px" />
        <div class="col">
          <div class="text-h6 text-brown-9">{{ tipo === 'muestra' ? t.tituloMuestra : t.titulo }}</div>
          <div class="text-caption text-grey-7">
            {{ lote?.variedad || t.lote }} · {{ lote?.codigo }}
            <template v-if="lugar"> · {{ lugar }}</template>
          </div>
        </div>
      </q-card-section>

      <q-card-section class="q-pt-none">
        <div v-if="esEjemplo(lote?.codigo)" class="aviso-ejemplo" role="note">
          <q-icon name="info" size="18px" /> <span>{{ t.esEjemplo }}</span>
        </div>
        <q-btn-toggle
          v-model="tipo"
          spread
          no-caps
          unelevated
          rounded
          toggle-color="brown-8"
          color="grey-3"
          text-color="brown-9"
          class="q-mb-md tipo-toggle"
          :options="[
            { label: t.quieroComprar, value: 'compra', icon: 'shopping_bag', disable: yaCompra },
            { label: t.quieroMuestra, value: 'muestra', icon: 'science', disable: yaMuestra }
          ]"
        />

        <div class="text-body2 text-grey-8 q-mb-md">
          <template v-if="tipo === 'muestra'">{{ t.ayudaMuestra }}</template>
          <template v-else>{{ t.ayudaCompra }}</template>
        </div>

        <template v-if="tipo === 'compra'">
          <div class="row q-col-gutter-sm items-start q-mb-md">
            <div class="col">
              <q-input
                v-model.number="cantidad"
                type="number"
                outlined
                dense
                :min="unidad === 'kg' ? 23 : 0.5"
                :step="unidad === 'kg' ? 1 : 0.5"
                :label="t.cuanto"
                :hint="hintCantidad"
                :suffix="unidad"
              />
            </div>
            <div class="col-auto">
              <q-btn-toggle
                v-model="unidad"
                dense
                no-caps
                unelevated
                toggle-color="brown-7"
                color="grey-3"
                text-color="brown-9"
                :options="[{ label: 'kg', value: 'kg' }, { label: 'qq', value: 'qq' }]"
                :aria-label="t.unidad"
                class="q-mt-xs"
              />
            </div>
          </div>
        </template>
        <q-input
          v-else
          v-model="direccion"
          type="textarea"
          outlined
          dense
          autogrow
          maxlength="500"
          :label="t.direccion"
          :placeholder="t.direccionEjemplo"
          class="q-mb-md"
        />

        <q-input
          v-model="mensaje"
          type="textarea"
          outlined
          dense
          autogrow
          maxlength="1000"
          :label="t.mensaje"
          :placeholder="tipo === 'muestra' ? t.mensajeMuestra : t.mensajeCompra"
        />
        <div v-if="error" class="text-negative text-caption q-mt-sm" role="alert">{{ error }}</div>
      </q-card-section>

      <q-card-actions align="right" class="q-px-md q-pb-md">
        <q-btn flat no-caps color="grey-8" :label="t.cancelar" v-close-popup :disable="enviando" />
        <q-btn unelevated no-caps color="brown-8" icon="send" :label="tipo === 'muestra' ? t.pedirMuestra : t.enviar" :loading="enviando" @click="enviar" />
      </q-card-actions>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { ref, computed } from 'vue'
import { useQuasar } from 'quasar'
import { useCompradorStore } from '@/stores/comprador'
import { aQuintales, formatoNumero, KG_QUINTAL, esEjemplo } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos } from '@/utils/idioma'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // { codigo, variedad, kg_disponibles, origen: { municipio, departamento } }
  lote: { type: Object, default: null },
  // Abrir directo en "Primero quiero una muestra"
  tipoInicial: { type: String, default: 'compra' }
})
const emit = defineEmits(['update:modelValue', 'enviado'])

const $q = useQuasar()
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Me interesa este café',
    tituloMuestra: 'Pedir una muestra',
    lote: 'Lote',
    esEjemplo: 'Este café es un ejemplo, no existe. Puedes pedirlo para probar cómo funciona.',
    quieroComprar: 'Quiero comprarlo',
    quieroMuestra: 'Primero una muestra',
    ayudaCompra: 'Tu pedido le llega a la cooperativa. Te contesta por aquí (en "Mis pedidos" y en la campana) con el precio y cómo sería la entrega, y tú decides si aceptas.',
    ayudaMuestra: 'La cooperativa te manda un poco de este café para que lo pruebes antes de comprar. Cuando te llegue, puedes anotar tu propio puntaje.',
    cuanto: '¿Cuánto quieres? (opcional)',
    unidad: 'Unidad',
    hayKg: (kg, qq) => `Hay ${kg} kg disponibles (${qq} qq; 1 quintal = 46 kg)`,
    sinDato: '1 quintal = 46 kg',
    equivale: (kg, qq) => `= ${kg} kg (${qq} qq)`,
    direccion: '¿A dónde te mandamos la muestra?',
    direccionEjemplo: 'Empresa, calle y número, ciudad, código postal y país',
    mensaje: 'Mensaje (opcional)',
    mensajeCompra: 'Por ejemplo: ¿precio puesto en Arica?, fecha de entrega…',
    mensajeMuestra: 'Por ejemplo: con 300 g nos alcanza; tostado o en verde…',
    cancelar: 'Cancelar',
    enviar: 'Enviar pedido',
    pedirMuestra: 'Pedir muestra',
    minimo: 'La cantidad mínima es medio quintal (23 kg).',
    faltaDireccion: 'Escribe a dónde te mandamos la muestra.',
    errorRed: 'No se pudo enviar. Revisa tu conexión.'
  },
  en: {
    titulo: "I'm interested in this coffee",
    tituloMuestra: 'Request a sample',
    lote: 'Lot',
    esEjemplo: 'This coffee is an example, it does not exist. You can request it to try how it works.',
    quieroComprar: 'I want to buy it',
    quieroMuestra: 'A sample first',
    ayudaCompra: 'Your request goes to the cooperative. They reply here (in "My requests" and the bell) with the price and delivery terms, and you decide whether to accept.',
    ayudaMuestra: 'The cooperative sends you some of this coffee to taste before buying. When it arrives, you can record your own cupping score.',
    cuanto: 'How much do you want? (optional)',
    unidad: 'Unit',
    hayKg: (kg, qq) => `${kg} kg available (${qq} quintals; 1 quintal = 46 kg)`,
    sinDato: '1 quintal = 46 kg',
    equivale: (kg, qq) => `= ${kg} kg (${qq} quintals)`,
    direccion: 'Where should we send the sample?',
    direccionEjemplo: 'Company, street and number, city, postcode and country',
    mensaje: 'Message (optional)',
    mensajeCompra: 'For example: FOB Arica price?, delivery date…',
    mensajeMuestra: 'For example: 300 g is enough; roasted or green…',
    cancelar: 'Cancel',
    enviar: 'Send request',
    pedirMuestra: 'Request sample',
    minimo: 'The minimum is half a quintal (23 kg).',
    faltaDireccion: 'Tell us where to send the sample.',
    errorRed: 'It could not be sent. Check your connection.'
  }
})

const tipo = ref('compra')
const unidad = ref(idioma.value === 'en' ? 'kg' : 'qq')
const cantidad = ref(null)
const direccion = ref('')
const mensaje = ref('')
const error = ref('')
const enviando = ref(false)

// Lo que ya pidió de este lote (no se repite)
const yaCompra = computed(() => !!props.lote && comprador.codigosPedidos.has(props.lote.codigo))
const yaMuestra = computed(() => !!props.lote && comprador.codigosMuestras.has(props.lote.codigo))

const lugar = computed(() => {
  const o = props.lote?.origen || {}
  return [o.municipio, o.departamento].filter(Boolean).join(', ')
})

const num = (n, d = 1) => formatoNumero(n, d, localeIdioma.value)

const kgPedidos = computed(() => {
  const c = Number(cantidad.value)
  if (!c) return 0
  return unidad.value === 'kg' ? c : c * KG_QUINTAL
})

const hintCantidad = computed(() => {
  if (kgPedidos.value) return t.value.equivale(num(kgPedidos.value, 0), num(aQuintales(kgPedidos.value)))
  const kg = props.lote?.kg_disponibles
  return kg ? t.value.hayKg(num(kg, 0), num(aQuintales(kg))) : t.value.sinDato
})

function preparar () {
  let inicial = props.tipoInicial === 'muestra' ? 'muestra' : 'compra'
  if (inicial === 'compra' && yaCompra.value) inicial = 'muestra'
  if (inicial === 'muestra' && yaMuestra.value) inicial = 'compra'
  tipo.value = inicial
  unidad.value = idioma.value === 'en' ? 'kg' : 'qq'
}

function limpiar () {
  cantidad.value = null
  direccion.value = ''
  mensaje.value = ''
  error.value = ''
}

async function enviar () {
  error.value = ''
  if (tipo.value === 'compra' && kgPedidos.value && kgPedidos.value < KG_QUINTAL / 2) {
    error.value = t.value.minimo
    return
  }
  if (tipo.value === 'muestra' && !direccion.value.trim()) {
    error.value = t.value.faltaDireccion
    return
  }
  enviando.value = true
  try {
    const data = await comprador.pedir(props.lote.codigo, {
      tipo: tipo.value,
      // El servidor guarda quintales: se convierte si escribió kilos
      cantidadQq: kgPedidos.value ? Math.round(aQuintales(kgPedidos.value) * 100) / 100 : null,
      direccion: direccion.value.trim(),
      mensaje: mensaje.value.trim()
    })
    $q.notify({ type: 'positive', icon: 'check_circle', message: data.message, timeout: 5000 })
    emit('enviado', data.pedido)
    emit('update:modelValue', false)
  } catch (err) {
    error.value = err.response?.data?.message || t.value.errorRed
  } finally {
    enviando.value = false
  }
}
</script>

<style scoped>
.aviso-ejemplo {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  margin-bottom: 12px;
  padding: 8px 12px;
  border-radius: 10px;
  background: #5a3a12;
  color: #fff6e8;
  font-size: .88rem;
}
.dialogo-pedido {
  width: 100%;
  max-width: 480px;
  border-radius: 16px;
}
.tipo-toggle :deep(.q-btn) {
  padding: 6px 10px;
}
</style>
