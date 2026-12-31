<template>
  <section v-if="viaje?.pasos?.length" class="pasos" :aria-label="t.pasosTitulo">
    <div class="pasos__titulo">{{ t.pasosTitulo }}</div>
    <div v-if="!viaje.salio" class="pasos__nota">{{ t.pasosHoy }}</div>
    <ol class="pasos__lista">
      <li v-for="p in pasos" :key="p.clave" class="paso" :class="{ 'paso--hecho': p.hecho, 'paso--sigue': p.sigue }">
        <span class="paso__punto" aria-hidden="true"><q-icon :name="p.hecho ? 'check' : p.icono" :size="p.hecho ? '18px' : '16px'" /></span>
        <div class="paso__texto">
          <div class="paso__nombre">{{ p.nombre }}</div>
          <div v-if="p.hecho" class="paso__fecha">
            <b>{{ p.real }}</b><span v-if="p.calculada" class="paso__calculada"> · {{ p.calculada }}</span>
          </div>
          <div v-else class="paso__fecha" :class="{ 'paso__fecha--pasada': p.pasada }">{{ p.calculada || t.sinFecha }}</div>
          <div v-if="p.pruebas.length" class="paso__pruebas">
            <span v-for="x in p.pruebas" :key="x.clave" class="prueba"><q-icon :name="x.icono" size="13px" />{{ x.texto }}</span>
          </div>
          <div v-else-if="p.hecho" class="paso__deducido">{{ t.deducido }}</div>
        </div>
      </li>
    </ol>
  </section>
</template>

<script setup>
// Los pasos del viaje de un lote (parcela, frontera, puerto, barco, destino,
// entregado), cada uno con su fecha calculada, la real y quién lo comprobó.
import { computed } from 'vue'
import { diaCorto, nombrePuerto, textosViaje, yaPaso } from '@/utils/viaje'

const props = defineProps({
  viaje: { type: Object, default: null },
  exportacion: { type: Object, default: null },
  idioma: { type: String, default: 'es' },
  quien: { type: String, default: '' } // 'comprador' | 'cooperativa': lo suyo dice "Tú"
})

const ICONOS = { parcela: 'agriculture', frontera: 'fence', puerto: 'anchor', barco: 'directions_boat', destino: 'flag', entregado: 'where_to_vote' }
const ICONOS_PRUEBA = { gps: 'my_location', cooperativa: 'groups', comprador: 'verified_user', foto: 'photo_camera' }
const t = computed(() => textosViaje(props.idioma))

function nombre (p) {
  const verbo = t.value.pasos[p.clave]?.[p.hecho ? 1 : 0] || p.clave
  const lugar = String(p.lugar || '').split(',')[0].trim()
  if (p.clave === 'puerto') return `${verbo} ${nombrePuerto(p.lugar, props.idioma) || t.value.puertoSolo}`
  if (p.clave === 'destino') return `${verbo} ${lugar || t.value.costa(props.exportacion?.pais_destino)}`
  if (p.clave === 'entregado') return `${verbo} ${lugar}`
  if (p.clave === 'barco') return verbo
  return lugar ? `${verbo} (${lugar})` : verbo
}

const pasos = computed(() => {
  const lista = props.viaje?.pasos || []
  const sigue = lista.findIndex(p => !p.hecho)
  return lista.map((p, i) => {
    const calculada = diaCorto(p.fecha_calculada, props.idioma)
    const pasada = !p.hecho && yaPaso(p.fecha_calculada)
    const real = diaCorto(p.fecha_real, props.idioma, p.con_hora)
    return {
      clave: p.clave,
      hecho: p.hecho,
      sigue: i === sigue && props.viaje.salio,
      icono: ICONOS[p.clave] || 'place',
      nombre: nombre(p),
      real: p.hecho ? (p.exacta ? t.value.real(real) : t.value.aMasTardar(real)) : '',
      calculada: calculada ? (pasada ? t.value.debia(calculada) : t.value.calc(calculada)) : '',
      pasada,
      pruebas: p.pruebas.map(clave => ({
        clave,
        icono: ICONOS_PRUEBA[clave] || 'check',
        texto: (clave === props.quien && t.value.yo[clave]) || t.value.pruebas[clave] || clave
      }))
    }
  })
})
</script>

<style scoped>
.pasos {
  color: #3e2723;
}
.pasos__titulo {
  font-weight: 600;
  color: #4a3a2a;
}
.pasos__nota {
  margin-top: 2px;
  font-size: 0.8rem;
  color: #6d4c41;
}
.pasos__lista {
  margin: 10px 0 0;
  padding: 0;
  list-style: none;
}
.paso {
  position: relative;
  display: flex;
  gap: 12px;
  padding-bottom: 14px;
}
/* la línea que une un paso con el siguiente: entera si ya pasó, punteada si falta */
.paso:not(:last-child)::before {
  content: '';
  position: absolute;
  top: 30px;
  bottom: 0;
  left: 14px;
  border-left: 2px dashed #b8a48c;
}
.paso--hecho:not(:last-child)::before {
  border-left: 3px solid #43a047;
  left: 13.5px;
}
.paso__punto {
  flex: none;
  display: grid;
  place-items: center;
  width: 30px;
  height: 30px;
  border: 2px dashed #a1887f;
  border-radius: 50%;
  color: #795548;
}
.paso--hecho .paso__punto {
  border: 2px solid #2e7d32;
  background: #2e7d32;
  color: #fff;
}
.paso--sigue .paso__punto {
  border: 2px solid #e09a1a;
  color: #a86b00;
  background: rgba(255, 193, 7, 0.16);
}
.paso__texto {
  min-width: 0;
  padding-top: 3px;
}
.paso__nombre {
  font-weight: 600;
  line-height: 1.3;
}
.paso__fecha {
  margin-top: 1px;
  font-size: 0.85rem;
  color: #6d4c41;
}
.paso__fecha b {
  font-weight: 600;
  color: #1b5e20;
}
.paso__fecha--pasada {
  color: #b23c00;
}
.paso__pruebas {
  display: flex;
  flex-wrap: wrap;
  gap: 4px 6px;
  margin-top: 5px;
}
.prueba {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  padding: 2px 8px;
  border-radius: 999px;
  background: rgba(46, 125, 50, 0.12);
  color: #1b5e20;
  font-size: 0.74rem;
  font-weight: 600;
}
.paso__deducido {
  margin-top: 2px;
  font-size: 0.78rem;
  color: #6d4c41;
}
html[data-tema="oscuro"] .pasos {
  color: #f0e6d8;
}
html[data-tema="oscuro"] .pasos__titulo {
  color: #f0dfc0;
}
html[data-tema="oscuro"] .pasos__nota,
html[data-tema="oscuro"] .paso__fecha,
html[data-tema="oscuro"] .paso__deducido {
  color: #cabfae;
}
html[data-tema="oscuro"] .paso__punto {
  border-color: #8d7a66;
  color: #d7c4a8;
}
html[data-tema="oscuro"] .paso--hecho .paso__punto {
  border-color: #43a047;
  background: #2e7d32;
  color: #fff;
}
html[data-tema="oscuro"] .paso--sigue .paso__punto {
  border-color: #e0a84a;
  color: #ffd180;
}
html[data-tema="oscuro"] .paso__fecha b {
  color: #a5d6a7;
}
html[data-tema="oscuro"] .paso__fecha--pasada {
  color: #ffab91;
}
html[data-tema="oscuro"] .prueba {
  background: rgba(102, 187, 106, 0.18);
  color: #a5d6a7;
}
</style>
