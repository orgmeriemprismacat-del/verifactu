# UC-006 — Guard servidor d'ordre global per a rebuts manuals compartits

**Data:** 12/10/2026  
**Origen funcional aprovat:** DEC-MANUAL-SHARED-ORDER-2026-10-12-01 i DEC-FUNDS-OWNER-PACK-GRUP-2026-10-12-01.  
**Estat de seguiment:** CODIFICAT EN BRANCA / **PENDENT REVISIÓ DOCUMENTAL** / VALIDACIÓ AJORNADA. Cap nova decisió fiscal.

## Problema que s'ha corregit en codi

La #742 ja restringia el formulari d'intranet a la proposta global, però un client intern que fes POST signat directament a `bank-receipt.php` encara podia ometre una factura de l'operació i provocar que el repartiment es calculés només sobre les inscripcions presents al POST. La firma HMAC acredita l'origen de la petició, però NO converteix la selecció de factures en una assignació fiscal autoritzada.

## Correcció aplicada en la continuació

- `ManualSharedGlobalInvoiceScopeRepository` descobreix des dels enllaços comercials SIF **totes** les factures i inscripcions originals d'una operació PACK/GRUP, independentment de la selecció enviada.
- El servei ordenat `registerInEnrollmentOrder` utilitza aquest abast per adquirir els locks de coordinació de totes les inscripcions (UC-021), en ordre numèric; després rellegeix la identitat de l'abast i falla si ha canviat.
- Es bloquegen les factures i les assignacions anteriors del **conjunt complet** de l'operació, amb la lectura de la cobertura neta per línia i els lots originals. Les dades incompletes, transformades o que no quadrin continuen sent motiu de conflicte (fail-closed).
- A continuació el planificador autoritzat treballa sobre les factures seleccionades, però el resultat es compara **per UUID_FACTURA, ID de línia fiscal, ID_INSC i cèntims exactes** amb el repartiment teòric de totes les línies pendents de l'operació. Si s'ha saltat una inscripció de factura omesa, o una factura seleccionada no hauria de rebre imports, es rebutja el cobrament abans d'escriure el CHARGE.
- El replay d'un rebut ja confirmat continua llegint la identitat i els lots originals; **no** refà la imputació d'un pagament històric. L'entrada excepcional `registerVerifiedShared` es manté separada i no es presenta com una variant automàtica de l'ordre habitual.
- No es canvia la identitat del pagador, el destinatari fiscal, el criteri d'emissió de factures ni s'introdueix un aprovador documental.

## Casos preparats per a futures regressions (NO EXECUTATS)

1. Dues factures de la mateixa operació, inscripcions 100 i 110, rebut parcial de 80 €: només pot rebre import la inscripció 100.
2. Segon rebut de 120 € després de 80 € inicials: assignacions de 20/100 segons els pendents originals.
3. Les factures amb inscripcions intercalades i línies antigues ja pagades no poden saltar una inscripció pendent d'una altra factura.
4. Client intern signat que omet la primera factura: resposta 409, sense CHARGE ni lot nou.
5. Doble sol·licitud concurrent, revisió de l'abast entre descobriment i locks, dades corruptes o canvis de relacions: fail-closed.
6. Replay de rebut original després de canvis, baixes, compensacions i devolucions: no redistribuir.
7. Factures fora de la mateixa operació, scope de més de 50 factures o 100 línies, origen no INSCRIPCIO o duplicats: rebutjar.

`sif/tests/Unit/ManualSharedGlobalInvoiceScopeTest.php` i el runner pur es deixen **PREPARATS, NO EXECUTATS**, d'acord amb la instrucció expressa de la responsable d'aparcar validacions.

## PENDENT REVISIÓ DOCUMENTAL

- [ ] UC-006: ordre global, límit de selecció de factures i missatges de conflicte.
- [ ] UC-015/016: concurrència PACK/GRUP entre cobrament per transferència i Redsys / factura d'empresa.
- [ ] Contractes API: diferenciar HMAC de validació de la selecció econòmica i de l'origen del pagador.
- [ ] Seqüències i activitats: descobriment complet → locks d'inscripció → verificació d'abast → locks fiscals → repartiment global → persistència atòmica.
- [ ] Dossier UC-006: justificar que la UI només previsualitza i no és una frontera d'autorització.
- [ ] Registre de decisions: conservar l'estat aprovat i referenciar aquesta continuació tècnica, sense convertir proves pendents en PASS.
- [ ] Release: migrations/flags/FTP/hosting, PHP/MySQL, E2E i sandbox ajornats. **No activar PRE/PROD ni publicar la intranet incompleta.**

**Separació d'estats:** ACORDAT funcionalment, CODIFICAT en aquesta PR, REVISIÓ DOCUMENTAL pendent, PROVAT/VERIFICAT/DESPLEGAT no. És una integració de codi inactiu, no una certificació de funcionament.

## Fusió de la correcció a main — 12/10/2026

PR [#754](https://github.com/orgmeriemprismacat-del/verifactu/pull/754) **FUSIONADA**. Merge commit `a8c0226844302188439a94353b926c57944966b8`. L'abast del guard es refereix a les **factures originals ja vinculades fiscalment** mitjançant `operation_line_invoice_link`; això **no** converteix en cobrables els imports comercials encara no facturats ni autoritza una emissió nova des d'aquest endpoint. Una cobertura parcialment facturada que requereixi factura addicional té un circuit fiscal separat.

**PENDENT REVISIÓ DOCUMENTAL:** reflectir explícitament la distinció entre línies comercials no materialitzades, factures emeses, factures seleccionades i inscripcions pendents; documentar la restricció conservadora sobre historials sense titularitat original consistent. El connector segueix inactiu i les proves/validacions PHP, MySQL, concurrència, E2E, FTP i desplegament segueixen **AJORNATS / NO EXECUTATS**. Cap PASS de comportament real s'infereix de la fusió.
