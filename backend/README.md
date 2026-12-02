# Backend — API de CaféTrace Bolivia (Laravel 12)

API REST del sistema de trazabilidad del café. La usan el frontend (Quasar) y la página pública del QR. La instalación completa de todo el proyecto está en el [README principal](../README.md).

## Puesta en marcha

```bash
composer install
cp .env.example .env        # revisa DB_*, ADMIN_EMAIL, ADMIN_PASSWORD e IA_SERVICE_URL
php artisan key:generate
php artisan migrate         # crea todas las tablas y el catálogo de variedades
php artisan db:seed         # crea el primer administrador
php artisan storage:link    # para que se vean las fotos subidas
php artisan serve --host=0.0.0.0 --port=8000
```

- **Documentación de la API (Swagger):** http://localhost:8000/api/documentation
- **Pruebas automáticas:** `php artisan test` (usa la base `cafe_trazabilidad_test`)

## Cómo está organizado

| Carpeta | Qué tiene |
|---|---|
| `app/Http/Controllers/Api` | Un controlador por módulo: producción, monitoreo, calidad/IA, procesamiento, inventario, verificación, exportación, administrador, archivo, ajustes, notificaciones y trazabilidad pública. |
| `app/Http/Controllers/Api/Concerns` | Reglas compartidas, por ejemplo `ValidaFechas` (ninguna fecha futura ni anterior a la cosecha). |
| `app/Http/Middleware` | `VerificarRol` (rol: productor, verificador o administrador), `CuentaActiva` (corta la sesión si desactivan la cuenta) y `ExigirCambioPassword` (contraseña temporal). |
| `app/Models` | Modelos Eloquent con sus relaciones. Las tablas están en `database/migrations`. |
| `app/Observers` | `AuditoriaObserver`: registra en la auditoría lo que se crea, edita o elimina en las tablas principales. |
| `app/Support` | `AuditoriaLegible`: convierte esos cambios en textos claros, con el "antes → después". |
| `app/Console/Commands` | `respaldo:bd` (copia de seguridad diaria) y `admin:recuperar` (recuperar la cuenta del administrador). |
| `lang/es` | Mensajes de validación en español. |
| `routes/api.php` | Todas las rutas, agrupadas por rol. |
| `tests/Feature` | Pruebas automáticas de cada módulo. |

## Seguridad

- Contraseñas cifradas con bcrypt.
- Sesiones con Laravel Sanctum, que vencen a los 7 días (`SANCTUM_TOKEN_EXPIRATION`).
- Cada ruta exige su rol (`rol:...` en `routes/api.php`).
- Límite de intentos en el login, en el registro y en las acciones delicadas.
- Al cambiar la contraseña se cierran las otras sesiones abiertas.
