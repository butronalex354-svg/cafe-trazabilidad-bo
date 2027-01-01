<template>
  <!-- La llave cambia con el codigo del lote o el enlace del chofer: si en la
       misma pestaña se abre otro, no queda a la vista el anterior -->
  <router-view v-slot="{ Component, route }">
    <component :is="Component" :key="Object.keys(route.params).length ? route.path : route.matched[0]?.path" />
  </router-view>
</template>
