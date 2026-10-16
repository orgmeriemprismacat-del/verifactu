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

## Decisió posterior: descompte denegat → Alumne PrisMa

La regla de passar directament a tarifa ordinària després d'una denegació **queda SUPERADA PER** `DEC-UC020-FALLBACK-2026-10-16-01`: cal verificar automàticament Alumne PrisMa primer. La decisió i els límits d'implementació es detallen a [Regla fallback AP (16/10/2026)](2026-10-16-regla-fallback-ap.md). La correcció WEB és **candidata en PR, no consolidada a main ni desplegada**; no afecta per si sola P05/UC-116 ni les promocions 020c/d.
