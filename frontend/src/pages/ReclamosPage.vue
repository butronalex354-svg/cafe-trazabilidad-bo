<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="row items-center justify-between q-mb-md">
      <div>
        <div class="text-h5 text-brown-9 q-mb-xs">Reclamos</div>
        <div class="text-caption text-grey-7">
          Reclamos de compradores: desde la página pública del QR o desde su cuenta («Mis compras»).
          A los que tienen cuenta les llega tu respuesta por correo y en su campana.
        </div>
      </div>
      <q-select
        v-model="filtroEstado"
        :options="opcionesEstado"
        emit-value
        map-options
        dense
        outlined
        bg-color="white"
        style="min-width: 180px"
        @update:model-value="admin.cargarReclamos(filtroEstado)"
      />
    </div>

    <q-inner-loading :showing="admin.cargando" />

    <div v-if="!admin.cargando && admin.reclamos.length === 0" class="caja-tema rounded-borders q-pa-xl text-center">
      <q-icon name="support_agent" size="48px" color="brown-6" class="q-mb-sm" />
      <div class="text-subtitle1 text-brown-9">No hay reclamos</div>
      <div class="text-caption text-grey-7" style="max-width: 420px; margin: 0 auto">
        Cuando un comprador registre un reclamo desde la página pública de un lote o desde su cuenta, va a aparecer acá.
      </div>
    </div>

    <q-list v-else bordered separator class="rounded-borders caja-tema">
      <q-item v-for="r in admin.reclamos" :key="r.id">
        <q-item-section avatar>
          <q-icon :name="r.estado === 'atendido' ? 'check_circle' : 'report'" :color="r.estado === 'atendido' ? 'positive' : 'negative'" size="28px" />
        </q-item-section>
        <q-item-section>
          <q-item-label>{{ r.cosecha?.codigo_trazabilidad }} · {{ r.cosecha?.variedad_cafe }}</q-item-label>
          <q-item-label caption class="mensaje-reclamo">{{ r.mensaje }}</q-item-label>
          <q-item-label caption class="text-grey-7">
            <template v-if="r.comprador">
              <q-badge color="teal-7" outline class="q-mr-xs"><q-icon name="verified_user" size="11px" class="q-mr-xs" />Con cuenta</q-badge>
              {{ r.comprador.empresa || r.comprador.usuario?.nombre || r.nombre_comprador }}
              <template v-if="r.comprador.usuario?.email"> · <a :href="`mailto:${r.comprador.usuario.email}`" class="enlace">{{ r.comprador.usuario.email }}</a></template>
            </template>
            <template v-else>
              {{ r.nombre_comprador || 'Anónimo' }}
              <template v-if="r.contacto_comprador"> · {{ r.contacto_comprador }}</template>
            </template>
            · {{ formatearFecha(r.created_at) }}
          </q-item-label>
          <div v-if="r.respuesta" class="respuesta q-mt-xs">
            <div class="respuesta__quien">Tu respuesta<template v-if="r.atendido_el"> · {{ formatearFecha(r.atendido_el) }}</template></div>
            {{ r.respuesta }}
          </div>
        </q-item-section>
        <q-item-section side>
          <template v-if="r.estado === 'atendido'">
            <q-badge color="positive" label="Atendido" />
            <q-btn flat dense no-caps size="sm" color="brown-8" :label="r.respuesta ? 'Cambiar respuesta' : 'Responder'" class="q-mt-xs" @click="abrir(r)" />
          </template>
          <q-btn v-else dense unelevated no-caps color="brown-8" label="Atender" icon="reply" @click="abrir(r)" />
        </q-item-section>
      </q-item>
    </q-list>

    <q-dialog v-model="dlg.abierto">
      <q-card class="caja-tema" style="width: 100%; max-width: 480px; border-radius: 16px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Atender el reclamo</div>
          <div class="text-caption text-grey-7">
            Lote {{ dlg.reclamo?.cosecha?.codigo_trazabilidad }}.
            <template v-if="dlg.reclamo?.comprador">El comprador tiene cuenta: le llega tu respuesta por correo y la ve en «Mis compras».</template>
            <template v-else>Lo hizo desde la página del QR, sin cuenta: contéstale por su contacto si dejó uno.</template>
          </div>
        </q-card-section>
        <q-card-section class="q-pt-none">
          <div class="mensaje-original q-mb-sm">{{ dlg.reclamo?.mensaje }}</div>
          <q-input
            v-model="dlg.respuesta"
            type="textarea"
            outlined
            autogrow
            maxlength="1000"
            :label="dlg.reclamo?.comprador ? 'Tu respuesta (recomendado)' : 'Nota (opcional)'"
            placeholder="Por ejemplo: revisamos el lote y te reponemos los 2 sacos en el próximo envío."
            autofocus
          />
        </q-card-section>
        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn flat no-caps color="grey-8" label="Cancelar" v-close-popup :disable="dlg.enviando" />
          <q-btn unelevated no-caps color="brown-8" icon="check" label="Marcar atendido" :loading="dlg.enviando" @click="atender" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, reactive, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { useAdministradorStore } from '@/stores/administrador'
import { alCambiarDatos } from '@/utils/enVivo'

const $q = useQuasar()
const admin = useAdministradorStore()

const filtroEstado = ref(null)
const opcionesEstado = [
  { label: 'Todos', value: null },
  { label: 'Pendientes', value: 'pendiente' },
  { label: 'Atendidos', value: 'atendido' }
]

function formatearFecha (fecha) {
  if (!fecha) return ''
  return new Date(fecha).toLocaleString('es-BO', { timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' })
}

const dlg = reactive({ abierto: false, reclamo: null, respuesta: '', enviando: false })

function abrir (r) {
  Object.assign(dlg, { abierto: true, reclamo: r, respuesta: r.respuesta || '', enviando: false })
}

async function atender () {
  dlg.enviando = true
  try {
    const data = await admin.atenderReclamo(dlg.reclamo.id, dlg.respuesta.trim() || null)
    $q.notify({ type: 'positive', message: data?.message || 'Reclamo marcado como atendido.' })
    dlg.abierto = false
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo actualizar el reclamo.' })
  } finally {
    dlg.enviando = false
  }
}

onMounted(() => {
  admin.cargarReclamos()
})

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(() => admin.cargarReclamos(filtroEstado.value))
</script>

<style scoped>
.mensaje-reclamo {
  white-space: pre-line;
}
.respuesta {
  padding: 6px 10px;
  border-radius: 8px;
  background: rgba(30, 136, 229, 0.1);
  border-left: 3px solid #1e88e5;
  font-size: .85rem;
  white-space: pre-line;
}
.respuesta__quien {
  font-size: .7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: .4px;
  opacity: .7;
}
.mensaje-original {
  padding: 8px 12px;
  border-radius: 10px;
  background: rgba(198, 40, 40, 0.07);
  font-size: .9rem;
  white-space: pre-line;
}
.enlace {
  color: #8d5a1e;
}
html[data-tema='oscuro'] .enlace {
  color: #e0b070;
}
</style>
