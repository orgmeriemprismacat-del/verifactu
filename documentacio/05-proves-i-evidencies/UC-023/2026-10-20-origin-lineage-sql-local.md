# UC-023 — Evidència local de la relació d’origen de fact_rels

**Tall:** 20/10/2026 · PHP CLI 8.4.24 · fonts GitHub #1145.  
**Dades:** fixture estrictament sintètica de codi font, cap MySQL/HTTP/PDO.

## SHA exactes i proves

- `sif/tests/run-uc023-origin-lineage-sql-no-db.php`: blob `158fe6cea79ccd998b1dc2a5a8077cd856e12d51`; coincidència `git hash-object` del runner PHP real executat.
- Fragment SQL exacte després del canvi al CLI: `e07a04bb3dc17ee5549256b95c500a612322424d`; bytes copiats a una fixture local read-only, contrastats amb `git hash-object`.
- `php -l sif/tests/run-uc023-origin-lineage-sql-no-db.php` — **PASS**.
- `php -l` de la fixture PHP amb SQL — **PASS**, no equival al lint del CLI complet.
- `php sif/tests/run-uc023-origin-lineage-sql-no-db.php` a la fixture mínima — **14 PASS / 0 FAIL; exit 0**.

## Casos verificats

Cinc predicats de la subconsulta: factura, línia, tipus INSCRIPCIO, matrícula i origen `RELATION_TYPE IS NULL OR ORIGIN`. Un contracte complet positiu. Regressions de mutació: eliminar cadascun dels cinc predicats, canviar l’origen per una relació aliena, afegir una mutació SQL i duplicar l’alias de link. Tots provoquen rebutjar l’estructura en les proves sintètiques.

El límit és explícit: **no hem executat la consulta sobre MySQL, el CLI complet, la suite de 51 proves de l’inspector ni un E2E**. Aquesta evidència no justifica canviar estats econòmics, fer backfill, emetre factures ni activar cap bandera de producció.

El workflow `confirmed-receipt-routing.yml` inclou `php -l` i l’execució del nou runner; només una execució amb passos i logs consultables pot acreditar CI. Les proves anteriors d’altres commits no se sumen a les 14 d’aquest lot.
