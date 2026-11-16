# DEC-INTRA-DESCOMPTES-REINTENTS-24H-2026-11-16-01 — Caducitat del reintent actiu i revisió dels 409 orfes

- **Data:** 2026-11-16.
- **Decisió:** acord funcional explícit de corregir els reintents de matrícula eliminada i donar caducitat al `sessionStorage` («fes això ... caducitat»). El valor **24 h** és el límit tècnic inicial proposat en la implementació, **pendent de validació operativa** de la responsable.
- **Abast:** interfície DEV de Validar descomptes, recuperació de codi del navegador; USOC, DOCUMENTARY i NOVICE en les dues vistes.
- **No afecta:** writer de la validació, journal fiscal SIF, preus, factures, notificacions, grants documentals, migracions, pagaments ni PROD.

## Problema

Chrome pot restaurar `sessionStorage` amb el contingut d'una pestanya tancada. Quan s'elimina una matrícula de `web_dev`, un reintent local continua fent `action=detail` al lector WEB i genera HTTP 409 en cada actualització de pendents. El codi anterior no desava cap data d'inici.

## Regla

1. Desar `createdAt` amb cada `requestId` i fase. Un reintent antic sense data s'ha de migrar sense reescriure la identitat original.
2. El període de **recuperació activa** és de 24 hores des de la creació. Després es marca com `EXPIRED` en una clau de revisió separada i es deshabilita la continuació directa fins a una reconsulta explícita.
3. HTTP 409 de `detail` amb el codi autoritzat `DISCOUNT_QUEUE_ENTRY_UNAVAILABLE` es marca de seguida com `ENTRY_UNAVAILABLE`. Es mostren les altres inscripcions de la cua. No es repeteix el mateix 409 a cada actualització automàtica.
4. La revisió local mostra ID de matrícula i referència tècnica opaca. `Recomprovar` fa només una consulta WEB i, si és coherent, renova la caducitat mantenint el mateix `requestId`. Mai emet una decisió automàtica.
5. `Descartar reintent local` requereix confirmació manual expressa d'haver revisat WEB i el journal SIF. Només elimina les dues entrades locals; **no** és una prova automàtica que el SIF no tingui operacions.
6. 503, 401/403, dades ambigües de SIF o resultat incert **mai** justifiquen una purga automàtica de l'identificador original; es mantenen els panys de negoci i la conciliació amb el requestId immutable.
7. La caducitat és UI, no retenció fiscal ni caducitat de la identitat d'operació al SIF. La neteja automàtica total requeriria un servei que acrediti l'absència de decisions pendents als journals corresponents, decisió i proves separades.

## Alternatives

- **Esborrar tots els reintents al tancar sessió o al cap d'un dia:** descartat per risc d'operació incerta i nova petició no idempotent.
- **Confiar que Chrome buida el storage en tancar-se:** descartat; la restauració de sessió pot conservar-lo.
- **Repetir el 409 a cada refresh fins a neteja manual:** descartat; interfereix amb les altres validacions.

## Traçabilitat i estat

- **PR:** [#1833](https://github.com/orgmeriemprismacat-del/verifactu/pull/1833), ampliada sobre la diagnosi prèvia.
- **Codi:** `intranet/public/js/validar-descomptes-taules.js`, `intranet/public/css/validar-descomptes-taules.css`; la classificació HTTP 409 i logs de `discountValidationQueue.php` segueix a la mateixa PR.
- **Proves:** `intranet/tests/discount-validation-refresh-recovery-dom.test.cjs`; contractes PHP existents. Comprovacions del magatzem en V8 19 PASS, sintaxi de JS PASS. **Node/jsdom integrat, PHP real, MySQL, HTTP autenticat i FTP no executats** en aquesta continuació.
- **Runbook:** [INTRA-DEV-DESCOMPTES-REINTENTS-DIAGNOSTIC-2026-11-16.md](../../documentacio/07-operacio-i-desplegaments/INTRA-DEV-DESCOMPTES-REINTENTS-DIAGNOSTIC-2026-11-16.md).
- **Estat independent (postfusió):** DOCUMENTAT i IMPLEMENTAT a `main` via PR #1833 (`1f8c01539dae143a28f8614e3f81d3dfd2fad26a`), PROVES PARCIALS, NO VERIFICAT al hosting, NO DESPLEGAT. Fusió autoritzada explícitament («integra»), no FTP ni PRE/PROD.
- **Autorització:** l'ordre «fes això» autoritza la correcció de codi, no equival a aprovació de promoció a PRE/PROD ni FTP, ni a eliminació de dades al SIF.
