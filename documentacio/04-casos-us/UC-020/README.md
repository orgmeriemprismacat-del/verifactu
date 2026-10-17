# UC-020 — Paquet candidat de revalidació

**Estat: CANDIDAT EN REVISIÓ, NO VERIFICAT NI DESPLEGAT.** Reconciliació sobre `main@64636cd59e1d6ddbb827097110ff2b69f7fee361` de la PR #200. Les proves històriques citades dins les fitxes només acrediten els commits indicats, no els tests del HEAD actual.

Els documents històrics segueixen íntegres a `documentacio-pendent-validacio/`. Aquestes còpies candidates s'han reubicat sense alterar l'històric; els enllaços als documents no revisats apunten explícitament a la carpeta històrica.

- [Fitxa funcional candidata](uc-020.md)
- [Classes ACTUAL/FINAL](uc-020-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-020-sequencies-actual-final.md)
- [Activitats per pàgina](uc-020-activitats-pagines-actual-final.md)
- [Traçabilitat](uc-020-auditoria-tracabilitat-2026-09-29.md)
- [Matriu de proves](uc-020-matriu-proves-ap-01-84.md)
- [Evidència CI 06/10 (sense execució de steps)](../../05-proves-i-evidencies/UC-020/uc-020-evidencia-ci-2026-10-06.md)

## Gates de validació

- Executar tests PHP/JS i MySQL del commit final.
- Verificar l'idempotència per `requestId` amb payload igual i diferent.
- Resoldre la concurrència multioperador del P05 amb lock/CAS.
- Comprovar el resultat real de `VALID_DESC` quan es denega un descompte però es reconeix Alumne PrisMa, i absència de notificacions duplicades.
- Fer E2E/cutover autoritzat; el merge no equival a un desplegament.

## UC-020d · consolidació executable de codis promocionals

**ACTUALITZACIÓ QUE SUPERA PARCIALMENT LES FOTOGRAFIES INFERIORS (17/10/2026):** a la branca **#1052 DRAFT, no a main**, ara estan **cablejats** el preview ACUM=1, el preu sobre el net temporal, claim CAS/lock, les dues proves WEB en transacció UC107 i el lector/guard fiscal SIF independentment desactivat. El checksum no és signatura ni prova d'autorització. L'arbre GitHub del candidat verifica **1.702/1.702 fitxers del manifest**, després de recuperar 10 fonts canòniques de main; el gate nou inspecciona tot el paquet i exigeix mode estricte. En fonts/test exactes GitHub, **4.318/4.318 PASS PHP natiu pur** (16 personal preview + 4.255 propietats de quotes + 47 guard fiscal), **20/20 PASS V8** de packaging sintètic; les suites globals, MySQL/HTTP/Redsys/AEAT/SMTP i el checkout real continuen **NO EXECUTATS**. [Evidència CLI PHP amb blobs GitHub exactes (4.318 PASS)](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-cli-native-exact-php.md). [Dossier actual, proves executades, SHAs, decisions i NO-GO](2026-10-17-uc020d-auditoria-integracio-main-pr1052.md#re-auditoria-de-codi-i-packaging--17102026-tall-maine61fb18b). Aquests resultats no autoritzen merge ni desplegament, i els flags segueixen OFF. L'acord funcional està indexat additivament a `00-control/01-governanca/registre-decisions.md` de la branca, però abans del merge cal reconciliar el registre antic amb el main nou.

- [Forward-port al main del 17/10/2026: UNIQUE, MEETING, preu, curs, privadesa, paquet i límits de verificació](2026-10-17-uc020d-forwardport-main.md). **IMPLEMENTAT EN BRANCA; NO MERGED / NO DESPLEGAT.** Els dossiers del 16/10 de #967/#953/#956 es conserven com a evidències d'origen i queden **SUPERATS PARCIALMENT** pel forward-port respecte a la versió de `main`.

- [Frontera net zero (100%/preu fix zero), gate InnoDB pre-SMTP, decisions i proves acotades](2026-10-17-uc020d-zero-net-boundary.md). **41 PHP PASS acotats de guards, runner global actual 438 assertions NO EXECUTADES, MySQL/SMTP/PAY/SIF/entorn NO-GO; PR #1052 DRAFT.** Inclou 0 € i arrodoniment del descompte a zero cèntims, rebutjats abans d'IDPAG.
- [Evidència del forward-port actual i distinció entre PASS real, estàtica i proves ajornades](../../05-proves-i-evidencies/UC-020/2026-10-17-uc020d-forwardport-offline-evidence.md).

- [Preview de trobades amb rellotge Madrid compartit, error SQL sense llista parcial i no-store](../UC-117/02-previsualitzacio-trobades-2026-10-16.md): **12 PHP PASS** de temps, **101 PHP PASS** de l'endpoint en CLI amb BD simulada (13 escenaris, neteja i includes postvalidació), **23 Node PASS estructurals**; sintaxi de fonts acotades PASS. Implementació a #1052; SQL MySQL real, HTTP/hosting, pagaments i proves d'entorn **NO EXECUTATS**. Els recomptes antics del runner queden **SUPERATS PARCIALMENT** només quant a casos preparats, no a proves executades.

- [Validació de la representació MEETING i esquema del snapshot abans d'IDPAG/SMTP](2026-10-17-uc020d-mail-schema-readiness-pre-idpag.md): **30/30 + 29/29 PASS PHP acotats** sobre mètodes del guard reproduïts aïlladament, amb tests de blob Git idèntic. **SUPERADA PARCIALMENT PER aquest increment** la xifra de 379 asserts preparats: el runner en preveu ara **438, NO EXECUTATS conjuntament**. Tres proves MySQL d'edició/curs no canònic preparades, **NO EXECUTADES**. No són verificació d'entorn ni autoritzen merge, flags o desplegament.

- [Preflight de només lectura del model de snapshot WEB](../../../web/database/preflight/2026_10_17_uc020d_snapshot_schema_readonly.sql): **10/10 PASS Node estructurals** del contracte `uc020d_snapshot_schema_readonly_contract_test.cjs`, SQL **NO EXECUTAT** sobre BD. Inspecciona motors, deu columnes, índexs PK i `CHECK`; no aplica DDL ni flags. Aquestes 10 comprovacions no se sumen al runner PHP de 438 preparades.

- [Auditoria creuada de main, codi-drive/original i branca #1052; frontera WEB→SIF, ACUM i proves acotades](2026-10-17-uc020d-auditoria-integracio-main-pr1052.md): **17/17 PASS estructurals V8 amb fonts GitHub exactes i dependències simulades** a `uc020d_web_sif_fiscal_boundary_contract_test.cjs`, en workflow #1052. **SUPERADA PER LA RE-AUDITORIA SUPERIOR:** ACUM1 té claim i dos snapshots connectats en #1052, però només és codi candidat, amb flags OFF i sense proves de BD ni facturació real. Tot l'entorn (MySQL, checkout real, SMTP, Redsys, fiscal/PDF/AEAT) segueix **NO EXECUTAT**.

- [ACUM=1 en un codi únic sense cap descompte previ, sense activar stacking](2026-10-17-uc020d-auditoria-integracio-main-pr1052.md#addenda-de-codi-17102026--acum1-sense-cap-altre-descompte-implementat-en-branca): **IMPLEMENTAT EN BRANCA #1052**, claim sota `FOR UPDATE` amb `ACUM` congelat i `UPDATE USED=1 ... ACUM=?`; **16/16 PASS PHP pur aïllat**, **27+18 PASS V8 estàtic**, proves MySQL preparades i no executades; runner global ara **454 asserts previstos, NO EXECUTAT ÍNTEGRAMENT**. **SUPERADA PARCIALMENT PER LA RE-AUDITORIA SUPERIOR:** ACUM1+temporal ja té implementació de codi en branca #1052, però és **NO-GO operatiu** i encara requereix MySQL, Redsys, AEAT i integració coordinada.
