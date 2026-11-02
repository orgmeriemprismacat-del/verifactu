# UC-011 · Dossier 49 — C27: pins del read-model, privacitat imbricada i execució pendent

**2 de novembre de 2026.** Propietat: #870 (funcional i evidències), #1410 (migracions/contracte de transport), #1432 (preflight fiscal), #1440 (read-model privat). **Estat DRAFT — NO-GO per al desplegament i la migració fiscal.**

## Incidència confirmada en conciliar C26

La prova de procedència de C26 fixava el publisher privat `HistoricalStudentPrivateBatchPairPublisher` al Git blob `d4e1fbff151e0eda90a9d065d894b173bf2a2e6d`, però la branca propietària #870 ja havia incorporat una revisió més forta de l'esquema de projeccions imbricades. El seu blob actual és `9ee246b45c9692d484b02efa7879f087195d0b6c`, amb SHA-256 `983b006b2fedca37321320e69c3537bf642a634db210f322f03de5a00c74a7ad`.

La revisió comprova els camps autoritzats dins `enrollments`, `totals`, `events`, `reference` i `issues`, i rebutja DNI, NIF, correus, noms i altres camps inesperats, encara que un emissor hagi recalculat els hashes del JSONL i del manifest. El propietari #870 també incorpora **sis regressions negatives de camps imbricats i una positiva**, amb test `run-uc011-private-batch-pair-no-db.php` blob `d9795bc55a6d507f9b10fdfaa60ad1af5afa7f34`, **44 casos definits**. Aquestes set regressions noves **no han estat executades en aquesta composició**.

## Canvis de codi i pins efectivament aplicats

Sense crear cap segon publisher ni reescriure el reconstructor, s'ha transportat **byte per byte** el publisher i la seva suite de #870 a la candidata #1440. A #1410 s'ha repinat el contracte `scripts/migration/4bd-2026-10-29/uc011_student_history_handoff_contract.json` (blob nou `4cf2e5da18291307959927b0a4da6585db88b168`) perquè el camp `owner_ref` identifiqui l'snapshot revisat `afcda2321e1a1b2d790e2f6aedf0957366f70140`, i el publisher tingui el nou blob/SHA-256 verificats. **Els altres vuit pins de font no han canviat**.

La composició de la branca Git és real, amb commits merge de dos pares i comprovació de HEAD:
- #1410 estructural → #1432: `61147a4fcdc4dbc6efc907158bd25e9ac845001a`.
- #1432 → #1440 read-model: `1391336411435362ae44b4e10122a3b474597e07`.

La validació posterior de la font dona **9/9 SHA de contracte coincidents amb #870 i amb #1440**. El runner agregat `sif/tests/run-uc011-student-readmodel-owner-suite-c26-no-db.php` continua amb el blob `6cfeb8f79cd8d6754740b1f4ba00af975ae63878`: ara els seus **13 pins interns coincideixen 13/13** amb #1440 i espera exactament els casos `22 + 8 + 21 + 14 + 44 + 3 + 34 = 146`. No confondre integritat de codi amb execució PHP.

## Proves acreditades i proves que encara falten

**Execució prèvia en codi no modificat:** el test d'identitats `22/22 PASS` i el publicador atòmic `8/8 PASS` (amb vuit processos simultanis) conserven exactament els seus blobs; **30/30 PASS** verificables amb el rebut del 30 d'octubre.

Les evidències històriques ja versionades a #870 mostren `21/21` del reconstructor, `34/34` del runner de lots, `37/37` del publisher anterior i `3/3` de vinculació entre lots. Però **aquests resultats corresponen a una dependència del publisher anterior** i **no acrediten la composició C27 actual**. El runner tècnic de `14` casos tampoc té execució completa acreditada en aquest stack.

**Gate actual:** 146 casos definits; 30 executats en les dues suites originals inalterades; **116 pendents d'execució integrada**. Cal executar el runner agregat contra un checkout privat real de #1440 amb PHP CLI, sense secrets de producció:

```sh
php sif/tests/run-uc011-student-readmodel-owner-suite-c26-no-db.php
```

Els 13 pins i els 146 recomptes són un preflight del test; el seu èxit futur només serà una prova de codi sintètic. La revisió fiscal/bancària i el MySQL 8 segueixen separats.

[Rebut JSON sanititzat del contracte i les versions](https://github.com/orgmeriemprismacat-del/verifactu/blob/integration/uc011-student-readmodel-c26-20261030/documentacio/05-proves-i-evidencies/UC-011/2026-11-02-c27-nested-privacy-repin.json).

## Bloquejos de sortida

No hi ha prova física de DDL, claims i replay/postflight en MySQL 8 descartable; tampoc hi ha verificació del destí fiscal real, custòdia documental dels originals, ni conciliació individual de 293 R, 81 A no-SL, 49 moviments sense atribució externa i cinc dates discrepants. Les 81 identitats d'inscripció no qualificades són un grup diferent de les 81 factures A no-SL. Les 121 A-SL continuen excloses; els 17 àlies no s'han de duplicar.

**Cap dada personal publicada, cap DDL/DML sobre bases reals, cap factura/CHARGE, hash fiscal, ledger, AEAT, FTP, desplegament o merge a main.**
