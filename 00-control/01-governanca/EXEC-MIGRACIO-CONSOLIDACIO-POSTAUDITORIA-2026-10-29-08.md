# EXEC-MIGRACIO-CONSOLIDACIO-POSTAUDITORIA-2026-10-29-08

**Estat:** ACORDADA per instrucció expressa de la responsable el29/10/2026.
**Font:** «comença doncs», després de l'auditoria sol·licitada del xat i del pla
corregit. Autoritza reprendre la consolidació, sense ampliar l'autorització a
SQL a BD reals, activacions, desplegaments o merges.

## Regla

La migració ha de partir dels instruments existents i d'una matriu operativa
única per fase, propietari, BD, entrada, sortida i gate. Els SQL autònoms SIF
no són una via d'aplicació: deixar el ledger intacte no els fa compatibles amb
els guards i pendents canònics. Es conserven com a antecedent sense executar-los,
eliminar-los ni adoptar-los silenciosament. El runner general no es força per
resoldre una fase només estructural que no admet DML/seeds/DROP.

Reutilitzar el pla SIF existent i els inspectors canònics en una composició de
lectura, vinculada a SHA, esquema i UUID de servidor. No nou parser alternatiu,
ledger, marca d'aplicat parcial o bypass dels guards. L'aplicació SIF continua
bloquejada fins resoldre la coordinació dels efectes de cada fitxer.

Consolidar INTRA en una única via de generació RBAC sobre export del destí
actual: els deltes base no deriven ni emeten una segona família de grants.
Preservar els autoritzadors runtime i la revisió semàntica dels permisos.

Vincular els paquets UC011 al checkout/ref i als SHA de la implementació
propietària revisada. El codi de R/data de pagament de #870 no es torna a
implementar aquí ni es declara absent globalment per mirar una base antiga.
Un contracte desconegut continua en revisió i no autoritza importació.

Completar el prerequisit IDPAG de l'acord07. La finalització WEB reutilitza el
verify de lots i el reconciliador monòton, amb comprovació fresca i completa
dels lots WEB, identitat de servidor/esquema i procedència del paquet. Aquest
verify només cobreix files del paquet: no acredita tota la història, les files
ALREADY_PRESENT omeses ni un cutover. No habilitar assignadors o circuits fiscals.

## Abast i alternatives

Alternatives descartades: més executors independents que substitueixin els
propietaris, inicialitzar IDPAG abans de dades, registrar DDL parcial com a
migració canònica completa, o presentar un manifest declaratiu com a procés
executat. Es mantenen exclusions, divergències en revisió i fonts privades.

**SUPERADA PARCIALMENT** la recomanació dels lliuraments05/06 com a procediment
principal. La consolidació substitueix el seu ús operatiu, no esborra l'històric
ni canvia les regles funcionals/fiscals. UC011/#870, UC090 i permisos conserven
propietaris i gates existents. Tota aplicació futura exigeix revisió pròpia.

Traça: #1410, procediment consolidat i evidències locals. DOCUMENTAT/IMPLEMENTAT/
PROVAT són estats separats; mai equivalen a migració real o paquet global complet.
