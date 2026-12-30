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

    <CatalogoCafe />
  </q-page>
</template>

<script setup>
import { computed } from 'vue'
import CatalogoCafe from '@/components/CatalogoCafe.vue'
import { useAuthStore } from '@/stores/auth'
import { useCompradorStore } from '@/stores/comprador'
import { useTextos } from '@/utils/idioma'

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
    verOfertas: 'Ver ofertas'
  },
  en: {
    titulo: 'Available coffee',
    hola: n => `Hello, ${n}`,
    ayuda: 'This is the verified coffee available now. Tap "See more" to see its farm and quality; if you like it, request a sample or the lot.',
    misPedidos: n => `My requests (${n})`,
    tienesOfertas: n => n === 1 ? 'The cooperative sent you an offer. Take a look and tell us if you accept it.' : `The cooperative sent you ${n} offers. Take a look and tell us if you accept them.`,
    verOfertas: 'See offers'
  }
})
</script>
