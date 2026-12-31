<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">Auditoría</div>
    <div class="text-caption text-grey-7 q-mb-md">
      Quién hizo qué y cuándo en el sistema. Toca <b>Ver</b> para ver el detalle de cada acción.
    </div>

    <!-- Buscador y filtros -->
    <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
      <div class="row q-col-gutter-sm items-center">
        <div class="col-12 col-md-4">
          <q-input
            v-model="filtros.buscar"
            label="Buscar: lote, persona, parcela, acción…"
            dense outlined bg-color="white" clearable debounce="400"
          >
            <template v-slot:prepend><q-icon name="search" /></template>
          </q-input>
        </div>
        <div class="col-12 col-sm-4 col-md-3">
          <q-select
            v-model="filtros.tipo"
            :options="TIPOS"
            emit-value map-options
            label="Tipo"
            dense outlined bg-color="white"
          />
        </div>
        <div class="col-6 col-sm-4 col-md-2">
          <q-input v-model="filtros.desde" type="date" label="Desde" stack-label dense outlined bg-color="white" :max="filtros.hasta || hoy" />
        </div>
        <div class="col-6 col-sm-4 col-md-2">
          <q-input v-model="filtros.hasta" type="date" label="Hasta" stack-label dense outlined bg-color="white" :min="filtros.desde || undefined" :max="hoy" />
        </div>
        <div class="col-12 col-md-1 text-right">
          <q-btn flat dense no-caps color="brown-8" icon="filter_alt_off" label="Limpiar" :disable="!hayFiltros" @click="limpiar" />
        </div>
      </div>
      <div class="row items-center q-gutter-xs q-mt-sm">
        <span class="text-caption text-grey-7 q-mr-xs">Rápido:</span>
        <q-btn
          v-for="a in ATAJOS"
          :key="a.clave"
          :outline="atajoActivo !== a.clave"
          :unelevated="atajoActivo === a.clave"
          :color="atajoActivo === a.clave ? 'brown-7' : 'brown-6'"
          dense no-caps size="sm" class="q-px-sm"
          :label="a.label"
          @click="aplicarAtajo(a)"
        />
      </div>
    </q-card>

    <div v-if="errorFiltro" class="text-negative q-mb-sm">{{ errorFiltro }}</div>

    <div v-if="!errorFiltro && admin.auditoria.length" class="text-caption text-grey-7 q-mb-sm">
      {{ admin.auditoriaTotal }} {{ admin.auditoriaTotal === 1 ? 'acción encontrada' : 'acciones encontradas' }}
      <template v-if="admin.auditoriaTotal > admin.auditoria.length"> · mostrando {{ admin.auditoria.length }}</template>
    </div>

    <div class="relative-position">
      <q-inner-loading :showing="admin.cargandoAuditoria && !admin.auditoria.length" />

      <div
        v-if="!admin.cargandoAuditoria && !errorFiltro && admin.auditoria.length === 0"
        class="text-grey-7 q-pa-lg text-center caja-tema rounded-borders"
      >
        <q-icon name="manage_search" size="40px" color="brown-6" class="q-mb-sm" />
        <div>{{ hayFiltros ? 'No hay acciones con esos filtros.' : 'Todavía no hay registros de auditoría.' }}</div>
      </div>

      <q-list v-else-if="admin.auditoria.length" bordered separator class="rounded-borders caja-tema">
        <q-item v-for="r in admin.auditoria" :key="r.id" clickable @click="abrir(r)">
          <q-item-section avatar>
            <q-avatar :color="info(r).color" text-color="white" :icon="info(r).icono" size="38px" font-size="20px" />
          </q-item-section>
          <q-item-section>
            <q-item-label class="text-weight-medium text-brown-9">{{ info(r).etiqueta }}</q-item-label>
            <q-item-label class="texto-accion">{{ r.descripcion }}</q-item-label>
            <q-item-label caption>
              {{ r.usuario?.nombre || 'El sistema' }}<template v-if="r.usuario?.rol"> · {{ ROLES[r.usuario.rol] || r.usuario.rol }}</template>
              · {{ formatearFecha(r.created_at) }}
            </q-item-label>
          </q-item-section>
          <q-item-section side>
            <q-btn
              outline dense no-caps color="brown-8" icon="visibility"
              :label="$q.screen.gt.xs ? 'Ver' : undefined"
              :class="$q.screen.gt.xs ? 'q-px-sm' : ''"
              @click.stop="abrir(r)"
            />
          </q-item-section>
        </q-item>
      </q-list>

      <div v-if="admin.auditoriaHayMas" class="text-center q-mt-md">
        <q-btn
          outline no-caps color="brown-8" icon="expand_more"
          :label="`Ver más (quedan ${admin.auditoriaTotal - admin.auditoria.length})`"
          :loading="admin.cargandoAuditoria"
          @click="verMas"
        />
      </div>
    </div>

    <!-- Detalle de una acción -->
    <q-dialog v-model="dlgDetalle">
      <q-card v-if="sel" class="caja-tema" style="width: 100%; max-width: 560px">
        <q-card-section class="row items-center no-wrap q-gutter-sm">
          <q-avatar :color="info(sel).color" text-color="white" :icon="info(sel).icono" size="44px" font-size="24px" />
          <div class="col">
            <div class="text-h6 text-brown-9 leading-tight">{{ info(sel).etiqueta }}</div>
            <div class="text-caption text-grey-7">{{ formatearFechaLarga(sel.created_at) }}</div>
          </div>
          <q-btn flat round dense icon="close" v-close-popup />
        </q-card-section>

        <q-separator />

        <q-card-section>
          <div class="text-body1 texto-accion">{{ sel.descripcion }}</div>
        </q-card-section>

        <q-card-section class="q-pt-none">
          <div class="ficha">
            <div class="ficha__fila">
              <q-icon name="person" size="20px" color="brown-6" />
              <div class="ficha__etiqueta">Quién lo hizo</div>
              <div class="ficha__valor">
                <template v-if="sel.usuario">
                  <b>{{ sel.usuario.nombre }}</b>
                  <q-badge v-if="sel.usuario.rol" :color="COLORES_ROL[sel.usuario.rol] || 'grey-7'" :label="ROLES[sel.usuario.rol] || sel.usuario.rol" class="q-ml-xs" />
                  <div class="text-caption text-grey-7">{{ sel.usuario.email }}</div>
                </template>
                <template v-else>El sistema (automático o desde el servidor)</template>
              </div>
            </div>
            <div class="ficha__fila">
              <q-icon name="schedule" size="20px" color="brown-6" />
              <div class="ficha__etiqueta">Cuándo</div>
              <div class="ficha__valor">{{ formatearFechaLarga(sel.created_at) }} <span class="text-caption text-grey-7">(hora de Bolivia)</span></div>
            </div>
            <div v-if="sel.usuario_afectado" class="ficha__fila">
              <q-icon name="badge" size="20px" color="brown-6" />
              <div class="ficha__etiqueta">Cuenta afectada</div>
              <div class="ficha__valor">
                <b>{{ sel.usuario_afectado.nombre }}</b>
                <q-badge v-if="sel.usuario_afectado.rol" :color="COLORES_ROL[sel.usuario_afectado.rol] || 'grey-7'" :label="ROLES[sel.usuario_afectado.rol] || sel.usuario_afectado.rol" class="q-ml-xs" />
                <div class="text-caption text-grey-7">{{ sel.usuario_afectado.email }}</div>
              </div>
            </div>
            <div v-if="datosSel.lote" class="ficha__fila">
              <q-icon name="inventory_2" size="20px" color="brown-6" />
              <div class="ficha__etiqueta">Lote</div>
              <div class="ficha__valor"><b>{{ datosSel.lote }}</b></div>
            </div>
            <div v-if="datosSel.parcela" class="ficha__fila">
              <q-icon name="landscape" size="20px" color="brown-6" />
              <div class="ficha__etiqueta">Parcela</div>
              <div class="ficha__valor">{{ datosSel.parcela }}</div>
            </div>
          </div>
        </q-card-section>

        <!-- Qué cambió: antes -> después -->
        <q-card-section v-if="datosSel.cambios?.length" class="q-pt-none">
          <div class="text-subtitle2 text-brown-9 q-mb-xs">Qué cambió</div>
          <div class="cambios">
            <div v-for="(c, i) in datosSel.cambios" :key="i" class="cambio">
              <div class="cambio__campo">{{ c.campo }}</div>
              <div class="cambio__valores">
                <span class="cambio__antes">{{ c.antes }}</span>
                <q-icon name="arrow_forward" size="16px" class="cambio__flecha" />
                <span class="cambio__despues">{{ c.despues }}</span>
              </div>
            </div>
          </div>
        </q-card-section>

        <!-- Lo que se registró (o lo que tenía lo que se eliminó) -->
        <q-card-section v-else-if="datosSel.valores?.length" class="q-pt-none">
          <div class="text-subtitle2 text-brown-9 q-mb-xs">
            {{ verboDe(sel) === 'eliminar' ? 'Datos que tenía' : 'Datos registrados' }}
          </div>
          <div class="cambios">
            <div v-for="(v, i) in datosSel.valores" :key="i" class="cambio cambio--fila">
              <div class="cambio__campo">{{ v.campo }}</div>
              <div class="cambio__despues">{{ v.valor }}</div>
            </div>
          </div>
        </q-card-section>

        <q-card-section v-else-if="datosSel.anterior" class="q-pt-none">
          <div class="aviso-anterior text-caption">
            <q-icon name="info" size="16px" class="q-mr-xs" />
            Esta acción es de antes de que el sistema guardara el detalle completo<template v-if="datosSel.campos?.length">:
              se sabe que cambió <b>{{ listaTexto(datosSel.campos) }}</b>, pero no el valor anterior</template>.
          </div>
        </q-card-section>

        <q-card-actions align="right" class="q-px-md q-pb-md">
          <q-btn v-if="datosSel.lote" flat no-caps color="brown-8" icon="qr_code_2" label="Página pública" @click="abrirPaginaPublica" />
          <q-btn v-if="datosSel.lote" unelevated no-caps color="brown-8" icon="open_in_new" label="Abrir el lote" @click="abrirLote" />
          <q-btn v-else flat no-caps color="brown-8" label="Cerrar" v-close-popup />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, watch, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAdministradorStore } from '@/stores/administrador'
import { hoyISO } from '@/utils/fechas'
import { alCambiarDatos, enSilencio } from '@/utils/enVivo'

const $q = useQuasar()
const router = useRouter()
const admin = useAdministradorStore()
const hoy = hoyISO()

const TIPOS = [
  { label: 'Todo', value: null },
  { label: 'Cuentas y contraseñas', value: 'cuentas' },
  { label: 'Parcelas, lotes e inventario', value: 'lotes' },
  { label: 'Procesamiento y calidad', value: 'procesamiento' },
  { label: 'Verificación', value: 'verificacion' },
  { label: 'Exportación, envíos y reclamos', value: 'exportacion' },
  { label: 'Compradores y pedidos', value: 'compras' },
  { label: 'Copias de seguridad', value: 'respaldos' }
]

const ROLES = { productor: 'Productor', verificador: 'Verificador', administrador: 'Administrador', comprador: 'Comprador' }
const COLORES_ROL = { productor: 'green-7', verificador: 'blue-7', administrador: 'brown-7', comprador: 'teal-7' }

// ---------- Filtros ----------
const filtros = ref({ buscar: '', tipo: null, desde: '', hasta: '' })

const hayFiltros = computed(() => !!(filtros.value.buscar || filtros.value.tipo || filtros.value.desde || filtros.value.hasta))

const errorFiltro = computed(() =>
  filtros.value.desde && filtros.value.hasta && filtros.value.desde > filtros.value.hasta
    ? 'La fecha "Desde" no puede ser después de "Hasta".'
    : ''
)

function restarDias (iso, dias) {
  const [a, m, d] = iso.split('-').map(Number)
  const f = new Date(a, m - 1, d - dias)
  return `${f.getFullYear()}-${String(f.getMonth() + 1).padStart(2, '0')}-${String(f.getDate()).padStart(2, '0')}`
}

const ATAJOS = [
  { clave: 'hoy', label: 'Hoy', desde: () => hoy, hasta: () => hoy },
  { clave: '7', label: 'Últimos 7 días', desde: () => restarDias(hoy, 6), hasta: () => hoy },
  { clave: 'mes', label: 'Este mes', desde: () => hoy.slice(0, 8) + '01', hasta: () => hoy },
  { clave: 'todo', label: 'Todas las fechas', desde: () => '', hasta: () => '' }
]

const atajoActivo = computed(() =>
  ATAJOS.find(a => a.desde() === filtros.value.desde && a.hasta() === filtros.value.hasta)?.clave || null
)

function aplicarAtajo (a) {
  filtros.value.desde = a.desde()
  filtros.value.hasta = a.hasta()
}

function limpiar () {
  filtros.value = { buscar: '', tipo: null, desde: '', hasta: '' }
}

function parametros () {
  const f = filtros.value
  return {
    buscar: f.buscar?.trim() || undefined,
    tipo: f.tipo || undefined,
    desde: f.desde || undefined,
    hasta: f.hasta || undefined
  }
}

async function cargar () {
  if (errorFiltro.value) return
  const silencioso = enSilencio()
  try {
    await admin.cargarAuditoria(parametros())
  } catch (err) {
    if (!silencioso) $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo cargar la auditoría.' })
  }
}

async function verMas () {
  try {
    await admin.cargarAuditoria(parametros(), { agregar: true })
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudieron cargar más acciones.' })
  }
}

watch(filtros, cargar, { deep: true })

// ---------- Cómo se ve cada acción ----------
const ACCIONES = {
  crear_usuario: ['Cuenta creada', 'person_add', 'primary'],
  aprobar_usuario: ['Cuenta aprobada', 'check_circle', 'positive'],
  rechazar_usuario: ['Cuenta rechazada', 'cancel', 'negative'],
  desactivar_usuario: ['Cuenta desactivada', 'block', 'grey-7'],
  reactivar_usuario: ['Cuenta reactivada', 'check', 'positive'],
  restablecer_password: ['Contraseña temporal asignada', 'key', 'brown-8'],
  pedir_password: ['Pidió una contraseña nueva', 'lock_reset', 'amber-8'],
  recuperar_admin: ['Administrador recuperado desde el servidor', 'admin_panel_settings', 'deep-orange-8'],
  crear_password_propia: ['Creó su propia contraseña', 'lock', 'positive'],
  eliminar_usuario: ['Cuenta eliminada', 'delete_forever', 'negative'],
  editar_cuenta: ['Datos de la cuenta editados', 'edit', 'amber-8'],
  cambiar_rol: ['Rol cambiado', 'manage_accounts', 'deep-purple-6'],
  autorizar_exportacion: ['Exportación autorizada', 'flight_takeoff', 'teal-7'],
  corregir_transporte: ['Transporte corregido', 'directions_boat', 'blue-7'],
  agregar_estado_envio: ['Envío actualizado', 'local_shipping', 'blue-7'],
  atender_reclamo: ['Reclamo atendido', 'support_agent', 'positive'],
  enlace_chofer: ['Enlace del chofer creado', 'share_location', 'blue-7'],
  quitar_enlace_chofer: ['Enlace del chofer desactivado', 'location_disabled', 'grey-7'],
  chofer_acepto: ['El chofer aceptó compartir su ubicación', 'how_to_reg', 'green-7'],
  datos_carga: ['Datos de la carga cambiados', 'inventory_2', 'amber-8'],
  subir_documento: ['Documento de exportación subido', 'upload_file', 'teal-7'],
  eliminar_documento: ['Documento de exportación eliminado', 'delete', 'negative'],
  pedir_lote: ['Un comprador pidió un lote', 'shopping_bag', 'teal-7'],
  cancelar_pedido: ['El comprador canceló su pedido', 'remove_shopping_cart', 'grey-7'],
  responder_pedido: ['Pedido respondido', 'mark_chat_read', 'blue-7'],
  cerrar_pedido: ['Pedido cerrado', 'block', 'grey-7'],
  asignar_comprador: ['Lote vendido a un comprador', 'handshake', 'teal-7'],
  ofertar_pedido: ['Oferta enviada al comprador', 'local_offer', 'green-7'],
  aceptar_oferta: ['El comprador aceptó la oferta', 'verified', 'green-8'],
  enviar_muestra: ['Muestra enviada', 'science', 'brown-6'],
  muestra_recibida: ['El comprador recibió la muestra', 'science', 'positive'],
  reclamo_comprador: ['Reclamo de un comprador', 'report_problem', 'deep-orange-7'],
  descargar_parcela: ['Ubicación de la parcela descargada', 'map', 'teal-7'],
  cafe_recibido: ['El comprador confirmó la entrega', 'where_to_vote', 'positive'],
  deshacer_recibido: ['El comprador corrigió: todavía no llegó', 'undo', 'amber-8'],
  foto_entrega: ['Foto de la entrega subida', 'photo_camera', 'teal-7'],
  eliminar_foto_entrega: ['Foto de la entrega eliminada', 'delete', 'negative'],
  descargar_respaldo: ['Copia de seguridad descargada', 'backup', 'indigo-6']
}

// Cambios en las tablas principales: crear_/actualizar_/eliminar_ + tabla
const TABLAS = {
  parcela: { icono: 'landscape', crear: 'Parcela registrada', actualizar: 'Parcela editada', eliminar: 'Parcela eliminada' },
  cosecha: { icono: 'inventory_2', crear: 'Lote registrado', actualizar: 'Lote editado', eliminar: 'Lote eliminado' },
  verificacion: { icono: 'verified', crear: 'Verificación solicitada', actualizar: 'Verificación actualizada', eliminar: 'Verificación eliminada' },
  inventario: { icono: 'warehouse', crear: 'Entrada al inventario', actualizar: 'Inventario actualizado', eliminar: 'Salida del inventario' },
  controlcalidad: { icono: 'science', crear: 'Control de calidad registrado', actualizar: 'Control de calidad editado', eliminar: 'Control de calidad eliminado' },
  etapaprocesamiento: { icono: 'local_cafe', crear: 'Etapa de procesamiento registrada', actualizar: 'Etapa de procesamiento editada', eliminar: 'Etapa de procesamiento eliminada' }
}
const COLOR_VERBO = { crear: 'green-7', actualizar: 'amber-8', eliminar: 'negative' }

function verboDe (r) {
  return (r.accion.match(/^(crear|actualizar|eliminar)_/) || [])[1] || null
}

function info (r) {
  const fija = ACCIONES[r.accion]
  if (fija) return { etiqueta: fija[0], icono: fija[1], color: fija[2] }
  const m = r.accion.match(/^(crear|actualizar|eliminar)_(\w+)$/)
  const tabla = m && TABLAS[m[2]]
  if (tabla) return { etiqueta: tabla[m[1]], icono: tabla.icono, color: COLOR_VERBO[m[1]] }
  return { etiqueta: r.accion.replace(/_/g, ' '), icono: 'history', color: 'grey-7' }
}

function listaTexto (partes) {
  if (partes.length <= 1) return partes[0] || ''
  return partes.slice(0, -1).join(', ') + ' y ' + partes[partes.length - 1]
}

// ---------- Detalle ----------
const dlgDetalle = ref(false)
const sel = ref(null)
const datosSel = computed(() => sel.value?.datos || {})

function abrir (r) {
  sel.value = r
  dlgDetalle.value = true
}

function abrirLote () {
  const codigo = datosSel.value.lote
  dlgDetalle.value = false
  router.push({ path: '/administrador/buscar', query: { codigo } })
}

function abrirPaginaPublica () {
  const { href } = router.resolve({ path: `/trazabilidad/${datosSel.value.lote}` })
  window.open(href, '_blank', 'noopener')
}

// ---------- Fechas (se guardan en UTC, se muestran en hora de Bolivia) ----------
function formatearFecha (fecha) {
  if (!fecha) return ''
  return new Date(fecha).toLocaleString('es-BO', {
    timeZone: 'America/La_Paz', day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit'
  })
}

function formatearFechaLarga (fecha) {
  if (!fecha) return ''
  return new Date(fecha).toLocaleString('es-BO', {
    timeZone: 'America/La_Paz', weekday: 'long', day: 'numeric', month: 'long', year: 'numeric', hour: '2-digit', minute: '2-digit'
  })
}

onMounted(cargar)

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
// (si ya abrió "Ver más" no se le mueve la lista)
alCambiarDatos(() => { if (admin.auditoriaPagina <= 1) return cargar() })
</script>

<style scoped>
.texto-accion {
  white-space: normal;
  overflow-wrap: anywhere;
}
.leading-tight {
  line-height: 1.2;
}
.ficha {
  display: grid;
  gap: 10px;
}
.ficha__fila {
  display: grid;
  grid-template-columns: 22px 120px 1fr;
  align-items: start;
  gap: 8px;
}
.ficha__etiqueta {
  color: #8d7b68;
  font-size: 13px;
  padding-top: 1px;
}
.ficha__valor {
  overflow-wrap: anywhere;
}
.cambios {
  border: 1px solid rgba(121, 85, 72, 0.22);
  border-radius: 10px;
  overflow: hidden;
}
.cambio {
  padding: 8px 12px;
}
.cambio + .cambio {
  border-top: 1px solid rgba(121, 85, 72, 0.15);
}
.cambio--fila {
  display: grid;
  grid-template-columns: minmax(110px, 40%) 1fr;
  gap: 8px;
}
.cambio__campo {
  font-size: 13px;
  color: #8d7b68;
}
.cambio__valores {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 2px;
}
.cambio__antes {
  color: #b23b3b;
  text-decoration: line-through;
  overflow-wrap: anywhere;
}
.cambio__despues {
  color: #2e7d32;
  font-weight: 600;
  overflow-wrap: anywhere;
}
.cambio__flecha {
  color: #a1887f;
}
.aviso-anterior {
  background: rgba(121, 85, 72, 0.08);
  border-radius: 8px;
  padding: 8px 10px;
  color: #6d5b4b;
}
@media (max-width: 420px) {
  .ficha__fila {
    grid-template-columns: 22px 1fr;
  }
  .ficha__valor {
    grid-column: 2;
  }
}
</style>

<style>
/* Tema oscuro (fuera de "scoped" porque el selector esta en <html>) */
html[data-tema="oscuro"] .cambio__antes { color: #ef9a9a; }
html[data-tema="oscuro"] .cambio__despues { color: #a5d6a7; }
html[data-tema="oscuro"] .cambio__campo,
html[data-tema="oscuro"] .ficha__etiqueta { color: #ab9f8c; }
html[data-tema="oscuro"] .cambios { border-color: rgba(224, 168, 74, 0.25); }
html[data-tema="oscuro"] .aviso-anterior { color: #cabfae; background: rgba(224, 168, 74, 0.08); }
</style>
