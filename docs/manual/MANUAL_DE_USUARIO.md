# Manual de Usuario CaféTrace Bolivia

Sistema Web de Trazabilidad Inteligente del Café Boliviano · Autor: Alex Butron Lopez · Sistema publicado: https://cafetrace.up.railway.app

Versión completa en PDF, con carátula e índices: [Manual_de_Usuario_CafeTrace_Bolivia.pdf](Manual_de_Usuario_CafeTrace_Bolivia.pdf)

## 1. Introducción

### 1.1. ¿Qué es CaféTrace Bolivia?

**CaféTrace Bolivia** es un sistema web de trazabilidad inteligente del café boliviano. Permite seguir cada lote de café desde la parcela donde se cosechó hasta el comprador que lo recibe en otro país. Cada lote recibe un **código de trazabilidad único** y un **código QR**; cualquier persona puede escanear ese QR con su celular y ver, sin crear una cuenta, de dónde viene el café, cómo se procesó, qué calidad tiene y por dónde viajó.

Además, el sistema ayuda al productor a cuidar su cultivo: consulta el clima de cada parcela, guarda observaciones con fotos y usa **inteligencia artificial** para revisar una foto de la hoja y avisar si detecta una plaga o enfermedad como la roya.

Este manual explica, paso a paso, cómo usar todas las pantallas del sistema. Cada paso dice qué tienes que hacer y qué hace el sistema cuando lo haces. Las imágenes son capturas reales del sistema publicado.

### 1.2. ¿Quiénes usan el sistema?

El sistema tiene cuatro tipos de usuario. Cada uno ve solo las pantallas que le corresponden (Tabla N°1):

<p align="center"><b>Tabla N°1:</b> <i>Roles del sistema y lo que hace cada uno</i></p>

| Rol | Qué hace en el sistema |
| --- | --- |
| **Productor** | Registra sus parcelas y cosechas, anota el clima y las observaciones del cultivo, revisa sus plantas con la inteligencia artificial, registra el procesamiento y la calidad de cada lote, controla su inventario y pide que un verificador revise sus lotes. |
| **Verificador** | Revisa las solicitudes de los productores: comprueba el origen del lote en el mapa, su producción, su procesamiento y su calidad, y decide si el lote queda Verificado, Observado (hay algo que corregir) o Rechazado. |
| **Administrador** | Aprueba las cuentas nuevas, crea cuentas de verificadores y administradores, cambia roles y contraseñas temporales, autoriza la exportación de los lotes verificados, registra el viaje del envío, atiende los reclamos y revisa la auditoría, el archivo y las copias de seguridad. |
| **Comprador** | No necesita cuenta. Escanea el código QR del lote y ve toda su historia en español o en inglés, descarga el certificado, contacta al productor por WhatsApp o registra un reclamo. |

<p align="center"><sub><b>Fuente:</b> Elaboración propia.</sub></p>

### 1.3. Qué necesitas para usarlo

1. Una computadora, tableta o celular con conexión a internet.
2. Un navegador de internet actualizado: Google Chrome, Microsoft Edge o Mozilla Firefox.
3. La dirección del sistema: **https://cafetrace.up.railway.app**
4. Una cuenta con su correo y contraseña. El comprador no necesita cuenta.

> **Dato útil:** el sistema se adapta solo al tamaño de la pantalla. En computadora el menú aparece a la izquierda; en el celular aparece una barra de botones en la parte de abajo.

### 1.4. Cuentas de acceso para la evaluación

Para revisar el sistema se pueden usar estas tres cuentas, una por cada rol (Tabla N°2):

<p align="center"><b>Tabla N°2:</b> <i>Cuentas de acceso para la evaluación</i></p>

| Rol | Nombre | Correo electrónico | Contraseña |
| --- | --- | --- | --- |
| Administrador | Alex Butron Lopez | butronalex354@gmail.com | Se entrega aparte |
| Verificador | carlos montes | carlosmontes@gmail.com | Se entrega aparte |
| Productor | micaela blanca | micaela456@gmail.com | Se entrega aparte |

<p align="center"><sub><b>Fuente:</b> Elaboración propia.</sub></p>

> **Importante:** estas cuentas tienen datos simulados para la demostración. Por seguridad, las contraseñas no se publican en el repositorio: se entregan directamente al docente evaluador.

## 2. Ingresar al sistema

### 2.1. Abrir el sistema

**Paso 1.** Abre el navegador de internet de tu computadora o de tu celular.

**Paso 2.** En la barra de direcciones, que está en la parte de arriba del navegador, escribe **https://cafetrace.up.railway.app** y presiona la tecla Enter (en el celular toca "Ir"). El sistema carga la pantalla de bienvenida, que muestra el título "Trazabilidad Inteligente del Café Boliviano" y las tres funciones principales del sistema (Figura N°1).

**Paso 3.** Haz clic en el botón dorado **"Ingresar al sistema"**. La pantalla se mueve y aparece el formulario para iniciar sesión.

<p align="center"><b>Figura N°1:</b> <i>Pantalla de bienvenida del sistema</i></p>
<p align="center"><img src="img/01_bienvenida.jpg" alt="Pantalla de bienvenida del sistema." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 2.2. Iniciar sesión

En el formulario de inicio de sesión (Figura N°2) sigue estos pasos:

<p align="center"><b>Figura N°2:</b> <i>Formulario para iniciar sesión</i></p>
<p align="center"><img src="img/02_login.jpg" alt="Formulario para iniciar sesión." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** Haz clic en el campo **"Correo electrónico"** y escribe el correo de tu cuenta, por ejemplo micaela456@gmail.com.

**Paso 2.** Haz clic en el campo **"Contraseña"** y escribe tu contraseña. Mientras escribes solo se ven puntos, para que nadie más pueda leerla. Si quieres comprobar lo que escribiste, haz clic en el **ícono del ojo** que está a la derecha: la contraseña se muestra. Vuelve a hacer clic en el ojo para ocultarla.

**Paso 3.** Si estás en tu propia computadora o celular, marca la casilla **"Recordarme"**. Así el sistema mantiene tu sesión abierta y no tienes que escribir tus datos cada vez. Si estás en una computadora de otra persona o de un lugar público, déjala sin marcar.

**Paso 4.** Haz clic en el botón **"Ingresar al sistema"** (Figura N°3). El sistema revisa que el correo y la contraseña sean correctos y te lleva a tu pantalla principal: el productor ve su **Inicio**, el verificador ve sus **solicitudes** y el administrador ve el **Panel del Administrador**.

**Paso 5.** Si debajo del formulario aparece un mensaje en rojo, léelo. "Credenciales incorrectas." quiere decir que el correo o la contraseña no coinciden; revísalos y vuelve a intentar. Si te equivocas seis veces seguidas, el sistema te pide esperar un minuto antes de volver a intentarlo; esto protege tu cuenta de personas que intentan adivinar la contraseña.

<p align="center"><b>Figura N°3:</b> <i>Formulario con el correo y la contraseña escritos</i></p>
<p align="center"><img src="img/03_login_lleno.jpg" alt="Formulario con el correo y la contraseña escritos." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

En el celular los pasos son los mismos. Primero se ve la pantalla de bienvenida y, al tocar "Ingresar al sistema", aparece el formulario (Figuras N°4 y N°5).

<table align="center"><tr><td align="center" valign="top"><b>Figura N°4:</b> <i>Pantalla de bienvenida en el celular</i><br><br><img src="img/06_bienvenida_celular.jpg" alt="Pantalla de bienvenida en el celular." width="213"><br><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></td><td align="center" valign="top"><b>Figura N°5:</b> <i>Formulario para iniciar sesión en el celular</i><br><br><img src="img/07_login_celular.jpg" alt="Formulario para iniciar sesión en el celular." width="213"><br><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></td></tr></table>

### 2.3. Ingresar con tu cuenta de Google

Debajo del botón "Ingresar al sistema" hay un botón redondo con la **"G" de Google** (Figura N°2). Sirve para entrar con tu cuenta de Gmail, sin escribir la contraseña del sistema.

**Paso 1.** En el formulario de inicio de sesión, haz clic en el botón redondo con la **"G"** de Google.

**Paso 2.** El sistema te lleva a la página de Google. Elige tu cuenta de Gmail, o escribe tu correo y la contraseña **de Gmail** (no la del sistema).

**Paso 3.** Google te pregunta si permites que el sistema vea tu nombre y tu correo. Acepta para continuar.

**Paso 4.** Google te devuelve al sistema. Si tu cuenta ya está aprobada, entras directamente a tu pantalla principal.

Lo que pasa depende de tu caso:

1. **Ya tenías una cuenta con ese mismo correo:** el sistema la une con tu cuenta de Google. Desde ese momento puedes entrar de las dos formas: con tu correo y contraseña, o con el botón de Google.
2. **Es la primera vez y no tenías cuenta:** el sistema crea una cuenta nueva de **productor** con tu nombre y tu correo de Google. Igual que en el registro normal, la cuenta queda **pendiente** hasta que el administrador la apruebe (sección 6.2) y aparece el mensaje "Tu cuenta todavía no fue aprobada por un administrador." Cuando te aprueben, vuelve a hacer clic en la "G" para entrar y luego completa tu registro de productor: CI, teléfono y dirección (sección 4.2).
3. **Tu cuenta fue rechazada o desactivada:** el sistema no te deja entrar y muestra el motivo debajo del formulario.

> **Importante:** si entraste con Google y quieres entrar también con tu correo, crea una contraseña desde el panel de Ajustes (sección 3.4). Si Google no te deja continuar, por ejemplo porque muestra que la aplicación todavía está en revisión, ingresa con tu correo y contraseña.

### 2.4. Crear una cuenta de productor

Solo los **productores** crean su cuenta por sí mismos. Las cuentas de verificador y de administrador las crea el administrador (sección 6.3).

**Paso 1.** En el formulario de inicio de sesión, abajo, junto a "¿Nuevo aquí?", haz clic en **"Crear una cuenta"**. El sistema abre el formulario de registro.

**Paso 2.** En **"Nombre completo"** escribe tu nombre y apellidos (Figura N°6).

**Paso 3.** En **"Correo electrónico"** escribe tu correo. Ese correo será tu usuario para entrar al sistema.

**Paso 4.** En **"Contraseña"** escribe una contraseña de al menos 8 caracteres que tenga letras y números. En **"Confirmar contraseña"** escríbela otra vez, exactamente igual. Con el ícono del ojo puedes ver lo que escribiste.

**Paso 5.** Completa tus datos de productor (Figura N°7): **"CI"** (por ejemplo 1234567 LP), **"Teléfono"**, **"WhatsApp"** si es un número distinto al teléfono, y **"Dirección"** (comunidad, municipio y provincia). Estos datos aparecen en la trazabilidad de tus lotes y permiten que el comprador te contacte.

**Paso 6.** Haz clic en **"Crear cuenta"**. El sistema guarda tu registro y muestra el mensaje: "Cuenta creada correctamente. Tu cuenta debe ser aprobada por un administrador antes de que puedas iniciar sesión."

**Paso 7.** Espera a que el administrador apruebe tu cuenta (sección 6.2). Mientras tanto, si intentas entrar, aparece el mensaje "Tu cuenta todavía no fue aprobada por un administrador." Cuando te aprueben, ya podrás iniciar sesión normalmente.

<table align="center"><tr><td align="center" valign="top"><b>Figura N°6:</b> <i>Formulario de registro, primera parte</i><br><br><img src="img/04_registro.jpg" alt="Formulario de registro, primera parte." width="213"><br><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></td><td align="center" valign="top"><b>Figura N°7:</b> <i>Formulario de registro, segunda parte, con el botón "Crear cuenta"</i><br><br><img src="img/05_registro_abajo.jpg" alt="Formulario de registro, segunda parte, con el botón "Crear cuenta"." width="213"><br><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></td></tr></table>

### 2.5. Primer ingreso con una contraseña temporal

Cuando el administrador crea tu cuenta o te asigna una contraseña temporal, esa contraseña sirve para entrar una sola vez. El sistema te pide crear una propia, para que solo tú la conozcas.

**Paso 1.** Inicia sesión con tu correo y la contraseña temporal que te dio el administrador, como se explica en la sección 2.2.

**Paso 2.** El sistema abre la pantalla **"Crea tu propia contraseña"**. Mientras no la crees, no puedes usar las demás pantallas.

**Paso 3.** En **"Contraseña nueva"** escribe una contraseña de al menos 8 caracteres con letras y números. Tiene que ser distinta de la temporal.

**Paso 4.** En **"Repítela"** escribe la misma contraseña otra vez.

**Paso 5.** Haz clic en **"Guardar y entrar"**. El sistema guarda tu contraseña nueva y te lleva a tu pantalla principal. Desde ahora entrarás siempre con esa contraseña.

### 2.6. Si olvidaste tu contraseña

Por seguridad, el sistema no muestra ni envía contraseñas: se guardan cifradas y nadie, ni el administrador, puede verlas. Si olvidaste la tuya:

**Paso 1.** Comunícate con el administrador del sistema.

**Paso 2.** El administrador te asigna una contraseña temporal desde su panel (sección 6.5) y te la da en persona o por un medio seguro.

**Paso 3.** Entra con esa contraseña temporal. El sistema te pedirá crear una contraseña nueva, como se explica en la sección 2.5.

### 2.7. Cerrar sesión

Cuando termines de usar el sistema, cierra tu sesión, sobre todo si usas una computadora compartida. Puedes hacerlo de tres formas:

1. En la computadora, haz clic en **"Cerrar sesión"**, en la parte de abajo del menú de la izquierda.
2. También puedes abrir el panel de **Ajustes** (el engranaje de arriba a la derecha) y hacer clic en el botón rojo **"Cerrar sesión"**, al final del panel.
3. En el celular, toca **"Más"** en la barra de abajo y luego **"Cerrar sesión"**.

En cualquiera de los tres casos, el sistema cierra tu sesión y vuelve a la pantalla de inicio de sesión.

## 3. Partes de la pantalla que usan todos

### 3.1. La pantalla principal en la computadora

Después de iniciar sesión, la pantalla tiene tres partes (Figura N°8):

1. Arriba está el **encabezado**, con el logo y el nombre "CaféTrace Bolivia", tu nombre y tu rol, la **campana de notificaciones** y el **engranaje de Ajustes**.
2. A la izquierda está el **menú lateral**, con las secciones de tu rol. La sección en la que estás se marca con un recuadro dorado. Para ir a otra sección, haz clic en su nombre.
3. En el centro está el **área de trabajo**, donde se muestra la sección que elegiste.

<p align="center"><b>Figura N°8:</b> <i>Pantalla principal del productor en la computadora</i></p>
<p align="center"><img src="img/10_inicio.jpg" alt="Pantalla principal del productor en la computadora." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

Si quieres más espacio, haz clic en el botón con dos flechas (**«**) que está arriba del menú lateral: el menú se achica y muestra solo los íconos. Al pasar el mouse sobre un ícono aparece su nombre. Haz clic otra vez en el botón para agrandarlo. El sistema recuerda tu elección.

### 3.2. La pantalla principal en el celular

En el celular, el menú lateral se reemplaza por una **barra de botones abajo** (Figura N°9).

**Paso 1.** Toca cualquiera de los botones de la barra para ir a esa sección. El botón de la sección actual se marca con una curva dorada.

**Paso 2.** Toca **"Más"** para ver todas las demás secciones de tu rol (Figura N°10). Se abre una hoja desde abajo con un botón por cada sección y, al final, el botón **"Cerrar sesión"**.

**Paso 3.** Para cerrar esa hoja sin elegir nada, toca la **X** de arriba a la derecha.

<table align="center"><tr><td align="center" valign="top"><b>Figura N°9:</b> <i>Pantalla principal en el celular, con la barra de botones abajo</i><br><br><img src="img/35_celular_inicio.jpg" alt="Pantalla principal en el celular, con la barra de botones abajo." width="213"><br><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></td><td align="center" valign="top"><b>Figura N°10:</b> <i>Hoja "Todas las secciones" que se abre con el botón "Más"</i><br><br><img src="img/36_celular_mas.jpg" alt="Hoja "Todas las secciones" que se abre con el botón "Más"." width="213"><br><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></td></tr></table>

### 3.3. La campana de notificaciones

La campana, arriba a la derecha, te avisa de lo que tienes pendiente. Si tienes avisos, aparece un número rojo encima de la campana.

**Paso 1.** Haz clic en la **campana**. Se abre la lista "Notificaciones, lo que tienes pendiente" (Figura N°11).

**Paso 2.** Lee cada aviso: tiene un título, una explicación y cuándo ocurrió (por ejemplo "hace 5 min" o "ayer").

**Paso 3.** Haz clic en un aviso para ir directamente a la pantalla donde puedes atenderlo.

**Paso 4.** Si no tienes nada pendiente, la lista dice "Estás al día: no tienes nada pendiente."

<p align="center"><b>Figura N°11:</b> <i>Campana de notificaciones abierta (productor)</i></p>
<p align="center"><img src="img/11_campana_productor.jpg" alt="Campana de notificaciones abierta (productor)." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

Lo que avisa la campana depende de tu rol (Tabla N°3):

<p align="center"><b>Tabla N°3:</b> <i>Avisos de la campana según el rol</i></p>

| Rol | Avisos que recibe |
| --- | --- |
| Productor | Alertas de plagas o enfermedades detectadas por la IA, avisos de stock bajo en el inventario, avisos sobre el suelo de su parcela, y lo que decidió el verificador sobre sus lotes (verificado, observado o rechazado). |
| Verificador | Los lotes que esperan su revisión. |
| Administrador | Cuentas nuevas por aprobar, reclamos de compradores, lotes verificados listos para exportar y el recordatorio de hacer la copia de seguridad si pasó más de una semana. |

<p align="center"><sub><b>Fuente:</b> Elaboración propia.</sub></p>

La campana se actualiza sola cada minuto y cada vez que cambias de pantalla. Cuando atiendes lo pendiente, el aviso desaparece.

### 3.4. El panel de Ajustes

El panel de Ajustes reúne tus datos y las opciones de tu cuenta. Para abrirlo, haz clic en el **engranaje** de arriba a la derecha o en tu **nombre**, abajo en el menú lateral. En la computadora se abre a la derecha; en el celular ocupa toda la pantalla.

<p align="center"><b>Figura N°12:</b> <i>Panel de Ajustes, parte de arriba</i></p>
<p align="center"><img src="img/12_ajustes_productor.jpg" alt="Panel de Ajustes, parte de arriba." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

En la parte de arriba (Figura N°12) están tus datos: tus iniciales, tu nombre, tu correo y tu rol. Debajo, en **"Tu cuenta"**, están tu correo, tu celular, tu contraseña, la fecha desde la que eres miembro, tu último ingreso y el estado de tu cuenta. En **"Tu trabajo"** se ven los números de tu trabajo según tu rol; al tocar uno de esos cuadros, el sistema te lleva a la pantalla que corresponde.

<p align="center"><b>Figura N°13:</b> <i>Panel de Ajustes, parte de abajo: avisos, apariencia, ayuda y cerrar sesión</i></p>
<p align="center"><img src="img/13_ajustes_productor_abajo.jpg" alt="Panel de Ajustes, parte de abajo: avisos, apariencia, ayuda y cerrar sesión." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

#### 3.4.1. Cambiar tu nombre

**Paso 1.** En el panel de Ajustes, haz clic en el **lápiz** que está a la derecha de tu nombre.

**Paso 2.** Escribe tu nombre correcto en el campo **"Tu nombre"**.

**Paso 3.** Haz clic en **"Guardar"**. El sistema guarda el cambio y muestra "Tu nombre se guardó."

#### 3.4.2. Registrar o cambiar tu celular

Si todavía no registraste tu celular, el sistema te avisa de tres formas: un aviso amarillo al entrar, un puntito naranja en el engranaje y un recuadro naranja en el panel de Ajustes. Para registrarlo:

**Paso 1.** En el panel de Ajustes, haz clic en la fila **"Celular"** (o en el botón **"Agregar"** del recuadro naranja). Se abre un campo para escribir.

**Paso 2.** Escribe tu número de celular con 8 números, por ejemplo 71234567. El código +591 de Bolivia ya aparece escrito.

**Paso 3.** Haz clic en **"Guardar"**. El sistema revisa que el número sea válido, lo guarda y muestra "Tu celular se guardó". El aviso naranja desaparece.

#### 3.4.3. Cambiar tu correo

**Paso 1.** Haz clic en la fila **"Correo"**.

**Paso 2.** Escribe tu correo nuevo. Recuerda que el correo es con el que entras al sistema.

**Paso 3.** Haz clic en **"Guardar"**. Si ese correo ya lo usa otra cuenta, el sistema te avisa y no lo cambia.

#### 3.4.4. Cambiar tu contraseña

**Paso 1.** En la fila **"Contraseña"**, haz clic en el botón **"Cambiar"**. Se abre el formulario ahí mismo.

**Paso 2.** En **"Contraseña actual"** escribe la contraseña que usas ahora.

**Paso 3.** En **"Contraseña nueva"** escribe la nueva. Debajo aparecen tres rayitas que indican qué tan segura es: una roja significa débil, dos naranjas aceptable y tres verdes fuerte. Para que sea fuerte, usa mayúsculas, minúsculas, números o algún símbolo.

**Paso 4.** En **"Repite la contraseña nueva"** escríbela otra vez. Si no coincide, el sistema te lo dice en rojo.

**Paso 5.** Si quieres comprobar lo que escribiste, haz clic en el **ojo** del campo "Contraseña nueva": las contraseñas se muestran. Vuelve a hacer clic en el ojo para ocultarlas.

**Paso 6.** Haz clic en **"Cambiar contraseña"**. El sistema guarda la contraseña nueva y, por seguridad, **cierra tus sesiones abiertas en otros celulares o computadoras**. La sesión desde la que hiciste el cambio sigue abierta.

Si tu cuenta la creaste con Google y todavía no tienes contraseña, la fila dice "Aún no tienes. Créala para entrar con tu correo." y el botón dice **"Crear"**. Los pasos son los mismos, pero no se pide la contraseña actual y el botón final dice **"Crear contraseña"**. Desde ese momento también puedes entrar con tu correo y esa contraseña.

#### 3.4.5. Elegir qué avisos te llegan (solo productor)

En la sección **"Avisos"** del panel de Ajustes (Figura N°13) eliges qué alertas quieres recibir. Hay dos interruptores:

**Paso 1.** En el panel de Ajustes, baja hasta la sección **"Avisos"**.

**Paso 2.** **"Plagas y enfermedades"** te avisa cuando la inteligencia artificial detecta algo en tus fotos (sección 4.10). Haz clic en esa fila para apagar o encender el aviso.

**Paso 3.** **"Stock bajo"** te avisa cuando un lote baja del stock mínimo en el inventario (sección 4.13). Haz clic en esa fila para apagar o encender el aviso.

**Paso 4.** El cambio se guarda solo, en ese momento. Si el interruptor está encendido, recibes ese aviso; si está apagado, no lo recibes.

> **Importante:** si apagas un aviso, esas alertas dejan de aparecer en la campana y en la lista de Alertas de la pantalla Calidad, pero el diagnóstico de la foto igual te muestra su resultado. Si lo vuelves a encender, esas alertas se vuelven a ver.

#### 3.4.6. Cambiar el tamaño de la letra y el modo oscuro

**Paso 1.** En la sección **"Apariencia"**, en "Tamaño de letra", haz clic en **"Pequeño"**, **"Normal"** o **"Grande"**. Todo el sistema cambia de tamaño en ese momento.

**Paso 2.** Para trabajar de noche, activa el interruptor **"Modo oscuro"**: el sistema cambia a colores oscuros que cansan menos la vista. Vuelve a tocarlo para regresar al modo de día.

**Paso 3.** Estas dos opciones se guardan en tu navegador y se mantienen la próxima vez que entres.

#### 3.4.7. Ayuda y soporte

Al final del panel, la opción **"Ayuda y soporte"** abre una guía corta con las tareas principales de tu rol. Debajo está el botón rojo **"Cerrar sesión"**.

## 4. Manual del productor

Esta sección se explica con la cuenta de la productora **micaela blanca** (micaela456@gmail.com). El menú del productor tiene estas secciones: Inicio, Parcelas, Producción, Monitoreo, Procesamiento, Calidad, Inventario y Alertas.

### 4.1. Inicio

La pantalla de Inicio (Figura N°8) es un resumen de tu trabajo. Arriba te saluda con tu nombre y la fecha de hoy. Debajo hay cuatro cuadros: **Parcelas**, **Cosechas registradas**, **Kg cosechados** y **Última cosecha**. Luego están los botones **"Nueva parcela"** y **"Registrar cosecha"**, que llevan directamente a esos formularios, y la lista **"Qué está pasando"**, que te avisa de cosas importantes, por ejemplo una parcela que todavía no tiene cosechas. Al tocar un aviso de esa lista, el sistema te lleva a la pantalla donde lo puedes resolver.

Si todavía no registraste ninguna parcela, aparece el mensaje "Todavía no tienes parcelas registradas" con el botón **"Registrar mi primera parcela"**, que te lleva a la pantalla Parcelas para registrarla (sección 4.3).

> **Importante:** si a tu registro de productor le faltan datos (CI, teléfono o dirección), aparece arriba un recuadro amarillo con el botón "Completar". Esos datos son necesarios para la trazabilidad de tus lotes.

### 4.2. Completar tu registro de productor

En **Parcelas**, la parte de arriba muestra **"Mi registro de productor"** con tu nombre completo, CI, teléfono, WhatsApp y dirección (Figura N°14). Debes completarlo antes de registrar parcelas.

<p align="center"><b>Figura N°14:</b> <i>Pantalla Parcelas: registro de productor y lista de parcelas</i></p>
<p align="center"><img src="img/14_parcelas.jpg" alt="Pantalla Parcelas: registro de productor y lista de parcelas." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** En el menú, haz clic en **"Parcelas"**.

**Paso 2.** En la fila de "Mi registro de productor", haz clic en el **lápiz** de la columna "Acciones". Se abre la ventana **"Mi perfil de productor"** (Figura N°15).

**Paso 3.** Completa o corrige **Nombre completo**, **CI**, **Teléfono**, **WhatsApp** y **Dirección**.

**Paso 4.** Haz clic en **"Guardar"**. El sistema guarda tus datos y los muestra en la tabla. Si cambias el teléfono aquí, también se usa como tu celular de contacto.

<p align="center"><b>Figura N°15:</b> <i>Ventana "Mi perfil de productor"</i></p>
<p align="center"><img src="img/15_mi_registro.jpg" alt="Ventana "Mi perfil de productor"." width="519"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.3. Registrar una parcela

Una parcela es un terreno donde cultivas café. El sistema guarda su ubicación exacta en el mapa, y esa ubicación aparece después en el QR de cada lote como prueba del origen.

**Paso 1.** En **Parcelas**, haz clic en el botón **"Nueva parcela"**, a la derecha de "Mis parcelas". Se abre la ventana **"Nueva parcela"**.

**Paso 2.** En **"Nombre de la parcela"** escribe un nombre que te ayude a reconocerla, por ejemplo "Santa Rosa".

**Paso 3.** Para marcar dónde está, deja elegida la opción **"Marcar ubicación"** (Figura N°16). Tienes tres formas de hacerlo: escribir el nombre del lugar en **"Buscar un lugar"** (por ejemplo Caranavi o Chulumani), hacer clic en **"Buscar"** y elegir el resultado correcto de la lista; o, si estás en la parcela, tocar **"Marcar mi parcela aquí"** para usar el GPS de tu celular; o hacer clic directamente sobre el mapa en el punto exacto. En los tres casos aparece un pin dorado y el campo **"Ubicación (lat, lng)"** se llena solo.

**Paso 4.** Si el navegador te pide permiso para usar tu ubicación, toca **"Permitir"**. Sin ese permiso el GPS no funciona, pero igual puedes buscar el lugar o hacer clic en el mapa.

**Paso 5.** Para ver mejor el terreno, usa los botones de arriba a la derecha del mapa: **Estándar** (calles), **Satélite** (foto real) o **Relieve** (montañas). Acércate o aléjate con los botones **+** y **−**, con la ruedita del mouse o con dos dedos en el celular.

**Paso 6.** Si quieres dibujar el borde del terreno, haz clic en **"Dibujar el borde"** (Figura N°17) y luego haz clic en cada esquina del terreno, en orden. Necesitas al menos 3 puntos. Debajo del mapa se cuenta cuántos puntos llevas; **"Deshacer punto"** quita el último y **"Borrar borde"** los quita todos.

**Paso 7.** Baja dentro de la ventana y elige el **"Tipo de suelo"**. Escribe el **"Tamaño de terreno (ha)"** en hectáreas.

**Paso 8.** Haz clic en **"Guardar"**. El sistema registra la parcela y la muestra en la lista "Mis parcelas".

<p align="center"><b>Figura N°16:</b> <i>Ventana "Nueva parcela", opción "Marcar ubicación"</i></p>
<p align="center"><img src="img/16_nueva_parcela.jpg" alt="Ventana "Nueva parcela", opción "Marcar ubicación"." width="492"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

<p align="center"><b>Figura N°17:</b> <i>Ventana "Nueva parcela", opción "Dibujar el borde"</i></p>
<p align="center"><img src="img/17_nueva_parcela_borde.jpg" alt="Ventana "Nueva parcela", opción "Dibujar el borde"." width="492"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.4. Ver, editar o eliminar una parcela

**Paso 1.** En **Parcelas**, en la lista "Mis parcelas", puedes escribir en el buscador para encontrar una parcela por su nombre, ubicación o tipo de suelo.

**Paso 2.** Haz clic en la parcela. Se despliega su información y un mapa con su ubicación y su borde (Figura N°18). Si te alejaste mucho en el mapa, el botón de volver lo encuadra otra vez en la parcela.

**Paso 3.** Para corregir sus datos, haz clic en **"Editar"**, cambia lo que necesites y haz clic en **"Guardar"**.

**Paso 4.** Para ver las cosechas de esa parcela, haz clic en **"Ver lotes"**. El sistema abre Producción filtrada por esa parcela.

**Paso 5.** Para borrarla, haz clic en **"Eliminar"** y confirma. El sistema no deja eliminar una parcela que ya tiene cosechas registradas, porque esas cosechas perderían su origen.

<p align="center"><b>Figura N°18:</b> <i>Parcela desplegada con su mapa y sus botones</i></p>
<p align="center"><img src="img/18_parcela_mapa.jpg" alt="Parcela desplegada con su mapa y sus botones." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.5. Registrar una cosecha (lote)

En **Producción** se ven todas tus cosechas (Figura N°19). Cada cosecha es un **lote** con su propio código de trazabilidad. Arriba puedes filtrar por **Parcela** y por fechas **Desde** y **Hasta**.

<p align="center"><b>Figura N°19:</b> <i>Pantalla Producción con la lista de lotes</i></p>
<p align="center"><img src="img/19_produccion.jpg" alt="Pantalla Producción con la lista de lotes." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** Haz clic en **"Registrar cosecha"**. Se abre la ventana **"Registrar cosecha"** (Figura N°20).

**Paso 2.** En **"Parcela"** elige de qué parcela es la cosecha.

**Paso 3.** En **"Fecha"** haz clic en el calendario y elige el día de la cosecha. El calendario no deja elegir días futuros, porque una cosecha no puede ser de mañana.

**Paso 4.** En **"Cantidad (kg)"** escribe cuántos kilos cosechaste.

**Paso 5.** En **"Variedad de café"** elige la variedad de la lista (por ejemplo Típica, Caturra o Catuaí). La lista la mantiene el administrador.

**Paso 6.** Haz clic en **"Guardar"**. El sistema crea el lote, le asigna un **código de trazabilidad único** con la forma LOTE-AAAAMMDD-XXXX, genera su **código QR** y lo registra en el **inventario** con el estado "En proceso".

<p align="center"><b>Figura N°20:</b> <i>Ventana "Registrar cosecha"</i></p>
<p align="center"><img src="img/20_registrar_cosecha.jpg" alt="Ventana "Registrar cosecha"." width="505"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.6. Ver y compartir el código QR del lote

**Paso 1.** En **Producción**, en la fila del lote, haz clic en el **ícono del código QR**.

**Paso 2.** Se abre una ventana con el código del lote, la imagen del QR y el enlace de su página pública (Figura N°21).

**Paso 3.** Para copiar el enlace y enviarlo (por WhatsApp o correo), haz clic en el ícono de **copiar** que está al lado del enlace. El sistema muestra "Enlace copiado".

**Paso 4.** Para guardar la imagen del QR, en la computadora haz clic derecho sobre el QR y elige "Guardar imagen como"; en el celular toma una captura de pantalla. Ese QR se puede imprimir y pegar en los sacos del lote.

**Paso 5.** Haz clic en **"Cerrar"** para volver.

<p align="center"><b>Figura N°21:</b> <i>Ventana con el código QR del lote</i></p>
<p align="center"><img src="img/21_qr.jpg" alt="Ventana con el código QR del lote." width="494"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.7. Editar, eliminar o pedir la verificación de un lote

**Paso 1.** Para corregir un lote, haz clic en el **lápiz** de su fila. Puedes cambiar la fecha, la cantidad y la variedad. La parcela y el código de trazabilidad no se pueden cambiar. Haz clic en **"Guardar"**.

**Paso 2.** Para borrar un lote, haz clic en la **papelera roja** y confirma.

**Paso 3.** Cuando el lote ya tenga registrados su procesamiento (sección 4.9) y su control de calidad (sección 4.12), haz clic en **"Solicitar verificación"**. El sistema envía el lote al verificador; el lote aparece en la campana del verificador y su estado pasa a **"Pendiente"**.

**Paso 4.** Cuando el verificador decide, el lote muestra su estado: **"Verificado"** (verde), **"Observado"** (hay algo que corregir) o **"Rechazado"**. También te llega un aviso a la campana. Un lote rechazado no se puede volver a enviar.

> **Importante:** el orden correcto es: registrar la cosecha, luego el procesamiento y la calidad, y al final pedir la verificación. Así el verificador tiene todo lo que necesita revisar.

### 4.8. Monitoreo: clima y observaciones del cultivo

En **Monitoreo** eliges una **Parcela** arriba y el sistema muestra el clima real de ese lugar (Figura N°22): la temperatura actual y el pronóstico de los próximos días, con la temperatura máxima y mínima y la probabilidad de lluvia.

<p align="center"><b>Figura N°22:</b> <i>Pantalla Monitoreo con el clima de la parcela</i></p>
<p align="center"><img src="img/22_monitoreo.jpg" alt="Pantalla Monitoreo con el clima de la parcela." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** En **"Parcela"**, elige la parcela que quieres revisar.

**Paso 2.** Haz clic en cualquier **día del pronóstico** para ver el detalle completo: sensación térmica, probabilidad de lluvia, cantidad de lluvia, viento máximo, índice UV y la hora en que amanece y anochece. Haz clic en **"Cerrar"** para volver.

**Paso 3.** Lee las **"Recomendaciones para tu parcela"** (Figura N°23). El sistema las arma con el pronóstico y con los últimos diagnósticos; por ejemplo, avisa si va a llover y no conviene fumigar.

<p align="center"><b>Figura N°23:</b> <i>Recomendaciones y observaciones del cultivo</i></p>
<p align="center"><img src="img/23_monitoreo_abajo.jpg" alt="Recomendaciones y observaciones del cultivo." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

Las **observaciones** son notas que tú tomas sobre el estado de tus plantas. Para registrar una:

**Paso 1.** En "Observaciones del cultivo", haz clic en **"Nueva observación"**. Se abre la ventana (Figura N°24).

**Paso 2.** En **"Fecha"** elige el día. No se pueden elegir días futuros.

**Paso 3.** En **"Nota"** escribe lo que observaste, por ejemplo plagas, el color de las hojas o el estado de los frutos.

**Paso 4.** Si quieres, en **"Foto (opcional)"** adjunta una foto tomada con el celular.

**Paso 5.** Haz clic en **"Guardar"**. El sistema muestra "Observación guardada." y la observación aparece en la lista, con su foto y su fecha.

<p align="center"><b>Figura N°24:</b> <i>Ventana "Nueva observación"</i></p>
<p align="center"><img src="img/24_nueva_observacion.jpg" alt="Ventana "Nueva observación"." width="503"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

#### 4.8.1. Ver, corregir o eliminar una observación

**Paso 1.** Para ver la foto de una observación en grande, haz clic en la foto pequeña de la lista.

**Paso 2.** Para corregir una observación, haz clic en su **lápiz**. Se abre la ventana **"Editar observación"** con los datos que guardaste.

**Paso 3.** Cambia la **"Fecha"** o la **"Nota"**. Si quieres otra foto, elígela en **"Cambiar foto (opcional)"**; si no eliges ninguna, se mantiene la foto que tenía.

**Paso 4.** Haz clic en **"Guardar"**. El sistema muestra "Observación actualizada."

**Paso 5.** Para borrar una observación, haz clic en su **papelera roja**. El sistema pregunta "¿Seguro que quieres eliminar esta observación?". Haz clic en **"OK"** para borrarla o en **"Cancelar"** para dejarla como está. Al borrarla aparece "Observación eliminada." y también se borra su foto.

### 4.9. Procesamiento: las etapas del beneficio del café

Después de la cosecha, el café pasa por varias etapas. El sistema las guarda en orden en una **línea de tiempo** por lote: Despulpado, Fermentación, Lavado, Secado, Tostado, Envasado y Embalaje.

**Paso 1.** En el menú, haz clic en **"Procesamiento"**.

**Paso 2.** Arriba, elige la **"Parcela"** y luego el **"Lote (cosecha)"**.

**Paso 3.** El sistema muestra la **línea de tiempo del lote** (Figura N°25). Las etapas ya registradas muestran su fecha, su duración y su responsable; las que faltan dicen "Pendiente".

**Paso 4.** Haz clic en **"Registrar etapa"**. Se abre la ventana (Figura N°26).

**Paso 5.** En **"Etapa"** el sistema ya propone la siguiente etapa pendiente. Puedes cambiarla si hace falta.

**Paso 6.** En **"Fecha"** elige el día. El calendario solo deja elegir días entre la fecha de la cosecha y hoy, para que no haya fechas imposibles.

**Paso 7.** En **"Duración (horas, opcional)"** escribe cuánto duró la etapa. Por ejemplo, la fermentación dura unas 24 horas y el secado puede durar 10 días, que son 240 horas. Debajo, el sistema muestra la equivalencia, por ejemplo "= 10 días (240 h)".

**Paso 8.** En **"Responsable"** escribe quién hizo la etapa y, si quieres, agrega **"Observaciones"**.

**Paso 9.** Haz clic en **"Guardar"**. La etapa aparece en la línea de tiempo y también en la página pública del QR.

**Paso 10.** Si te equivocaste, haz clic en **"Eliminar"** debajo de la etapa, confirma y vuelve a registrarla bien.

<p align="center"><b>Figura N°25:</b> <i>Línea de tiempo del procesamiento de un lote</i></p>
<p align="center"><img src="img/25_procesamiento.jpg" alt="Línea de tiempo del procesamiento de un lote." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

<p align="center"><b>Figura N°26:</b> <i>Ventana "Registrar etapa"</i></p>
<p align="center"><img src="img/26_registrar_etapa.jpg" alt="Ventana "Registrar etapa"." width="450"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.10. Calidad: diagnóstico de plagas con inteligencia artificial

En **Calidad**, eliges una **Parcela** y ves cuatro cuadros: **Diagnósticos**, **Con problema detectado**, **Alertas sin leer** y **Último diagnóstico** (Figura N°27). El diagnóstico usa un modelo de inteligencia artificial entrenado con fotos de café para detectar roya, ácaros y otras plagas o enfermedades.

<p align="center"><b>Figura N°27:</b> <i>Pantalla Calidad: diagnóstico con IA, alertas y control de calidad</i></p>
<p align="center"><img src="img/27_calidad.jpg" alt="Pantalla Calidad: diagnóstico con IA, alertas y control de calidad." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** Elige la **"Parcela"** de la planta que vas a revisar.

**Paso 2.** En "Diagnóstico con IA", haz clic en **"Subir foto"**. Se abre la ventana **"Subir foto para diagnóstico"** (Figura N°28).

**Paso 3.** Haz clic en **"Foto de la planta"**. En el celular puedes tomar la foto en ese momento; en la computadora eliges una foto guardada. Usa una foto clara y cercana de la hoja o del fruto, con buena luz.

**Paso 4.** Haz clic en **"Diagnosticar"**. El sistema envía la foto a la inteligencia artificial y, en unos segundos, muestra el resultado: **planta sana**, **plaga** o **enfermedad**, con el porcentaje de confianza.

**Paso 5.** Si detecta una plaga o enfermedad, el sistema crea automáticamente una **alerta** y te avisa en la campana. Si la foto no es clara o no es de café, te pide intentar con otra foto más clara.

**Paso 6.** El diagnóstico queda guardado en el historial de la parcela, con su foto y su fecha.

<p align="center"><b>Figura N°28:</b> <i>Ventana "Subir foto para diagnóstico"</i></p>
<p align="center"><img src="img/28_subir_foto.jpg" alt="Ventana "Subir foto para diagnóstico"." width="608"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

#### 4.10.1. Ver o eliminar un diagnóstico

Debajo de "Diagnóstico con IA" está la lista de los diagnósticos de la parcela elegida, cada uno con su foto, su resultado, su porcentaje de confianza y su fecha.

**Paso 1.** Para ver la foto en grande, haz clic en la foto pequeña del diagnóstico.

**Paso 2.** Para borrar un diagnóstico, por ejemplo si subiste una foto equivocada, haz clic en la **papelera roja** de su fila.

**Paso 3.** El sistema pregunta "¿Seguro que quieres eliminar este diagnóstico? Si generó una alerta, también se elimina." Haz clic en **"OK"** para borrarlo o en **"Cancelar"** para dejarlo como está.

**Paso 4.** Al borrarlo aparece "Diagnóstico eliminado." Si ese diagnóstico había creado una alerta, la alerta también se borra.

### 4.11. Alertas

Las alertas te avisan de un problema en tu parcela o en tu inventario. Las ves en la sección **"Alertas"** de la pantalla Calidad; el botón **"Alertas"** del menú te lleva directamente ahí (Figura N°29).

**Paso 1.** Lee la alerta: dice qué se detectó, en qué parcela y con qué confianza.

**Paso 2.** Haz clic en la alerta para ver su detalle. Desde el detalle puedes tocar **"Enviarme por WhatsApp"** para guardarla en tu celular.

**Paso 3.** Cuando ya atendiste el problema (por ejemplo, fumigaste), haz clic en **"Marcar resuelta"** o **"Marcar como resuelta"**. La alerta queda como resuelta y deja de aparecer en la campana.

<p align="center"><b>Figura N°29:</b> <i>Alertas y control de calidad del lote</i></p>
<p align="center"><img src="img/29_calidad_abajo.jpg" alt="Alertas y control de calidad del lote." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 4.12. Control de calidad del lote

**Paso 1.** En **Calidad**, baja hasta **"Control de calidad del lote"**.

**Paso 2.** En **"Lote (cosecha)"** elige el lote que vas a evaluar.

**Paso 3.** Haz clic en **"Nuevo control"**. Se abre la ventana **"Nuevo control de calidad"** (Figura N°30).

**Paso 4.** En **"Fecha"** elige el día del control. Solo se pueden elegir días entre la cosecha y hoy.

**Paso 5.** Escribe la **"Humedad (%)"** del grano y los **"Defectos encontrados"**.

**Paso 6.** En **"Clasificación"** elige **Primera**, **Segunda**, **Tercera** o **Exportación**.

**Paso 7.** Si quieres, agrega **"Observaciones"**.

**Paso 8.** Haz clic en **"Guardar"**. El sistema muestra "Control de calidad guardado." y el control aparece en la lista del lote y también en la página pública del QR.

<p align="center"><b>Figura N°30:</b> <i>Ventana "Nuevo control de calidad"</i></p>
<p align="center"><img src="img/30_nuevo_control.jpg" alt="Ventana "Nuevo control de calidad"." width="447"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

#### 4.12.1. Corregir o eliminar un control de calidad

**Paso 1.** En **"Lote (cosecha)"** elige el lote. Debajo aparece la lista de sus controles, cada uno con su clasificación, su humedad, sus defectos y su fecha.

**Paso 2.** Para corregir un control, haz clic en su **lápiz**. Se abre la ventana **"Editar control de calidad"** con los datos guardados.

**Paso 3.** Cambia lo que haga falta: la fecha (entre la cosecha y hoy), la humedad, los defectos, la clasificación o las observaciones. Luego haz clic en **"Guardar"**. El sistema muestra "Control de calidad actualizado." y el cambio también se ve en la página pública del QR.

**Paso 4.** Para borrar un control, haz clic en su **papelera roja**. El sistema pregunta "¿Seguro que quieres eliminar este control de calidad?". Haz clic en **"OK"** para borrarlo o en **"Cancelar"** para dejarlo como está. Al borrarlo aparece "Control de calidad eliminado."

### 4.13. Inventario

En **Inventario** ves cuánto café tienes disponible en cada lote (Figura N°31). Arriba hay cuatro cuadros: **Lotes totales**, **En proceso**, **Terminados** y **Exportados**. Puedes filtrar por **Parcela** y por **Estado**.

<p align="center"><b>Figura N°31:</b> <i>Pantalla Inventario</i></p>
<p align="center"><img src="img/31_inventario.jpg" alt="Pantalla Inventario." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

Para poner un mínimo y un máximo de stock a un lote:

**Paso 1.** Haz clic en **"Límites"** en la fila del lote. Se abre la ventana **"Stock mínimo y máximo"** (Figura N°32).

**Paso 2.** Escribe el **"Stock mínimo (kg)"**. Si la cantidad del lote baja de ese valor, el sistema genera una alerta de stock bajo.

**Paso 3.** Escribe el **"Stock máximo (kg)"** y haz clic en **"Guardar"**.

<p align="center"><b>Figura N°32:</b> <i>Ventana "Stock mínimo y máximo"</i></p>
<p align="center"><img src="img/32_limites.jpg" alt="Ventana "Stock mínimo y máximo"." width="584"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

Para registrar café que sale del almacén (por ejemplo, una venta local):

**Paso 1.** Haz clic en **"Salida"** en la fila del lote. Se abre la ventana **"Registrar salida de almacén"**, que muestra los kilos disponibles (Figura N°33).

**Paso 2.** En **"Cantidad que sale (kg)"** escribe los kilos que salen.

**Paso 3.** Haz clic en **"Registrar"**. El sistema descuenta esa cantidad del inventario. Si queda por debajo del mínimo, genera la alerta.

<p align="center"><b>Figura N°33:</b> <i>Ventana "Registrar salida de almacén"</i></p>
<p align="center"><img src="img/33_salida.jpg" alt="Ventana "Registrar salida de almacén"." width="551"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

> **Dato útil:** cuando el administrador autoriza la exportación de un lote, su inventario pasa solo al estado "Exportado (autorizado por el Administrador)".

### 4.14. Historial de verificaciones

**Paso 1.** Abre el panel de **Ajustes** y, en "Tu trabajo", haz clic en **"Historial de verificaciones"**. En el celular también lo encuentras en **"Más"**.

**Paso 2.** El sistema muestra cada solicitud de verificación que ya fue resuelta, con el código del lote, el resultado y lo que escribió el verificador (Figura N°34).

**Paso 3.** Si el resultado es **"Observado"**, lee lo que pide corregir el verificador, corrige el lote y vuelve a solicitar la verificación.

<p align="center"><b>Figura N°34:</b> <i>Historial de verificaciones del productor</i></p>
<p align="center"><img src="img/34_historial_productor.jpg" alt="Historial de verificaciones del productor." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

## 5. Manual del verificador

Esta sección se explica con la cuenta del verificador **carlos montes** (carlosmontes@gmail.com). El verificador revisa la información de cada lote antes de que se pueda exportar.

### 5.1. La bandeja de solicitudes

El menú del verificador ordena las solicitudes por estado: **Todas**, **Pendientes**, **Observados**, **Verificados** y **Rechazados** (Figura N°35).

<p align="center"><b>Figura N°35:</b> <i>Bandeja "Todas las solicitudes"</i></p>
<p align="center"><img src="img/40_verificador_todas.jpg" alt="Bandeja "Todas las solicitudes"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** Haz clic en **"Pendientes"** para ver solo los lotes que esperan tu revisión (Figura N°36). El número junto a "Pendientes" indica cuántos hay.

**Paso 2.** Cada solicitud muestra el código y la variedad del lote, el productor y la parcela, la fecha en que se solicitó y su estado.

**Paso 3.** Haz clic en **"Revisar"** en la solicitud que quieres revisar.

<p align="center"><b>Figura N°36:</b> <i>Bandeja de solicitudes pendientes</i></p>
<p align="center"><img src="img/41_verificador_pendientes.jpg" alt="Bandeja de solicitudes pendientes." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 5.2. Revisar un lote

Al hacer clic en "Revisar", se abre la ficha del lote con toda la información que necesitas comprobar (Figura N°37):

**Paso 1.** En **"Origen (ubicación de la parcela)"** revisa en el mapa satelital que la parcela esté en un lugar real de cultivo. El círculo punteado muestra el área aproximada según las hectáreas registradas. Puedes acercarte con los botones + y − o cambiar a Estándar o Relieve.

**Paso 2.** En **"Producción"** revisa los kilos, la variedad y la fecha de cosecha.

**Paso 3.** En **"Procesamiento"** revisa que estén registradas las etapas del beneficio, con fechas coherentes.

**Paso 4.** En **"Calidad"** revisa los controles de calidad y los diagnósticos de la inteligencia artificial de esa parcela.

<p align="center"><b>Figura N°37:</b> <i>Ficha de revisión de un lote</i></p>
<p align="center"><img src="img/42_revisar_lote.jpg" alt="Ficha de revisión de un lote." width="725"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 5.3. Registrar la resolución

**Paso 1.** Baja hasta **"Resolución"**, al final de la ficha (Figura N°38).

**Paso 2.** En **"Nuevo estado"** elige: **Verificado** si todo está correcto; **Observado** si falta algo o hay que corregir algún dato; o **Rechazado** si el lote no cumple y no puede seguir.

**Paso 3.** En **"Observaciones / incidencias (para el productor)"** escribe qué revisaste o qué debe corregir el productor. Este texto lo ve el productor, así que explícalo con claridad.

**Paso 4.** Haz clic en **"Guardar resolución"**. El sistema guarda tu decisión, cambia el estado del lote y avisa al productor en su campana. Si lo marcaste como Verificado, el lote pasa al administrador para autorizar su exportación, y la página pública del QR muestra "Origen verificado".

<p align="center"><b>Figura N°38:</b> <i>Sección "Resolución" de la ficha</i></p>
<p align="center"><img src="img/43_revisar_resolucion.jpg" alt="Sección "Resolución" de la ficha." width="725"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 5.4. Mi historial

**Paso 1.** Abre el panel de **Ajustes** y, en "Tu trabajo", haz clic en **"Mi historial"**.

**Paso 2.** El sistema muestra todas las verificaciones que tú resolviste, con su resultado y su fecha (Figura N°39).

<p align="center"><b>Figura N°39:</b> <i>Historial de verificaciones resueltas por el verificador</i></p>
<p align="center"><img src="img/44_verificador_historial.jpg" alt="Historial de verificaciones resueltas por el verificador." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 5.5. Tus datos de verificador

En el panel de **Ajustes** (Figura N°40), el verificador registra su **Entidad** (por ejemplo SENASAG o la asociación donde trabaja) y su **N° de acreditación**, además de su celular. Si falta alguno de estos datos, el sistema muestra un aviso naranja. Para completarlos, haz clic en la fila correspondiente, escribe el dato y haz clic en **"Guardar"**. En "Tu trabajo" ves cuántos lotes revisaste, cuántos verificaste y cuántos tienes en tu bandeja.

<p align="center"><b>Figura N°40:</b> <i>Panel de Ajustes del verificador</i></p>
<p align="center"><img src="img/45_ajustes_verificador.jpg" alt="Panel de Ajustes del verificador." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

## 6. Manual del administrador

Esta sección se explica con la cuenta del administrador **Alex Butron Lopez** (butronalex354@gmail.com). El menú del administrador tiene: Panel, Buscar lotes, Reclamos, Exportación, Auditoría y Archivo.

### 6.1. El Panel del Administrador

El Panel (Figura N°41) muestra siete cuadros con el estado del sistema: **Cuentas pendientes**, **Productores activos**, **Parcelas registradas**, **Alertas sin resolver**, **Lotes totales**, **Lotes terminados** y **Lotes exportados**. Debajo están las **cuentas pendientes de aprobación** y la lista de **todos los usuarios**.

<p align="center"><b>Figura N°41:</b> <i>Panel del Administrador</i></p>
<p align="center"><img src="img/50_admin_panel.jpg" alt="Panel del Administrador." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

En la lista de usuarios (Figura N°42) cada persona muestra su nombre, su rol, su correo, si ya creó su propia contraseña ("Contraseña propia" o "Falta que cree su contraseña"), su último ingreso y su estado: Aprobado, Pendiente, Rechazado o Desactivado. Con el filtro **"Todos los roles"** puedes ver solo productores, verificadores o administradores.

<p align="center"><b>Figura N°42:</b> <i>Lista de todos los usuarios</i></p>
<p align="center"><img src="img/51_admin_usuarios.jpg" alt="Lista de todos los usuarios." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.2. Aprobar o rechazar una cuenta nueva

**Paso 1.** En el Panel, busca la sección **"Cuentas pendientes de aprobación"**. Ahí aparecen los productores que se registraron y esperan tu aprobación. También te llega un aviso a la campana.

**Paso 2.** Revisa el nombre y el correo de la persona.

**Paso 3.** Haz clic en **"Aprobar"** si la cuenta es correcta. El sistema activa la cuenta y la persona ya puede iniciar sesión.

**Paso 4.** Haz clic en **"Rechazar"** si la cuenta no corresponde. La persona no podrá entrar y verá el mensaje "Tu cuenta fue rechazada. Contacta al administrador."

### 6.3. Crear una cuenta de verificador o de administrador

**Paso 1.** En el Panel, en "Todos los usuarios", haz clic en **"Crear cuenta"**. Se abre la ventana **"Crear cuenta"** (Figura N°43).

**Paso 2.** Escribe el **"Nombre completo"** y el **"Email"** de la persona.

**Paso 3.** Escribe una **"Contraseña"**. Esa contraseña es **temporal**: la persona la usa solo para su primer ingreso y el sistema le pedirá crear la suya (sección 2.5).

**Paso 4.** En **"Rol"** elige **Verificador** o **Administrador**. Los productores no se crean aquí, porque se registran solos.

**Paso 5.** Haz clic en **"Crear"**. El sistema crea la cuenta ya aprobada. Entrégale a la persona su correo y la contraseña temporal.

<p align="center"><b>Figura N°43:</b> <i>Ventana "Crear cuenta"</i></p>
<p align="center"><img src="img/52_crear_cuenta.jpg" alt="Ventana "Crear cuenta"." width="458"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.4. Opciones de cada usuario

Cada usuario de la lista tiene a la derecha un botón de **tres puntos (⋮)**. Al hacer clic se abre el menú de opciones de esa cuenta (Figura N°44): **Contraseña temporal**, **Cambiar rol**, **Desactivar** o **Reactivar**, y **Eliminar**.

<p align="center"><b>Figura N°44:</b> <i>Menú de opciones de un usuario</i></p>
<p align="center"><img src="img/53_menu_usuario.jpg" alt="Menú de opciones de un usuario." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.5. Asignar una contraseña temporal

Se usa cuando una persona olvidó su contraseña. Nadie puede ver la contraseña anterior, porque se guarda cifrada; lo que haces es ponerle una temporal.

**Paso 1.** En el menú ⋮ del usuario, haz clic en **"Contraseña temporal"**. Se abre la ventana (Figura N°45).

**Paso 2.** En **"Contraseña temporal para la persona"** escribe una contraseña de al menos 8 caracteres con letras y números.

**Paso 3.** En **"Tu contraseña de administrador (para confirmar)"** escribe tu propia contraseña. Esto evita que otra persona haga el cambio si dejaste tu sesión abierta.

**Paso 4.** Haz clic en **"Asignar contraseña temporal"**. El sistema cambia la contraseña, cierra las sesiones abiertas de esa persona y registra la acción en la auditoría.

**Paso 5.** Comunícale la contraseña temporal a la persona. Cuando entre con ella, el sistema le pedirá crear la suya.

<p align="center"><b>Figura N°45:</b> <i>Ventana "Contraseña temporal"</i></p>
<p align="center"><img src="img/54_contrasena_temporal.jpg" alt="Ventana "Contraseña temporal"." width="577"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.6. Cambiar el rol de una cuenta

**Paso 1.** En el menú ⋮ del usuario, haz clic en **"Cambiar rol"**. Debajo del nombre de la opción se ve el rol actual. Se abre la ventana (Figura N°46).

**Paso 2.** Elige el rol nuevo: **Productor**, **Verificador** o **Administrador**.

**Paso 3.** Haz clic en **"Cambiar rol"**. El sistema cambia el rol, cierra la sesión de esa persona para que vuelva a entrar con su rol nuevo y lo registra en la auditoría.

<p align="center"><b>Figura N°46:</b> <i>Ventana "Cambiar rol"</i></p>
<p align="center"><img src="img/55_cambiar_rol.jpg" alt="Ventana "Cambiar rol"." width="576"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

> **Importante:** el sistema no deja cambiar tu propio rol (otro administrador debe hacerlo) ni cambiar el rol de un productor que ya tiene parcelas, porque sus lotes y sus QR quedarían sin dueño.

### 6.7. Desactivar, reactivar o eliminar una cuenta

1. **Desactivar:** en el menú ⋮, haz clic en **"Desactivar"**. La persona ya no puede entrar y su sesión se cierra, pero todos sus datos y los QR de sus lotes siguen funcionando. Úsalo cuando alguien deja de trabajar con el sistema.
2. **Reactivar:** si la cuenta está desactivada, en el menú ⋮ aparece **"Reactivar"**. Al hacer clic, la persona puede volver a entrar.
3. **Eliminar:** en el menú ⋮, haz clic en **"Eliminar"** y confirma. Solo se pueden eliminar cuentas que no tienen datos registrados. Si la cuenta tiene parcelas, lotes o verificaciones, el sistema explica qué datos tiene y recomienda desactivarla en su lugar.

### 6.8. Notificaciones del administrador

La campana del administrador (Figura N°47) avisa de las cuentas nuevas por aprobar, los reclamos de compradores, los lotes verificados listos para exportar y si conviene hacer la copia de seguridad. Haz clic en un aviso para ir a la pantalla donde lo atiendes.

<p align="center"><b>Figura N°47:</b> <i>Campana de notificaciones del administrador</i></p>
<p align="center"><img src="img/56_campana_admin.jpg" alt="Campana de notificaciones del administrador." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.9. Buscar lotes

**Paso 1.** En el menú, haz clic en **"Buscar lotes"**.

**Paso 2.** En el buscador escribe un código de lote, una variedad, una parcela o el nombre de un productor (Figura N°48).

**Paso 3.** Si quieres, usa los filtros **"Verificación"** (pendiente, observado, verificado o rechazado), **"Inventario"** (en proceso, terminado o exportado) y **"Desde"** (fecha).

**Paso 4.** Haz clic en **"Buscar"**. El sistema muestra los lotes que coinciden, con sus estados. **"Limpiar filtros"** quita todos los filtros.

**Paso 5.** Haz clic en **"Ver detalle"** en un lote. Se abre su ficha con la ubicación de la parcela en el mapa, el procesamiento, la calidad y las observaciones del verificador (Figura N°49). Haz clic en **"Cerrar"** para volver.

<p align="center"><b>Figura N°48:</b> <i>Pantalla "Buscar lotes"</i></p>
<p align="center"><img src="img/57_buscar_lotes.jpg" alt="Pantalla "Buscar lotes"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

<p align="center"><b>Figura N°49:</b> <i>Detalle de un lote</i></p>
<p align="center"><img src="img/58_detalle_lote.jpg" alt="Detalle de un lote." width="535"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.10. Reclamos

**Paso 1.** En el menú, haz clic en **"Reclamos"**. El sistema muestra los reclamos que los compradores registraron desde la página pública de un lote (Figura N°50).

**Paso 2.** Con el filtro de arriba a la derecha puedes ver **Todos**, **Pendientes** o **Atendidos**.

**Paso 3.** Lee el reclamo: muestra el lote, el nombre y el contacto del comprador si los dejó, y el problema que describió.

**Paso 4.** Con el código del lote puedes revisar toda su trazabilidad (sección 6.9) para encontrar la causa.

**Paso 5.** Cuando lo resuelvas, haz clic en **"Marcar atendido"**. El reclamo pasa al estado "Atendido".

<p align="center"><b>Figura N°50:</b> <i>Pantalla "Reclamos"</i></p>
<p align="center"><img src="img/59_reclamos.jpg" alt="Pantalla "Reclamos"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.11. Autorizar la exportación de un lote

En **Exportación** (Figura N°51), la parte de arriba muestra los lotes que el verificador ya marcó como **Verificado** y todavía no se exportaron. Si no hay ninguno, dice "No hay lotes esperando autorización".

<p align="center"><b>Figura N°51:</b> <i>Pantalla "Exportación"</i></p>
<p align="center"><img src="img/60_exportacion.jpg" alt="Pantalla "Exportación"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** En el lote que vas a exportar, haz clic en **"Autorizar exportación"**. Se abre una ventana para indicar a dónde va el café.

**Paso 2.** Elige o escribe el **"País de destino"**.

**Paso 3.** Escribe la **"Ciudad o puerto de destino"**, por ejemplo Hamburgo o Buenos Aires.

**Paso 4.** Escribe el **"Comprador (empresa)"**. Este dato es interno: no se muestra en la página pública del QR.

**Paso 5.** Elige el **"Medio de transporte"**: **Camión**, **Barco** o **Avión**.

**Paso 6.** Si los tienes, escribe el **"N° de contenedor o guía aérea"** y el **"Enlace de seguimiento"** de la naviera o aerolínea. El comprador verá ese enlace en el QR.

**Paso 7.** Revisa bien los datos y haz clic en **"Autorizar"**. El sistema marca el lote como exportado en el inventario y lo pasa a la sección **"Seguimiento de envío"**.

> **Importante:** después de autorizar, el destino no se puede cambiar desde la pantalla. Revisa los datos antes de hacer clic en "Autorizar".

### 6.12. Registrar el viaje del envío

En **"Seguimiento de envío"** se registra por dónde va el lote hasta llegar al comprador. Cada parada se guarda como una etapa numerada en el mapa (Figura N°52).

<p align="center"><b>Figura N°52:</b> <i>Seguimiento de envío con la ruta en el mapa</i></p>
<p align="center"><img src="img/62_seguimiento_ruta.jpg" alt="Seguimiento de envío con la ruta en el mapa." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** En "Seguimiento de envío", haz clic en el lote exportado. Se despliega su destino, el mapa con la ruta (el pin de la parcela de origen, las etapas numeradas y la bandera del destino) y la lista de etapas ya registradas.

**Paso 2.** Haz clic en **"Agregar estado de envío"**. Se abre la ventana (Figura N°53).

**Paso 3.** En **"Nuevo estado"** elige: **Listo para transporte**, **En tránsito**, **En aduana** o **Entregado al comprador**. El sistema propone el siguiente; cámbialo si hace falta.

**Paso 4.** En **"Fecha"** escribe el día de esa etapa.

**Paso 5.** Indica dónde está el lote. Si estás con él, toca **"Usar mi ubicación actual"** para usar el GPS. Si no, escribe el lugar en **"Buscar un lugar"** (por ejemplo Puerto de Arica), haz clic en **"Buscar"** y elige el resultado; o haz clic en el mapa. El campo **"Lugar"** se llena solo.

**Paso 6.** Si quieres, escribe una **"Nota"**, por ejemplo "Transbordo: del camión al barco".

**Paso 7.** Haz clic en **"Guardar"**. La etapa aparece numerada en el mapa y en la página pública del QR, donde el comprador puede seguir el viaje.

<p align="center"><b>Figura N°53:</b> <i>Ventana "Agregar estado de envío"</i></p>
<p align="center"><img src="img/63_agregar_estado_envio.jpg" alt="Ventana "Agregar estado de envío"." width="638"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

Si al autorizar la exportación se escribió el enlace de seguimiento de la naviera o aerolínea, en el lote aparece el botón **"Ver en la página del transportista"**. Al hacer clic se abre, en otra pestaña, la página de la empresa de transporte, donde se ve dónde está la carga.

> **Importante:** una etapa guardada no se puede corregir ni borrar, así que revisa el estado, la fecha y el lugar antes de guardar. "Entregado al comprador" debe ser la última etapa, porque después ya no se pueden agregar más.

### 6.13. Auditoría

La **Auditoría** registra quién hizo qué y cuándo en todo el sistema (Figura N°54). Sirve para controlar los cambios y para saber quién modificó un dato.

<p align="center"><b>Figura N°54:</b> <i>Pantalla "Auditoría"</i></p>
<p align="center"><img src="img/64_auditoria.jpg" alt="Pantalla "Auditoría"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** En el menú, haz clic en **"Auditoría"**. El sistema muestra las acciones más recientes primero, de 20 en 20.

**Paso 2.** Para buscar, escribe en **"Buscar"** un código de lote, el nombre de una persona, una parcela o una acción.

**Paso 3.** En **"Tipo"** puedes elegir qué clase de acciones ver: cuentas y contraseñas, parcelas y lotes, procesamiento y calidad, verificación, exportación y reclamos, o copias de seguridad.

**Paso 4.** En **"Desde"** y **"Hasta"** elige un rango de fechas, o usa los botones rápidos **"Hoy"**, **"Últimos 7 días"**, **"Este mes"** o **"Todas las fechas"**. **"Limpiar"** quita todos los filtros.

**Paso 5.** Si hay más de 20 acciones, haz clic en **"Ver más"** al final de la lista para cargar las siguientes.

**Paso 6.** Haz clic en **"Ver"** en una acción para abrir su detalle (Figura N°55): quién lo hizo y con qué rol, cuándo (en hora de Bolivia), la cuenta afectada si la hay, el lote y **qué cambió**, con el valor de antes tachado en rojo y el nuevo en verde.

**Paso 7.** Si la acción es de un lote, **"Abrir el lote"** lo muestra en Buscar lotes y **"Página pública"** abre su página del QR.

<p align="center"><b>Figura N°55:</b> <i>Detalle de una acción de la auditoría</i></p>
<p align="center"><img src="img/65_auditoria_detalle.jpg" alt="Detalle de una acción de la auditoría." width="798"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.14. Archivo y reportes

El **Archivo** muestra todo lo que se hizo en el sistema en un día, un mes o un año, y permite descargarlo (Figura N°56).

<p align="center"><b>Figura N°56:</b> <i>Pantalla "Archivo"</i></p>
<p align="center"><img src="img/66_archivo.jpg" alt="Pantalla "Archivo"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** En el menú, haz clic en **"Archivo"**.

**Paso 2.** Elige el periodo con los botones **"Día"**, **"Mes"** o **"Año"**, y luego elige la fecha, el mes o el año.

**Paso 3.** Haz clic en **"Ver"**. El sistema muestra un resumen con la cantidad de cada cosa (lotes, verificaciones, exportaciones, envíos, diagnósticos, controles de calidad, procesamiento, observaciones, reclamos, cuentas nuevas y acciones de la auditoría) y debajo cada lista, con el botón "Ver más".

**Paso 4.** Haz clic en **"Descargar para Excel"** para guardar todo en un archivo que se abre en Excel.

**Paso 5.** Haz clic en **"Descargar PDF"** para guardar un informe en PDF, listo para imprimir o archivar en una carpeta.

### 6.15. Copia de seguridad de la base de datos

Al final de la pantalla Archivo está la **"Copia de seguridad completa"** (Figura N°57). Descarga toda la base de datos en un archivo .sql que sirve para recuperar el sistema si algún día se pierde o se daña información.

<p align="center"><b>Figura N°57:</b> <i>Listas del periodo y sección de copia de seguridad</i></p>
<p align="center"><img src="img/67_archivo_abajo.jpg" alt="Listas del periodo y sección de copia de seguridad." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** Haz clic en **"Descargar copia completa"**. Se abre una ventana que pide confirmar (Figura N°58).

**Paso 2.** Escribe **tu contraseña de administrador**.

**Paso 3.** Haz clic en **"Descargar"**. El navegador descarga el archivo .sql y el sistema registra la descarga en la auditoría.

**Paso 4.** Guarda el archivo en un lugar seguro, porque contiene los datos de todos los usuarios. Se recomienda hacer una copia por semana; si pasan más de siete días, la campana te lo recuerda.

<p align="center"><b>Figura N°58:</b> <i>Ventana para descargar la copia de seguridad</i></p>
<p align="center"><img src="img/68_copia_seguridad.jpg" alt="Ventana para descargar la copia de seguridad." width="606"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 6.16. Catálogos del sistema

Los catálogos son las listas fijas de opciones que usa el sistema. Aquí está la lista de **variedades de café** que el productor elige al registrar una cosecha (Figura N°59). Así todos escriben los nombres igual. Para entrar, abre el panel de **Ajustes** y, en "Sistema", haz clic en **"Catálogos del sistema"**.

<p align="center"><b>Figura N°59:</b> <i>Pantalla "Catálogos del sistema"</i></p>
<p align="center"><img src="img/69_catalogos.jpg" alt="Pantalla "Catálogos del sistema"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

**Paso 1.** Para agregar una variedad, haz clic en **"Nueva variedad"**, escribe el nombre en **"Nombre de la variedad"** y haz clic en **"Guardar"**.

**Paso 2.** Para corregir un nombre, haz clic en el **lápiz** de la variedad, corrígelo y haz clic en **"Guardar"**.

**Paso 3.** Para que una variedad deje de aparecer en las cosechas nuevas, haz clic en el **ojo**. Queda como **"Inactiva"**, pero los lotes que ya la usan no se pierden. Vuelve a hacer clic en el ojo para activarla.

### 6.17. Color del sistema

**Paso 1.** Abre el panel de **Ajustes**. En la sección **"Sistema"** (Figura N°60) haz clic en **"Color del sistema"**.

**Paso 2.** En la ventana (Figura N°61), haz clic en el **círculo de color** y elige el color nuevo.

**Paso 3.** Haz clic en **"Guardar"**. El color se aplica a los botones y detalles del sistema **para todos los usuarios**. **"Restablecer"** vuelve al color dorado original.

<p align="center"><b>Figura N°60:</b> <i>Panel de Ajustes del administrador, con la sección "Sistema"</i></p>
<p align="center"><img src="img/70_ajustes_admin.jpg" alt="Panel de Ajustes del administrador, con la sección "Sistema"." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

<p align="center"><b>Figura N°61:</b> <i>Ventana "Color del sistema"</i></p>
<p align="center"><img src="img/71_color_sistema.jpg" alt="Ventana "Color del sistema"." width="660"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

## 7. Página pública del lote (comprador)

Cada lote tiene una página pública que se abre al escanear su código QR. El comprador no necesita cuenta ni contraseña. Esta sección se explica con el lote **LOTE-20261202-TGYX**.

### 7.1. Abrir la página del lote

**Paso 1.** Abre la cámara de tu celular y apúntala al código QR del lote, impreso en el saco o en la documentación.

**Paso 2.** Toca el enlace que aparece en la pantalla. El navegador abre la página pública del lote.

**Paso 3.** También puedes escribir la dirección en el navegador, por ejemplo **https://cafetrace.up.railway.app/#/trazabilidad/LOTE-20261202-TGYX**.

<p align="center"><b>Figura N°62:</b> <i>Página pública del lote vista en el celular</i></p>
<p align="center"><img src="img/86_publica_celular.jpg" alt="Página pública del lote vista en el celular." width="294"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 7.2. Qué muestra la página

La página (Figura N°63) muestra, de arriba hacia abajo:

<p align="center"><b>Figura N°63:</b> <i>Página pública del lote en la computadora</i></p>
<p align="center"><img src="img/80_publica.jpg" alt="Página pública del lote en la computadora." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

1. El **código del lote** y su estado de verificación, por ejemplo **"Origen verificado"** en verde.
2. La **variedad**, la **cantidad** y la **fecha de cosecha**, y el nombre del **productor** y de la **parcela**.
3. El botón verde **"Contactar al productor por WhatsApp"**, que abre una conversación con el productor.
4. El **Origen (ubicación de la parcela)** en un mapa satelital.
5. El **Procesamiento**, con cada etapa, su fecha, su duración y su responsable.
6. La **Exportación y seguimiento del envío** (Figura N°64): destino, medio de transporte, el mapa con la ruta del viaje y cada etapa del envío con su fecha y su lugar. Si el administrador cargó el enlace de la naviera o aerolínea, aparece el botón **"Seguir el envío en la página del transportista"**, que abre la página de la empresa de transporte.
7. La **Calidad**, con los controles de calidad del lote.
8. Al final, los botones **"Descargar certificado (PDF)"** y **"Registrar un reclamo"**.

<p align="center"><b>Figura N°64:</b> <i>Exportación y seguimiento del envío en la página pública</i></p>
<p align="center"><img src="img/82_publica_exportacion.jpg" alt="Exportación y seguimiento del envío en la página pública." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 7.3. Cambiar el idioma

**Paso 1.** Arriba a la derecha, toca **"EN"** para ver toda la página en inglés (Figura N°65). Así un comprador de otro país entiende toda la información.

**Paso 2.** Toca **"ES"** para volver al español.

<p align="center"><b>Figura N°65:</b> <i>Página pública en inglés</i></p>
<p align="center"><img src="img/85_publica_ingles.jpg" alt="Página pública en inglés." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 7.4. Descargar el certificado de trazabilidad

**Paso 1.** Baja hasta el final de la página (Figura N°66) y toca **"Descargar certificado (PDF)"**.

**Paso 2.** El navegador descarga el **Certificado de Trazabilidad** del lote: código, variedad, cantidad, fecha de cosecha, parcela, productor, estado de verificación, etapas de procesamiento y controles de calidad. El certificado sale en el idioma que tenga elegido la página.

<p align="center"><b>Figura N°66:</b> <i>Final de la página pública con los botones del certificado y del reclamo</i></p>
<p align="center"><img src="img/83_publica_final.jpg" alt="Final de la página pública con los botones del certificado y del reclamo." width="812"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

### 7.5. Registrar un reclamo

**Paso 1.** Toca **"Registrar un reclamo"**. Se abre la ventana (Figura N°67).

**Paso 2.** Si quieres que te respondan, escribe **"Tu nombre"** y tu **"Email o teléfono de contacto"**. Los dos son opcionales.

**Paso 3.** En **"Describe el problema"** explica qué pasó, por ejemplo "El café llegó húmedo".

**Paso 4.** Toca **"Enviar reclamo"**. El sistema muestra "Reclamo enviado. Gracias por avisarnos." y el administrador lo recibe en su pantalla de Reclamos y en su campana.

<p align="center"><b>Figura N°67:</b> <i>Ventana "Registrar un reclamo"</i></p>
<p align="center"><img src="img/84_reclamo.jpg" alt="Ventana "Registrar un reclamo"." width="557"></p>
<p align="center"><sub><b>Fuente:</b> Elaboración propia, captura real del sistema en ejecución.</sub></p>

## 8. Recorrido completo de un lote

Para ver el sistema funcionando de principio a fin, sigue este orden con las tres cuentas de la sección 1.4:

**Paso 1.** **Productor:** completa su registro de productor y registra una parcela con su ubicación y su borde (secciones 4.2 y 4.3).

**Paso 2.** **Productor:** registra una cosecha. El sistema crea el lote con su código y su QR (sección 4.5).

**Paso 3.** **Productor:** consulta el clima y sube la foto de una hoja para el diagnóstico con inteligencia artificial (secciones 4.8 y 4.10).

**Paso 4.** **Productor:** registra las etapas del procesamiento y un control de calidad del lote (secciones 4.9 y 4.12).

**Paso 5.** **Productor:** solicita la verificación del lote (sección 4.7).

**Paso 6.** **Verificador:** revisa el lote y lo marca como Verificado (secciones 5.2 y 5.3).

**Paso 7.** **Administrador:** autoriza la exportación del lote y registra las etapas del envío (secciones 6.11 y 6.12).

**Paso 8.** **Comprador:** escanea el QR y ve toda la historia del lote, en español o en inglés (sección 7).

**Paso 9.** **Administrador:** revisa en la Auditoría y en el Archivo que todo quedó registrado (secciones 6.13 y 6.14).

## 9. Mensajes frecuentes y qué hacer

La Tabla N°4 reúne los mensajes que el sistema puede mostrar, qué significa cada uno y qué hacer.

<p align="center"><b>Tabla N°4:</b> <i>Mensajes frecuentes del sistema y qué hacer</i></p>

| Mensaje | Qué significa | Qué hacer |
| --- | --- | --- |
| Credenciales incorrectas. | El correo o la contraseña no coinciden. | Revisa que estén bien escritos. Usa el ojo para ver la contraseña. Si la olvidaste, sigue la sección 2.6. |
| Tu cuenta todavía no fue aprobada por un administrador. | Te registraste, pero el administrador todavía no aprobó tu cuenta. | Espera la aprobación o comunícate con el administrador. |
| Tu cuenta fue rechazada. Contacta al administrador. | El administrador rechazó tu registro. | Comunícate con el administrador. |
| Tu cuenta fue desactivada por un administrador. | Tu cuenta está desactivada. | Pide al administrador que la reactive. |
| Hiciste demasiados intentos seguidos. Espera un minuto y vuelve a intentar. | Se intentó varias veces seguidas en menos de un minuto. | Espera un minuto y vuelve a intentar con calma. |
| Tu sesión terminó o no iniciaste sesión. Vuelve a entrar. | Tu sesión venció (dura 7 días) o se cerró desde otro dispositivo. | Vuelve a iniciar sesión. |
| La fecha no puede ser futura. | Elegiste una fecha posterior a hoy. | Elige la fecha real en la que pasó. |
| La fecha no puede ser anterior a la cosecha del lote. | Una etapa o un control no puede ser de antes de la cosecha. | Elige una fecha entre la cosecha y hoy. |
| Te falta registrar tu celular. | Tu cuenta no tiene celular de contacto. | Toca "Agregar ahora" o regístralo en Ajustes (sección 3.4). |
| El navegador no tiene permiso de ubicación. | No diste permiso para usar el GPS. | Actívalo en el candado de la barra de direcciones, o busca el lugar en el mapa. |
| No se pudo iniciar sesión con Google. Intenta de nuevo. | Se canceló el ingreso en la página de Google o hubo un problema de conexión. | Vuelve a hacer clic en la "G" o ingresa con tu correo y contraseña. |
| Escribe un celular válido: solo números, por ejemplo 71234567. | El número tiene letras o le faltan dígitos. | Escribe 8 números (o 7 si es un fijo). |

<p align="center"><sub><b>Fuente:</b> Elaboración propia.</sub></p>
