> **ESTAT VIGENT 02/11/2026 — C27 revisat, substitueix el recompte històric de 31/10:** els nou SHA de la font propietària de #870 coincideixen **9/9** amb el contracte repinat a #1410 (blob `4cf2e5da18291307959927b0a4da6585db88b168`). A #1440 s'ha incorporat, byte-idèntic a #870, el publisher de lots amb validació de camps imbricats (`9ee246b45c9692d484b02efa7879f087195d0b6c`) i la seva suite de **44** casos definits (`d9795bc55a6d507f9b10fdfaa60ad1af5afa7f34`). El runner conjunt conserva **13/13 pins Git correctes** i ara exigeix `22+8+21+14+44+3+34 = 146` comprovacions. **30 acreditades en les dues suites originals inalterades; 116 pendents de reexecució sobre la composició actual**. Els registres anteriors de `139` i `37` són històrics, **no vigents**. [Dossier 49](https://github.com/orgmeriemprismacat-del/verifactu/blob/fix/uc011-audit-payload-boundaries-20261014/documentacio/04-casos-us/UC-011/49-c27-handoff-nested-privacy-pins-2026-11-02.md) · [evidència C27](../05-proves-i-evidencies/UC-011/2026-11-02-c27-nested-privacy-repin.json). **DRAFT / NO-GO**; no MySQL8 ni deploy.

> **ACTUALITZACIÓ 31/10 — verificació estàtica del runner conjunt:** les cinc suites pendents tenen **21, 14, 34, 37 i 3** casos definits, respectivament, segons el seu codi original. El runner `run-uc011-student-readmodel-owner-suite-c26-no-db.php` ja exigeix els recomptes exactes en comptes d'acceptar qualsevol `passed > 0`; el total esperat de les set suites és **139 proves** (22+8+21+14+37+3+34). **Aquests 109 casos restants NO s'han executat encara**; 30/30 oficials continuen acreditats. Cap recompte estàtic no és una execució de proves. Els 13 pins Git i el contracte C26 continuen vigents. **DRAFT / NO-GO**.

> **ACTUALITZACIÓ 30/10 — abast requalificat i dues suites propietàries executades:** #1440 manté **set runners originals del read-model**, no nou. S'han tret de la candidata `run-uc011-private-input-paths-no-db.php` (guard de paths del migrador fiscal absent al target) i `run-uc011-no-invented-payment-no-db.php` (repositori fiscal amb SHA diferent a #1432); es conserven al propietari #870. S'han executat amb els fitxers Git exactes les suites originals d'alumne **22/22 PASS** i de publicació privada atòmica, inclosa concurrència de vuit processos, **8/8 PASS**. Total **30/30 proves originals**, independents de les 27 proves smoke prèvies, amb cobertura parcialment repetida. Un nou runner `sif/tests/run-uc011-student-readmodel-owner-suite-c26-no-db.php` exigeix els SHA dels 13 fitxers crítics i orquestra totes les set suites, però **la seva execució completa encara és pendent**. Tot segueix DRAFT, sense MySQL, importació ni deploy. [Evidència actualitzada](../05-proves-i-evidencies/UC-011/2026-10-30-readmodel-c26-selective-27-php.json).

# UC-011 — Staging del runtime de consulta econòmica a C26

**Data:** 30/10/2026. **Estat:** DRAFT, byte-idèntic a la branca funcional #870, sense execució del consumidor, cap GO fiscal ni deploy.

## Àmbit selectiu

Aquesta branca, dependent de la integració de preflight #1432, incorpora **18 fitxers que faltaven** al candidat estructural: cinc fitxers PHP (runner CLI de reconstrucció i quatre classes de servei), dos SQL de diagnòstic SELECT-only, dues peces de governança/documentació funcional i set suites de proves originals sense BD. No copia en bloc el contingut de la PR #870 ni modifica les classes fiscals, la numeració, el ledger o el `MigrationRunner`.

L'exportador C26 `prepare_uc011_student_history_handoff.py` prepara els cinc CSV de les fonts aprovades; **no executa** aquest motor de consulta. L'execució real del motor encara ha de revalidar els hashes del manifest, identitats d'alumne, pagaments i assignacions, i publicar exclusivament lots privats d'informació, mai moviments fiscals.

### Dependència addicional descoberta

El contracte C26 enumera nou pins de font de #870, que continuen coincidint **9/9**, però **no és per si sol un inventari complet de dependències executables**. `HistoricalStudentPrivateBatchPairPublisher` crida `HistoricalStudentPrivateAtomicPublisher::publish()`, i aquesta classe **no apareix dins dels nou pins**. La promoció selectiva l'incorpora també, amb SHA Git original `e54f0f20f60943f54a7be8461fae0f904aefffa3`. L'autoload comú és idèntic al de #870; no es crea cap altre publicador.

### Fitxers de PHP

- `sif/scripts/rebuild-uc011-student-economic-history.php`, 26.352 bytes (SHA `062c3de00f2bd2ba1e5f7a490e490d5e8ed4f0e1`).
- `sif/src/Service/HistoricalStudentEconomicReconstructor.php` (`485925c91f23a1950329cb011671edbc3479b1f8`).
- `sif/src/Service/HistoricalStudentHistorySourcePreflight.php` (`9e4a0b9cd2cb136bdca6784432dc10acf4565112`).
- `sif/src/Service/HistoricalStudentPrivateBatchPairPublisher.php` (`d4e1fbff151e0eda90a9d065d894b173bf2a2e6d`).
- `sif/src/Service/HistoricalStudentPrivateAtomicPublisher.php` (`e54f0f20f60943f54a7be8461fae0f904aefffa3`).

S'han portat els dos SELECT de font GESTIO i SIF, la decisió `EXEC-UC011-HISTORIC-ECONOMIC-2026-10-29-01.md` i el dossier de reconstrucció `06-reconstruccio-historic-economic-alumne-2026-10-29.md`, **sense canviar-ne un sol byte**.

### Proves preparades i gates

Set runners owner byte-idèntics a #870: història econòmica bàsica, resum tècnic, lot complet offline, preflight d'IDs, atomic publisher, pair publisher, vinculació entre lots, camins privats i prohibició de pagaments inventats. **La seva existència a GitHub no prova que s'hagin executat al checkout integrat.** Requereix execució de cada runner i dels preflights de les fonts aprovades abans de promoció.

**Límits immutables:** `HISTORIC_WEB_FACTURES` no es converteix en `INSCRIPCIO` sense relació independent; `PAGAMENT`/textos legacy no són un cobrament bancari; un `CHARGE` no atribuïble no genera saldo autoritatiu; cap factura històrica nova, rectificativa o AEAT. La reconstrucció és un **read-model privat no autoritatiu** i no modifica `payment_transaction`, `payment_allocation`, `factura`, `fiscal_sequence`, `fiscal_chain_state` o `fiscal_queue`.

**Pendents:** integració amb el checkout complet i execució dels nou runners, validació de permisos del directori privat fora de DocumentRoot, snapshots actuals i simultanis, revisió documental i fiscal de 293 R, 81 A no-SL, 49 assignacions, cinc dates i les identitats pendents. **Cap importació, DDL/DML, FTP, AEAT o fusió a main.**
