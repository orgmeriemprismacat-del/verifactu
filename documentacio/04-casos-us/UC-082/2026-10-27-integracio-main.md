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

## PR i actualització concurrent de main

PR [#1356](https://github.com/orgmeriemprismacat-del/verifactu/pull/1356).
S'incorpora també main `f9526d83805da15e8ec161756941cf388c9d1946` (#1355,
metadades acadèmiques UC087/UC130), amb merge local
`1cf2ecf99607468ab5dc355a7b45cbce6727fac8`. Aquest segon merge no canvia cap
font, test ni dependència consumida pels runners UC082 ja provats; preserva
els nous consumidors acadèmics sense alterar-los.

CI inspeccionada al commit `55758b0911983724a367a56a17e71a446e64e7c5`:
workflow UC082 run `40431189358`, job `121948990648`, conclusió failure,
`steps=null` i `logs_url=null`; també UC052 run `40431189383` amb jobs failure
sense passos. No hi ha evidència remota d'execució de proves ni un PASS CI
atribuïble al codi. Les 69+13 comprovacions són locals. La fusió sol·licitada
s'intenta pel mecanisme ordinari de GitHub, respectant els controls de branca,
sense --admin, force-push ni substitució directa de main.

L'autorització correspon al codi d'aquest fil; cap desplegament ni activació
operativa. L'estat i SHA efectiu de fusió es comproven a la PR i a origin/main.
