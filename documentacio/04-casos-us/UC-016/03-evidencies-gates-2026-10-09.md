# UC-016 — Evidències executades i gates pendents (09-10-2026)

**Referència:** `main@a3f576f8cd0b55eb55b566a14543aaab14440860` i [auditoria](00-auditoria-contrastada-2026-10-09.md). **Conclusió:** ESTÀTICA CONTRASTADA / RUNTIME NO VERIFICAT / NO-GO CUTOVER.

## 1. Comprovacions executades en aquesta sessió

Consulta real del connector GitHub als blobs de `main`; cada check avalua presència de condició observable al text de codi, **no** el seu comportament real:

| Comprovació estàtica real | Resultat | Blob Git |
|---|---|---|
| API `group-intent.php` exigeix rol `PAYMENT_CHANNEL` i cutover | PRESENT | `8d77c02ff45287bb358a60dc1f9b58662feb4057` |
| `RedsysGroupPaymentIntentService` bloqueja pagament legacy previ a primera factura SIF | PRESENT | `076aed24d37909bbee7f45f0259615c1637c643d` |
| Reús de la intenció i bloqueig si callback validat sense sync | PRESENT | `076aed24d37909bbee7f45f0259615c1637c643d` |
| `RedsysGroupInvoiceService` separa primera emissió i `registerFollowUpPayment` | PRESENT | `9e9b58d747de0c310900f050162f7bd9370cbbcf` |
| `GroupInvoiceCommercialStager` consulta coverage UC-004 i bloqueig `FOR UPDATE` a l'avaluació | PRESENT | `52325e893fe5d7950b2d434cbed865c3abbe1205` |
| `LegacySyncService` rebutja `current > target` en projecció acumulada | PRESENT | `a8f323bf0cf33d29dcdb07662e061d46092898a1` |
| Callback llegat condiciona 410 a cutover + drain | PRESENT | `1bf577644a8c1600946671b602f067e1933d581c` |
| Test de dues fraccions/factura única definit al repositori | PRESENT, **no executat** | `840fca5e34fb18d767922a85ce2863e4b213cbaf` |
| Allocator individual `GroupEnrollmentFundAllocationService.php` a main | **ABSENT (404)**; candidat #210/#234 | main del tall |
| API i coordinadors de UC-016A/B a main | **ABSENTS (404)**; candidats #234 | main del tall |

**Revisió documental executada:** relectura de les tres fitxes creades a GitHub; 11 blocs de codi Mermaid i 22 delimitadors de triple accent correctament aparellats. No s'ha executat un parser Mermaid ni un navegador.

## 2. Proves i evidències que **NO** s'han executat

- `php -l` de l'arbre de codi GitHub i totes les suites PHP: **NO** (no hi ha còpia local del repositori privat verificada en aquest entorn).
- MySQL 8, esquemes i migracions aplicades, `sif_test*`, fixtures i concurrència: **NO**.
- CI GitHub de la branca documental: **PENDENT**. Historial de runs d'altres PR amb `steps=[]` no equival a PASS.
- Redsys sandbox, HTTP end-to-end, firma real, callback doble, worker parallelitzat: **NO**.
- Pla de permisos/CSRF dels formularis, filtració entre alumnes i responsable fiscal: **NO**.
- Actual desplegat, secrets/flags reals, codi en producció, drain d'ordres antigues, logs i captures: **NO**.
- Confirm UC-016A/B, Moodle, fons disponibles, reflux fiscal i acadèmic: **NO**.

## 3. Matriu de proves dirigides abans de moure cap funcionalitat

| ID | Prova objectiu | Dades / asserts mínims | Bloqueig |
|---|---|---|---|
| G-01 | Factura única per grup | Escola N=2, total 200 EUR, 2 línies, 2 relacions i un receptor; una sola `GRUP_INVOICE` | PHP + MySQL |
| G-02 | Cobrament fraccionat | DS_ORDER-A 80 EUR + DS_ORDER-B 120 EUR -> 1 factura, 2 payments, 1 registre fiscal, estat PAID | MySQL + worker |
| G-03 | Replay | Reprocessar cadascuna de les notificacions -> 0 factures/pagaments nous, sync 80→80→200 | worker |
| G-04 | Cursa concurrent | Dos intents/callbacks simultanis mateix pendent; una intenció canònica i cap doble numeració | transaccions DB |
| G-05 | UC-004 | Cobertura total reutilitza factura; parcial/múltiple/discordant bloqueja abans de Redsys | fixtures UC-004 |
| G-06 | Pagament històric | legacy `PAGAMENT>0` sense UUID SIF -> 409, sense crear cobrament ni factura | legacy test DB |
| G-07 | Divergència | `paid_total` SIF diferent del legacy -> 409 i incidència; no es falseja una sincronització | dual DB test |
| G-08 | P07 ledger | Per dues fraccions i dos membres, suma d'atribucions = suma CHARGE vàlids; origen i dret refund identificables | **CODI ABSENT A MAIN** |
| G-09 | Preu històric per trams | canvi N altera tram; snapshot congelat, discrepància bloquejada i no muta factura emesa | política UC-091 pendent |
| G-10 | Seguretat/privacitat | Alumne no pot descarregar factura global d'empresa ni enumerar membres via URL | UC-007 i entorn web |
| G-11 | Cutover | Flag 0 no activa SIF; flag 1 envia al SIF; callback antic 410 només després de drain | entorn controlat |
| G-12 | UC-016A/B | Preview/plan fingerprint; alta idempotent; baixa amb UC-027/072, saldo/reversió; cap confirm sense gateway | #234 rebase selectiu |

**Ambients:** usar només BD sintètica `sif_test*` i legacy-test aïllat; no executar scripts que eliminin o migrin dades sobre còpies productives. Recollir commit, hash de migració, data, PHP/PDO/MySQL, fixtures, SQL asserts, outputs i estat CI per cada fila.

## 4. Ordre segur de treball, sense duplicar altres UC

1. Comparar `main` i candidats `#210/#234/#240` al nivell de fitxer. **No fusionar #240 sobre #247** i no copiar el nou allocator de #234 sense reconciliar-lo amb cobraments parcials del model F-118.
2. Provar el circuit ja integrat de #247 amb les proves G-01 a G-07. Detectar regressions UC-002/003/004/063 abans de tocar el nucli.
3. Implementar/completar ledger individual P07 només com a canvis mínims al `sif/` existent: origen de cada `UUID_PAYMENT`, fraccions, reversions, unicitat i fons del receptor. PR funcional pròpia i tests de G-08, no barrejada amb aquesta PR documental.
4. Treballar UC-016A i UC-016B com PRs separades després del ledger: previews/plan → permisos → política fiscal i repricing → adaptador acadèmic → confirmació canònica. Reutilitzar UC-027/072.
5. Revisar les dues superfícies i el callback de `codi-drive` contra l'aplicació real abans de traslladar *cap* fitxer sencer a `web/` o `intranet/`; cap activació de producció.

## 5. Dictamen per entrega

- **Documentació d'auditoria:** estructurada a `documentacio/04-casos-us/UC-016/` i recuperable per Codex.
- **Codi de pagament base:** implementat parcialment a main, però la verificació funcional/monetària encara no existeix.
- **Ledger UC-016 per participant:** no integrat.
- **UC-016A/B:** candidats de branca, no integrats ni confirmables.
- **Diagrames:** textualment preparats, sense validació render/E2E.
- **Estat:** **PARCIALMENT DOCUMENTADA, NO PREPARADA PER ENTREGAR COM A FUNCIONALITAT VERIFICADA, NO-GO desplegament.**
