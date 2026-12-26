# DEC-INTRA-FAC044-SIGNED-RECEIPT-REVIEW-2026-12-26-01 · v1.0

**ACORDADA expressament per Meriem, 26/12/2026:** completar conciliació d'excessos, detecció de duplicats reals, productors PACK/GRUP/USOC/REGAL i canvi UC071, integrar en mode transitori sense activar flags. Continuïtat de [DEC-INTRA-FAC044-NATIVE-PRODUCERS-2026-12-26-01](DEC-INTRA-FAC044-NATIVE-PRODUCERS-2026-12-26-01.md). La petició és l'abast objectiu, no una aprovació fiscal nova ni una acceptació del circuit incomplet.

## Implementat parcialment

- El worker Redsys, després d'un rebuig funcional del propietari, llegeix la custòdia signada i la notificació validada a SIF DEV sota el lock vigent de l'ordre. Demana una sola prova CAPTURED, coincidència exacta d'import, moneda, terminal, IDPAG i hash del sobre, i absència de CHARGE/claim de l'ordre nou. Es manté la verificació HMAC d'ingrés existent, no se substitueix ni es pretén revalidar la signatura amb una clau diferent.
- Dues ordres diferents, amb proves bancàries diferents, mateixa font i exacta operació comercial immutable (UUID i snapshot complet), i primer CHARGE CONFIRMED assignat íntegrament amb cua PROCESSED: diagnòstic DUPLICATE_UNALLOCATED. Adaptador comú per CURS/PACK/GRUP/USOC_ALUMNE/REGAL. Sense operació compartida, ambigua, més d'un original candidat, reintents del mateix DS_ORDER, quotes diferents o proves antigues sense custòdia: no classifica. No emparella només per DNI, IDPAG o import.
- CURS: el rebuig d'excés existent transporta des del seu propietari l'import exacte en cèntims i la cobertura confirmada en el moment del rebuig; amb custòdia independent i absència de cobrament registrat, classifica EXCESS_UNALLOCATED. No equipara l'import cobrat amb un saldo disponible.
- El diagnòstic es conserva al JSON de la incidència canònica de callback amb la mateixa clau, ACL, severitat i estat; no es guarda el sobre bancari ni dades de titular en el missatge. No crea casos, reserves, CHARGE o factures i no canvia el processador econòmic. Sense evidència o en error de lectura, conserva el rebuig original. Només `SIF_ENV=development`, BD `sif_dev`, gates `SIF_PENDING_REFUNDS_DEV` i `SIF_PENDING_REFUNDS_RECONCILE_DEV` ja existents. No els activa.
- UC071: verificat al main el handoff `TransitionalCourseChangeFunds::transferWithSurplus` → `PendingRefundCourseChange::reserveBeforeTransfer` amb partició i recuperació del cas original. No es fusiona massivament la PR draft #2221: no és equivalent a continuïtat fiscal, econòmica i acadèmica completa.

## Pendent — NO GO / PENDENT VALIDACIÓ FISCAL

Falta el propietari de conciliació de diners rebuts sense assignació (disposició fiscal i titularitat independent, aplicació parcial/total, lots reals, recuperació i publicació FAC044); el diagnòstic no és expedient de devolució. Falta connectar els cobraments en REVIEW que no arriben al worker i els originals sense operació comercial compartida o sense custòdia, excés de PACK/GRUP/USOC/REGAL i reduccions familiars per titular/lots; REGAL no crea diners del beneficiari. Completar UC071 #2221 selectivament després de rebase i QA. No hi ha nou cron, accounts, DDL, flag, execució real ni FTP.

## Evidència

PHP WASM lint 5 fitxers i prova `sif/tests/fac044-unallocated-receipt-no-db.php` PASS: cinc canals, ordre repetida, snapshot/quotes diferents, comprovació d'assignació total, custòdia i excés tipat. No prova SQL/locks/worker real, HMAC físic o HTTP; MySQL 8 i QA d'entorn NV. Fusió només incremental de diagnòstic darrere del gate vigent; NO GO operatiu.
