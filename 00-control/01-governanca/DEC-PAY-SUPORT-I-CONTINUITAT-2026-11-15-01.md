# DEC-PAY-SUPORT-I-CONTINUITAT-2026-11-15-01 — Suport tècnic i continuïtat dels pagaments

**Data:** 15/11/2026  
**Estat:** ACORDADA per la responsable (indicació explícita al xat: després de netejar registres, els pagaments nous no han de quedar bloquejats; davant d'un problema de pagament, adreçar a suport.informatic@prisma.cat i no a Secretaria).  
**Abast:** PAY CURS/GRUP/PACK, error del checkout, intents posteriors, consultes de retorn, worker i projecció SIF→WEB.  
**Estat de lliurament:** DOCUMENTAT i implementació parcial a la PR #1789; tests estructurals pendents d'execució, MySQL8/HTTP/Redsys/FTP pendents. **No autoritza desplegament ni bypass bancari.**

## Regla funcional acordada

1. Un pagament autoritzat i confirmat al SIF, assignat a la matrícula, amb saldo pendent legítim, ha de permetre un altre pagament/fracció sense haver de netejar manualment les dades. Un IDPAG pot tenir diversos DS_ORDER i factures fiscals diferents, cadascun amb la seva idempotència i traçabilitat. Regla fiscal: DECISIONS-FRACCIONAMENT-2026-10-11.md.
2. Un intent amb denegació bancària signada, final i coherent pot ser candidat a un nou DS_ORDER només segons els controls de custòdia i transacció de la incidència #1771; el detall d'automatització de la PR #1774 segueix PROPOSAT / NO VERIFICAT.
3. Un resultat incert, pendent de callback, expedient en REVIEW, divergència de saldo WEB↔SIF o prova de cobrament no conciliada no autoritza un segon càrrec. El worker ha de reintentar la projecció idempotent i exigir conciliació tècnica en cas d'incidència, sense esborrar ni reiniciar intents/pagaments.
4. Un context de sessió ple de selectors de retorn de només lectura (límit de 20) no és un motiu bancari per impedir un pagament nou. El selector més antic es pot expulsar sense canviar cap DS_ORDER, intent, notificació o cobrament; un selector expulsat retorna 410 i mai es resol a un pagament aliè.
5. Errors tècnics de pagament, preparació del TPV, pas a Redsys i incidències de confirmació del checkout mostren suport.informatic@prisma.cat en lloc de Secretaria. Els errors amb traça generada mostren una referència opaca de suport igual que la capçalera i els logs, sense PII. La gestió acadèmica o la correcció de factures després d'emissió conserva els canals administratius que li corresponguin.

## Seguretat i precaucions

- No convertir redsys_payment_intent.STATUS=PENDING a PAID: el lector canònic confirma amb Redsys VALIDATED + worker PROCESSED i UUIDs coherents.
- No crear automàticament una segona comanda si el banc pot haver cobrat l'anterior.
- No eliminar taules, intents, notificacions, factures, moviment de fons, evidència signada ni cues de callbacks per reobrir el checkout.
- No canviar import, destí de cobrament, SMTP, identitat fiscal, callbacks, permisos ni rols d'accés.
- No mostrar NIF, correus del comprador, SQL, ordre bancària ni errors tècnics bruts a la pantalla pública.
- Les variants Alumne PrisMa/USOC i les inscripcions agrupades tenen les seves pròpies regles de reintent; mai inferir-les de CURS ordinari.

## Abast tècnic del lliurament parcial

La PR #1789 conté:
- Codi d'errors segurs per diferenciar els 409 sense exposar dades.
- Contacte de suport i referència segura a les pàgines de CURS, GRUP i PACK (WEB+mirall privat PAY).
- Poda de selectors antics de PayCourseReturnContext i prova sense BD basada en #1772, sense canviar la sessió de cobrament.
- Manifest SHA-256 privat actualitzat, regressions no-DB i runbook SQL de només lectura per conciliar saldo, worker i fons.

**Pendent per donar per resolt el bloqueig econòmic:** validar el reason exacte dels 409 en PAY-DEV després de desplegar, el worker que sincronitza a WEB, el ledger per fracció i el circuit real de Redsys; #1774 pendent de prova per KO signat. No fusionar-lo a cegues ni prometre que un 409 ja és recuperable només per haver canviat el missatge.

## Traçabilitat

- Acord de fraccionament: 00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md.
- Incidència KO: issue #1771, PR #1774 (proposta en esborrany).
- Selector de retorn: PR #1772 (adaptat selectivament a #1789).
- Diagnòstic 409 i redirecció a suport: PR #1789.
- Proves: web/tests/pay_course_return_test.php, sif/tests/run-pay-support-contact-and-session-no-db.cjs, sif/tests/run-uc014-intent-409-reasons-no-db.php.
- Release: sif/private/checkout-release/release-manifest.json.
