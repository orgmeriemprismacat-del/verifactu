# UC-020 — Paquet candidat de revalidació

**Estat de la fitxa històrica: CANDIDAT EN REVISIÓ, NO VERIFICAT NI DESPLEGAT.** La implementació posterior UC-020c/d sí que està integrada a `main` segons el registre de la PR #1097. El codi integrat no implica verificació operativa.

Els documents històrics segueixen íntegres a `documentacio-pendent-validacio/`. Aquestes còpies candidates s'han reubicat sense alterar l'històric; els enllaços als documents no revisats apunten explícitament a la carpeta històrica.

- [Fitxa funcional candidata](uc-020.md)
- [Classes ACTUAL/FINAL](uc-020-classes-actual-final.md)
- [Seqüències ACTUAL/FINAL](uc-020-sequencies-actual-final.md)
- [Activitats per pàgina](uc-020-activitats-pagines-actual-final.md)
- [Traçabilitat](uc-020-auditoria-tracabilitat-2026-09-29.md)
- [Matriu de proves](uc-020-matriu-proves-ap-01-84.md)
- [Evidència CI 06/10 (sense execució de steps)](../../05-proves-i-evidencies/UC-020/uc-020-evidencia-ci-2026-10-06.md)

- [UC-020c/d · claim ACUM1, cupó substitutiu ACUM0, precedència TIPUS15 i snapshots WEB→PAY/SIF](2026-10-17-uc020cd-integracio-atomica-main-pr1097.md) — **CODI INTEGRAT A `main`** via PR #1097, merge `951ab95ad370c952e0da47983b0f9afeaa68876b` el 17/10/2026. [Contrast exacte amb original i codi-drive](2026-10-17-uc020c-contrast-original-acum-type15.md). La matrícula revalida imports i fonts; ACUM1 conserva dues reduccions i ACUM0 substitueix l'anterior amb una sola prova; els flags WEB/SIF segueixen OFF. **VERIFICACIÓ FINAL CONJUNTA PENDENT:** PHP/JS conjunt, MySQL dues sessions, HTTP/SMTP/Redsys, PAY/SIF, PDF/QR/AEAT, E2E DEV/PRE, DDL i grants. No desplegat ni habilitat.

- [UC-020b — descompte sensible, auditoria 16/10/2026](../UC-020b/README.md) — mitigació de lectura en PR #973 **draft**, P05 inactiu, confidencialitat de correus i permisos pendents.

## Gates de validació

- Executar tests PHP/JS i MySQL del commit final.
- Verificar l'idempotència per `requestId` amb payload igual i diferent.
- Resoldre la concurrència multioperador del P05 amb lock/CAS.
- Comprovar el resultat real de `VALID_DESC` quan es denega un descompte però es reconeix Alumne PrisMa, i absència de notificacions duplicades.
- Fer E2E/cutover autoritzat; el merge no equival a un desplegament.
