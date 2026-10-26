# DEC-UC087-INTEGRACIO-MAIN-2026-10-26-04

**Data:** 26/10/2026. **Estat:** ACORDADA per la responsable, condicionada a la revisió del codi implementat.

## Autorització i abast

La responsable indica literalment: «revisa i integra-la amb el main si ja esta implementada». Es refereix a la PR #1307, després del lliurament dels sis lots de codi, les proves de fonts/models/JS i els pendents separats del dossier 39.

S’autoritza revisar i integrar a main l’abast implementat de la mateixa PR pel circuit ordinari de GitHub, amb SHA de candidata comprovat. **SUPERADA PER aquesta decisió només la restricció anterior de fusió a main** dels dossiers i registres UC087. No s’aproven noves identitats acadèmiques, polítiques fiscals, proves natives, migracions, hosting o activacions.

La condició s’avalua sobre la implementació de la PR, amb les limitacions que ja s’havien informat. Les dependències #1314/UC106, #1006/#856, UC130 i altres fronts no s’absorbeixen ni es declaren resoltes. La integració de codi és independent del tancament operatiu global d’UC087.

## Revisió de la candidata

- HEAD revisat: `5e41adb5014d585a86ebf5ac609446f600ad544d`; tall de runtime `0d2bd14f55ce41bb13cef3fee513f8c5d5fd2172`.
- Main reconsultat: `46da43261aa29de0360ac4d99bf7830c6a7c5e6a`, ja ancestre de la candidata; no conflictes.
- Evidències: 18 suites V8/fonts/models i81 fonts exactes encara coincidents; 31 fitxers dels sis lots amb hashes actuals. Revisió independent servidor: 40 tests Python de fonts/models PASS. No execució PHP, Node natiu, SQL o entorn.
- Revisions independents de servidor i navegador: GO per integració del codi revisat, sense bloqueig detectat. Inventari de dependències sense duplicats/col·lisions, declaracions de main preservades, original/ i codi-drive/ intactes.
- GitHub: cap review ni fil de review pendent en el tall consultat; PR oberta, draft i mergeable. Es passa a ready només després d’aquesta revisió.
- CI del HEAD revisat: 41 workflows amb conclusion=failure. Mostra de tres workflows UC087, cinc jobs: runner_id=0 i steps=[]. No s’atribueix execució de tests ni PASS a aquests resultats; causa no acreditada. La fusió es farà sense canviar proteccions, falsejar checks o fer bypass.

## Execució i límits

La candidata d’integració afegeix només aquesta autorització, revisió i evidències al codi ja revisat. Els 81 hashes de les suites es tornen a contrastar abans de publicar. Es comproven refs, estat de la PR i SHA esperat abans de fusionar amb mètode merge; el resultat i SHA efectiu es consulten a [PR #1307](https://github.com/orgmeriemprismacat-del/verifactu/pull/1307).

Alternatives descartades: push de runtime directe a main, absorbir branques propietàries, canviar checks/proteccions, presentar CI fallida com a prova funcional o confondre la fusió amb GO operatiu. Si GitHub rebutja la fusió, no s’eludeix el bloqueig.

**DOCUMENTAT / IMPLEMENTAT / PROVAT només fonts-models-JS.** Integració autoritzada i condicionada a la revisió anterior; l’estat efectiu és el de la PR. **NO VERIFICAT EN ENTORN / NO DESPLEGAT.** Migracions WEB/SIF preparades però no aplicades; proves natives i d’entorn ajornades; IDOtro OFF. Sense secrets, flags efectius, DDL, SMTP, Redsys/AEAT/PDF, FTP o desplegament.

Traçabilitat: [dossier 40](../../documentacio/04-casos-us/UC-087/40-revisio-i-integracio-main-2026-10-26.md), [dossier 39](../../documentacio/04-casos-us/UC-087/39-complecio-academica-i-revalidacio-2026-10-26.md), [registre canònic](registre-decisions.md), PR #1307 i evidències d’integració versionades.

## Reconciliació de main avançat durant la publicació

Main ha avançat a `df6aebefdbb94ec62f85b9a6c2bb49212a71b026`, incorporant PACK/UC015, UC020 i postcommit/UC047. Es reconcilien els nou paths compartits sense sobreescriure els helpers de diners, fingerprints o mail del propietari; es conserven els guards UC087. Les proves natives dels altres fronts no amplien l’autorització d’UC087.

La nova ruta DEV UC020b de matrícula pendent presenta una incompatibilitat documental: admet només el format legacy i no persisteix tipus/país. Abans de la fusió final s’adapta exclusivament aquest contracte acadèmic: noves altes tipades amb número/tipus/emissor atòmics, fingerprint i replay coherents, preflight abans de reserva i cap nova alta amb classificació absent. Les peticions antigues només poden recuperar un pending original demostrat, amb hash legacy inalterat; no es reclassifiquen files. Preus, categoria documental específica, efectes comercials, USUARI=0 de pending, gates DEV i absència de pagament/Moodle/correu romanen del propietari. No s’activa cap flag ni es fa DDL.

La frontera PDO nova del propietari converteix errors d’integritat en 503. S’hi adapten només les expectatives de la fixture UC112 preparada, comprovant que un reintent posterior amb la mateixa clau reutilitza l’operació original, sense debilitar el contracte runtime del propietari. Tota verificació nova continua limitada a fonts/models/V8; no PHP/Node natius o entorn.

El productor WEB i el verificador SIF del rebut pendent han de compartir el mateix fingerprint tipat i el mateix número/emissor persistits. El nou stager identifica un beneficiari acadèmic amb un rol configurat pel servidor; això no el converteix en pagador o receptor fiscal. S’hi permet el mateix límit acadèmic30 mitjançant una entrada explícita de repositori per a beneficiari acadèmic no fiscal, amb comprovació física abans d’operació nova i d’inserció de part absent. L’entrada ordinària del repositori conserva els seus límits previs; PAYER/BILLING_RECIPIENT no poden usar l’entrada acadèmica. No es creen ni reanomenen rols, ni s’amplia NIF/IDOtro fiscal. Aquesta precisió substitueix només la lectura literal «tots els rols diferents de PARTICIPANT≤20» quan el nou camí del propietari declara explícitament un beneficiari acadèmic.

Revisió definitiva després de la reconciliació: codi `9e094624ddeda676a4c8866a4cef13c3e86a64b4` sobre main `1cd9bfc12737c71e136ea03cd64bdfa88291f2b4`, amb 19 suites V8/fonts/models, 107 hashes estables i 51+13+19 tests Python de font/model. Revisions WEB/SIF sense bloqueig restant. S’autoritza la fusió ordinària de la candidata final amb SHA esperat; el resultat efectiu es verifica a #1307 i al main remot. Cap ampliació de permisos d’entorn o fiscalitat.
