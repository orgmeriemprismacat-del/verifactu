# DEC-UC015-PACK-REFERENCIA-IDPAG-2026-11-16-02 · Referència bancària del PACK (HISTÒRICA)

> **DECISIÓ SUPERADA el 16/11/2026 per [DEC-UC015-PACK-REFERENCIA-IDPACK-2026-11-16-03](DEC-UC015-PACK-REFERENCIA-IDPACK-2026-11-16-03.md)**: el concepte vigent és **ID_PACK**, no IDPAG. El text següent es conserva com a històric, però no s'ha d'aplicar.

**Data:** 16/11/2026  
**Aprovació:** confirmació expressa de la responsable del projecte en revisar la captura PAY-DEV del pagament per transferència del PACK.  
**Estat:** SUPERADA per l'aclariment ID_PACK. Històricament superava parcialment: [DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01](DEC-UC015-PACK-TARGETA-CONCEPTE-2026-11-16-01.md), només en la referència bancària.  
**Abast:** UC-015, pàgina de pagaments PACK i correu de confirmació d'inscripció PACK; WEB i mirall privat PAY. No CURS, GRUP, REGAL, Redsys ni facturació SIF.

## Regla funcional

El concepte de la transferència o ingrés bancari del PACK és **`[IDPAG] + el número del teu NIF/NIE/Passaport`**. L'IDPAG és l'identificador real de `inscripcions.IDPAG`, únic i compartit pels cursos de la mateixa inscripció PACK. És el valor recuperat en obrir el token de `/pagaments/...` i reservat quan s'enregistra la inscripció.

Exemple sintètic de la instrucció mostrada: `10825 + el número del teu NIF/NIE/Passaport`. **No** s'ha d'imprimir el document personal complet automàticament: l'alumne l'ha d'indicar al concepte del seu banc.

En aquest context no s'han d'emprar `info_pack.CODI` (p. ex., `ACRENEUR0`), `info_pack.ID_PACK` ni `"P" + ID_PACK`. No inferir un IDPAG a partir del codi de catàleg ni recórrer-hi si manca l'IDPAG: fallar tancat per evitar referències bancàries falses.

## Origen verificat i alternativa descartada

El codi immutable `original/web/PagamentGrupAutomatic.php` utilitza `[CODI]` per al PACK i, en aquesta còpia històrica, obté el codi des de `ID_PACK`. La plantilla de correu original `original/web/templates/dades/pagaments/missatgeTextManeresPagar2.php` també contenia `[CODI]`. **Els arxius conservats no acrediten per si sols la referència IDPAG;** la nova regla deriva de la confirmació funcional expressa, no d'una suposició sobre el passat.

La correcció de targeta immediatament anterior havia passat la referència de `ID_PACK` a `info_pack.CODI`, fet que produïa `ACRENEUR0` a la pàgina. El correu del PACK encara injectava `"P" + ID_PACK`, una tercera referència diferent. Tots dos ja disposen de l'IDPAG: `PagamentGrupAutomatic::obtenirIdPag()` i `enviarInscripcioPack.php::$idPag`.

## Implementació i traçabilitat

- `web/app/PagamentGrupAutomatic.php` i `sif/private/checkout-release/PagamentGrupAutomatic.php`: PACK valida l'IDPAG de la inscripció i substitueix `[IDPAG]`. GRUP manté `[CODI]-[MES]`.
- `web/app/templates/dades/pagaments/textManeresPagarVersioWebTransferencia.php` i mirall privat PAY: el PACK mostra `[IDPAG]` + text del document, sense modificar els IBAN ni els beneficiaris.
- `web/public/ajax/enviarInscripcioPack.php` i `sif/private/checkout-release/ajax/enviarInscripcioPack.php`: el valor del marcador genèric `[CODI]` del correu PACK és el mateix `$idPag`; es conserva el marcador genèric per no alterar altres tipus de correu.
- `web/tests/uc015_pack_payment_ui_no_db.cjs`: proves estàtiques de concepte i coherència dels fitxers; manifest PAY amb tres SHA-256 actualitzats a `sif/private/checkout-release/release-manifest.json`.

**Estat de lliurament:** DOCUMENTAT i IMPLEMENTAT a la branca de correcció. S'han comprovat les transformacions i la paritat de contingut dels dos miralls; l'execució de tests de Node/PHP i les proves reals HTTP, MySQL8, FTP i SMTP continuen pendents. No s'ha autoritzat ni executat cap cobrament, canvi fiscal o desplegament a PRE/PROD.
