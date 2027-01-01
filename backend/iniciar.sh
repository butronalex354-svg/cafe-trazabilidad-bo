#!/bin/sh
# Arranque del backend en la nube (Railway): prepara la base y levanta el servidor.
set -e

php artisan config:cache
php artisan migrate --force
# Crea el primer administrador si ADMIN_EMAIL y ADMIN_PASSWORD estan definidos
php artisan db:seed --force
# Completa lo que falte de los datos viejos: origen de las parcelas (altitud,
# municipio) y el camino real de las etapas de envio ya cargadas.
php artisan parcelas:completar-origen || echo "AVISO: no se pudo completar el origen de las parcelas"
php artisan envios:calcular-rutas || echo "AVISO: no se pudieron calcular las rutas de los envios"
# Cafe de ejemplo (siempre marcado "Ejemplo") para probar el catalogo sin datos
# reales todavia. CAFE_DE_EJEMPLO=cargar lo pone; CAFE_DE_EJEMPLO=quitar lo borra.
case "${CAFE_DE_EJEMPLO:-}" in
  cargar|quitar) php artisan ejemplos:cafe "$CAFE_DE_EJEMPLO" || echo "AVISO: no se pudo $CAFE_DE_EJEMPLO el cafe de ejemplo" ;;
esac
# Las fotos subidas viven en storage/app/public (en Railway, un Volume montado ahi)
# y solo se publican las dos carpetas de fotos (ver 'links' en config/filesystems.php)
if [ -L public/storage ]; then rm -f public/storage; fi
mkdir -p public/storage storage/app/public/diagnosticos storage/app/public/observaciones
php artisan storage:link --force >/dev/null 2>&1 || echo "AVISO: no se publicaron las fotos"
php artisan l5-swagger:generate >/dev/null 2>&1 || echo "AVISO: no se genero la documentacion Swagger"

# El servidor debe arrancar DENTRO de public/ (server.php usa la carpeta actual).
# Los errores de PHP van al registro (logs), nunca a la pantalla del visitante.
cd public
# Documentos y certificados de hasta 5 MB (PHP trae 2 MB por defecto)
exec php -d display_errors=stderr -d expose_php=0 -d upload_max_filesize=8M -d post_max_size=10M -S "0.0.0.0:${PORT:-8000}" \
  ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
