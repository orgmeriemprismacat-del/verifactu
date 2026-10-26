# UC-025 / UC-025A — consolidació tècnica del 16/10/2026

**Abast:** únicament l'anàlisi de files TPV i la investigació de possibles duplicats IDPAG. **Estat:** PARCIAL / NO-GO d'entorn i de tancament. Ni merge, ni dades, ni migracions, ni flags, ni FTP, ni desplegament.

## Baselines i fonts revalidats

- `main` llegit: `16e9b300680c1b1f8705ab7a26aabe5f6165d6f8` (16/10/2026).
- `AGENTS.md` (blob `c30d3d58bd74c7b2ffb4e474b734f8ab41eab9c3`), `00-control/01-governanca/registre-decisions.md` (blob `088fe59cccbf3d1bdc1db92927956c9ff2f41dad`), protocol decisions (blob `cbaed7b42c4f4134b3d9ecce75b8af2ecc1c63da`).
- `documentacio/05-bases-de-dades/CONTRACTES-CANONICS-CANVI-CURS-I-CONCILIACIO-2026-10-10.md` (blob `1cf9789ce47d6e47498b30805b2dcd430d011c3a`): **setembre és el DDL canònic**.
- Dossier precedent de la PR #916 (15/10): **SUPERADA PER aquesta revalidació** només quant als estats PR, cobertura de proves i correccions proposades. Conservar l'històric. La branca té com a pare l'antic `main` `6f72def5b5b638e0582733a174190da7717bd9c6`; els canvis s'han contrastat amb el `main` del 16/10, no és una fusió/rebase automàtica.
- Fitxes històriques: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-025.md` (`c17b4cfa145d4318a8320e59f1492cad26ed3471`) i `uc-025a.md` (`5ce88b6916c10d6282a1dfa7b9ce17e7c2a42a85`). UML: `07-uml-integrat/uc-025-analitzar-fitxer-tpv.md` (`f1d24c5487452dee4b909d723db0e1cd66ff0ce1`) i `uc-025a-comprovar-idpag-duplicats.md` (`afd3fa58cd41198890a264ef48b58a3e09b7f92a`). **Esborranys/disseny**, no evidència d'execució.

## Dependències i conflictes entre fronts

- [#532](https://github.com/orgmeriemprismacat-del/verifactu/pull/532): **FUSIONADA**; protegeix les taules `reconciliation_run/item` de setembre (FK, resolució i longitudes). No modificar el SQL històric d'octubre, no proposar migració substitutiva.
- [#886](https://github.com/orgmeriemprismacat-del/verifactu/pull/886): **FUSIONADA** (merge `f6f33d3cb3c669fe910001053a8cba4ee7b20e8e`); reserva persistent IDPAG a WEB i adaptació INTRANET. **Implementació a main, però migracions WEB/cutover i entorn pendents** a [#887](https://github.com/orgmeriemprismacat-del/verifactu/issues/887). Una mateixa compra PACK/GRUP pot compartir IDPAG; no és prova de doble pagament.
- [#898](https://github.com/orgmeriemprismacat-del/verifactu/pull/898): **FUSIONADA**, journal d'evidències Redsys signades. [#340](https://github.com/orgmeriemprismacat-del/verifactu/pull/340): **TANCADA SENSE MERGE**; no pressupostar aquesta branca com a part de main. No modificar aquests motors des de la UC-025.
- [#911](https://github.com/orgmeriemprismacat-del/verifactu/pull/911): PR oberta d'import exacte UC-024, però sobre `ClaimPayment*`, **sense solapament de fitxers** amb aquest lot. No duplicar-la.
- [#918](https://github.com/orgmeriemprismacat-del/verifactu/pull/918) i [#926](https://github.com/orgmeriemprismacat-del/verifactu/pull/926): diagnòstics offline UC-053/UC-082 en branca; no substituir-ne les identitats de lot/inscripció per un inspector IDPAG improvisat.

## UC-025 — traça real, error i recuperació

1. **Entrada:** `POST /api/payments/reconcile.php` (dins DocumentRoot `sif/public/`). GET/altres -> 405. `InternalApiAuthenticator` HMAC i anti-replay, `payments.reconcile_roles` i actor autoritzat; sense rol/configuració falla tancat. JSON `action=reconcile_tpv_file`, `input_hash` (64 hex), `idempotency_key`, `correlation_id`, `rows`. **No** hi ha en aquest recorregut cap parser de fitxer bancari cru ni pàgina de càrrega acreditats: les files arriben normalitzades.
2. **Servei:** `TpvReconciliationService` valida actors, claus, 1–5000 files, DS_ORDER, tipus CHARGE/REFUND, import i línia; crea/consulta un run dins `TransactionRunner`. Consulta per ordre `redsys_notifications` (signatura/estat/import), `redsys_signed_callback_evidence` (no és cobrament bancari), `payment_transaction` i `payment_allocation` + `factura`.
3. **Persistència:** `TpvReconciliationRepository` insereix `reconciliation_run` i `reconciliation_item` amb diferències, `UUID_PAYMENT` / `UUID_FACTURA` quan són inequívocs, acció de revisió i estat. Les respostes són `MATCHED`, `PENDING`, `CONFLICT`, `MISSING_SOURCE`; **no** equivalen literalment a `CONCILIADA/DUPLICADA` de la fitxa preliminar.
4. **Proteccions incorporades en aquesta branca:** imports monetaris en cèntims exactes via `DecimalAmount` (sense comparar `float`); normalització completa abans d'obrir transacció; un reintent amb la mateixa clau i hash declarat només reutilitza el run **COMPLETED** quan les files normalitzades coincideixen amb els detalls persistits. En absència de detalls coherents o canvi de línia, import, ordre, tipus o data -> 409. Sense cap nova columna/DDL ni writer fiscal.
5. **Errors i recuperació:** signatura invàlida, imports diferents, evidències signades contradictòries, pagament no registrat/no confirmat i assignacions absents produeixen diagnòstics revisables; excepcions de validació o SQL fan rollback de la transacció. No hi ha reintent automàtic del worker ni nou cobrament. Repetir una **mateixa** petició completa retorna el diagnòstic guardat; si s'han incorporat noves evidències des del run original, un diagnòstic nou exigeix clau nova i procedència confirmada.
6. **Documents/notificacions:** aquest flux no genera PDF fiscal, document comercial, `notification_outbox` ni SMTP. `resolution_action` és orientatiu, no un dispatch d'efecte extern.

**Límits que no s'han resolt en codi:** `input_hash` continua sent un SHA-256 **declarat pel consumidor**, no l'empremta comprovada d'un fitxer bancari custodiat; el nou guard només protegeix la **reutilització** de la clau a partir de les files persistides. No hi ha prova d'autenticitat/format de fitxer, autoritat de liquidació bancària, identitat final del compte, import net de comissions, suma de diverses assignacions, concurrència real de dos processos, consumidor UI ni mapping bancari estable. `MATCHED` acredita coincidència segons l'algorisme disponible, **no** liquidació bancària externa verificada. Col·lisió simultània en INSERT amb igual clau encara requereix prova MySQL (possible error d'unicitat sense projecció idempotent).

## UC-025A — investigació d'IDPAG

- Font original/Drive: `codi-drive/intranet-actual/facturacio-comprovar-idpags.php` (blob `9a0a9f18b64cb6b74755f69ece102f19aa5a06a9`), `js/facturacio-comprovar-idpags.js` (blob `ba39e4dedfed02de02c245ab5e6d0f73b72dead5`), `css/facturacio-comprovar-idpags.css` (blob `5e90317486347b9b6785ba63afbb6f50677f9f38`). Pàgina legacy amb URLs fixes de PROD, shell de navegació i links a alumnes/factures. **No** acredita backend inspector, ACL SIF, diagnosi d'identitat o recuperació.
- La igualtat d'un `IDPAG` entre `inscripcions` del mateix PACK/GRUP, o les fraccions d'una compra, **no prova** cobrament duplicat. Una anàlisi futura ha de llegir identitats `IDPAG`, `DS_ORDER`, `UUID_PAYMENT`, rebuts bancaris, estats del callback/worker, assignacions, `fact_rels` i `inscripcions` per origen i per entorn.
- **Absent/no acreditat en el perímetre executable revisat:** endpoint, classe de servei i repositori de l'inspector IDPAG dels UML, classificació fiable de cobraments duplicats, autorització backend específica i UI segura. No es promou la pantalla codi-drive sense dependències i permisos revalidats; tampoc no es reobre cap writer legacy.

## Matriu de promoció per fitxer

| Fitxer / peça | Classificació després del tall |
| --- | --- |
| `sif/public/api/payments/reconcile.php` (main blob `0645a4d8afe1b55a31b9a0a5e87e7f0e0124696f`) | **Ja consolidat** a main; necessitat d'E2E amb consumidor |
| `sif/src/Service/TpvReconciliationService.php` (main blob `a81b214f7354f2aebbb992c2d3ed66bf65d3a98b`) | **Adaptat en aquesta PR**, no integrat a main |
| `sif/src/Repository/TpvReconciliationRepository.php` (main blob `db86789cd691af232887f88deb9cc34c048fd570`) | **Ja consolidat**; sense edició |
| `sif/src/Domain/DecimalAmount.php` (main blob `1cc97a4125df109da1f73664fc5b4e9bc3f22dd9`) | **Reutilitzat**; no crear helper monetari divergent |
| `sif/database/migrations/2026_09_15_000003_add_functional_audit_control.sql` (blob `7853919c63bbe39d712ffb715c89f1283badbdd9`) | **Canònic ja consolidat** per #532 |
| `sif/database/migrations/2026_10_04_000035_add_tpv_reconciliation_ledger.sql` (blob `cbcf8b6865d94bb13893d508453f7767e5b7da02`) | **Substituït com a definició efectiva** pel setembre; conservat com a històric sense reescriure |
| `sif/tests/Integration/RedsysSignedCallbackEvidenceTest.php` (blob `94a4cc9039a25256006a1d005dcefb63fad7da9c`) | **Ja consolidat**: tests TPV de signed evidence existien a main; l'auditoria anterior ometia aquesta cobertura |
| `sif/tests/Unit/TpvReconciliationContractTest.php` i `sif/tests/Integration/TpvReconciliationReplayTest.php` | **Nous en PR**: precisió, reintents, errors |
| `sif/tests/run-uc025-contract-no-db.php` | **Nou en PR**: runner selectiu sense DB, amb prerequisit PHP mbstring |
| `codi-drive/intranet-actual/facturacio-comprovar-idpags.php` i `codi-drive/intranet-actual/js/` + `css/facturacio-comprovar-idpags.*` | **Pendent de promoció o substitució**: UI i seguretat no comprovades; blobs idèntics a `original/intranet/` a cada ruta |
| Fonts `original/intranet/` equivalents | **Referència immutable**; cap promoció literal |
| Fitxes/UML `documentacio-pendent-validacio` | **Històric preservat**, interpretat però no promocionat sense validació |
| Inspector transversal UC-025A + parser fitxer/consumidor INTRANET UC-025 | **Pendent de determinar/implementar** després d'identitat de dades, permisos i dependències |

## Proves i sortida

| Comprovació | Resultat en aquest lot |
| --- | --- |
| Relectura de SHA, endpoints, servei, repositori i contractes de setembre | **REVISIÓ ESTÀTICA** |
| 4 tests unitaris UC-025, sobre una còpia mínima dels mètodes revisats | **4 PASS / 0 FAIL** en PHP 8.4.24, amb fitxer unitari i dependències suport SHA-idèntics; `mb_strlen` substituït **només per a casos ASCII** a causa de l'extensió absent al contenidor. No és execució del servei complet ni del runner canònic |
| `php -l` tests/unit, tests/integration i runner (blobs Git SHA exactes) | **3 PASS / 0 FAIL** (sintaxi), PHP 8.4.24 |
| Tests PHP/MySQL d'integració UC-025 nous | **VERSIONATS EN BRANCA, NO EXECUTAT** perquè aquest entorn no té el checkout complet, `pdo_mysql` ni BD de proves |
| `php -l` de `TpvReconciliationService.php` complet | **NO EXECUTAT** en checkout íntegre; comprovació de sintaxi només sobre extracte dels mètodes revisats |
| 10 inspeccions estructurals sobre els blobs GitHub de la branca | **10 PASS / 0 FAIL**, comprovació estàtica, no runtime |
| CI GitHub per head de la branca | **FAIL no atribuïble a proves UC-025**: jobs `failure` però passos consultats buits; sense evidència de tests executats |
| `sif/tests/Integration/RedsysSignedCallbackEvidenceTest.php` | **PRESENT A MAIN**, però no reexecutat en aquest tall |
| MySQL 8, col·lisió entre dos processos i FK setembre, HTTP HMAC/rol, navegador, pujada de fitxer, Redsys, correus i entorns | **NO EXECUTAT** |
| Dades i configuració físiques WEB/SIF/INTRANET | **NO INSPECCIONADES** |
| Entorn / release / migració / flags / FTP | **NO EXECUTAT**, no autoritzat |

**Portes pendents de sortida:** executar el runner `php sif/tests/run-uc025-contract-no-db.php` en un checkout complet amb mbstring i lint del servei complet; executar CI i tests PHP del commit exacte, regressions MySQL de concurrència amb dues connexions, inventari read-only de taules i escriptors d'IDPAG, definició d'origen/custòdia de fitxer TPV, prova bancària independent i consumidor segur de la intranet. Cal separar defectes de codi, decisions de negoci i condicions del hosting. **La documentació i el codi en PR no tanquen UC-025 ni UC-025A.**

> **SUPERADA PER la [reauditoria del main actual i regressions](02-reauditoria-main-i-regressions-2026-10-16.md)** quant a UC-025a (backend legacy present), cobertura d’assignacions, validació de source_line, estats PR i execució PHP completa del perímetre. Aquest tall es conserva com a històric.
