# Cómo se generan los diagramas

Los diagramas de `docs/` (ER completo, físico, flujo maestro y los 8 por módulo) se generan **a partir de la base real**, la que crean las migraciones de `backend/database/migrations`. Así el diseño siempre coincide con el sistema.

## Volver a generarlos

1. Crea la base desde cero con las migraciones. Por ejemplo, corre `php artisan test` en `backend/`, que arma `cafe_trazabilidad_test`.
2. Exporta la estructura a 3 archivos de texto (puerto 3307 de XAMPP):

```bash
MYSQL="mysql -h127.0.0.1 -P3307 -uroot -N -B"
BD=cafe_trazabilidad_test
$MYSQL -e "SELECT TABLE_NAME, COLUMN_NAME, COLUMN_TYPE, IS_NULLABLE, COLUMN_KEY, ORDINAL_POSITION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='$BD' ORDER BY TABLE_NAME, ORDINAL_POSITION" > columnas.tsv
$MYSQL -e "SELECT TABLE_NAME, COLUMN_NAME, REFERENCED_TABLE_NAME, REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='$BD' AND REFERENCED_TABLE_NAME IS NOT NULL" > fk.tsv
$MYSQL -e "SELECT TABLE_NAME, INDEX_NAME, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX), NON_UNIQUE FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='$BD' GROUP BY TABLE_NAME, INDEX_NAME, NON_UNIQUE" > indices.tsv
```

3. Genera las imágenes. Necesitas [Graphviz](https://graphviz.org); el script busca `dot.exe` en `C:\Program Files\Graphviz\bin`.

```bash
mkdir -p imagenes_diagramas
python generar_diagramas.py columnas.tsv fk.tsv indices.tsv ..
```

Las imágenes se escriben en `docs/` y en `docs/imagenes_diagramas/`, con los mismos nombres que usa `diagrama de mi sistema de cafe boliviano.md`.

## Qué muestra cada uno

| Archivo | Qué es |
|---|---|
| `Diagrama_BD_Fisico.png` | Las 18 tablas del sistema y la de sesiones, con tipos, PK, FK, UNIQUE y las 21 llaves foráneas, agrupadas por módulo. |
| `Diagrama_ER_Completo.png` | Modelo entidad-relación (notación de Chen) con todas las entidades, sus atributos y las relaciones con su cardinalidad. |
| `Diagrama_Flujo_Maestro.png` | El recorrido completo del café: registro y aprobación de la cuenta, producción, IA, procesamiento, calidad, verificación, exportación, envío, QR público y reclamos. |
| `imagenes_diagramas/Modulo_*.png` | Una parte del ER por cada módulo. Las entidades de otros módulos se ven con borde punteado. |

**Aclaración:** el código QR y el certificado PDF del lote **no son tablas**. Se generan al momento a partir de `cosecha.codigo_trazabilidad`, en la página pública `/trazabilidad/{código}`.
