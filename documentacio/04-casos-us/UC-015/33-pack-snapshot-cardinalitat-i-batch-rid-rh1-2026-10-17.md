# UC-015 — Cardinalitat del snapshot comercial i procedència RID/RH1 del PACK

**Data:** 17/10/2026. **Repositori:** `orgmeriemprismacat-del/verifactu`. **Main d'origen:** `e61fb18b00840cf59219fb6d20077e73304e186c`. **Branca propietària:** [PR #1006](https://github.com/orgmeriemprismacat-del/verifactu/pull/1006), DRAFT/NO MERGE. **Decisions conservades:** DEC-FRAC-2026-10-11-01..06, DEC-INT-PACK-GRUP-2026-10-12-01, contracte acadèmic UC-107 i IDPAG persistent; no es crea cap criteri fiscal nou.

## Fonts contrastades i defectes

L'emissor acadèmic **integrat a main** `web/ajax/enviarInscripcioPack.php@2a9199efa57bdeca8ddc9ebe7b03cbd95f59d3e5` grava per cada curs PACK, després de reservar REQUEST_ID/IDPAG, una única seqüència `PACK|%s PACK_ORDINAL|%d PACK_BASE|%.2f PACK_DISCOUNT|%.2f PACK_DISCOUNT_PCT|%.2f PACK_TOTAL|%.2f RID|%s RH1|%s`. `RID` és un UUIDv4 normalitzat i `RH1` és el SHA-256 del mateix formulari; les matrícules d'una sola compra comparteixen ambdós valors. El producer grava `ID_PACK` com a **text original `%s`**, que pot contenir zeros inicials acceptats pels SELECT numèrics. `PACK_ORDINAL` és canònic, perquè es genera amb `%d`.

Abans del patch, el lector `PackPaymentGate::metadata()` feia `$result[$key] = $value` sense cardinalitat. Una mateixa matrícula amb `PACK_TOTAL|50.00 PACK_TOTAL|50.01`, o dos `PACK|...`, silenciava la primera declaració comercial. A més, `PackPaymentGate::authorizeRows()` no comprovava que tots els cursos d'un mateix IDPAG pertanyessin a **un sol RID/RH1** si aquesta evidència ja figurava a `OBSERVACIONS`. Tot plegat podia barrejar files procedents de peticions diferents abans de congelar el snapshot PAY–SIF. Són defectes de codi i escenaris sintètics, no incidències provades amb dades reals.

## Implementació selectiva només al mòdul PACK (#1006)

`web/inc/PackPaymentGate.php@214f58982fca5449396c88231c2847fec802bb42`:

1. `metadata()` rebutja **qualsevol segona ocurrència**, encara que el valor coincideixi, dels sis camps `PACK, PACK_ORDINAL, PACK_BASE, PACK_DISCOUNT, PACK_DISCOUNT_PCT, PACK_TOTAL` i també `RID, RH1`. L'error és `PACK_SNAPSHOT_NOT_READY`; no hi ha `UPDATE`, regeneració ni rebuig d'altres metadades comercials alienes al PACK.
2. `positiveInt()` prohibeix signe, exponent, zero o valor fora de `PHP_INT_MAX`. **Compatibilitat imprescindible amb el productor existent**: `PACK|00021` és numèricament pack 21, mentre `PACK_ORDINAL|02` no és un ordinal canònic. No es retoca `enviarInscripcioPack.php` ni la història acadèmica.
3. El SELECT a `info_pack` vincula `ID_PACK` com a enter `bind_param('i')`, no `double`.
4. `authorizeRows()` comprova, dins un mateix conjunt de membres del PACK, que `RID` i `RH1` siguin **ambdós presents a totes les matrícules o tots absents**. Si hi són, exigeix UUIDv4, SHA-256 hex vàlid i igualtat per a cada fila; discrepància, truncament o duplicitat passa a revisió. **Els snapshots històrics sense RID/RH1 continuen sent llegibles** després dels altres controls de matrícula, imports i pagador. No s'inventa l'evidència antiga, no es barreja pagador amb receptor i no s'activa multireceptor F-01.

Regressions noves afegides al test canònic `web/tests/uc015_pack_fraction_checkout_test.php@f6a9f526d485af707ebfa96ce716176f0865dff4`: duplicacions de cada camp i de RID/RH1, diferències d'UUID/hash entre membres, absències parcials, formes malformatades, overflow i cas positiu `PACK|00021`. També `web/tests/uc015_pack_canonical_seam_static_test.cjs@f742363a3dc13a70cb1d1dcaea45057a6ad20aa1` preserva el contracte del productor i els guards estructurals. El workflow de #1006 ja invoca el runner de fraccions, sense afirmar execució remota.

## Evidència d'execució i límits

**PASS REAL sobre codi PHP extret, no sobre la classe completa instal·lada:** PHP 8.4.24 `php -n`, 29/29 casos de `metadata()` i `positiveInt()` extrets de la branca; 17/17 casos de la condició `RID/RH1` extreta i concatenada amb el parser de la mateixa versió. `php -n -l` d'ambdós fitxers temporals PASS. Comparació FNV de bytes del fragment de mètodes: `0xcb553a36` (incloent el separador final) tant a la font GitHub com al fragment executat. Les proves només empren arrays sintètics i no tenen connexió MySQL ni cap crida de xarxa. **Control vermell històric:** el parser anterior, que sobrescrivia claus duplicades, acceptava `PACK_TOTAL|50.00 PACK_TOTAL|50.01` amb valor final 50.01.

**PASS ESTÀTIC DIRECTE SOBRE BLOBS:** 24/24 comprovacions de format del productor, cardinalitat, RID/RH1, conservació de `PACK|00021`, integer SQL, tests i workflow.

**PUBLICAT PERÒ NO EXECUTAT EN AQUESTA REPRESA:** el runner complet `php web/tests/uc015_pack_fraction_checkout_test.php`, els altres runners PHP del checkout, `node web/tests/uc015_pack_canonical_seam_static_test.cjs` des d'un checkout complet, MySQL8 amb dues connexions, Redsys sandbox, callback i worker, navegador, SMTP/outbox, PDF/QR/AEAT, builder i PRE/PROD. GitHub Actions continua fallant abans de passos. No elevar els fragments a proves integrades.

## Junta amb #1099, #1051, #976 i #856

La [candidata d'integració #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) **ja declara en BRANCA** les quatre rutes SIF PACK del manifest (`pay-domain-deployment.json@f4f5d6923b502899bbed2c0272a271ea3fd6dbf0`), però porta blobs anteriors del gate i del validador de retorn de #1006. No és `main` ni un GO. [Handoff de paritat amb SHA a #1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099#issuecomment-6235849765). El preflight de la pàgina comuna PAY correspon al seu integrador/propietari #1051: no se substitueix tota la pàgina. La política fiscal multireceptor continua reservada a #856, **PENDENT VALIDACIÓ FISCAL** i executor N F1/1 CHARGE.

**Estat:** IMPLEMENTAT EN PR #1006, REVISAT ESTÀTICAMENT I TESTAT PER FRAGMENTS, **NO INTEGRAT a main**, **NO-GO UC-015** fins la reconciliació i proves de runtime. Sense merge, deploy, FTP, DDL, migracions, secrets, pagaments reals ni flags.
