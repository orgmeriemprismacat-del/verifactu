# UC-107 · Inscripcions duplicades i absència d'efectes econòmics dobles

**ESTAT: PARCIAL · NO-GO.** La detecció prèvia AJAX no substitueix una deduplicació transaccional de l'alta. El guard tècnic UC-107 es troba a la PR #937, **no connectat** als writers productius.

- [04 · Doble fallada del mutex i recuperació](04-error-doble-mutex-2026-10-16.md) — **fotografia vigent**: excepció que conserva error inicial + error d'alliberament, 95/95 assercions PHP i 9/9 lints PASS sobre SHA exactes, NO-GO runtime.
- [03 · Validació del precheck i BES CANVIA](03-precheck-bescanvi-revalidacio-2026-10-16.md) — tall històric de 84/84 PHP PASS i 65 V8 PASS, **SUPERAT PARCIALMENT PER 04**; mutex no connectat als escriptors.
- [02 · Precheck WEB corregit i privacitat parcial](02-precheck-web-privadesa-2026-10-16.md) — antecedent amb 66 PASS, **SUPERAT PARCIALMENT PER 03**; no s'elimina.
- [01 · Mutex preparat, codi, tests exactes i dependències](01-implementacio-mutex-2026-10-16.md) — antecedent de 43 PASS i 6 lints **SUPERAT PER** la revalidació ampliada de 02; bloquejos d'integració #900.
- [00 · Auditoria inicial, fonts i traça de l'alta](00-auditoria-frontera-2026-10-16.md) — antecedent conservat; l'advertiment sobre SHA de proves locals **SUPERADA PER** la revalidació de 01.
- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md) — referència de disseny, **no** certificat de runtime.
- [Diagnòstic SQL de només lectura](../../../web/database/diagnostics/UC107_POSSIBLE_DUPLICATE_ENROLLMENTS_READ_ONLY.sql) — no executat a MySQL.

**No s'ha fet merge, desplegament, FTP, migració ni activació.** La clau funcional i els estats de reingrés continuen pendents de decisió, i UC-115 està pausada.
