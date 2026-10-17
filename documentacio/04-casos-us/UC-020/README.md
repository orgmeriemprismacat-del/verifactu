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

- [UC-020c/d · claim ACUM1 + dos snapshots immutables WEB→PAY/SIF, PR #1097](2026-10-17-uc020cd-integracio-atomica-main-pr1097.md) — **CODI IMPLEMENTAT EN BRANCA / NO EN MAIN · DRAFT / NO-GO**. Fronts propietaris #1052/#978; DEC-UC020C-2026-10-17-02 acordada; 121 comprovacions estructurals V8 PASS (35+35+27+24) **+ 11 casos PASS de la funció JS real amb DOM sintètic**; parser JS complet PASS; 454 assertions PHP pures preparades i no executades; MySQL/HTTP/SMTP/Redsys/AEAT/E2E/flags/migracions pendents. ACUM0 amb temporal encara bloquejat.

## Gates de validació

- Executar tests PHP/JS i MySQL del commit final.
- Verificar l'idempotència per `requestId` amb payload igual i diferent.
- Resoldre la concurrència multioperador del P05 amb lock/CAS.
- Comprovar el resultat real de `VALID_DESC` quan es denega un descompte però es reconeix Alumne PrisMa, i absència de notificacions duplicades.
- Fer E2E/cutover autoritzat; el merge no equival a un desplegament.
