# Frontend — CaféTrace Bolivia (Quasar 2 / Vue 3)

Interfaz web del sistema, adaptada a computadora y celular. Tiene una pantalla por rol (productor, verificador y administrador) y la página pública del QR para el comprador. La instalación completa de todo el proyecto está en el [README principal](../README.md).

## Puesta en marcha

```bash
npm install
npx quasar dev --port 9000      # desarrollo, en http://localhost:9000
npx quasar build                # versión para publicar (carpeta dist/spa)
```

La dirección del backend se toma de la variable `API_URL` al compilar. Si no está, se usa `http://<este equipo>:8000`.

## Cómo está organizado

| Carpeta | Qué tiene |
|---|---|
| `src/pages` | Una pantalla por función: producción, monitoreo, calidad, procesamiento, inventario, verificación, exportación, auditoría, archivo, catálogos, búsqueda de lotes y la página pública del QR. |
| `src/layouts/MainLayout.vue` | Menú lateral, barra de abajo en el celular, campana de notificaciones y engranaje de ajustes. |
| `src/components` | Piezas reutilizables: mapas (`mapa/MapaCafe.vue`, ruta del envío), panel de Ajustes, "Ver más", etc. |
| `src/stores` | Estado de cada módulo (Pinia) y las llamadas a la API. |
| `src/utils` | Ayudas comunes: fechas en hora de Bolivia, duración de etapas, reglas de contraseña, capas del mapa, buscador de lugares. |
| `src/router` | Rutas protegidas por rol y por contraseña temporal. |
