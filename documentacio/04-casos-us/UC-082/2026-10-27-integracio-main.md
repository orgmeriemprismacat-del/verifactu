# UC-082 — integració autoritzada a main

Autorització expressa de la responsable: «si esta completada, integra en el main».
DEC-UC082-INTEGRACIO-MAIN-2026-10-27-02. El lliurament local té 69 proves
MySQL/HTTP/CLI i 13 proves DOM/fetch simulades; l'evidència anterior queda com a
foto del codi anterior a la reconciliació. Es revalidarà la candidata contra main.

Base original `1597450897953a9b8f4252aebec943292a21376b`.
Primer main remot consultat `48cd7d634` (UC029/UC029a, UC088 i UC081 preservades).

PR antigues inspeccionades: #992 OPEN/DRAFT i #918 OPEN/DRAFT. No es fusionen
implícitament. Els items SIF_LEGACY/LEGACY_ENROLLMENT del lliurament local no
s'adopten com a plans LEGACY_IDENTITY ni resolen sentinelles econòmiques globals
d'aquelles PR. El comparador local es reanomena
`LegacyReconciliationComparisonService` per evitar substituir el contracte de
resolució reservat a #918. Qualsevol promoció futura del panell #992 requereix
reconciliar la mateixa ruta, no crear un segon panell canònic.

Les funcionalitats reals i límits són els del README d'aquesta UC: diagnòstic
versionat per inscripcions, resolució de causes verificables i reparació acotada de
resums amb UC047; altres accions fiscals/econòmiques conserven els seus productors.
No s'autoritza aquí cap deploy, flag, grant o migració de hosting.

## Reconciliació i verificació de la candidata

Main preservat: `48cd7d634a67a2279645f9f2f78b033a6ce5272c`. Merge local: `9805afbc0f9636ad2bf547508d3fbd4b635a727e`.
Conflictes de documentació resolts conservant totes dues entrades; manifest PAY
conservat íntegrament i ampliat amb vuit rutes UC082. El delta respecte main no
modifica productors UC029/029a/088 ni serveis UC081; del panell d'incidències
només s'afegeix l'enllaç a conciliació. El mètode de saldo individual consumit
es conserva sense canvis a main.

Revalidació executada després del merge i del canvi de nom del comparador:
**69 PASS MySQL/HTTP/CLI**, **13 PASS DOM/fetch simulats** i contracte de manifest
UC047 PASS. No hi ha regressions detectades en aquestes comprovacions focals.
No equival a suite global, CI remot o desplegament.

[Evidència de la candidata](../../05-proves-i-evidencies/UC-082/2026-10-27-integracio-main.md).
