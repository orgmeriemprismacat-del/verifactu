# DEC-FISCAL-PROVINCIA-COMUNA-2026-12-30-01 · Autocompletat comú de la província fiscal

**Data:** 30/12/2026. **Autorització funcional:** petició explícita de Meriem per a tots els circuits de facturació, en mode transitori, integració a main, sense activar cap flag.

## Decisió

- Una província desada o declarada expressament preval; només es proposa un valor a partir del codi postal fiscal de cinc xifres amb prefix 01–52 i país ES (o el contracte de destinatari original UC023, que ja és exclusivament ES). No s'assumeix Espanya per a destinataris estrangers ni es barreja el domicili de l'alumne amb el del responsable fiscal.
- El catàleg és el que ja utilitzava el checkout PAY (etiquetes en català), compartit en `FiscalProvinceProposal.php` i `prisma-fiscal-province.js`, amb miralls exactes per al desplegament separat INTRANET, WEB i PAY. Proposta editable, no prova d'adreça.
- En canviar el CP o país només es modifica una província suggerida automàticament. En canviar de destinatari es reinicia la proposta. No es modifica el titular de factures existents, cap snapshot confirmat, cap consentiment, cap hash, cap cua fiscal ni dades desades. L'operador/comprador revisa les dades en el mateix circuit d'aprovació existent; no es relaxa cap validació ni s'emet automàticament.
- FAC-036: factures independents, inscripcions, històric, PACK/GRUP, TPV i rectificació que introdueix un nou receptor. FAC-037/UC004: proposta de receptor d'entitat i formulari de factura abans de pagar. WEB/PAY: confirmació CURS, REGAL, PACK, GRUP i receptor específic (UC088). UC013/USOC: formularis de finançament i canvi de curs; UC074: formulari d'un receptor corregit en el circuit autoritzat. Els circuits antics o preparatoris hard-503 i els modes no alliberats no s'alliberen.
- No DDL, canvi de configuració d'entorn ni activació de flags. L'allowlist del JS i el manifest del checkout privat PAY només incorporen els nous recursos.

## Compatibilitat i verificació

Extensió de DEC-UC014-POSTAL-PROVINCE-AUTOFILL-2026-11-09-01 a més circuits. Es preserven UC069 (província validada), UC128 (confirmació expressa, no domicili acreditat) i el SIF com a única autoritat d'emissió.

Proves locals: Node del catàleg complet (52 prefixos i miralls), CP incorrecte, domicili estranger, modificació manual, canvi de destinatari; UC014 autocompletat al shell; UC088 shell i plantilla 34/34. PHP WASM: proposta i UC004 fiscal prefill (7 casos); sintaxi PHP/JS dels fitxers afectats. La prova general existent de release privada no passa per una divergència **prèvia** en `mostrarPagamentGrupAutomatic.min.js` (WEB incorpora un panell d'accés històric que no té el mirall PAY). No es modifica aquest recurs aliè. Els fitxers modificats es comproven per SHA256 i paritat WEB/PAY.

**Desplegament:** pendent de pujada FTP dels fitxers a DEV i verificació autenticada dels passos reals de previsualització/emissió. No es declara E2E, GO de producció ni desbloqueig de gates.

## Reprova autenticada DEV (30/12/2026)

[Resultats funcionals i correccions de desplegament](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-provincia-fiscal-dev.md): PASS proposta independent, CURS, PACK, GRUP, UC004, finançament USOC i conservació manual en rectificació; CURS/PACK previsualització SIF PASS. GRUP proposta correcta però revisió SIF bloquejada (log pendent); WEB 503, PAY recurs 404 i UC074 503 no permeten acreditar tots els circuits. S'ha resolt al codi la divergència de miralls GRUP registrada més amunt i reforçat el contracte de rutes/FTP/manifest i regressió de canvi de modalitat de cobrament. Suite de release 13 scripts PASS offline. Desplegament d'aquestes correccions pendent, no E2E complet, cap flag ni DDL.

## Regresió de canvi de destinatari i validació (30/12/2026)

[Revisió de main i proves](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-provincia-fiscal-regressio-pagador.md): mateix contracte aplicat al gestor del pagador contextual (AL-021/025); canvi-only manual i requeriment natiu ES als checkout, invalidació de previews d'adreça anterior a FAC-036, recursos versionats i paritat WEB/PAY mantenida. Manté la decisió original, sense gates, ACL, DDL, dades persistides ni emissió. Proves de codi PASS; prova DOM ampliada però navegador local no disponible; deploy/HTTP DEV d'aquesta iteració pendents i bloquejos previs no requalificats.

## Reprova DEV de facturació i GRUP (30/12/2026)

[Reprova i correcció del lector GRUP](../../documentacio/05-proves-i-evidencies/INTRANET/2026-12-30-facturacio-dev-grup-snapshot.md): filtres i PACK amb previsualització SIF PASS, GRUP província/total PASS però HTTP 503, WEB CURS/PACK formularis i preus PASS, PAY navegació directa al recurs bloquejada pel navegador. Correcció tècnica: reutilitzar snapshot WEB RR READ ONLY d'UC004 al lector original GRUP DEV, sense noves autoritzacions; regressió PDO 53/53 PASS, hosting postcanvi NV. Cap flag, DDL, canvi de dades o emissió.
