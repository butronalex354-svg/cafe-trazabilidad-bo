<template>
  <!-- Dos o tres cafés lado a lado -->
  <q-dialog :model-value="modelValue" :maximized="$q.screen.lt.sm" @update:model-value="v => emit('update:modelValue', v)">
    <q-card class="caja-tema comparador" :style="{ '--n': lotes.length }">
      <div class="comparador__arriba">
        <div>
          <div class="text-h6 text-brown-9">{{ t.titulo }}</div>
          <div class="text-caption text-grey-7">{{ t.ayuda }}</div>
        </div>
        <q-space />
        <q-btn v-close-popup flat round dense icon="close" color="brown-8" :aria-label="t.cerrar" />
      </div>

      <div class="comparador__cuerpo">
        <table class="tabla">
          <thead>
            <tr>
              <td class="tabla__esquina" />
              <th v-for="l in lotes" :key="l.codigo" scope="col">
                <div class="tabla__variedad text-brown-9">{{ l.variedad || t.cafe }}</div>
                <div class="tabla__lugar text-grey-8">{{ l.origen.municipio || l.origen.departamento || 'Bolivia' }}</div>
                <span v-if="esEjemplo(l.codigo)" class="tabla__ejemplo">{{ t.ejemplo }}</span>
              </th>
            </tr>
          </thead>
          <tbody>
            <tr v-for="f in filas" :key="f.nombre">
              <th scope="row">{{ f.nombre }}</th>
              <td v-for="(v, i) in f.valores" :key="i" :class="{ 'tabla__mejor': f.mejor[i] }">
                <span class="tabla__valor">{{ v.texto }}</span>
                <small v-if="v.nota" class="text-grey-8">{{ v.nota }}</small>
              </td>
            </tr>
            <tr class="tabla__botones">
              <th scope="row"><span class="solo-lector">{{ t.acciones }}</span></th>
              <td v-for="l in lotes" :key="l.codigo">
                <q-btn
                  v-if="l.disponible && !comprador.codigosPedidos.has(l.codigo)"
                  unelevated no-caps dense color="brown-8" :label="t.meInteresa" class="full-width q-mb-xs" @click="emit('pedir', l)"
                />
                <div v-else class="text-caption q-mb-xs" :class="l.disponible ? 'text-green-8' : 'text-grey-7'">{{ l.disponible ? t.yaPediste : t.vendido }}</div>
                <q-btn outline no-caps dense color="brown-8" :label="t.verMas" class="full-width" :to="`/trazabilidad/${l.codigo}`" />
              </td>
            </tr>
          </tbody>
        </table>
      </div>
    </q-card>
  </q-dialog>
</template>

<script setup>
import { computed } from 'vue'
import { useCompradorStore } from '@/stores/comprador'
import { formatoNumero, nivelSca, nombreProceso, nombreCertificacion, esEjemplo } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos, fechaIdioma } from '@/utils/idioma'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  // De 2 a 3 tarjetas de GET /catalogo
  lotes: { type: Array, required: true }
})
const emit = defineEmits(['update:modelValue', 'pedir'])
const comprador = useCompradorStore()

const t = useTextos({
  es: {
    titulo: 'Comparar cafés',
    ayuda: 'En dorado, el valor más alto de cada fila.',
    cerrar: 'Cerrar',
    cafe: 'Café',
    ejemplo: 'Ejemplo',
    puntaje: 'Calidad en taza',
    puntos: 'puntos',
    altura: 'Altura',
    msnm: 'msnm',
    proceso: 'Proceso',
    kilos: 'Kilos disponibles',
    sabor: 'Sabor',
    criba: 'Tamaño del grano',
    cribaN: n => `Criba ${n}`,
    certificaciones: 'Certificaciones',
    ninguna: 'Ninguna',
    bosque: 'Sin deforestación',
    si: 'Sí, revisado',
    sinDato: 'Sin dato',
    cosecha: 'Cosecha',
    productor: 'Productor',
    acciones: 'Acciones',
    meInteresa: 'Me interesa',
    yaPediste: 'Ya lo pediste',
    vendido: 'Ya vendido',
    verMas: 'Ver más'
  },
  en: {
    titulo: 'Compare coffees',
    ayuda: 'In gold, the highest value in each row.',
    cerrar: 'Close',
    cafe: 'Coffee',
    ejemplo: 'Example',
    puntaje: 'Cup quality',
    puntos: 'points',
    altura: 'Altitude',
    msnm: 'masl',
    proceso: 'Process',
    kilos: 'Kilos available',
    sabor: 'Taste',
    criba: 'Bean size',
    cribaN: n => `Screen ${n}`,
    certificaciones: 'Certifications',
    ninguna: 'None',
    bosque: 'Deforestation-free',
    si: 'Yes, checked',
    sinDato: 'No data',
    cosecha: 'Harvest',
    productor: 'Producer',
    acciones: 'Actions',
    meInteresa: "I'm interested",
    yaPediste: 'Already requested',
    vendido: 'Sold',
    verMas: 'See more'
  }
})

const num = (n, d = 0) => formatoNumero(n, d, localeIdioma.value)
const filas = computed(() => {
  const T = t.value
  const texto = (nombre, f) => ({
    nombre,
    valores: props.lotes.map(l => { const v = f(l); return v && typeof v === 'object' ? v : { texto: v || T.sinDato } }),
    mejor: []
  })
  // Con números se resalta el más alto (si todos son iguales, ninguno)
  const numero = (nombre, dato, mostrar) => {
    const datos = props.lotes.map(l => (dato(l) === null || dato(l) === undefined ? null : Number(dato(l))))
    const reales = datos.filter(d => d !== null)
    const maximo = Math.max(...reales)
    const distintos = new Set(datos).size > 1
    return {
      nombre,
      valores: datos.map((d, i) => (d === null ? { texto: T.sinDato } : mostrar(d, props.lotes[i]))),
      mejor: datos.map(d => distintos && d !== null && d === maximo)
    }
  }
  return [
    numero(T.puntaje, l => l.puntaje_taza, d => ({ texto: `${num(d, 2)} ${T.puntos}`, nota: nivelSca(d, idioma.value).nombre })),
    numero(T.altura, l => l.origen.altitud_msnm, d => ({ texto: `${num(d)} ${T.msnm}` })),
    numero(T.kilos, l => l.kg_disponibles, d => ({ texto: `${num(d)} kg` })),
    texto(T.proceso, l => nombreProceso(l.proceso, idioma.value)),
    texto(T.sabor, l => l.notas_cata),
    texto(T.criba, l => l.criba && T.cribaN(l.criba)),
    texto(T.certificaciones, l => l.certificaciones.map(c => nombreCertificacion(c, idioma.value)).join(', ') || T.ninguna),
    texto(T.bosque, l => l.deforestacion === 'sin_deforestacion' && T.si),
    texto(T.cosecha, l => fechaIdioma(l.fecha_cosecha)),
    texto(T.productor, l => l.productor)
  ]
})
</script>

<style scoped>
.comparador {
  display: flex;
  flex-direction: column;
  width: 920px;
  max-width: 94vw;
  max-height: 88vh;
  border-radius: 16px;
}
.comparador__arriba {
  display: flex;
  align-items: flex-start;
  padding: 16px 18px 10px;
}
.comparador__cuerpo {
  overflow: auto;
  padding: 0 18px 18px;
}
.tabla {
  width: 100%;
  border-collapse: collapse;
  table-layout: fixed;
}
.tabla__esquina,
.tabla th[scope='row'] {
  width: 150px;
}
.tabla th,
.tabla td {
  padding: 10px;
  text-align: left;
  vertical-align: top;
  font-size: .92rem;
  overflow-wrap: anywhere;
}
.tabla tbody tr {
  border-top: 1px solid rgb(184 132 42 / 0.3);
}
.tabla th[scope='row'] {
  font-weight: 600;
  font-size: .84rem;
  opacity: .8;
}
.tabla__variedad {
  font-size: 1.15rem;
  font-weight: 700;
  line-height: 1.2;
}
.tabla__lugar {
  font-weight: 400;
  font-size: .85rem;
}
.tabla__ejemplo {
  display: inline-block;
  margin-top: 4px;
  padding: 1px 8px;
  border-radius: 999px;
  font-size: .72rem;
  font-weight: 700;
  background: #5a3a12;
  color: #fff6e8;
}
.tabla small {
  display: block;
}
.tabla__mejor .tabla__valor {
  padding: 2px 8px;
  margin-left: -8px;
  border-radius: 8px;
  font-weight: 700;
  background: #d4a62f;
  color: #1a1108;
  -webkit-box-decoration-break: clone;
  box-decoration-break: clone;
}
.solo-lector {
  position: absolute;
  width: 1px;
  height: 1px;
  overflow: hidden;
  clip-path: inset(50%);
}

/* Celular: el nombre de cada dato va arriba y los cafés abajo, a todo el ancho */
@media (max-width: 599px) {
  .comparador {
    width: 100%;
    max-width: none;
    max-height: none;
    border-radius: 0;
  }
  .comparador__cuerpo {
    padding: 0 12px 18px;
  }
  .tabla,
  .tabla thead,
  .tabla tbody {
    display: block;
  }
  .tabla tr {
    display: grid;
    grid-template-columns: repeat(var(--n), minmax(0, 1fr));
    column-gap: 10px;
    padding: 8px 0;
  }
  .tabla__esquina {
    display: none;
  }
  .tabla th,
  .tabla td {
    padding: 2px 0;
    font-size: .88rem;
  }
  .tabla th[scope='row'] {
    grid-column: 1 / -1;
    width: auto;
    font-size: .78rem;
  }
  .tabla__mejor .tabla__valor {
    margin-left: 0;
  }
}
</style>
