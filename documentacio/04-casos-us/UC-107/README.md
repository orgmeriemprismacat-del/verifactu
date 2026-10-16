# UC-107 · Inscripcions duplicades i absència d'efectes econòmics dobles

**CRITERI FUNCIONAL RATIFICAT · IMPLEMENTACIÓ PARCIAL / NO-GO.** La duplicitat no és una decisió pendent: **mateix DNI + CURS + ANY + MES amb `INSC CURS='0'` o `'1'` = matrícula duplicada**, encara que el pagament estigui pendent. La regla existeix a `original/web/ajax/inscripcioDuplicada.php` i a `main`. Les files amb altres estats no activen aquest predicat històric, sense dispensar de les altres validacions acadèmiques.

**Registre canònic de la ratificació:** [DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01](../../../00-control/01-governanca/DEC-UC107-DUPLICAT-LEGACY-2026-10-16-01.md) — **aprovada/ratificada i integrada a `main` via PR #937**, merge `3f0a7c7daca4612bd8aa94e808e7a4540bd28287`. Les fitxes antigues que diuen «pendent decidir clau/estats» queden **SUPERADES PER** aquesta decisió pel que fa al **predicat acadèmic**, no pel que fa al runtime o als permisos.

**Bloqueig tècnic real:** la consulta AJAX és prèvia a l'alta, no és una operació atòmica amb l'INSERT. El mutex, el classificador i el precheck revisat de #937 **ja són a `main`**, però el mutex no està connectat als escriptors d'alta; els canvis USOC de #900 també s'han fusionat. Una coincidència `0/1` retorna `DUPLICATE` en aquests components preparatoris i mai autoritza una altra alta; no es deduplica per correu, `IDPAG` o `DS_ORDER`.

**Proves d'entorn/E2E:** [PROVES DIFERIDES — FER EN ACABAR TOT EL DESENVOLUPAMENT](../../05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md). **Totes 17 marcades PENDENT · FINAL, NO EXECUTADES ARA**. No són una nova decisió pendent ni s'han de repetir abans de completar els escriptors. Els PASS offline anteriors descriuen blobs anteriors; les regressions modificades en aquest lot estan preparades però no s'han reexecutat, segons la petició d'ajornament.

- [05 · Aïllament del mutex per BD WEB](05-mutex-scope-web-2026-10-16.md) — **fotografia vigent**: `SELECT DATABASE()` del mateix writer, hash opac per schema i comprovació després del callback; 115/115 PHP PASS i 9 lints, sense MySQL real.
- [04 · Doble fallada del mutex i recuperació](04-error-doble-mutex-2026-10-16.md) — antecedent amb 95/95 assercions PHP i 9 lints, **SUPERAT PARCIALMENT PER 05**; conserva l'excepció composta.
- [03 · Validació del precheck i BES CANVIA](03-precheck-bescanvi-revalidacio-2026-10-16.md) — tall històric de 84/84 PHP PASS i 65 V8 PASS, **SUPERAT PARCIALMENT PER 04**; mutex no connectat als escriptors.
- [02 · Precheck WEB corregit i privacitat parcial](02-precheck-web-privadesa-2026-10-16.md) — antecedent amb 66 PASS, **SUPERAT PARCIALMENT PER 03**; no s'elimina.
- [01 · Mutex preparat, codi, tests exactes i dependències](01-implementacio-mutex-2026-10-16.md) — antecedent de 43 PASS i 6 lints **SUPERAT PER** la revalidació ampliada de 02; bloquejos d'integració #900.
- [00 · Auditoria inicial, fonts i traça de l'alta](00-auditoria-frontera-2026-10-16.md) — antecedent conservat; l'advertiment sobre SHA de proves locals **SUPERADA PER** la revalidació de 01.
- [Fitxa funcional històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-107.md) i [UML històric](../../../documentacio-pendent-validacio/07-uml-integrat/uc-107-detectar-inscripcio-duplicada.md) — referència de disseny, **no** certificat de runtime.
- [Diagnòstic SQL de només lectura](../../../web/database/diagnostics/UC107_POSSIBLE_DUPLICATE_ENROLLMENTS_READ_ONLY.sql) — no executat a MySQL.

**Les PR #937 i #900 ja s'han fusionat; NO s'ha acreditat desplegament, FTP, migració ni activació d'UC-107.** La regla de clau i estats **ja està ratificada**; resten el wiring, la recuperació, l'autorització i les **proves finals diferides**. UC-115 està pausada.
