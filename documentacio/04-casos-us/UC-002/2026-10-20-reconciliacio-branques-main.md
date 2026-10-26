# UC-002 — Reconciliació de branques amb main (20/10/2026)

**Base comuna comprovada:** `main@2e896a69ed75921cf65d157b1264f8590341eec5`. **Abast:** només UC-002, fraccions UC-023 i l'asset del modal de Consulta alumne #1130 com a dependència del recorregut. No s'ha fusionat cap PR a main, ni executat DDL, flags, FTP, desplegament, enviaments o moviments econòmics.

## Resultat verificable després del rebase

| PR | HEAD anterior arxivat | HEAD actual | Diff respecte de main | Acció |
| --- | --- | --- | --- | --- |
| [#903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903) | `41234523f95b6f5006b3a6f4c5ecde37f45bd493` | `f4e1a52e9330534ea97904c230990cb02d48288f` | 1 ahead / 0 behind / 108 paths | 106 paths preservats, 2 adaptats + nota |
| [#929](https://github.com/orgmeriemprismacat-del/verifactu/pull/929) | `bfc5bf6ab98034e59586f0512864ee4590bc477e` | `1998017ffaff32f6cc0b2a4af74ed2fac29bb945` | 1 ahead / 0 behind / 43 paths | blobs preservats + nota |
| [#1167](https://github.com/orgmeriemprismacat-del/verifactu/pull/1167) | `704bfbcb956ccf44667ba3f348bfd5550ef62326` | `8c9d796902847a46f5f500d3494e7b62d26f8416` | 1 ahead / 0 behind / 22 paths | blobs preservats + nota |
| [#1016](https://github.com/orgmeriemprismacat-del/verifactu/pull/1016) | `6cb7e9f65124cdbda8b50a52d4306bc3c5117430` | `c528def8ba212a1293f85cbc3a85fa48242bbdf4` | 1 ahead / 0 behind / 3 paths | blobs preservats + nota |
| [#1130](https://github.com/orgmeriemprismacat-del/verifactu/pull/1130) | `ac3a29fb98f00e9e8f40bcce2f8537093068c76d` | `79c195e73bb5dd852f5c3429751bba34c4b0efcf` | 1 ahead / 0 behind / 5 paths | blobs preservats + nota de dependència |
| [#1180](https://github.com/orgmeriemprismacat-del/verifactu/pull/1180) | — | `18d3f21692a6db86b65eeb4e4e6b666d455b3863` | 18 ahead / 0 behind / 5 paths | no requeria rebase, intacta |
| [#1185](https://github.com/orgmeriemprismacat-del/verifactu/pull/1185) | — | `403161f4e1ef2f4cc91de353484ea7e1085a282b` abans d'aquest document | 3 ahead / 0 behind / 3 paths abans d'aquest document | no requeria rebase; document de coordinació en aquesta PR |

Arxius pre-rebase (no han estat esborrats): `archive/uc002-903-before-main-reconciliation-20261020`, `archive/uc023-929-before-main-reconciliation-20261020`, `archive/uc002-1167-before-main-reconciliation-20261020`, `archive/uc002-1016-before-main-reconciliation-20261020`, `archive/intranet-1130-before-main-reconciliation-20261020`.

## Conflictes reals resolts dins #903

Els arbres del merge-base original, main i #903 indicaven **només dos paths amb canvis concurrents** dins els 108 paths de #903:

1. `intranet/SifInternalApiClient.php`: main blob `ed92a0633ad830fff6e283f58249b820a2114897`; branca antiga `31150956ba6f771b811486bd7a64fd8a10cfdbe9`. Resultat adaptat `9ace18e6ff87cd82815d72a69812cc9c2c07325c`: conserva el client de main complet amb els contractes UC-004/UC-069 i insereix únicament `queueManualReceiptNotice()` del candidat, sense duplicar la funció ni recuperar transports antics.
2. `sif/scripts/README.md`: main blob `89b51d5dac317e29dfb915279fdf05c25f94245f`, branca antiga `e1810bbb0147cb2509dc8c0a7e4feb71d1bf3f1d`; nou blob `d2fce6eb62f49beee278c6926be51539dfa33af7`: conserva la precisió dels 38 casos, el runbook UC-052 i afegeix la recuperació UC-023 de la branca.

**SUPERADA PARCIALMENT:** la divergència de files i línies entre les branques i main. **No superada:** integració real entre branques, validació del contracte de les API, de l'atribució/ledger i de la recuperació postcommit.

## Proves i evidència limitada

- **PASS GitHub:** comprovació posterior de `compare_commits main...HEAD`: cinc branques rebasades `ahead=1`, `behind=0`; #1180 i #1185 ja eren descendents de main. PRs continuen OPEN/DRAFT, cap merge.
- **PASS PHP CLI local (referent a #1185):** les proves del modal en fixtures aïllades i els blobs del seu inspector, 15/15 PASS; lints del mateix lot PASS. No és la suite de tots els fronts.
- **NO EXECUTAT després del rebase:** lint natiu dels PHP adaptats #903, suites #903/#929/#1167/#1016/#1130 en un checkout complet, concurrència MySQL 8, sessió/CSRF, HMAC real, HTTP/DOM, SMTP, Redsys, fiscal, AEAT o PRE/PROD.
- **CI GitHub del nou SHA:** els workflows consultats per #903/#929/#1167/#1016/#1130 tornen `conclusion=failure`; les consultes de jobs no exposaven passos ni logs llegibles. **FAIL de workflow observat, causa no atribuïble a una prova concreta.** No declarar PASS ni concloure regressió funcional a partir d'aquest senyal buit.

## Límits de la consolidació i properes verificacions

- **#903 + #929:** compartir ruta/transport, clau idempotent immutable, deduplicació de rebuts, fracció fiscalment coberta, lots i projecció WEB postcommit. La rebase separada **no integra #929 dins #903**.
- **#1130 + #1167:** JS original encara té handlers GET; #1167 afegeix captura defensiva però els dos canvis no estan combinats ni verificats en navegador. Les rutes antigues a main són 410; quatre punts del workspace #903 continuen 503.
- **#1180:** mantenir la incidència del diagnòstic SELECT-only de cardinalitat d'orígens duplicats, reproduïda i notificada a la PR propietària. No crear una correcció competidora.
- **Decisions:** DEC-GOV-2026-10-11 i DEC-FRAC-2026-10-11; cap canvi de política fiscal ni aprovació de primera F1 MANUAL sense testimoni bancari autoritatiu i emissor transaccional. `SAVE_SEND` no equival a SMTP entregat, outbox `HOLD_POLICY`.
- **Entorns:** configuració concreta WEB / PAY / INTRANET, privilegis, dades i justificants, API signada, recuperació del mateix UUID_PAYMENT i proves de desplegament separades.

**Estat final del lot:** branques reconciliades per ascendència i per fitxer amb `main`, amb dos conflicts de #903 adaptats; **UC-002 global PARCIAL / NO-GO**, funcionalitat combinada i evidència d'entorn pendents. La documentació històrica de les PR es conserva; **SUPERADA PER aquesta nota** únicament la lectura dels seus HEAD/baselines anteriors com si fossin els vigents.
