<template>
  <!-- Un café del catálogo en tarjeta: la usan "Café disponible", "Guardados"
       y "Productores". Debajo de los datos se puede agregar algo (slot). -->
  <q-card
    flat
    bordered
    class="caja-tema tarjeta"
    :class="{ 'tarjeta--vendido': !l.disponible }"
    :style="{ '--i': indice }"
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
        <span v-if="esEjemplo(l.codigo)" class="ejemplo">{{ t.ejemplo }}<q-tooltip>{{ t.ejemploAyuda }}</q-tooltip></span>
      </div>
      <BotonGuardar v-if="auth.rol === 'comprador'" :lote="l" class="portada__guardar" />
      <div class="portada__abajo">
        <div class="portada__nombre">
          <div class="portada__variedad">{{ l.variedad || t.cafe }}</div>
          <div class="portada__lugar"><q-icon name="place" size="15px" /> {{ lugarLote(l) || 'Bolivia' }}</div>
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
      <div v-if="notasCata(l).length" class="tarjeta__notas">
        <span v-for="n in notasCata(l)" :key="n" class="nota">{{ n }}</span>
      </div>
      <div v-else-if="l.notas_cata" class="tarjeta__frase text-grey-8">“{{ l.notas_cata }}”</div>

      <div v-if="l.certificaciones.length || l.deforestacion === 'sin_deforestacion'" class="tarjeta__sellos">
        <q-chip v-for="c in l.certificaciones" :key="c.tipo" dense outline color="green-8" icon="workspace_premium">{{ nombreCertificacion(c, idioma) }}</q-chip>
        <q-chip v-if="l.deforestacion === 'sin_deforestacion'" dense outline color="teal-8" icon="forest">{{ t.sinDeforestacion }}</q-chip>
      </div>

      <div v-if="l.productor && verProductor" class="text-caption text-grey-7 ellipsis q-mt-sm">
        <q-icon name="agriculture" size="14px" class="q-mr-xs" />
        <router-link v-if="auth.rol === 'comprador' && l.productor_id" :to="`/comprador/productores?ver=${l.productor_id}`" class="tarjeta__productor">{{ l.productor }}</router-link>
        <template v-else>{{ l.productor }}</template>
      </div>
      <slot />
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
          v-if="yaPedido"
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
          @click="emit('pedir', l)"
        />
      </template>
      <div v-else-if="!l.disponible" class="col text-center text-caption text-grey-7">{{ t.seExporto }}</div>
    </q-card-actions>
  </q-card>
</template>

<script setup>
import { computed } from 'vue'
import BotonGuardar from '@/components/BotonGuardar.vue'
import { useAuthStore } from '@/stores/auth'
import { useCompradorStore } from '@/stores/comprador'
import { formatoNumero, nivelSca, nombreProceso, nombreCertificacion, lugarLote, notasCata, esEjemplo } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos } from '@/utils/idioma'

const props = defineProps({
  // Lo que devuelve GET /catalogo de cada lote
  lote: { type: Object, required: true },
  // Su lugar en la lista: las tarjetas entran una detrás de otra
  indice: { type: Number, default: 0 },
  // En la página del productor no hace falta repetir su nombre
  verProductor: { type: Boolean, default: true }
})
// "Me interesa": quien la usa abre el pedido (o invita a crear la cuenta)
const emit = defineEmits(['pedir'])

const auth = useAuthStore()
const comprador = useCompradorStore()
const l = computed(() => props.lote)

const t = useTextos({
  es: {
    verMasLote: 'Ver más',
    disponible: 'Disponible',
    vendido: 'Ya vendido',
    ejemplo: 'Ejemplo',
    ejemploAyuda: 'No es un café real: está para mostrar cómo se ve el catálogo.',
    puntos: 'puntos',
    escala: nivel => `${nivel} (escala SCA de 0 a 100; desde 80 es café de especialidad)`,
    cafe: 'Café',
    msnm: 'msnm',
    criba: 'Criba',
    sinDeforestacion: 'Sin deforestación',
    seExporto: 'Se exportó',
    yaPediste: 'Ya lo pediste',
    meInteresa: 'Me interesa'
  },
  en: {
    verMasLote: 'See more',
    disponible: 'Available',
    vendido: 'Sold',
    ejemplo: 'Example',
    ejemploAyuda: 'Not a real coffee: it is here to show what the catalog looks like.',
    puntos: 'points',
    escala: nivel => `${nivel} (SCA scale from 0 to 100; 80 and above is specialty coffee)`,
    cafe: 'Coffee',
    msnm: 'masl',
    criba: 'Screen',
    sinDeforestacion: 'Deforestation-free',
    seExporto: 'Exported',
    yaPediste: 'Already requested',
    meInteresa: "I'm interested"
  }
})

const num = (n, d = 1) => formatoNumero(n, d, localeIdioma.value)

// Solo el comprador (o alguien sin cuenta, que primero la crea) pide café
const puedePedir = computed(() => !auth.isAuthenticated || auth.rol === 'comprador')
// Ya tiene un pedido de compra en curso de este lote (la muestra se pide aparte)
const yaPedido = computed(() => auth.rol === 'comprador' && comprador.codigosPedidos.has(props.lote.codigo))
</script>

<style scoped>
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
  /* "clip": que tampoco se pueda correr por dentro al enfocar un botón */
  overflow: clip;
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
.portada__arriba {
  /* Lugar para el corazón; si las etiquetas no entran, bajan enteras */
  flex-wrap: wrap;
  padding-right: 42px;
  white-space: nowrap;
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
.ejemplo {
  padding: 3px 10px;
  border-radius: 999px;
  font-size: .75rem;
  font-weight: 700;
  background: #fff6e8;
  color: #5a3a12;
}
.portada__guardar {
  position: absolute;
  top: 10px;
  right: 12px;
  z-index: 2;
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
html[data-tema="oscuro"] .nota {
  color: #f3dfa0;
}
.tarjeta__productor {
  color: inherit;
  text-underline-offset: 3px;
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

@media (prefers-reduced-motion: reduce) {
  .tarjeta { animation: none; transition: none; }
  .tarjeta:hover { transform: none; }
}
</style>
