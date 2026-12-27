<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="row items-end q-mb-md q-col-gutter-sm">
      <div class="col-12 col-sm">
        <div class="text-h5 text-brown-9 text-weight-bold">{{ primerNombre ? t.hola(primerNombre) : t.titulo }}</div>
        <div class="text-body2 text-grey-7">{{ t.ayuda }}</div>
      </div>
      <div v-if="comprador.pedidosAbiertos" class="col-12 col-sm-auto">
        <q-btn outline no-caps color="brown-8" icon="shopping_bag" :label="t.misPedidos(comprador.pedidosAbiertos)" to="/comprador/pedidos">
          <q-badge v-if="comprador.ofertasPorResponder" floating color="green-7" rounded>{{ comprador.ofertasPorResponder }}</q-badge>
        </q-btn>
      </div>
    </div>

    <!-- Ofertas esperando su respuesta -->
    <q-banner v-if="comprador.ofertasPorResponder" rounded class="bg-green-1 text-green-10 q-mb-md">
      <template #avatar><q-icon name="request_quote" color="green-8" /></template>
      {{ t.tienesOfertas(comprador.ofertasPorResponder) }}
      <template #action>
        <q-btn flat no-caps color="green-9" :label="t.verOfertas" to="/comprador/pedidos" />
      </template>
    </q-banner>

    <!-- "Avísame cuando haya café así" -->
    <div v-if="comprador.avisos.length" class="avisos caja-tema q-mb-md">
      <div class="row items-center q-mb-xs">
        <q-icon name="notifications_active" color="brown-7" size="20px" class="q-mr-xs" />
        <div class="text-subtitle2 text-brown-9">{{ t.tusAvisos }}</div>
        <q-space />
        <div class="text-caption text-grey-7 gt-xs">{{ t.avisosAyuda }}</div>
      </div>
      <div class="row q-gutter-xs">
        <q-chip
          v-for="a in comprador.avisos"
          :key="a.id"
          removable
          outline
          color="brown-8"
          icon="manage_search"
          :remove-aria-label="t.borrar"
          @remove="borrar(a)"
        >
          {{ describir(a.filtros) }}
          <q-badge v-if="a.lotes_count" color="green-7" class="q-ml-xs">{{ t.encontrados(a.lotes_count) }}</q-badge>
        </q-chip>
      </div>
    </div>

    <CatalogoCafe />
  </q-page>
</template>

<script setup>
import { computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import CatalogoCafe from '@/components/CatalogoCafe.vue'
import { useAuthStore } from '@/stores/auth'
import { useCompradorStore } from '@/stores/comprador'
import { nombreProceso, CERTIFICACIONES, formatoNumero } from '@/utils/cafe'
import { idioma, localeIdioma, useTextos } from '@/utils/idioma'

const $q = useQuasar()
const auth = useAuthStore()
const comprador = useCompradorStore()

// "Hola, Juan": solo el primer nombre
const primerNombre = computed(() => String(auth.user?.nombre || '').trim().split(/\s+/)[0] || '')

const t = useTextos({
  es: {
    titulo: 'Café disponible',
    hola: n => `Hola, ${n}`,
    ayuda: 'Este es el café verificado que hay ahora. Toca "Ver más" para ver su parcela y su calidad; si te gusta, pide una muestra o el lote.',
    misPedidos: n => `Mis pedidos (${n})`,
    tienesOfertas: n => n === 1 ? 'La cooperativa te mandó una oferta. Mírala y dinos si la aceptas.' : `La cooperativa te mandó ${n} ofertas. Míralas y dinos si las aceptas.`,
    verOfertas: 'Ver ofertas',
    tusAvisos: 'Te avisamos cuando haya café así',
    avisosAyuda: 'Por la campana y por correo',
    borrar: 'Borrar aviso',
    encontrados: n => n === 1 ? '1 encontrado' : `${n} encontrados`,
    puntaje: p => `${p} puntos o más`,
    altura: m => `desde ${m} msnm`,
    buscar: b => `"${b}"`,
    borrado: 'Aviso borrado.',
    noSeBorro: 'No se pudo borrar el aviso.'
  },
  en: {
    titulo: 'Available coffee',
    hola: n => `Hello, ${n}`,
    ayuda: 'This is the verified coffee available now. Tap "See more" to see its farm and quality; if you like it, request a sample or the lot.',
    misPedidos: n => `My requests (${n})`,
    tienesOfertas: n => n === 1 ? 'The cooperative sent you an offer. Take a look and tell us if you accept it.' : `The cooperative sent you ${n} offers. Take a look and tell us if you accept them.`,
    verOfertas: 'See offers',
    tusAvisos: "We'll let you know when there is coffee like this",
    avisosAyuda: 'In the bell and by email',
    borrar: 'Delete alert',
    encontrados: n => n === 1 ? '1 found' : `${n} found`,
    puntaje: p => `${p} points or more`,
    altura: m => `from ${m} masl`,
    buscar: b => `"${b}"`,
    borrado: 'Alert deleted.',
    noSeBorro: 'The alert could not be deleted.'
  }
})

// "La Paz · Lavado · 85 puntos o más"
function describir (f = {}) {
  const partes = []
  if (f.buscar) partes.push(t.value.buscar(f.buscar))
  if (f.departamento) partes.push(f.departamento)
  if (f.proceso) partes.push(nombreProceso(f.proceso, idioma.value))
  if (f.variedad) partes.push(f.variedad)
  if (f.puntaje_min) partes.push(t.value.puntaje(formatoNumero(f.puntaje_min, 2, localeIdioma.value)))
  if (f.altitud_min) partes.push(t.value.altura(formatoNumero(f.altitud_min, 0, localeIdioma.value)))
  if (f.certificacion) partes.push(CERTIFICACIONES[f.certificacion]?.[idioma.value] || f.certificacion)
  return partes.join(' · ')
}

async function borrar (a) {
  try {
    await comprador.borrarAviso(a.id)
    $q.notify({ type: 'positive', message: t.value.borrado })
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || t.value.noSeBorro })
  }
}

onMounted(() => {
  comprador.cargarAvisos().catch(() => { /* sin avisos: el catálogo funciona igual */ })
})
</script>

<style scoped>
.avisos {
  border-radius: 14px;
  padding: 10px 14px;
}
</style>
