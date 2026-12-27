<template>
  <!-- Panel de Ajustes (como el de AutoMaster, con los datos de CaféTrace):
       quién eres, tu cuenta, tu trabajo según el rol, avisos, apariencia,
       sistema (solo administrador), ayuda y cerrar sesión. -->
  <q-dialog
    :model-value="modelValue"
    :position="$q.screen.lt.sm ? 'standard' : 'right'"
    :maximized="$q.screen.lt.sm"
    class="ajustes-dialogo"
    @update:model-value="v => emit('update:modelValue', v)"
    @before-show="cargar"
  >
    <div class="ajustes caja-tema" :class="{ 'ajustes--celular': $q.screen.lt.sm }" role="document" aria-labelledby="ajustes-titulo">
      <header class="ajustes__cabecera">
        <span class="ajustes__rosca" aria-hidden="true"><q-icon name="o_settings" size="20px" /></span>
        <div id="ajustes-titulo" class="ajustes__titulo">Ajustes</div>
        <q-btn v-close-popup flat round dense icon="close" aria-label="Cerrar ajustes" class="ajustes__cerrar" />
      </header>

      <div class="ajustes__cuerpo">
        <!-- ---------- Quién eres ---------- -->
        <section class="perfil" aria-label="Tu cuenta">
          <span class="perfil__avatar" aria-hidden="true">{{ iniciales }}</span>
          <div class="perfil__texto">
            <strong>{{ usuario?.nombre || '…' }}</strong>
            <span>{{ usuario?.email }}</span>
            <span class="perfil__rol" :class="`perfil__rol--${usuario?.rol}`">{{ ROLES[usuario?.rol] || '' }}</span>
          </div>
          <q-btn
            flat round dense icon="o_edit" class="perfil__editar"
            aria-label="Editar tu nombre" :aria-expanded="editandoPerfil"
            @click="abrirPerfil"
          >
            <q-tooltip>Editar tu nombre</q-tooltip>
          </q-btn>
        </section>

        <!-- Editar el nombre -->
        <q-slide-transition>
          <q-form v-if="editandoPerfil" class="formulario" novalidate @submit.prevent="guardarPerfil">
            <q-input v-model="formPerfil.nombre" label="Tu nombre" outlined dense bg-color="white" maxlength="150" autocomplete="name" autofocus :disable="guardandoPerfil" />
            <div v-if="errorPerfil" class="formulario__error" role="alert">{{ errorPerfil }}</div>
            <div class="formulario__acciones">
              <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoPerfil" @click="editandoPerfil = false" />
              <q-btn type="submit" unelevated no-caps color="brown-8" label="Guardar" :loading="guardandoPerfil" />
            </div>
          </q-form>
        </q-slide-transition>

        <!-- Aviso: le falta registrar algo (celular, entidad, acreditación) -->
        <q-slide-transition>
          <div v-if="faltantes.length" class="falta" role="alert">
            <q-icon name="warning_amber" size="24px" class="falta__icono" />
            <div class="falta__texto">
              <strong>{{ textoFaltantes(faltantes) }}</strong>
              <span>{{ motivoFaltantes(usuario?.rol) }}</span>
            </div>
            <button type="button" class="falta__boton" @click="abrirCampo(faltantes[0])">Agregar</button>
          </div>
        </q-slide-transition>

        <!-- ---------- Tu cuenta ---------- -->
        <section class="bloque" aria-labelledby="ajustes-cuenta">
          <div id="ajustes-cuenta" class="bloque__titulo">Tu cuenta</div>

          <div v-if="cargando && !resumen" class="filas">
            <q-skeleton v-for="n in 4" :key="n" type="rect" height="48px" class="fila-esqueleto" />
          </div>

          <div v-else class="filas">
            <button type="button" class="fila fila--boton" :aria-expanded="campoEditando === 'email'" @click="abrirCampo('email')">
              <span class="fila__icono"><q-icon name="o_mail" size="20px" /></span>
              <span class="fila__texto">
                <strong>Correo</strong>
                <span>{{ usuario?.email }}</span>
              </span>
              <span v-if="campoEditando !== 'email'" class="fila__accion">Cambiar</span>
            </button>
            <q-slide-transition>
              <q-form v-if="campoEditando === 'email'" class="formulario formulario--dentro" novalidate @submit.prevent="guardarCampo">
                <q-input v-model="valorCampo" v-bind="CAMPOS.email.input" outlined dense bg-color="white" autofocus :disable="guardandoCampo" />
                <div v-if="errorCampo" class="formulario__error" role="alert">{{ errorCampo }}</div>
                <div class="formulario__acciones">
                  <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoCampo" @click="cerrarCampo" />
                  <q-btn type="submit" unelevated no-caps color="brown-8" label="Guardar" :loading="guardandoCampo" />
                </div>
              </q-form>
            </q-slide-transition>

            <button type="button" class="fila fila--boton" :class="{ 'fila--falta': falta('telefono') }" :aria-expanded="campoEditando === 'telefono'" @click="abrirCampo('telefono')">
              <span class="fila__icono"><q-icon name="o_phone_iphone" size="20px" /></span>
              <span class="fila__texto">
                <strong>Celular</strong>
                <span>{{ falta('telefono') ? 'Sin registrar: agrégalo para que te puedan contactar' : celularTexto }}</span>
              </span>
              <span v-if="campoEditando !== 'telefono'" class="fila__accion" :class="{ 'fila__accion--falta': falta('telefono') }">
                {{ falta('telefono') ? 'Agregar' : 'Cambiar' }}
              </span>
            </button>
            <q-slide-transition>
              <q-form v-if="campoEditando === 'telefono'" class="formulario formulario--dentro" novalidate @submit.prevent="guardarCampo">
                <q-input v-model="valorCampo" v-bind="campoTelefono" outlined dense bg-color="white" autofocus :disable="guardandoCampo" />
                <div v-if="errorCampo" class="formulario__error" role="alert">{{ errorCampo }}</div>
                <div class="formulario__acciones">
                  <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoCampo" @click="cerrarCampo" />
                  <q-btn type="submit" unelevated no-caps color="brown-8" label="Guardar" :loading="guardandoCampo" />
                </div>
              </q-form>
            </q-slide-transition>

            <div class="fila">
              <span class="fila__icono"><q-icon name="o_key" size="20px" /></span>
              <div class="fila__texto">
                <strong>Contraseña</strong>
                <span v-if="tienePassword">Entras con tu correo y contraseña</span>
                <span v-else>Aún no tienes. Créala para entrar con tu correo.</span>
              </div>
              <button v-if="!formPasswordAbierto" type="button" class="fila__accion" aria-controls="form-password" @click="abrirPassword">
                {{ tienePassword ? 'Cambiar' : 'Crear' }}
              </button>
            </div>

            <!-- Crear o cambiar la contraseña, ahí mismo -->
            <q-slide-transition>
              <q-form v-if="formPasswordAbierto" id="form-password" class="formulario formulario--dentro" novalidate @submit.prevent="guardarPassword">
                <q-input
                  v-if="tienePassword"
                  v-model="formPassword.actual"
                  label="Contraseña actual"
                  :type="verPassword ? 'text' : 'password'"
                  autocomplete="current-password"
                  outlined dense bg-color="white"
                  :disable="guardandoPassword"
                />
                <q-input
                  v-model="formPassword.nueva"
                  label="Contraseña nueva"
                  :type="verPassword ? 'text' : 'password'"
                  autocomplete="new-password"
                  maxlength="72"
                  outlined dense bg-color="white"
                  :disable="guardandoPassword"
                >
                  <template v-slot:append>
                    <q-icon
                      :name="verPassword ? 'visibility' : 'visibility_off'"
                      class="cursor-pointer"
                      :aria-label="verPassword ? 'Ocultar contraseñas' : 'Mostrar contraseñas'"
                      @click="verPassword = !verPassword"
                    />
                  </template>
                </q-input>

                <!-- Fuerza: 3 rayas que se encienden -->
                <div class="fuerza" :data-nivel="fuerza.nivel" aria-live="polite">
                  <span class="fuerza__rayas" aria-hidden="true"><i /><i /><i /></span>
                  <span class="fuerza__texto">{{ fuerza.texto }}</span>
                </div>

                <q-input
                  v-model="formPassword.confirmacion"
                  label="Repite la contraseña nueva"
                  :type="verPassword ? 'text' : 'password'"
                  autocomplete="new-password"
                  maxlength="72"
                  outlined dense bg-color="white"
                  :disable="guardandoPassword"
                  :error="!!formPassword.confirmacion && formPassword.confirmacion !== formPassword.nueva"
                  error-message="Las dos contraseñas no coinciden."
                />
                <div v-if="errorPassword" class="formulario__error" role="alert">{{ errorPassword }}</div>
                <div class="formulario__acciones">
                  <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoPassword" @click="cerrarPassword" />
                  <q-btn type="submit" unelevated no-caps color="brown-8" :label="tienePassword ? 'Cambiar contraseña' : 'Crear contraseña'" :loading="guardandoPassword" />
                </div>
                <p class="formulario__pie">
                  <q-icon name="o_verified_user" size="15px" />
                  Al cambiarla se cierran tus otras sesiones abiertas (otro celular u otra computadora).
                </p>
              </q-form>
            </q-slide-transition>

            <div class="fila">
              <span class="fila__icono"><q-icon name="o_calendar_month" size="20px" /></span>
              <div class="fila__texto">
                <strong>Miembro desde</strong>
                <span>{{ fechaLarga(resumen?.cuenta?.miembro_desde) || '—' }}</span>
              </div>
            </div>

            <div class="fila">
              <span class="fila__icono"><q-icon name="o_schedule" size="20px" /></span>
              <div class="fila__texto">
                <strong>Último ingreso</strong>
                <span>{{ cuando(resumen?.cuenta?.ultimo_ingreso) || 'Primera vez' }}</span>
              </div>
            </div>

            <div class="fila">
              <span class="fila__icono"><q-icon name="o_verified_user" size="20px" /></span>
              <div class="fila__texto">
                <strong>Estado</strong>
                <span>{{ resumen?.cuenta?.estado === 'aprobado' ? 'Cuenta aprobada por el administrador' : 'Cuenta activa' }}</span>
              </div>
              <span class="estado estado--ok"><q-icon name="check_circle" size="14px" /> Activa</span>
            </div>
          </div>
        </section>

        <!-- ---------- Tu trabajo (según el rol) ---------- -->
        <section v-if="resumen" class="bloque" aria-labelledby="ajustes-trabajo">
          <div id="ajustes-trabajo" class="bloque__titulo">Tu trabajo</div>

          <!-- Productor -->
          <template v-if="usuario?.rol === 'productor'">
            <div class="cifras">
              <button v-for="c in cifrasProductor" :key="c.texto" type="button" class="cifra cifra--boton" @click="ir(c.ruta)">
                <q-icon :name="c.icono" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ c.numero }}</div>
                <div class="cifra__texto">{{ c.texto }}</div>
              </button>
            </div>
            <div class="enlaces">
              <button type="button" class="enlace-fila" @click="ir('/productor/parcelas')">
                <span class="enlace-fila__icono"><q-icon name="o_badge" size="20px" /></span>
                <span class="enlace-fila__texto"><strong>Mi registro y mis parcelas</strong><span>Tus datos de productor, parcelas y mapas</span></span>
                <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
              </button>
              <button type="button" class="enlace-fila" @click="ir('/productor/historial')">
                <span class="enlace-fila__icono"><q-icon name="o_history" size="20px" /></span>
                <span class="enlace-fila__texto"><strong>Historial de verificaciones</strong><span>Lo que el verificador dijo de tus lotes</span></span>
                <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
              </button>
            </div>
          </template>

          <!-- Verificador -->
          <template v-else-if="usuario?.rol === 'verificador'">
            <div class="filas q-mb-sm">
              <button type="button" class="fila fila--boton" :class="{ 'fila--falta': falta('entidad_verificadora') }" @click="abrirCampo('entidad_verificadora')">
                <span class="fila__icono"><q-icon name="o_apartment" size="20px" /></span>
                <span class="fila__texto">
                  <strong>Entidad</strong>
                  <span>{{ trabajo.entidad || 'Sin registrar' }}</span>
                </span>
                <span v-if="campoEditando !== 'entidad_verificadora'" class="fila__accion" :class="{ 'fila__accion--falta': falta('entidad_verificadora') }">
                  {{ trabajo.entidad ? 'Cambiar' : 'Agregar' }}
                </span>
              </button>
              <q-slide-transition>
              <q-form v-if="campoEditando === 'entidad_verificadora'" class="formulario formulario--dentro" novalidate @submit.prevent="guardarCampo">
                <q-input v-model="valorCampo" v-bind="CAMPOS.entidad_verificadora.input" outlined dense bg-color="white" autofocus :disable="guardandoCampo" />
                <div v-if="errorCampo" class="formulario__error" role="alert">{{ errorCampo }}</div>
                <div class="formulario__acciones">
                  <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoCampo" @click="cerrarCampo" />
                  <q-btn type="submit" unelevated no-caps color="brown-8" label="Guardar" :loading="guardandoCampo" />
                </div>
              </q-form>
            </q-slide-transition>
              <button type="button" class="fila fila--boton" :class="{ 'fila--falta': falta('acreditacion') }" @click="abrirCampo('acreditacion')">
                <span class="fila__icono"><q-icon name="o_workspace_premium" size="20px" /></span>
                <span class="fila__texto">
                  <strong>N° de acreditación</strong>
                  <span>{{ trabajo.acreditacion || 'Sin registrar' }}</span>
                </span>
                <span v-if="campoEditando !== 'acreditacion'" class="fila__accion" :class="{ 'fila__accion--falta': falta('acreditacion') }">
                  {{ trabajo.acreditacion ? 'Cambiar' : 'Agregar' }}
                </span>
              </button>
              <q-slide-transition>
              <q-form v-if="campoEditando === 'acreditacion'" class="formulario formulario--dentro" novalidate @submit.prevent="guardarCampo">
                <q-input v-model="valorCampo" v-bind="CAMPOS.acreditacion.input" outlined dense bg-color="white" autofocus :disable="guardandoCampo" />
                <div v-if="errorCampo" class="formulario__error" role="alert">{{ errorCampo }}</div>
                <div class="formulario__acciones">
                  <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoCampo" @click="cerrarCampo" />
                  <q-btn type="submit" unelevated no-caps color="brown-8" label="Guardar" :loading="guardandoCampo" />
                </div>
              </q-form>
            </q-slide-transition>

            </div>
            <div class="cifras cifras--3">
              <button type="button" class="cifra cifra--boton" @click="ir('/verificador/historial')">
                <q-icon name="o_fact_check" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.revisados ?? 0 }}</div>
                <div class="cifra__texto">Lotes revisados</div>
              </button>
              <button type="button" class="cifra cifra--boton" @click="ir('/verificador/verificados')">
                <q-icon name="o_verified" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.verificados ?? 0 }}</div>
                <div class="cifra__texto">Verificados</div>
              </button>
              <button type="button" class="cifra cifra--boton" @click="ir('/verificador/pendientes')">
                <q-icon name="o_inbox" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.pendientes ?? 0 }}</div>
                <div class="cifra__texto">En tu bandeja</div>
              </button>
            </div>
            <div class="enlaces">
              <button type="button" class="enlace-fila" @click="ir('/verificador/historial')">
                <span class="enlace-fila__icono"><q-icon name="o_history" size="20px" /></span>
                <span class="enlace-fila__texto"><strong>Mi historial</strong><span>Todas las verificaciones que resolviste</span></span>
                <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
              </button>
            </div>
          </template>

          <!-- Comprador -->
          <template v-else-if="usuario?.rol === 'comprador'">
            <div class="filas q-mb-sm">
              <template v-for="c in CAMPOS_COMPRADOR" :key="c.campo">
                <button type="button" class="fila fila--boton" :class="{ 'fila--falta': falta(c.campo) }" :aria-expanded="campoEditando === c.campo" @click="abrirCampo(c.campo)">
                  <span class="fila__icono"><q-icon :name="c.icono" size="20px" /></span>
                  <span class="fila__texto">
                    <strong>{{ c.titulo }}</strong>
                    <span>{{ trabajo[c.campo] || (falta(c.campo) ? 'Sin registrar: agrégalo' : 'Sin anotar') }}</span>
                  </span>
                  <span v-if="campoEditando !== c.campo" class="fila__accion" :class="{ 'fila__accion--falta': falta(c.campo) }">
                    {{ trabajo[c.campo] ? 'Cambiar' : 'Agregar' }}
                  </span>
                </button>
                <q-slide-transition>
                  <q-form v-if="campoEditando === c.campo" class="formulario formulario--dentro" novalidate @submit.prevent="guardarCampo">
                    <q-input v-model="valorCampo" v-bind="CAMPOS[c.campo].input" outlined dense bg-color="white" autofocus :disable="guardandoCampo" />
                    <div v-if="errorCampo" class="formulario__error" role="alert">{{ errorCampo }}</div>
                    <div class="formulario__acciones">
                      <q-btn flat no-caps color="brown-8" label="Cancelar" :disable="guardandoCampo" @click="cerrarCampo" />
                      <q-btn type="submit" unelevated no-caps color="brown-8" label="Guardar" :loading="guardandoCampo" />
                    </div>
                  </q-form>
                </q-slide-transition>
              </template>
            </div>
            <div class="cifras cifras--3">
              <button type="button" class="cifra cifra--boton" @click="ir('/comprador/pedidos')">
                <q-icon name="o_shopping_bag" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.pedidos_abiertos ?? 0 }}</div>
                <div class="cifra__texto">Pedidos en curso</div>
              </button>
              <button type="button" class="cifra cifra--boton" @click="ir('/comprador/compras')">
                <q-icon name="o_inventory_2" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.compras ?? 0 }}</div>
                <div class="cifra__texto">Compras</div>
              </button>
              <button type="button" class="cifra cifra--boton" @click="ir('/comprador/compras')">
                <q-icon name="o_local_shipping" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.en_camino ?? 0 }}</div>
                <div class="cifra__texto">En camino</div>
              </button>
            </div>
          </template>

          <!-- Administrador -->
          <template v-else-if="usuario?.rol === 'administrador'">
            <div class="cifras cifras--3">
              <button type="button" class="cifra cifra--boton" :class="{ 'cifra--aviso': trabajo.cuentas_pendientes > 0 }" @click="ir('/administrador')">
                <q-icon name="o_person_add" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.cuentas_pendientes ?? 0 }}</div>
                <div class="cifra__texto">Cuentas por aprobar</div>
              </button>
              <button type="button" class="cifra cifra--boton" :class="{ 'cifra--aviso': trabajo.reclamos_pendientes > 0 }" @click="ir('/administrador/reclamos')">
                <q-icon name="o_support_agent" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.reclamos_pendientes ?? 0 }}</div>
                <div class="cifra__texto">Reclamos pendientes</div>
              </button>
              <button type="button" class="cifra cifra--boton" @click="ir('/administrador')">
                <q-icon name="o_group" size="20px" class="cifra__icono" />
                <div class="cifra__numero">{{ trabajo.usuarios_activos ?? 0 }}</div>
                <div class="cifra__texto">Usuarios activos</div>
              </button>
            </div>
            <div class="filas q-mt-sm">
              <button type="button" class="fila fila--boton" @click="ir('/administrador/archivo')">
                <span class="fila__icono"><q-icon name="o_backup" size="20px" /></span>
                <span class="fila__texto">
                  <strong>Última copia de seguridad</strong>
                  <span>{{ trabajo.ultima_copia ? cuando(trabajo.ultima_copia) : 'Todavía no descargaste ninguna' }}</span>
                </span>
                <span v-if="copiaVieja" class="estado estado--aviso"><q-icon name="warning" size="14px" /> Haz una</span>
                <span v-else class="estado estado--ok"><q-icon name="check_circle" size="14px" /> Al día</span>
                <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
              </button>
            </div>
          </template>
        </section>

        <!-- ---------- Avisos (productor) ---------- -->
        <section v-if="usuario?.rol === 'productor'" class="bloque" aria-labelledby="ajustes-avisos">
          <div id="ajustes-avisos" class="bloque__titulo">Avisos</div>
          <div class="filas">
            <button
              v-for="a in AVISOS"
              :key="a.campo"
              type="button"
              class="fila fila--boton"
              role="switch"
              :aria-checked="usuario?.[a.campo] !== false"
              :disabled="guardandoAviso === a.campo"
              @click="cambiarAviso(a.campo)"
            >
              <span class="fila__icono"><q-icon :name="a.icono" size="20px" /></span>
              <span class="fila__texto">
                <strong>{{ a.titulo }}</strong>
                <span>{{ a.texto }}</span>
              </span>
              <q-spinner v-if="guardandoAviso === a.campo" size="20px" color="brown-7" />
              <span v-else class="interruptor" :class="{ 'interruptor--activo': usuario?.[a.campo] !== false }" aria-hidden="true"><span class="interruptor__bola" /></span>
            </button>
          </div>
        </section>

        <!-- ---------- Apariencia ---------- -->
        <section class="bloque" aria-labelledby="ajustes-apariencia">
          <div id="ajustes-apariencia" class="bloque__titulo">Apariencia</div>
          <div class="filas">
            <div class="fila fila--columna">
              <div class="fila__fila">
                <span class="fila__icono"><q-icon name="o_format_size" size="20px" /></span>
                <div class="fila__texto"><strong>Tamaño de letra</strong><span>Para leer más cómodo</span></div>
              </div>
              <div class="selector-tamano q-mt-sm">
                <div
                  v-for="opcion in opcionesTamano"
                  :key="opcion.valor"
                  class="selector-tamano-opcion"
                  :class="{ 'selector-tamano-opcion--activo': tamanoTexto === opcion.valor }"
                  role="button"
                  tabindex="0"
                  @click="emit('cambiar-tamano', opcion.valor)"
                  @keydown.enter="emit('cambiar-tamano', opcion.valor)"
                >{{ opcion.label }}</div>
              </div>
            </div>
            <button
              type="button"
              class="fila fila--boton"
              role="switch"
              :aria-checked="tema === 'oscuro'"
              @click="emit('cambiar-tema', tema === 'oscuro' ? 'claro' : 'oscuro')"
            >
              <span class="fila__icono"><q-icon :name="tema === 'oscuro' ? 'o_dark_mode' : 'o_light_mode'" size="20px" /></span>
              <span class="fila__texto">
                <strong>Modo oscuro</strong>
                <span>{{ tema === 'oscuro' ? 'Para trabajar de noche, cuida tu vista' : 'Modo día, para trabajar con buena luz' }}</span>
              </span>
              <span class="interruptor" :class="{ 'interruptor--activo': tema === 'oscuro' }" aria-hidden="true"><span class="interruptor__bola" /></span>
            </button>
          </div>
        </section>

        <!-- ---------- Sistema (solo administrador) ---------- -->
        <section v-if="usuario?.rol === 'administrador'" class="bloque" aria-labelledby="ajustes-sistema">
          <div id="ajustes-sistema" class="bloque__titulo">Sistema</div>
          <div class="enlaces">
            <button type="button" class="enlace-fila" @click="emitirYCerrar('abrir-color')">
              <span class="enlace-fila__icono"><q-icon name="o_palette" size="20px" /></span>
              <span class="enlace-fila__texto"><strong>Color del sistema</strong><span>El color de todo el sistema, para todos</span></span>
              <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
            </button>
            <button type="button" class="enlace-fila" @click="ir('/administrador/catalogos')">
              <span class="enlace-fila__icono"><q-icon name="o_menu_book" size="20px" /></span>
              <span class="enlace-fila__texto"><strong>Catálogos del sistema</strong><span>Variedades de café para registrar cosechas</span></span>
              <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
            </button>
            <button type="button" class="enlace-fila" @click="ir('/administrador/archivo')">
              <span class="enlace-fila__icono"><q-icon name="o_folder" size="20px" /></span>
              <span class="enlace-fila__texto"><strong>Archivo y copias de seguridad</strong><span>Todo por fechas, Excel, PDF y copia completa</span></span>
              <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
            </button>
          </div>
        </section>

        <!-- ---------- Ayuda ---------- -->
        <section class="bloque">
          <div class="enlaces">
            <button type="button" class="enlace-fila" @click="emitirYCerrar('abrir-ayuda')">
              <span class="enlace-fila__icono"><q-icon name="o_help_outline" size="20px" /></span>
              <span class="enlace-fila__texto"><strong>Ayuda y soporte</strong><span>Cómo usar el sistema según tu rol</span></span>
              <q-icon name="chevron_right" size="20px" class="enlace-fila__flecha" />
            </button>
          </div>
        </section>

        <button type="button" class="salir" @click="emitirYCerrar('salir')">
          <q-icon name="logout" size="20px" />
          Cerrar sesión
        </button>

        <footer class="pie">CaféTrace Bolivia · Versión 1.0 · UNITEPC 2026</footer>
      </div>
    </div>
  </q-dialog>
</template>

<script setup>
import { ref, computed, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import { useQuasar } from 'quasar'
import { useAuthStore } from '@/stores/auth'
import { passwordValida, MENSAJE_PASSWORD, mensajeDeError } from '@/utils/validacionPassword'
import { textoFaltantes, motivoFaltantes } from '@/utils/datosFaltantes'

const props = defineProps({
  modelValue: { type: Boolean, default: false },
  tamanoTexto: { type: Number, default: 1 },
  tema: { type: String, default: 'claro' },
  opcionesTamano: { type: Array, default: () => [] },
  // Abrir directo el formulario de un dato (ej. 'telefono' desde el aviso)
  editar: { type: String, default: null }
})
const emit = defineEmits(['update:modelValue', 'cambiar-tamano', 'cambiar-tema', 'abrir-color', 'abrir-ayuda', 'salir'])

const $q = useQuasar()
const router = useRouter()
const auth = useAuthStore()

const ROLES = { productor: 'Productor', verificador: 'Verificador', administrador: 'Administrador', comprador: 'Comprador' }
const CAMPOS_COMPRADOR = [
  { campo: 'empresa', icono: 'o_storefront', titulo: 'Empresa o cafetería' },
  { campo: 'pais', icono: 'o_public', titulo: 'País' },
  { campo: 'ciudad', icono: 'o_location_city', titulo: 'Ciudad' }
]
// El comprador puede ser de cualquier país: su celular va con el código de su país
const esComprador = computed(() => auth.rol === 'comprador')
const AVISOS = [
  { campo: 'notificar_plagas', icono: 'o_bug_report', titulo: 'Plagas y enfermedades', texto: 'Te avisa cuando la IA detecta algo en tus fotos' },
  { campo: 'notificar_stock', icono: 'o_inventory_2', titulo: 'Stock bajo', texto: 'Te avisa cuando un lote baja del mínimo en el inventario' }
]

const usuario = computed(() => auth.user)
const resumen = computed(() => auth.resumenCuenta)
const cargando = ref(false)
const faltantes = computed(() => auth.datosFaltantes)
const falta = campo => faltantes.value.includes(campo)
const trabajo = computed(() => resumen.value?.trabajo || {})
const tienePassword = computed(() => resumen.value?.cuenta?.tiene_password ?? true)

const iniciales = computed(() =>
  (usuario.value?.nombre || '').split(' ').filter(Boolean).map(p => p[0]).join('').slice(0, 2).toUpperCase()
)

// El celular real: el del registro de productor o el de la cuenta (lo resuelve el backend)
const celularActual = computed(() => (resumen.value?.cuenta?.celular ?? usuario.value?.telefono ?? '').trim())

const celularTexto = computed(() => {
  const t = celularActual.value
  if (!t) return 'Sin anotar'
  return t.startsWith('+') || esComprador.value ? t : `+591 ${t}`
})

const cifrasProductor = computed(() => [
  { icono: 'o_landscape', numero: trabajo.value.parcelas ?? 0, texto: 'Parcelas', ruta: '/productor/parcelas' },
  { icono: 'o_inventory_2', numero: trabajo.value.lotes ?? 0, texto: 'Lotes', ruta: '/productor/produccion' },
  { icono: 'o_verified', numero: trabajo.value.verificados ?? 0, texto: 'Verificados', ruta: '/productor/historial' },
  { icono: 'o_flight_takeoff', numero: trabajo.value.exportados ?? 0, texto: 'Exportados', ruta: '/productor/produccion' }
])

// La copia de seguridad se recomienda una vez por semana.
const copiaVieja = computed(() => {
  const f = trabajo.value.ultima_copia
  return !f || (Date.now() - new Date(f).getTime()) > 7 * 24 * 3600 * 1000
})

async function cargar () {
  editandoPerfil.value = false
  cerrarPassword()
  cerrarCampo()
  if (props.editar) abrirCampo(props.editar)
  cargando.value = true
  try {
    await auth.cargarResumen()
    if (props.editar && campoEditando.value === props.editar && !valorCampo.value) valorCampo.value = valorDe(props.editar)
  } catch {
    // Sin conexión: se muestra lo que ya se sabe de la cuenta
  } finally {
    cargando.value = false
  }
}

// ---------- Editar perfil ----------
const editandoPerfil = ref(false)
const guardandoPerfil = ref(false)
const errorPerfil = ref('')
const formPerfil = ref({ nombre: '' })

function abrirPerfil () {
  if (editandoPerfil.value) {
    editandoPerfil.value = false
    return
  }
  cerrarCampo()
  cerrarPassword()
  formPerfil.value = { nombre: usuario.value?.nombre || '' }
  errorPerfil.value = ''
  editandoPerfil.value = true
}

// Guarda la cuenta cambiando solo lo indicado y dejando lo demás como está
async function guardarCuenta (cambios) {
  const u = usuario.value || {}
  const datos = {
    nombre: u.nombre || '',
    email: u.email || '',
    telefono: celularActual.value,
    entidad_verificadora: u.entidad_verificadora || '',
    acreditacion: u.acreditacion || '',
    ...cambios
  }
  // Del comprador solo se manda lo que se cambió (empresa, país o ciudad)
  const delComprador = {}
  for (const c of ['empresa', 'pais', 'ciudad']) {
    if (c in cambios) delComprador[c] = cambios[c]
  }
  await auth.actualizarCuenta(datos.nombre, datos.email, {
    telefono: datos.telefono,
    entidad_verificadora: datos.entidad_verificadora,
    acreditacion: datos.acreditacion,
    ...delComprador
  })
  await auth.cargarResumen().catch(() => {})
}

async function guardarPerfil () {
  const nombre = formPerfil.value.nombre.trim()
  if (!nombre) {
    errorPerfil.value = 'Escribe tu nombre.'
    return
  }
  guardandoPerfil.value = true
  errorPerfil.value = ''
  try {
    await guardarCuenta({ nombre })
    editandoPerfil.value = false
    $q.notify({ type: 'positive', message: 'Tu nombre se guardó.' })
  } catch (err) {
    errorPerfil.value = mensajeDeError(err, 'No se pudo guardar tu nombre.')
  } finally {
    guardandoPerfil.value = false
  }
}

// ---------- Correo, celular, entidad y acreditación: se editan en su fila ----------
const CAMPOS = {
  email: {
    nombre: 'Tu correo',
    input: { label: 'Tu correo', type: 'email', maxlength: 150, autocomplete: 'email', hint: 'Es con el que entras al sistema' }
  },
  telefono: {
    nombre: 'Tu celular',
    input: { label: 'Tu celular', type: 'tel', inputmode: 'numeric', prefix: '+591', maxlength: 16, autocomplete: 'tel-national', hint: 'Solo números, por ejemplo 71234567' }
  },
  entidad_verificadora: {
    nombre: 'Tu entidad',
    input: { label: 'Entidad o institución', maxlength: 150, hint: 'Por ejemplo SENASAG o la asociación donde trabajas' }
  },
  acreditacion: {
    nombre: 'Tu N° de acreditación',
    input: { label: 'N° de acreditación', maxlength: 100 }
  },
  empresa: {
    nombre: 'Tu empresa',
    input: { label: 'Empresa o cafetería', maxlength: 150, hint: 'Déjalo vacío si compras a tu nombre' }
  },
  pais: {
    nombre: 'Tu país',
    input: { label: 'País', maxlength: 80, hint: 'Por ejemplo Alemania' }
  },
  ciudad: {
    nombre: 'Tu ciudad',
    input: { label: 'Ciudad', maxlength: 120 }
  }
}
const campoTelefono = computed(() => esComprador.value
  ? { label: 'Tu celular o WhatsApp', type: 'tel', maxlength: 20, autocomplete: 'tel', hint: 'Con el código de tu país, por ejemplo +49 151 2345678' }
  : CAMPOS.telefono.input)
const campoEditando = ref(null)
const valorCampo = ref('')
const errorCampo = ref('')
const guardandoCampo = ref(false)

function valorDe (campo) {
  if (campo === 'telefono') return esComprador.value ? celularActual.value : celularActual.value.replace(/^\+?591\s*/, '')
  if (['empresa', 'pais', 'ciudad'].includes(campo)) return trabajo.value[campo] || ''
  return usuario.value?.[campo] || ''
}

function abrirCampo (campo) {
  if (campoEditando.value === campo) {
    cerrarCampo()
    return
  }
  editandoPerfil.value = false
  cerrarPassword()
  campoEditando.value = campo
  valorCampo.value = valorDe(campo)
  errorCampo.value = ''
  nextTick(() => document.querySelector('.ajustes .formulario--dentro')?.scrollIntoView({ block: 'nearest', behavior: 'smooth' }))
}

function cerrarCampo () {
  campoEditando.value = null
  valorCampo.value = ''
  errorCampo.value = ''
}

async function guardarCampo () {
  const campo = campoEditando.value
  let valor = (valorCampo.value || '').trim()
  if (campo === 'telefono' && esComprador.value) {
    if (!/^\+?[0-9][0-9 \-]{5,18}[0-9]$/.test(valor)) {
      errorCampo.value = 'Escribe tu celular con el código de tu país, por ejemplo +49 151 2345678.'
      return
    }
  } else if (campo === 'telefono') {
    valor = valor.replace(/[\s-]/g, '').replace(/^\+?591/, '')
    if (!/^\d{7,8}$/.test(valor)) {
      errorCampo.value = 'Escribe tu celular con 8 números (o 7 si es un fijo), por ejemplo 71234567.'
      return
    }
  } else if (['empresa', 'ciudad'].includes(campo)) {
    // se pueden dejar vacíos
  } else if (campo === 'email' && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(valor)) {
    errorCampo.value = 'Escribe un correo válido, por ejemplo nombre@gmail.com.'
    return
  } else if (!valor) {
    errorCampo.value = 'Escribe ' + CAMPOS[campo].nombre.toLowerCase() + '.'
    return
  }
  guardandoCampo.value = true
  errorCampo.value = ''
  try {
    await guardarCuenta({ [campo]: valor })
    cerrarCampo()
    $q.notify({ type: 'positive', message: `${CAMPOS[campo].nombre} se guardó.` })
  } catch (err) {
    errorCampo.value = mensajeDeError(err, 'No se pudo guardar.')
  } finally {
    guardandoCampo.value = false
  }
}

// ---------- Contraseña ----------
const formPasswordAbierto = ref(false)
const guardandoPassword = ref(false)
const errorPassword = ref('')
const verPassword = ref(false)
const formPassword = ref({ actual: '', nueva: '', confirmacion: '' })

function abrirPassword () {
  cerrarCampo()
  editandoPerfil.value = false
  formPassword.value = { actual: '', nueva: '', confirmacion: '' }
  errorPassword.value = ''
  verPassword.value = false
  formPasswordAbierto.value = true
}

function cerrarPassword () {
  formPasswordAbierto.value = false
  formPassword.value = { actual: '', nueva: '', confirmacion: '' }
  errorPassword.value = ''
}

const fuerza = computed(() => {
  const v = formPassword.value.nueva
  if (!v) return { nivel: 0, texto: MENSAJE_PASSWORD }
  if (!passwordValida(v)) return { nivel: 1, texto: `Débil: ${MENSAJE_PASSWORD.toLowerCase()}` }
  const extra = (/[A-Z]/.test(v) && /[a-z]/.test(v) ? 1 : 0) + (/[^\p{L}\p{N}]/u.test(v) ? 1 : 0) + (v.length >= 12 ? 1 : 0)
  return extra >= 1 ? { nivel: 3, texto: 'Fuerte' } : { nivel: 2, texto: 'Aceptable. Con mayúsculas o un símbolo queda más segura' }
})

async function guardarPassword () {
  const { actual, nueva, confirmacion } = formPassword.value
  if (tienePassword.value && !actual) {
    errorPassword.value = 'Escribe tu contraseña actual.'
    return
  }
  if (!passwordValida(nueva)) {
    errorPassword.value = MENSAJE_PASSWORD + '.'
    return
  }
  if (nueva !== confirmacion) {
    errorPassword.value = 'Las dos contraseñas no coinciden.'
    return
  }
  guardandoPassword.value = true
  errorPassword.value = ''
  try {
    const mensaje = await auth.cambiarPassword(actual, nueva, confirmacion)
    cerrarPassword()
    $q.notify({ type: 'positive', message: mensaje || 'Contraseña actualizada.' })
    if (resumen.value?.cuenta) resumen.value.cuenta.tiene_password = true
  } catch (err) {
    errorPassword.value = mensajeDeError(err, 'No se pudo cambiar la contraseña.')
  } finally {
    guardandoPassword.value = false
  }
}

// ---------- Avisos (se guardan al tocar) ----------
const guardandoAviso = ref(null)

async function cambiarAviso (campo) {
  const actual = {
    notificar_plagas: usuario.value?.notificar_plagas !== false,
    notificar_stock: usuario.value?.notificar_stock !== false
  }
  actual[campo] = !actual[campo]
  guardandoAviso.value = campo
  try {
    await auth.actualizarPreferencias(actual.notificar_plagas, actual.notificar_stock)
  } catch (err) {
    $q.notify({ type: 'negative', message: err.response?.data?.message || 'No se pudo guardar el aviso.' })
  } finally {
    guardandoAviso.value = null
  }
}

// ---------- Navegar ----------
function cerrar () {
  emit('update:modelValue', false)
}

function ir (ruta) {
  cerrar()
  router.push(ruta)
}

function emitirYCerrar (evento) {
  cerrar()
  emit(evento)
}

// ---------- Fechas (hora de Bolivia) ----------
const ZONA = 'America/La_Paz'

function fechaLarga (valor) {
  if (!valor) return ''
  return new Date(valor).toLocaleDateString('es-BO', { timeZone: ZONA, day: 'numeric', month: 'long', year: 'numeric' })
}

function diaBolivia (fecha) {
  return fecha.toLocaleDateString('en-CA', { timeZone: ZONA })
}

// "hoy, 10:52" · "ayer, 18:05" · "hace 5 días" · "12 de septiembre de 2026"
function cuando (valor) {
  if (!valor) return ''
  const f = new Date(valor)
  const hora = f.toLocaleTimeString('es-BO', { timeZone: ZONA, hour: '2-digit', minute: '2-digit' })
  const hoy = new Date()
  const ayer = new Date(hoy.getTime() - 24 * 3600 * 1000)
  if (diaBolivia(f) === diaBolivia(hoy)) return `hoy, ${hora}`
  if (diaBolivia(f) === diaBolivia(ayer)) return `ayer, ${hora}`
  const dias = Math.floor((hoy - f) / (24 * 3600 * 1000))
  if (dias < 30) return `hace ${dias} días`
  return fechaLarga(valor)
}

</script>

<style scoped>
.ajustes {
  width: 420px;
  max-width: calc(100vw - 24px);
  height: calc(100vh - 24px);
  height: calc(100dvh - 24px);
  border-radius: 22px !important;
  display: flex;
  flex-direction: column;
  overflow: hidden;
  box-shadow: 0 18px 48px rgba(42, 31, 24, 0.35) !important;
  color: var(--color-texto-oscuro);
}
.ajustes--celular {
  width: 100vw;
  max-width: 100vw;
  height: 100%;
  margin: 0;
  border-radius: 0 !important;
}

.ajustes__cabecera {
  display: flex;
  align-items: center;
  gap: 10px;
  padding: 14px 14px 12px 18px;
  border-bottom: 1px solid rgba(138, 90, 30, 0.16);
}
.ajustes__rosca {
  width: 34px;
  height: 34px;
  border-radius: 11px;
  display: grid;
  place-items: center;
  color: #fff;
  background: var(--gradiente-icono);
}
.ajustes__titulo {
  flex: 1;
  font-size: 1.2rem;
  font-weight: 700;
}
.ajustes__cuerpo {
  flex: 1;
  overflow-y: auto;
  padding: 16px 16px 20px;
  overscroll-behavior: contain;
}

/* ---------- Perfil ---------- */
.perfil {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 14px;
  border-radius: 16px;
  background: rgba(224, 168, 74, 0.18);
}
.perfil__avatar {
  width: 48px;
  height: 48px;
  flex: none;
  border-radius: 50%;
  display: grid;
  place-items: center;
  font-weight: 700;
  font-size: 1.05rem;
  color: #fff;
  background: var(--gradiente-icono);
}
.perfil__texto {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.perfil__texto strong {
  font-size: 1rem;
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.perfil__texto span {
  font-size: 0.8125rem;
  color: var(--color-texto-suave);
  overflow: hidden;
  text-overflow: ellipsis;
  white-space: nowrap;
}
.perfil__texto .perfil__rol {
  align-self: flex-start;
  margin-top: 5px;
  white-space: nowrap;
  font-size: 0.72rem;
  font-weight: 600;
  padding: 3px 9px;
  border-radius: 999px;
  color: #fff;
  background: #6d4c41;
}
.perfil__texto .perfil__rol--productor { background: #43a047; }
.perfil__texto .perfil__rol--verificador { background: #1e88e5; }
.perfil__texto .perfil__rol--comprador { background: #00897b; }
.perfil__editar {
  color: var(--color-texto-suave);
}

/* ---------- Formularios ---------- */
.formulario {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 12px;
  padding: 14px;
  border-radius: 14px;
  background: rgba(138, 90, 30, 0.07);
}
.formulario--dentro {
  margin: 0 0 4px;
}
.formulario__acciones {
  display: flex;
  justify-content: flex-end;
  gap: 8px;
}
.formulario__error {
  color: #c62828;
  font-size: 0.8125rem;
}
.formulario__pie {
  display: flex;
  align-items: center;
  gap: 6px;
  margin: 0;
  font-size: 0.75rem;
  color: var(--color-texto-suave);
}

/* ---------- Bloques y filas ---------- */
.bloque {
  margin-top: 18px;
}
.bloque__titulo {
  font-size: 0.72rem;
  font-weight: 700;
  letter-spacing: 0.08em;
  text-transform: uppercase;
  color: var(--color-texto-suave);
  margin: 0 4px 8px;
}
.filas,
.enlaces {
  display: flex;
  flex-direction: column;
  border-radius: 16px;
  overflow: hidden;
  background: rgba(255, 255, 255, 0.45);
  border: 1px solid rgba(138, 90, 30, 0.14);
}
.fila-esqueleto {
  margin: 6px;
  border-radius: 10px;
}
.fila,
.enlace-fila {
  display: flex;
  align-items: center;
  gap: 12px;
  padding: 11px 14px;
  min-height: 56px;
  text-align: left;
  font: inherit;
  color: inherit;
  background: none;
  border: none;
  width: 100%;
}
.fila + .fila,
.fila + .formulario,
.formulario + .fila,
.enlace-fila + .enlace-fila {
  border-top: 1px solid rgba(138, 90, 30, 0.12);
}
.fila--boton,
.enlace-fila {
  cursor: pointer;
  transition: background 0.2s ease;
}
.fila--boton:hover,
.enlace-fila:hover {
  background: rgba(138, 90, 30, 0.08);
}
.fila--boton:focus-visible,
.enlace-fila:focus-visible,
.fila__accion:focus-visible,
.cifra--boton:focus-visible,
.salir:focus-visible {
  outline: 2px solid var(--color-primario);
  outline-offset: -2px;
}
.fila--columna {
  flex-direction: column;
  align-items: stretch;
}
.fila__fila {
  display: flex;
  align-items: center;
  gap: 12px;
}
.fila__icono,
.enlace-fila__icono {
  width: 36px;
  height: 36px;
  flex: none;
  border-radius: 11px;
  display: grid;
  place-items: center;
  color: #8a5a1e;
  background: rgba(212, 166, 47, 0.18);
}
.fila__texto,
.enlace-fila__texto {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.fila__texto strong,
.enlace-fila__texto strong {
  font-size: 0.9rem;
  font-weight: 600;
}
.fila__texto span,
.enlace-fila__texto span {
  font-size: 0.8rem;
  color: var(--color-texto-suave);
  overflow-wrap: anywhere;
}
.fila__accion {
  flex: none;
  display: inline-block;
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 600;
  padding: 6px 14px;
  border-radius: 999px;
  border: 1px solid rgba(138, 90, 30, 0.45);
  color: #6d4c41;
  background: transparent;
  cursor: pointer;
}
.fila__accion:hover {
  background: rgba(138, 90, 30, 0.1);
}
.enlace-fila__flecha {
  color: var(--color-texto-suave);
}

/* Fila de un dato que falta (celular, entidad, acreditación) */
.fila--falta .fila__icono {
  color: #b45309;
  background: rgba(245, 158, 11, 0.2);
}
.fila--falta .fila__texto span {
  color: #b45309;
}
.fila__accion--falta {
  color: #fff;
  border-color: transparent;
  background: #d97706;
}
.fila--boton:hover .fila__accion--falta {
  background: #b45309;
}

/* Aviso de que falta registrar algo */
.falta {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-top: 12px;
  padding: 12px 14px;
  border-radius: 16px;
  background: rgba(245, 158, 11, 0.16);
  border: 1px solid rgba(217, 119, 6, 0.45);
}
.falta__icono {
  color: #d97706;
  flex: none;
}
.falta__texto {
  flex: 1;
  min-width: 0;
  display: flex;
  flex-direction: column;
}
.falta__texto strong {
  font-size: 0.9rem;
}
.falta__texto span {
  font-size: 0.78rem;
  color: var(--color-texto-suave);
}
.falta__boton {
  flex: none;
  font: inherit;
  font-size: 0.8125rem;
  font-weight: 600;
  padding: 7px 14px;
  border-radius: 999px;
  border: none;
  color: #fff;
  background: #d97706;
  cursor: pointer;
}
.falta__boton:hover {
  background: #b45309;
}
.falta__boton:focus-visible {
  outline: 2px solid var(--color-primario);
  outline-offset: 2px;
}

/* Estado (Activa / Al día / Haz una) */
.estado {
  flex: none;
  display: inline-flex;
  align-items: center;
  gap: 4px;
  font-size: 0.72rem;
  font-weight: 600;
  padding: 3px 9px;
  border-radius: 999px;
}
.estado--ok {
  color: #2e7d32;
  background: rgba(67, 160, 71, 0.14);
}
.estado--aviso {
  color: #b45309;
  background: rgba(245, 158, 11, 0.18);
}

/* Interruptor */
.interruptor {
  flex: none;
  width: 44px;
  height: 26px;
  border-radius: 999px;
  padding: 3px;
  background: rgba(138, 90, 30, 0.25);
  transition: background 0.2s ease;
}
.interruptor__bola {
  display: block;
  width: 20px;
  height: 20px;
  border-radius: 50%;
  background: #fff;
  box-shadow: 0 1px 3px rgba(0, 0, 0, 0.25);
  transition: transform 0.2s ease;
}
.interruptor--activo {
  background: var(--color-primario);
}
.interruptor--activo .interruptor__bola {
  transform: translateX(18px);
}

/* Fuerza de la contraseña */
.fuerza {
  display: flex;
  align-items: center;
  gap: 10px;
  margin-top: -2px;
}
.fuerza__rayas {
  display: flex;
  gap: 4px;
}
.fuerza__rayas i {
  width: 30px;
  height: 5px;
  border-radius: 3px;
  background: rgba(138, 90, 30, 0.18);
  transition: background 0.2s ease;
}
.fuerza[data-nivel="1"] .fuerza__rayas i:nth-child(-n+1) { background: #e53935; }
.fuerza[data-nivel="2"] .fuerza__rayas i:nth-child(-n+2) { background: #f59e0b; }
.fuerza[data-nivel="3"] .fuerza__rayas i { background: #43a047; }
.fuerza__texto {
  font-size: 0.75rem;
  color: var(--color-texto-suave);
}

/* ---------- Cifras de "Tu trabajo" ---------- */
.cifras {
  display: grid;
  grid-template-columns: repeat(4, 1fr);
  gap: 8px;
  margin-bottom: 8px;
}
.cifras--3 {
  grid-template-columns: repeat(3, 1fr);
}
.cifra {
  display: flex;
  flex-direction: column;
  align-items: center;
  text-align: center;
  gap: 2px;
  padding: 12px 6px 10px;
  border-radius: 14px;
  font: inherit;
  color: inherit;
  background: rgba(255, 255, 255, 0.45);
  border: 1px solid rgba(138, 90, 30, 0.14);
}
.cifra--boton {
  cursor: pointer;
  transition: transform 0.15s ease, background 0.2s ease;
}
.cifra--boton:hover {
  background: rgba(212, 166, 47, 0.16);
  transform: translateY(-1px);
}
.cifra--aviso {
  border-color: rgba(245, 158, 11, 0.6);
  background: rgba(245, 158, 11, 0.12);
}
.cifra__icono {
  color: #8a5a1e;
}
.cifra__numero {
  font-size: 1.35rem;
  font-weight: 700;
  line-height: 1.15;
}
.cifra__texto {
  font-size: 0.7rem;
  line-height: 1.2;
  color: var(--color-texto-suave);
}
@media (max-width: 380px) {
  .cifras { grid-template-columns: repeat(2, 1fr); }
  .cifras--3 { grid-template-columns: repeat(3, 1fr); }
}

/* ---------- Cerrar sesión y pie ---------- */
.salir {
  margin-top: 20px;
  width: 100%;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
  padding: 12px;
  border-radius: 14px;
  font: inherit;
  font-weight: 600;
  color: #c62828;
  background: rgba(198, 40, 40, 0.08);
  border: 1px solid rgba(198, 40, 40, 0.25);
  cursor: pointer;
  transition: background 0.2s ease;
}
.salir:hover {
  background: rgba(198, 40, 40, 0.14);
}
.pie {
  margin-top: 14px;
  text-align: center;
  font-size: 0.72rem;
  color: var(--color-texto-suave);
}
</style>

<style>
/* Panel flotante con el mismo aire arriba, abajo y a la derecha */
.ajustes-dialogo .q-dialog__inner--right {
  padding: 12px !important;
}
.ajustes-dialogo .q-dialog__inner--right > div {
  max-height: calc(100vh - 24px) !important;
}

/* Tema oscuro (fuera de "scoped" porque el selector está en <html>) */
html[data-tema="oscuro"] .ajustes .filas,
html[data-tema="oscuro"] .ajustes .enlaces,
html[data-tema="oscuro"] .ajustes .cifra {
  background: rgba(255, 255, 255, 0.04);
  border-color: rgba(224, 168, 74, 0.2);
}
html[data-tema="oscuro"] .ajustes .fila__icono,
html[data-tema="oscuro"] .ajustes .enlace-fila__icono,
html[data-tema="oscuro"] .ajustes .cifra__icono {
  color: #f3dfa0;
}
html[data-tema="oscuro"] .ajustes .fila__accion {
  color: #f0dfc0;
  border-color: rgba(224, 168, 74, 0.45);
}
html[data-tema="oscuro"] .ajustes .estado--ok { color: #a5d6a7; }
html[data-tema="oscuro"] .ajustes .estado--aviso { color: #fbbf24; }
html[data-tema="oscuro"] .ajustes .salir { color: #ef9a9a; }
html[data-tema="oscuro"] .ajustes .fila--falta .fila__icono,
html[data-tema="oscuro"] .ajustes .fila--falta .fila__texto span,
html[data-tema="oscuro"] .ajustes .falta__icono { color: #fbbf24; }
html[data-tema="oscuro"] .ajustes .fila__accion--falta { color: #fff; }
html[data-tema="oscuro"] .ajustes .formulario__error { color: #ef9a9a; }
html[data-tema="oscuro"] .ajustes .ajustes__cerrar { color: #f0e6d8; }
</style>
