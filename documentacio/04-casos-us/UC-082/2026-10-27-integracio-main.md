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
