<template>
  <q-page class="q-pa-md pagina-tema">
    <div class="text-h5 text-brown-9 q-mb-xs">Archivo</div>
    <div class="text-caption text-grey-7 q-mb-md">
      Todo lo que se hizo en el sistema en un día, un mes o un año. Descárgalo para guardarlo en tu carpeta.
    </div>

    <!-- Elegir el periodo -->
    <q-card flat bordered class="caja-tema q-pa-md q-mb-md">
      <div class="row q-col-gutter-sm items-center">
        <div class="col-12 col-sm-auto">
          <q-btn-toggle
            v-model="tipo"
            no-caps unelevated
            toggle-color="brown-7" color="white" text-color="brown-8"
            class="toggle-periodo no-wrap"
            :options="[
              { label: 'Día', value: 'dia', icon: 'today' },
              { label: 'Mes', value: 'mes', icon: 'calendar_month' },
              { label: 'Año', value: 'anio', icon: 'event_note' }
            ]"
          />
        </div>
        <div class="col-12 col-sm-3">
          <q-input v-if="tipo === 'dia'" v-model="dia" type="date" label="Día" dense outlined bg-color="white" />
          <q-input v-else-if="tipo === 'mes'" v-model="mes" type="month" label="Mes" dense outlined bg-color="white" />
          <q-select v-else v-model="anio" :options="anios" label="Año" dense outlined bg-color="white" />
        </div>
        <div class="col-12 col-sm-auto">
          <q-btn unelevated no-caps color="brown-8" icon="search" label="Ver" :loading="cargando" @click="cargar" />
        </div>
        <q-space />
        <div class="col-12 col-sm-auto row q-gutter-sm">
          <q-btn outline no-caps color="brown-8" icon="table_view" label="Descargar para Excel" :disable="!datos" @click="descargarExcel" />
          <q-btn outline no-caps color="brown-8" icon="picture_as_pdf" label="Descargar PDF" :disable="!datos" @click="descargarPdf" />
        </div>
      </div>
    </q-card>

    <q-inner-loading :showing="cargando" />

    <template v-if="datos">
      <div class="text-subtitle1 text-brown-9 q-mb-sm">{{ nombrePeriodo }}</div>

      <!-- Resumen: cuantas cosas de cada tipo -->
      <div class="resumen q-mb-md">
        <div v-for="s in SECCIONES" :key="s.clave" class="resumen__item" :class="{ 'resumen__item--cero': !datos.resumen[s.clave] }">
          <q-icon :name="s.icono" size="20px" />
          <div class="resumen__numero">{{ datos.resumen[s.clave] }}</div>
          <div class="resumen__texto">{{ s.titulo }}</div>
        </div>
      </div>

      <div v-if="total === 0" class="caja-tema rounded-borders q-pa-xl text-center">
        <q-icon name="folder_off" size="48px" color="brown-6" class="q-mb-sm" />
        <div class="text-subtitle1 text-brown-9">No se registró nada en este periodo</div>
      </div>

      <!-- Cada tipo, con los primeros 5 y "Ver más" -->
      <template v-for="s in SECCIONES" :key="s.clave">
        <q-card v-if="datos[s.clave]?.length" flat bordered class="caja-tema q-pa-md q-mb-md">
          <div class="row items-center q-gutter-sm q-mb-xs">
            <q-icon :name="s.icono" size="22px" color="brown-7" />
            <div class="text-subtitle2 text-brown-9">{{ s.titulo }}</div>
            <q-badge color="brown-6" :label="datos[s.clave].length" />
          </div>
          <ListaVerMas :items="datos[s.clave]" :limite="5" v-slot="{ items }">
            <q-list dense>
              <q-item v-for="(x, i) in items" :key="i">
                <q-item-section>{{ s.linea(x) }}</q-item-section>
              </q-item>
            </q-list>
          </ListaVerMas>
        </q-card>
      </template>
    </template>

    <!-- Copia de seguridad completa -->
    <q-card flat bordered class="caja-tema q-pa-md q-mt-lg">
      <div class="row items-center q-gutter-sm q-mb-xs">
        <q-icon name="backup" size="24px" color="brown-7" />
        <div class="text-subtitle1 text-brown-9">Copia de seguridad completa</div>
      </div>
      <div class="text-body2 text-grey-8 q-mb-sm">
        Descarga <b>toda la base de datos</b> en un archivo (.sql). No es para leerlo: sirve para <b>recuperar todo</b>
        si algún día se borra o se daña algo. Te recomiendo descargarla una vez por semana y guardarla en tu carpeta,
        en un lugar seguro (tiene los datos de todos los usuarios).
      </div>
      <q-btn unelevated no-caps color="brown-8" icon="download" label="Descargar copia completa" @click="dlgRespaldo = true" />
    </q-card>

    <q-dialog v-model="dlgRespaldo">
      <q-card class="caja-tema" style="width: 100%; max-width: 420px">
        <q-card-section>
          <div class="text-h6 text-brown-9">Copia de seguridad completa</div>
          <div class="text-caption text-grey-7">Por seguridad, confirma con tu contraseña de administrador.</div>
        </q-card-section>
        <q-card-section>
          <q-input
            v-model="passwordAdmin"
            label="Tu contraseña de administrador"
            :type="verPassword ? 'text' : 'password'"
            autocomplete="off"
            dense outlined bg-color="white"
            @keyup.enter="descargarRespaldo"
          >
            <template v-slot:append>
              <q-icon :name="verPassword ? 'visibility' : 'visibility_off'" class="cursor-pointer" @click="verPassword = !verPassword" />
            </template>
          </q-input>
        </q-card-section>
        <q-card-actions align="right">
          <q-btn flat label="Cancelar" color="grey-8" no-caps v-close-popup />
          <q-btn unelevated color="brown-8" icon="download" label="Descargar" no-caps :loading="descargando" @click="descargarRespaldo" />
        </q-card-actions>
      </q-card>
    </q-dialog>
  </q-page>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { useQuasar } from 'quasar'
import { api } from '@/boot/axios'
import { aFecha, hoyISO } from '@/utils/fechas'
import ListaVerMas from '@/components/ListaVerMas.vue'
import { alCambiarDatos, enSilencio } from '@/utils/enVivo'

const $q = useQuasar()

// ---------- Periodo ----------
const tipo = ref('mes')
const dia = ref(hoyISO())
const mes = ref(hoyISO().slice(0, 7))
const anioActual = Number(hoyISO().slice(0, 4))
const anio = ref(anioActual)
const anios = Array.from({ length: 6 }, (_, i) => anioActual - i)

const MESES = ['enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre']
function rango () {
  if (tipo.value === 'dia') return { desde: dia.value, hasta: dia.value }
  if (tipo.value === 'mes') {
    const [a, m] = mes.value.split('-').map(Number)
    const ultimo = new Date(a, m, 0).getDate()
    return { desde: `${mes.value}-01`, hasta: `${mes.value}-${String(ultimo).padStart(2, '0')}` }
  }
  return { desde: `${anio.value}-01-01`, hasta: `${anio.value}-12-31` }
}
const nombrePeriodo = computed(() => {
  if (!datos.value) return ''
  if (tipo.value === 'dia') return 'Día ' + aFecha(datos.value.desde).toLocaleDateString('es-BO', { day: 'numeric', month: 'long', year: 'numeric' })
  if (tipo.value === 'mes') {
    const [a, m] = datos.value.desde.split('-').map(Number)
    return `Mes de ${MESES[m - 1]} de ${a}`
  }
  return 'Año ' + datos.value.desde.slice(0, 4)
})

// ---------- Que se muestra de cada cosa ----------
const fecha = f => (f ? aFecha(String(f).slice(0, 10)).toLocaleDateString('es-BO') + (String(f).length > 10 ? ' ' + String(f).slice(11, 16) : '') : '')
const ESTADO_VERIF = { pendiente: 'pendiente', observado: 'observado', verificado: 'verificado', rechazado: 'rechazado' }
const ESTADO_ENVIO = { listo_transporte: 'Listo para transporte', en_transito: 'En tránsito', en_aduana: 'En aduana', entregado: 'Entregado' }
const MEDIO = { barco: 'barco', avion: 'avión', camion: 'camión' }
const SECCIONES = [
  { clave: 'lotes', titulo: 'Lotes registrados', icono: 'agriculture',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['Variedad', 'variedad'], ['Cantidad (kg)', 'cantidad'], ['Productor', 'productor'], ['Parcela', 'parcela']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} · ${x.variedad} · ${x.cantidad} kg · ${x.productor || ''} (${x.parcela})` },
  { clave: 'verificaciones', titulo: 'Verificaciones', icono: 'fact_check',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['Estado', 'estado'], ['Verificador', 'verificador'], ['Observaciones', 'observaciones']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} · ${ESTADO_VERIF[x.estado] || x.estado}${x.verificador ? ' por ' + x.verificador : ''}${x.observaciones ? ' · ' + x.observaciones : ''}` },
  { clave: 'exportaciones', titulo: 'Exportaciones autorizadas', icono: 'flight_takeoff',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['País', 'pais'], ['Ciudad', 'ciudad'], ['Comprador', 'comprador'], ['Medio', 'medio'], ['Guía', 'guia']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} → ${x.ciudad}, ${x.pais} · ${x.comprador} · ${MEDIO[x.medio] || x.medio}` },
  { clave: 'envios', titulo: 'Seguimiento de envíos', icono: 'local_shipping',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['Estado', 'estado'], ['Lugar', 'lugar'], ['Nota', 'nota']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} · ${ESTADO_ENVIO[x.estado] || x.estado}${x.lugar ? ' · ' + x.lugar : ''}` },
  { clave: 'diagnosticos', titulo: 'Diagnósticos con IA', icono: 'eco',
    columnas: [['Fecha', 'fecha'], ['Parcela', 'parcela'], ['Productor', 'productor'], ['Resultado', 'resultado'], ['Confianza (%)', 'confianza']],
    linea: x => `${fecha(x.fecha)} · ${x.parcela} (${x.productor || ''}) · ${x.resultado} (${x.confianza}%)` },
  { clave: 'controles', titulo: 'Controles de calidad', icono: 'verified',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['Humedad (%)', 'humedad'], ['Defectos', 'defectos'], ['Clasificación', 'clasificacion']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} · humedad ${x.humedad}% · ${x.defectos} defectos · ${x.clasificacion}` },
  { clave: 'procesamiento', titulo: 'Etapas de procesamiento', icono: 'settings_suggest',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['Etapa', 'etapa'], ['Responsable', 'responsable']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} · ${x.etapa}${x.responsable ? ' · ' + x.responsable : ''}` },
  { clave: 'observaciones', titulo: 'Observaciones de campo', icono: 'visibility',
    columnas: [['Fecha', 'fecha'], ['Parcela', 'parcela'], ['Nota', 'nota']],
    linea: x => `${fecha(x.fecha)} · ${x.parcela} · ${x.nota || ''}` },
  { clave: 'reclamos', titulo: 'Reclamos de compradores', icono: 'support_agent',
    columnas: [['Fecha', 'fecha'], ['Lote', 'lote'], ['Comprador', 'comprador'], ['Mensaje', 'mensaje'], ['Estado', 'estado']],
    linea: x => `${fecha(x.fecha)} · ${x.lote} · ${x.comprador || 'Sin nombre'}: ${x.mensaje}` },
  { clave: 'cuentas', titulo: 'Cuentas nuevas', icono: 'person_add',
    columnas: [['Fecha', 'fecha'], ['Nombre', 'nombre'], ['Correo', 'email'], ['Rol', 'rol'], ['Estado', 'estado']],
    linea: x => `${fecha(x.fecha)} · ${x.nombre} (${x.email}) · ${x.rol} · ${x.estado}` },
  { clave: 'acciones', titulo: 'Acciones registradas (Auditoría)', icono: 'history',
    columnas: [['Fecha', 'fecha'], ['Acción', 'accion'], ['Descripción', 'descripcion'], ['Por', 'por']],
    linea: x => `${fecha(x.fecha)} · ${x.descripcion} (por ${x.por})` }
]

// ---------- Cargar ----------
const datos = ref(null)
const cargando = ref(false)
const total = computed(() => (datos.value ? Object.values(datos.value.resumen).reduce((a, b) => a + b, 0) : 0))

async function cargar () {
  const silencioso = enSilencio()
  if (!silencioso) cargando.value = true
  try {
    const { data } = await api.get('/administrador/archivo', { params: rango() })
    datos.value = data
  } catch (err) {
    if (!silencioso) $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo cargar el archivo.' })
  } finally {
    cargando.value = false
  }
}

// ---------- Descargas ----------
const nombreArchivo = ext => `archivo-cafetrace-${datos.value.desde}${datos.value.hasta !== datos.value.desde ? '_' + datos.value.hasta : ''}.${ext}`

function bajar (contenido, nombre, tipoMime) {
  const url = URL.createObjectURL(contenido instanceof Blob ? contenido : new Blob([contenido], { type: tipoMime }))
  const a = document.createElement('a')
  a.href = url
  a.download = nombre
  document.body.appendChild(a)
  a.click()
  a.remove()
  setTimeout(() => URL.revokeObjectURL(url), 1000)
}

// CSV con ";" y BOM: Excel en español lo abre directo con las columnas y los acentos bien
function descargarExcel () {
  const celda = v => {
    const t = String(v ?? '').replace(/\r?\n/g, ' ')
    return /[;"]/.test(t) ? `"${t.replace(/"/g, '""')}"` : t
  }
  const filas = [[`Archivo de CaféTrace Bolivia - ${nombrePeriodo.value}`], []]
  for (const s of SECCIONES) {
    const lista = datos.value[s.clave] || []
    filas.push([`${s.titulo} (${lista.length})`])
    if (lista.length) {
      filas.push(s.columnas.map(c => c[0]))
      lista.forEach(x => filas.push(s.columnas.map(c => (c[1] === 'fecha' ? fecha(x.fecha) : x[c[1]]))))
    } else {
      filas.push(['Sin registros'])
    }
    filas.push([])
  }
  bajar('﻿' + filas.map(f => f.map(celda).join(';')).join('\r\n'), nombreArchivo('csv'), 'text/csv;charset=utf-8')
}

async function descargarPdf () {
  const { jsPDF } = await import('jspdf')
  const doc = new jsPDF()
  let y = 18
  const salto = (alto) => { if (y + alto > 285) { doc.addPage(); y = 18 } }
  doc.setFontSize(15)
  doc.text('Archivo de CaféTrace Bolivia', 15, y); y += 7
  doc.setFontSize(11)
  doc.text(nombrePeriodo.value, 15, y); y += 6
  doc.setFontSize(9)
  doc.text(`Generado el ${new Date().toLocaleString('es-BO')}`, 15, y); y += 8
  // resumen
  doc.setFontSize(10)
  SECCIONES.forEach(s => { salto(6); doc.text(`${s.titulo}: ${datos.value.resumen[s.clave]}`, 18, y); y += 5 })
  y += 4
  for (const s of SECCIONES) {
    const lista = datos.value[s.clave] || []
    if (!lista.length) continue
    salto(14)
    doc.setFontSize(12)
    doc.text(`${s.titulo} (${lista.length})`, 15, y); y += 6
    doc.setFontSize(9)
    for (const x of lista) {
      const lineas = doc.splitTextToSize('• ' + s.linea(x), 178)
      salto(lineas.length * 4.5)
      doc.text(lineas, 18, y)
      y += lineas.length * 4.5
    }
    y += 4
  }
  doc.save(nombreArchivo('pdf'))
}

// ---------- Copia de seguridad ----------
const dlgRespaldo = ref(false)
const passwordAdmin = ref('')
const verPassword = ref(false)
const descargando = ref(false)

async function descargarRespaldo () {
  if (!passwordAdmin.value) {
    $q.notify({ type: 'negative', message: 'Escribe tu contraseña de administrador.' })
    return
  }
  descargando.value = true
  try {
    const { data } = await api.post('/administrador/respaldo', { password_admin: passwordAdmin.value }, { responseType: 'blob' })
    const ahora = new Date()
    const marca = `${hoyISO()}-${String(ahora.getHours()).padStart(2, '0')}${String(ahora.getMinutes()).padStart(2, '0')}`
    bajar(data, `respaldo-cafetrace-${marca}.sql`)
    $q.notify({ type: 'positive', message: 'Copia descargada. Guárdala en tu carpeta, en un lugar seguro.' })
    dlgRespaldo.value = false
    passwordAdmin.value = ''
  } catch (err) {
    // la respuesta de error llega como Blob (se pidio responseType blob)
    let mensaje = 'No se pudo descargar la copia.'
    try { mensaje = JSON.parse(await err.response.data.text()).message || mensaje } catch { /* deja el mensaje generico */ }
    $q.notify({ type: 'negative', message: mensaje })
  } finally {
    descargando.value = false
  }
}

onMounted(cargar)

// Se pone al día sola cuando alguien guarda algo (utils/enVivo.js)
alCambiarDatos(cargar)
</script>

<style scoped>
.toggle-periodo {
  border: 1px solid rgba(139, 69, 19, 0.35);
  border-radius: 12px;
}
.resumen {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(140px, 1fr));
  gap: 10px;
}
.resumen__item {
  display: grid;
  justify-items: center;
  gap: 2px;
  padding: 12px 8px;
  border: 1px solid rgba(184, 132, 42, 0.35);
  border-radius: 14px;
  background: rgba(255, 255, 255, 0.5);
  color: #6d4c41;
  text-align: center;
}
.resumen__item--cero {
  opacity: 0.7;
}
.resumen__numero {
  font-size: 1.4rem;
  font-weight: 700;
  color: #4a3a2a;
  line-height: 1.2;
}
.resumen__texto {
  font-size: 0.75rem;
  line-height: 1.25;
}
html[data-tema='oscuro'] .resumen__item {
  background: rgba(224, 168, 74, 0.1);
  color: #d8c4a4;
}
html[data-tema='oscuro'] .resumen__numero {
  color: #f5ead8;
}
</style>
