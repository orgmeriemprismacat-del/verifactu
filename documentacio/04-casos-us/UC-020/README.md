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

## UC-020d · codi promocional (lot específic)

- [Auditoria UC-020d i diagnòstic de coherència de claims del 16/10/2026](2026-10-16-uc020d-preview-privat-consolidacio.md): SHA, recorregut, procedència, classificació read-only i 16 tests purs. **SUPERADA PER #957** la primera implementació del preview privat; cap delta PHP/JS competidor a #956. **PARCIAL / NO-GO**, sense merge ni activació.
