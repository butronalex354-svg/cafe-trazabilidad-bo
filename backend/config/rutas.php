<?php

/*
|--------------------------------------------------------------------------
| Rutas del envio y tiempo estimado de llegada
|--------------------------------------------------------------------------
|
| Camion: el camino por carretera lo da OpenRouteService (perfil de camion
| pesado) si hay una clave en ORS_API_KEY; si no, el servidor publico de
| OSRM (perfil de auto, por eso se corrige con factor_camion).
| Barco: la red de rutas maritimas de resources/geo/red_maritima.json.
|
| Los tiempos de espera son estimaciones (un camion no maneja 24 horas
| seguidas y en la frontera y en el puerto siempre hay que esperar). Se
| pueden ajustar con variables de entorno sin tocar el codigo.
|
*/

return [
    // false en las pruebas automaticas: no se llama a ningun servicio de
    // internet (rutas, altitud, municipio) y se usan lineas rectas.
    'servicios_externos' => (bool) env('SERVICIOS_EXTERNOS', true),

    'ors_api_key' => env('ORS_API_KEY'),
    'osrm_url' => env('OSRM_URL', 'https://router.project-osrm.org'),
    'user_agent' => 'CafeTrace/1.0 (trazabilidad de cafe boliviano)',

    // OSRM calcula para un auto: un camion cargado tarda mas en la misma ruta
    'factor_camion' => (float) env('RUTAS_FACTOR_CAMION', 1.25),
    // Sin camino por carretera (el servicio no respondio): velocidad media supuesta
    'velocidad_camion_kmh' => (float) env('RUTAS_VELOCIDAD_CAMION_KMH', 45),
    'horas_manejo_por_dia' => (float) env('RUTAS_HORAS_MANEJO_DIA', 10),
    'horas_descanso' => (float) env('RUTAS_HORAS_DESCANSO', 14),
    'espera_frontera_h' => (float) env('RUTAS_ESPERA_FRONTERA_H', 24),
    // Desde que el camion llega al puerto hasta que el barco zarpa
    'espera_puerto_h' => (float) env('RUTAS_ESPERA_PUERTO_H', 72),
    'espera_aduana_destino_h' => (float) env('RUTAS_ESPERA_ADUANA_DESTINO_H', 48),
    // Un barco de contenedores navega a unos 14 nudos
    'velocidad_barco_kmh' => (float) env('RUTAS_VELOCIDAD_BARCO_KMH', 26),

    // Puertos por donde sale la carga boliviana al mar
    'puertos' => [
        'arica' => ['nombre' => 'Puerto de Arica, Chile', 'pais' => 'Chile', 'lat' => -18.47382, 'lng' => -70.31951],
        'iquique' => ['nombre' => 'Puerto de Iquique, Chile', 'pais' => 'Chile', 'lat' => -20.20544, 'lng' => -70.15968],
        'ilo' => ['nombre' => 'Puerto de Ilo, Perú', 'pais' => 'Perú', 'lat' => -17.64587, 'lng' => -71.34520],
        'matarani' => ['nombre' => 'Puerto de Matarani, Perú', 'pais' => 'Perú', 'lat' => -17.00076, 'lng' => -72.09783],
    ],

    // Paises a los que se llega por carretera desde Bolivia (en camion directo).
    // A los demas hay mar de por medio: camion hasta el puerto y barco.
    // La pantalla usa la misma lista (frontend, utils/transporte.js).
    'paises_por_tierra' => ['Bolivia', 'Perú', 'Chile', 'Argentina', 'Brasil', 'Paraguay', 'Uruguay', 'Ecuador', 'Colombia', 'Venezuela'],
];
