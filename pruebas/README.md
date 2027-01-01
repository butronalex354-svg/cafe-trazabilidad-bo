# Pruebas de CaféTrace

Revisan el sistema solas, como lo haría una persona: entran con cada cuenta, abren cada pantalla, aprietan cada botón y siguen el camino del café desde la parcela hasta que el comprador dice «Ya me llegó».

También corren solas en GitHub cada vez que se sube un cambio: marca verde, todo bien; cruz roja, algo se rompió.

## Qué se prueba

| Parte | Dónde está | Qué mira |
|---|---|---|
| Servidor | `backend/tests` | Las reglas del sistema (registro, lotes, verificación, exportación, envío, reclamos…) |
| Seguridad | `backend/tests/Feature/Seguridad` | Cada ruta con cada rol; que nadie vea ni cambie lo de otra persona; archivos falsos; datos raros; sesiones y límites de intentos; lotes ya verificados que no se pueden tocar |
| Cuentas | `pruebas/funciones` | Las sumas y los textos de la página: fechas, quintales, precios, hectáreas, contraseñas, la frase del viaje |
| Recorrido | `pruebas/pantallas/recorrido.spec.js` | Todas las pantallas con las cuatro cuentas y sin cuenta, en celular y compu, de día y de noche, en español e inglés: que nada se salga, se tape, quede vacío o muestre un error |
| Botones | `pruebas/pantallas/botones.spec.js` | Aprieta todos los botones de todas las pantallas, de día y de noche |
| Procesos | las demás de `pruebas/pantallas` | Lo que hace la gente, de principio a fin |

Los procesos: `entrar` (ingreso, registro, clave olvidada), `mismo-aparato` (varias personas en el mismo celular), `productor` (parcela, cosecha, proceso, calidad, plaga), `venta` (del pedido a la entrega), `viaje` (mapa, chofer, QR), `internet` (sin señal o con señal lenta), `a-la-vez` (dos personas al mismo tiempo, o el mismo botón apretado muchas veces).

## Cómo correrlas

Hace falta lo mismo que para usar el sistema (PHP, Composer, Node 24, MySQL de XAMPP en el puerto 3307) y Google Chrome.

```bash
# El servidor y la seguridad (usa la base cafe_trazabilidad_test)
cd backend
php artisan test

# Las pantallas
cd pruebas
npm ci                     # solo la primera vez
npm run funciones          # las cuentas: 2 segundos
npm run pantallas          # todo lo demás
npm run pantallas:rapido   # igual, sin volver a compilar la página (si el frontend no cambió)
npm run reporte            # lo que falló, con foto y paso a paso
```

Para correr una sola parte, después de `node preparar.mjs`:

```bash
npx playwright test --no-deps --project=usar venta
npx playwright test --no-deps --project=botones -g "ana en /productor/parcelas"
```

Con `FOTOS=1` el recorrido guarda una foto de cada pantalla en `.datos/fotos`.

## Por qué no molestan a tu sistema

Usan su propia base (`cafe_trazabilidad_pantallas`, que se borra y se crea cada vez), su propia carpeta de fotos (`pruebas/.datos`) y sus propios puertos (8200 al 8210 y 9200). No salen a internet: la inteligencia artificial, el clima y los mapas son de mentira y siempre contestan lo mismo.

Las personas de las pruebas (Ana, Beto, Vera, Carla, el administrador) y sus lotes los crea `backend/database/seeders/PantallasSeeder.php`. No existen en el sistema publicado.
