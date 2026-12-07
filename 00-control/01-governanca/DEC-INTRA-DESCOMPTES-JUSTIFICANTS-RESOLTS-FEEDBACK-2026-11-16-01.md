# DEC-INTRA-DESCOMPTES-JUSTIFICANTS-RESOLTS-FEEDBACK-2026-11-16-01

**Data:** 16/11/2026 (Europe/Madrid)  
**Estat:** ACORDADA expressament per la responsable a la conversa de revisió de la captura de Validar descomptes.  
**Canals:** INTRA-DEV i PAY/SIF-DEV, UC-116 / UC-020b / UC-111, visualització de les cues i consulta de justificants.

## Problema i decisió

A la pantalla original de Validar descomptes s'havia confirmat una validació («APLICAT») però la icona de justificant continuava fent un POST al circuit de revisió. La consulta de l'expedient ja resolt retornava 409 i es presentava erròniament com a «No hi ha un document verificable». A més, sota el botó APLICAT es barrejaven textos tècnics del document, estats independents dels correus i explicacions dels enllaços de pagament.

La responsable decideix expressament:

1. **Document pendent vs. resolt:** un justificant només s'obre des de la taula de validació quan la inscripció/validació està pendent i autoritzada. Quan el resultat ja està aplicat o la fila indica `VALIDATED`/`REJECTED`, la icona deixa de ser accionable; no es torna a fer cap petició de consulta de document. Això no altera la custòdia fiscal/documental ni dona permís de lectura des d'altres circuits.
2. **409 no és sinònim de document absent:** el circuit privat diferencia explícitament `UC116_CASE_RESOLVED`, `UC116_DOCUMENT_ABSENT`, `UC116_DOCUMENT_INTEGRITY` i `UC116_DOCUMENT_CONFLICT`. Les categories de conflicte genèriques continuen sense afirmar que no hi ha document. No s'exposen errors SQL, paths, nom del fitxer ni dades personals de l'expedient.
3. **Presentació sense textos sota els botons:** la columna «Aplicar i enviar» conserva exclusivament controls (ENVIA/REPRÈN/APLICAT, accés de pagament quan sigui autoritzat). Els missatges d'estat, disponibilitat, correu ALUMNE/SECRETARIA i errors es mostren agrupats per inscripció **sota la taula** corresponent, en un bloc discret amb `aria-live`. La informació essencial no s'elimina.
4. **Reintents i responsabilitats:** un 409 de consulta documental no causa cap nova validació, pagament, concessió o enviament de correus. `APLICAT` no equival a un correu `SENT`; el processament de notificacions i els drets dels botons de pagament es mantenen independents.

## Regles de seguretat i casos límit

- El bloqueig a la UI s'aplica també a la consulta de titulació de docent novell, sense relaxar els guards de PAY.
- Si el cas es resol entre carregar la cua i prémer la icona, PAY retorna `UC116_CASE_RESOLVED` amb 409 i no lliura bytes; no es reconstrueixen rutes privades ni es torna a validar automàticament.
- Una prova absent dona una categoria diferent d'un hash/contingut inconsistent. Altres conflictes de versions o estat reben codi conservador `UC116_DOCUMENT_CONFLICT`.
- Els codis públics només es deriven d'una petita llista segura en el backend signat; els errors no reconeguts no propaguen missatges arbitraris.
- La recuperació idempotent d'una validació incerta des del mateix requestId continua disponible; no s'obre el justificant per reprendre la projecció o la notificació.
- L'històric continua a `/dades/historic/validacio-descomptes/`, amb permisos propis, i no s'hi afegeix accés documental.

## Decisions existents i traçabilitat

**COMPLEMENTA** `DEC-INTRA-DESCOMPTES-PANTALLA-ORIGINAL-2026-11-12-02` quant a presentació de missatges i `DEC-INTRA-DESCOMPTES-DUES-VISTES-2026-11-13-01` en la consulta documental. **No supera** la política d'accés de `DEC-INTRA-DESCOMPTES-APARTATS-2026-11-10-01` ni els estats de notificació `DEC-INTRA-DESCOMPTES-CASOS-CORREUS-2026-11-12-03`.

Codi candidat: `intranet/public/js/validar-descomptes-taules.js`, `intranet/public/css/validar-descomptes-taules.css`, `intranet/app/SifInternalDiscountEvidenceClient.php`, `intranet/app/IntranetDiscountDocumentFailureDiagnostic.php`, `intranet/app/ajax/uc116-justificants.php`, `intranet/app/ajax/alumnes/manageSensitiveDiscountEvidence.php`, `sif/src/Service/DiscountEvidenceReviewGate.php` i `sif/public/api/discount-evidence/manage.php`.

Proves adaptades: `intranet/tests/discount-validation-{tables,documentary,dual-view,refresh-recovery}-dom.test.cjs` i `intranet/tests/test-discount-documentary-409-public-code.php`.

## Estat de lliurament

- **DOCUMENTAT:** en aquesta branca, registre i decisió.
- **IMPLEMENTAT:** candidata en branca; sense merge a `main`.
- **PROVAT:** regressions afegides/adaptades; cal executar PHP i Node/jsdom sobre un checkout complet abans de donar PASS.
- **VERIFICAT:** sense prova HTTP/MySQL ni permisos/autenticació reals de PAY/INTRA.
- **DESPLEGAT:** no. NO-GO FTP, PRE/PROD fins a verificació integrada i autorització de desplegament.
