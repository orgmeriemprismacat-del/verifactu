# UC-020c · Exemple reproduïble de la discrepància TIPUS=15

**Data:** 17/10/2026. **Estat:** PENDENT DE DECISIÓ FUNCIONAL, no és un canvi de precedència. **Propietat:** PriceGuard i preview #963, selector de prova immutable #978. **Entorn:** només cas sintètic; no hi ha dades d'alumnes ni SQL executat.

## Exemple clar

Una matrícula d'un curs amb **preu base de 100 €** té simultàniament dues promocions temporals vigents, de la mateixa tarifa, edició i curs:

| TIPUS | PERCENTATGE | PREU net del catàleg |
| --- | ---: | ---: |
| **15** | 15 % | 85 € |
| **14** | 20 % | 80 € |

Si l'alumne marca un descompte documental (p. ex. USOC, discapacitat, família nombrosa, monoparental o víctima de violència), el `web/ajax/calcularPreu.php` actual **salta TIPUS=15** segons els checkboxes i pot presentar TIPUS=14 amb 80 €. El `CourseRegistrationPriceGuard::assertEntitlement()` rebutja específicament TIPUS=15 quan s'han marcat opcions incompatibles, però no modifica per si mateix l'ordre de les files que consulta el selector congelat.

El lector comercial `CourseTemporalPromotionEnrollment::selectedProof()`, independent dels checkboxes, ordena totes les files vigents per `TIPUS DESC, ID ASC`; troba primer TIPUS=15 i, en demanar-li acreditar la tarifa TIPUS=14, emet `COURSE_TEMPORAL_PRECEDENCE_CHANGED`. **No dona el descompte de 85 €, no el canvia silenciosament per 80 € i no grava el snapshot.** Aquesta denegació és segura però pot bloquejar una oferta legítima.

## Què cal decidir, sense pressuposar-ho

La qüestió no és si s'han d'acumular aquests percentatges; són **alternatives de selecció**. Cal determinar si el selector de WEB ha de descartar la fila 15 *abans* d'aplicar la precedència quan els checkboxes documentals són incompatibles, i quina prova d'elegibilitat és suficient. La responsable **encara no ha aprovat una regla nova** per a aquest cas. No confondre aquest punt amb `promocions.ACUM=1`, que és una altra condició per a acumular un codi personal i una promoció temporal.

## Evidència i propietari

`web/tests/uc020c_type15_pending_boundary_test.cjs` registra **7 condicions estàtiques** que preserven el diagnòstic i el guard fail-closed, sense emetre factures ni alterar PriceGuard. Consulta i coordinació al front [#963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963). Aquest test no fa validació PHP/MySQL del cas; cal afegir-ne quan el contracte de prioritat s'aprovi.

**Encara NO-GO:** no s'ha canviat `TIPUS=15` per endevinació, no s'ha habilitat acumulació ni s'han activat flags/DDL/FTP.
