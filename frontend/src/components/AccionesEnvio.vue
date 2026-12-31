<template>
  <div class="acciones">
    <div class="acciones__fila">
      <section
        v-for="t in tarjetas" :key="t.clave"
        class="accion" :class="[`accion--${t.clave}`, { 'accion--ahora': t.clave === ahoraToca }]" :aria-label="t.titulo"
      >
        <span class="accion__icono" aria-hidden="true"><q-icon :name="t.icono" size="22px" /></span>
        <div class="accion__texto">
          <div class="accion__titulo">
            {{ t.titulo }}
            <button type="button" class="accion__ayuda" :aria-label="`¿Qué es «${t.titulo}»?`">
              <q-icon name="help_outline" size="18px" />
              <q-menu anchor="bottom middle" self="top middle" max-width="300px"><div class="q-pa-md text-body2">{{ t.ayuda }}</div></q-menu>
            </button>
          </div>
          <div class="accion__estado" :class="`accion__estado--${t.tono}`"><i class="accion__punto" aria-hidden="true" />{{ t.estado }}</div>
        </div>
        <span v-if="t.clave === ahoraToca" class="accion__sello">Toca ahora</span>
        <q-btn
          v-if="t.boton" unelevated no-caps class="accion__boton" :icon="t.boton.icono" :label="t.boton.texto"
          :loading="t.clave === 'chofer' && ocupado" @click="emit(t.boton.hacer, t.clave)"
        />
      </section>
    </div>
  </div>
</template>

<script setup>
// Lo que se hace con un envío, en tres tarjetas del mismo tamaño: el enlace
// del chofer, la entrega y los documentos. Cada una dice cómo va, y la que
// toca ahora se ve en verde. El detalle se abre en una ventana ("abrir").
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { diaLargo, textosViaje } from '@/utils/viaje'

const props = defineProps({
  lote: { type: Object, required: true },
  estado: { type: String, default: null }, // la última etapa del envío
  seguimiento: { type: Object, default: null }, // lo último que se supo (GPS, pasos)
  ocupado: { type: Boolean, default: false } // creando o pidiendo el enlace
})
const emit = defineEmits(['crear-enlace', 'subir-fotos', 'subir-documento', 'abrir'])

// Los que pide la salida del café de Bolivia; los demás se cuentan aparte
const PRINCIPALES = ['fitosanitario', 'certificado_origen', 'declaracion_aduana']
const SIN_SENAL_MIN = 120

// "visto hace 5 min" tiene que avanzar aunque no llegue nada nuevo
const ahora = ref(Date.now())
let reloj = null
onMounted(() => { reloj = setInterval(() => { ahora.value = Date.now() }, 30000) })
onBeforeUnmount(() => clearInterval(reloj))

const x = computed(() => props.lote.exportacion)
const entregado = computed(() => props.estado === 'entregado')
const pasoHecho = clave => !!props.seguimiento?.viaje?.pasos?.find(p => p.clave === clave)?.hecho
const enCamino = computed(() => !!x.value?.chofer_acepto_el || ['en_transito', 'en_aduana'].includes(props.estado) || !!props.seguimiento?.viaje?.salio)

const chofer = computed(() => {
  const ver = { texto: 'Ver', icono: 'visibility', hacer: 'abrir' }
  if (entregado.value) return { estado: 'Viaje terminado', tono: 'bien' }
  if (!x.value.enlace_chofer_activo) {
    return { estado: 'Sin enlace todavía', tono: 'falta', boton: { texto: 'Crear enlace', icono: 'add_link', hacer: 'crear-enlace' } }
  }
  if (x.value.medio_transporte === 'barco' && pasoHecho('puerto')) return { estado: 'Ya dejó la carga en el puerto', tono: 'bien', boton: ver }
  if (!x.value.chofer_acepto_el) return { estado: 'Falta que el chofer acepte', tono: 'aviso', boton: { texto: 'Enviar enlace', icono: 'send', hacer: 'abrir' } }
  const hora = props.seguimiento?.ultima_posicion_gps?.hora
  if (!hora) return { estado: 'Aceptó compartir su ubicación', tono: 'bien', boton: ver }
  const minutos = Math.max(0, Math.round((ahora.value - new Date(hora).getTime()) / 60000))
  const hace = textosViaje('es').hace(minutos)
  return minutos >= SIN_SENAL_MIN
    ? { estado: `Sin señal: se vio ${hace}`, tono: 'mal', boton: ver }
    : { estado: `Compartiendo, visto ${hace}`, tono: 'bien', boton: ver }
})

const entrega = computed(() => {
  const fotos = props.lote.fotos_entrega?.length || 0
  const boton = fotos
    ? { texto: fotos === 1 ? 'Ver 1 foto' : `Ver ${fotos} fotos`, icono: 'photo_library', hacer: 'abrir' }
    : { texto: 'Subir foto', icono: 'add_a_photo', hacer: 'subir-fotos' }
  if (!entregado.value) return { estado: 'Todavía no se entregó', tono: 'falta', boton }
  if (x.value.recibido_el) {
    if (x.value.llegada === 'con_problemas') return { estado: 'Llegó con problemas', tono: 'mal', boton }
    const dia = props.lote.envios?.find(e => e.estado === 'entregado')?.fecha
    return { estado: dia ? `Entregado el ${diaLargo(`${dia.slice(0, 10)}T12:00:00-04:00`)}` : 'Entregado', tono: 'bien', boton }
  }
  return x.value.cuenta_comprador
    ? { estado: 'Falta que el comprador confirme', tono: 'aviso', boton }
    : { estado: 'Entregado', tono: 'bien', boton }
})

const documentos = computed(() => {
  const docs = props.lote.documentos || []
  const listos = PRINCIPALES.filter(t => docs.some(d => d.tipo === t)).length
  const otros = docs.filter(d => !PRINCIPALES.includes(d.tipo)).length
  return {
    estado: `${listos} de ${PRINCIPALES.length} subidos${otros ? ` y ${otros} más` : ''}`,
    tono: listos === PRINCIPALES.length ? 'bien' : 'falta',
    boton: docs.length ? { texto: 'Ver documentos', icono: 'folder_open', hacer: 'abrir' } : { texto: 'Subir documento', icono: 'upload_file', hacer: 'subir-documento' }
  }
})

const tarjetas = computed(() => [
  ...(x.value
    ? [
        {
          clave: 'chofer',
          titulo: 'Chofer en vivo',
          icono: 'my_location',
          ayuda: 'Crea un enlace y mándaselo al chofer por WhatsApp. Lo abre en su celular, sin cuenta, y si está de acuerdo toca «Acepto y empiezo». Así ves en el mapa por dónde va.',
          ...chofer.value
        },
        {
          clave: 'entrega',
          titulo: 'Entrega',
          icono: 'where_to_vote',
          ayuda: x.value.cuenta_comprador
            ? 'Cuando el comprador toca «Ya me llegó» en su cuenta, el envío pasa solo a Entregado y te avisamos en la campana. Las fotos de los sacos quedan de prueba.'
            : 'Este comprador no tiene cuenta: cuando te avise que le llegó, agrega el estado «Entregado» con una foto de los sacos.',
          ...entrega.value
        }
      ]
    : []),
  {
    clave: 'documentos',
    titulo: 'Documentos',
    icono: 'description',
    ayuda: 'Certificado fitosanitario (SENASAG), certificado de origen (SENAVEX) y declaración de exportación (Aduana Nacional). También puedes subir otros. Los que marques como públicos los puede descargar el comprador desde el QR.',
    ...documentos.value
  }
])

// Primero el chofer; cuando ya va en camino, la entrega; después nada
const ahoraToca = computed(() => {
  if (!x.value) return null
  if (entregado.value) return x.value.recibido_el || !x.value.cuenta_comprador ? null : 'entrega'
  return enCamino.value ? 'entrega' : 'chofer'
})
</script>

<style scoped>
.acciones {
  container-type: inline-size;
}
.acciones__fila {
  display: grid;
  grid-auto-rows: 1fr; /* todas del alto de la más alta */
  gap: 10px;
}
/* Celular: una debajo de otra, bajitas, con el botón al costado */
.accion {
  position: relative;
  display: grid;
  grid-template-columns: auto minmax(0, 1fr) auto;
  gap: 4px 10px;
  align-items: center;
  min-height: 72px;
  padding: 10px 12px;
  border: 1px solid rgba(184, 132, 42, 0.45);
  border-radius: 16px;
  background: #fffaf0;
  color: #3e2723;
  box-shadow: 0 2px 8px rgba(94, 60, 20, 0.12);
}
.accion__icono {
  display: grid;
  place-items: center;
  width: 40px;
  height: 40px;
  border-radius: 12px;
  background: #f3e2bd;
  color: #7a4a12;
}
.accion--documentos .accion__icono {
  background: #dfe9f3;
  color: #1f4e79;
}
.accion--chofer .accion__icono,
.accion--entrega .accion__icono {
  background: #dcefdc;
  color: #1b5e20;
}
.accion__titulo {
  display: flex;
  gap: 2px;
  align-items: center;
  font-weight: 700;
  line-height: 1.25;
}
.accion__ayuda {
  display: grid;
  place-items: center;
  flex: none;
  width: 28px;
  height: 28px;
  margin: -4px 0;
  padding: 0;
  border: 0;
  border-radius: 50%;
  background: transparent;
  color: inherit;
  opacity: 0.65;
  cursor: pointer;
}
.accion__ayuda:hover {
  opacity: 1;
}
.accion__ayuda:focus-visible {
  outline: 2px solid currentColor;
  opacity: 1;
}
.accion__estado {
  margin-top: 1px;
  font-size: 0.84rem;
  line-height: 1.3;
  color: #6d4c41;
}
.accion__punto {
  display: inline-block;
  width: 8px;
  height: 8px;
  margin-right: 6px;
  border-radius: 50%;
  background: #a1887f;
}
.accion__estado--bien {
  color: #1b5e20;
}
.accion__estado--bien .accion__punto {
  background: #2e7d32;
}
.accion__estado--aviso {
  color: #8a4b00;
}
.accion__estado--aviso .accion__punto {
  background: #f59e0b;
}
.accion__estado--mal {
  color: #b71c1c;
}
.accion__estado--mal .accion__punto {
  background: #d32f2f;
}
.accion__boton {
  min-height: 40px;
  padding: 0 12px;
  border-radius: 12px;
  background: #5d4037;
  color: #fff;
  font-weight: 600;
}
.accion__sello {
  display: none;
}
/* La que toca ahora: solo cambia el color, nunca el tamaño */
.accion--ahora {
  border-color: #1b5e20;
  background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%);
  color: #fff;
  box-shadow: 0 4px 14px rgba(27, 94, 32, 0.35);
}
.accion--ahora .accion__icono {
  background: rgba(255, 255, 255, 0.2);
  color: #fff;
}
.accion--ahora .accion__estado {
  color: #f1f8e9;
}
.accion--ahora .accion__punto {
  background: #ffd54f;
}
.accion--ahora .accion__estado--bien .accion__punto {
  background: #b9f6ca;
}
.accion--ahora .accion__estado--mal .accion__punto {
  background: #ff8a80;
}
.accion--ahora .accion__boton {
  background: #fff;
  color: #1b5e20;
}
@container (max-width: 659px) {
  .accion__boton :deep(.q-icon) {
    display: none;
  }
}
/* Computadora y tableta: las tres en una fila, iguales */
@container (min-width: 660px) {
  .acciones__fila {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 14px;
  }
  .accion {
    grid-template-columns: auto minmax(0, 1fr);
    grid-template-rows: 1fr auto;
    gap: 12px;
    padding: 14px;
  }
  .accion__icono,
  .accion__texto {
    align-self: start;
  }
  .accion__boton {
    grid-column: 1 / -1;
  }
}
@container (min-width: 860px) {
  .accion__sello {
    position: absolute;
    top: 14px;
    right: 14px;
    display: block;
    padding: 2px 9px;
    border-radius: 999px;
    background: rgba(255, 255, 255, 0.22);
    font-size: 0.72rem;
    font-weight: 700;
  }
}
html[data-tema="oscuro"] .accion {
  border-color: rgba(224, 168, 74, 0.35);
  background: #3a2c1f;
  color: #f3e9dc;
  box-shadow: none;
}
html[data-tema="oscuro"] .accion__estado {
  color: #cabfae;
}
html[data-tema="oscuro"] .accion__estado--bien {
  color: #a5d6a7;
}
html[data-tema="oscuro"] .accion__estado--aviso {
  color: #ffd180;
}
html[data-tema="oscuro"] .accion__estado--mal {
  color: #ef9a9a;
}
html[data-tema="oscuro"] .accion__estado--bien .accion__punto {
  background: #66bb6a;
}
html[data-tema="oscuro"] .accion__boton {
  background: #e0a84a;
  color: #2a1f18;
}
html[data-tema="oscuro"] .accion--ahora {
  border-color: #66bb6a;
  background: linear-gradient(135deg, #2e7d32 0%, #1b5e20 100%);
  color: #fff;
}
html[data-tema="oscuro"] .accion--ahora .accion__estado {
  color: #f1f8e9;
}
html[data-tema="oscuro"] .accion--ahora .accion__boton {
  background: #fff;
  color: #1b5e20;
}
</style>
