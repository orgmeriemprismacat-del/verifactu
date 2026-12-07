# DEC-WEB-GRUP-UC091-MEMBER-PARITY-2026-11-16-01
## GRUP WEB: igualtat exacta entre oferta acceptada i matrícula, abans de deixar rebuts UC107 pendents

- **Data:** 16/11/2026.
- **Origen / aprovació:** la responsable demana expressament «FEM AIXO QUE DIUS A VEURE SI HO RESOL» arran del 503 repetit i de rebuts GRUP només reservats a UC107.
- **Estat de decisió:** ACORDADA (correcció de coherència i observabilitat, sense nova regla fiscal).
- **Abast:** `web/app/DescompteGrup.php`, `web/app/inc/Uc091GroupTierQuoteJournal.php`, `web/public/ajax/enviaDades_DescompteGrup.php`, proves WEB i documentació. **No** mutar els rebuts UC107 antics, SIF, AEAT, Redsys, correus o esquema.

## Evidència i causa

El POST de `web-dev.prisma.cat` del 16/11/2026 a les 22:54:21 hora Madrid (`trace=9f2530448509`) retorna `503`, `stage=ENROLLMENT`, `reason=UC091_GROUP_STAGE_REVIEW_REQUIRED`. L'arrel és `Uc091GroupTierQuoteJournal.php:198`, on qualsevol discrepància de les columnes de `inscripcions` es condensava en una única excepció `UC-091 invalid group member or edition`. **El log no identifica la columna exacta**.

La implementació anterior modificava `$textCodiCurs` amb `arreglarParaulaBD('text_maj')` després d'obtenir l'oferta signada en GET; la validació de UC091 compara l'edició original amb el valor de MySQL sense plegament de cas. A més, `A_PAGAR DECIMAL(10,2)` s'enviava via paràmetre mysqli `d` (double). Ambdues són discrepàncies potencials, però la causa física concreta de la traça no està acreditada sense un error per camp.

La responsable confirma per consulta de `information_schema` que `web_dev.inscripcions.`INSC CURS`` té `DEFAULT '0'`; per tant no es modifica aquest valor per defecte.

## Contracte acordat

1. **Identitat única:** el codi de curs de l'oferta acceptada GET/POST es conserva byte a byte en l'INSERT de GRUP, sense passar-lo a majúscules al final del procés. Es torna a comprovar curs/any/edició **abans** dels rebuts `UC107 STARTED/ID_RESERVED`.
2. **Imports exactes:** `A_PAGAR` es normalitza a text `euros.cèntims` mitjançant cèntims enters i es compara amb `participant.TOTAL` verificat per UC091; es passa a MySQL amb bind `s`, no `d`, abans de reservar IDPAG. No canvien els preus ni els trams.
3. **Diagnosi acotada:** la comprovació SQL `SELECT ... FOR UPDATE` de UC091 i els seus locks segueixen vigents; es desglossa el rebuig en codis fixos per ID, curs, any, edició, tipus, estat, format/import, duplicats, límit o llista. El log/headers DEV mostren **només el codi**, sense DNI, nom, email, curs concret, quantitat o hash intern.
4. **Fallada segura:** una discrepància descoberta a l'etapa transaccional continua retornant 503 i provocant ROLLBACK. El `UC107_GROUP_PENDING_RECONCILIATION` existent conserva la seva prioritat; no es transforma en 409 segur ni en reintent automàtic.
5. **Rebuts previs:** no actualitzar, suprimir, reassignar ni marcar com `RECONCILED_ABORTED` els `ID_RESERVED` històrics. Un lot UC107 amb resultat incert necessita la conciliació completa i autoritzada descrita a `DEC-WEB-GRUP-UC107-PENDING-ERROR-2026-11-16-01`.

## Alternatives descartades

- Desactivar UC091, afluixar la igualtat de la quote immutable o autoritzar una matrícula amb un altre import.
- Canviar el default del camp `INSC CURS` sense evidència de defecte.
- Netejar `uc107_enrollment_receipt` o donar una nova reserva d'IDPAG per solucionar un 503.
- Mostrar dades acadèmiques o econòmiques al log per diagnosticar una fila.

## Traçabilitat i evidències

- Classes: `DescompteGrup`, `Uc091GroupTierQuoteJournal`; controlador `enviaDades_DescompteGrup.php`.
- Proves: `web/tests/uc091_group_quote_journal_fake_mysqli_no_db.php`, `web/tests/uc091_group_member_stage_parity_contract.cjs`, i regressions `uc118_uc091_accepted_stage_fake_mysqli_no_db.php`.
- Runbook: `documentacio/07-operacio-i-desplegaments/WEB-DEV-GRUP-503-2026-11-14.md`.
- **Lliurament:** fusionat a `main` per [PR #1887](https://github.com/orgmeriemprismacat-del/verifactu/pull/1887), merge `1a7ee9781c93a8d087759e7e96e9214675f30912`. Les comprovacions de font poden fer-se sense BD, però el PHP natiu, concurrència MySQL8, HTTP/FTP WEB-DEV, SMTP, i COMMIT real **resten pendents de verificació**. La fusió no equival a desplegament.
