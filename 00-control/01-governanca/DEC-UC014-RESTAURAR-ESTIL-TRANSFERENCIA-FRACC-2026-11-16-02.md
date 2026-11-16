# DEC-UC014-RESTAURAR-ESTIL-TRANSFERENCIA-FRACC-2026-11-16-02 — Recuperar l'estètica i la transferència bancària en CURS

**Data:** 2026-11-16.  
**Estat:** ACORDADA expressament per la responsable en revisar captures de pagament complet i fraccionat.  
**Abast:** UC-014 CURS, canals WEB-DEV i PAY-DEV privat. No modifica PACK/GRUP ni PRE/PROD.

## Context, motiu i criteri aprovat

La PR #1849 va introduir una columna global de 940 px, una targeta blanca de transferència, un enllaç repetit sota «Pagament amb targeta» i un avís de transferència inhabilitada quan el guard antic descartava la matrícula. La responsable demana tornar a l'aspecte anterior i no bloquejar la transferència pel sol fet que el CURS es paga fraccionadament.

1. **Presentació:** recuperar el layout anterior a #1849/#1857. No aplicar el wrapper `prisma-course-payment-page`, la targeta `prisma-course-bank-transfer` ni el missatge genèric `prisma-course-bank-unavailable`. El banc es mostra novament amb la composició anterior. Conservar el resum en tres xifres i percentatge, la barra i la paleta PrisMa aprovats a #1809.
2. **Formulari:** conservar les millores aprovades a #1839 per al fraccionament: import editable, botons 10/20/40/total, error sota el camp i accés per codi, sense tocar validacions d'import ni Redsys.
3. **Disponibilitat bancària:** mostrar les instruccions de transferència en un CURS ordinari que tingui saldo pendent i `VALID_DESC==1`, tant amb `FRACCIONAT=0` com amb `FRACCIONAT=1`, inclòs `TIPUS_DESC=1`. La condició històrica `!(TIPUS_DESC==1 && FRACCIONAT)` queda revocada. Quan `VALID_DESC!=1`, no oferir l'ingrés sense haver completat la validació. `JASOM` manté el seu circuit especial i l'espera de titulació quan pertoqui.
4. **Concepte bancari CURS:** mostrar `[CODI]-[MES] + el número del teu NIF/NIE/Passaport`, com en el correu de pagament de curs. Exemple de la captura: «ACO-01 + el número del teu NIF/NIE/Passaport». No incloure el document real de l'alumne a l'HTML; no substituir el concepte pel codi del PACK, ni canviar `ID_PACK` del PACK o el concepte de GRUP.
5. **Registre del cobrament:** mostrar un IBAN no és registrar una fracció. Els ingressos només es comptabilitzen/facturen un cop existeix evidència bancària confirmada, conciliada i processada pel circuit autoritzat. No canviar SIF/AEAT, Redsys, OTP, SMTP, base de dades, import autoritzat ni cap worker.

## Relació amb les decisions anteriors

**SUPERADA PARCIALMENT:** `DEC-UC014-CHECKOUT-AMPLADA-TRANSFERENCIA-2026-11-16-01` quant a l'amplada global, estètica bancària, avís d'indisponibilitat i el guard específic Alumne PrisMa fraccionat. Se'n conserva la necessitat de distingir pagaments validats de no validats.

**CONTINUEN VIGENTS:** `DEC-UC014-PAGAMENT-RESUM-VISUAL-2026-11-15-01` i `DEC-UC014-FORMULARI-IMPORT-UX-2026-11-16-01`.

## Implementació i proves

Fonts: `web/app/PagamentCursAutomatic.php`, `web/app/templates/vistes/paginaPagaments/curs.php`, `web/app/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php` i fitxers de CSS/JS/AJAX/entrada. Mirall privat: `sif/private/checkout-release/`, amb 7 hashes revisats al manifest. Versió `uc014-20261116f`. Paquet selectiu dual per als dos hosts i test `web/tests/uc014_payment_summary_ui_no_db.cjs`.

**DOCUMENTAT:** present decisió i registre canònic. **IMPLEMENTAT:** a la branca de correcció. **PROVAT:** regressió estàtica i paritat de fonts; les proves natives s'han de consignar per separat. **VERIFICAT A COMVIVE / DESPLEGAT:** no acreditat per una fusió a main. Falta prova visual i funcional de CURS complet, fraccionat, descompte validat/no validat i cas especial JASOM.
