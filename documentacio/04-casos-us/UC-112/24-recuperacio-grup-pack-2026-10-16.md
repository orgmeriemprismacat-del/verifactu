# UC-112/24 · Recuperació bancàriament verificada GRUP/PACK

Tall 16/10/2026. Main revisat `ac7ca979e6e9019bf425f60054038c9f60a8b6d4`; #1001 inicial `f1a69c8faeb41b7ee830cb3c80e5322e76f5d81b`; #852 `44cb3587f1f4a549317f51611f82d0e535c4e0fe`; #856 `87fd02d5ba85e4db67459a2e6a4fd2c4fe4347a8`; #862 `a876f93e44c43fbddb2c61458db3963ba12c49db`; #962 `477a20406560a09c3128502e1ec09039702ba989`. Els SHA publicats d'aquesta continuació consten als commits de les PR; no són main. Consultats AGENTS, registre/protocol/decisions de fraccionament, UC-106/112/115 i dossiers 22/23.

## Regla i recorregut

DEC-UC112-RENEWAL-2026-10-16-01 continua vigent: el silenci del callback no acredita impagament. Un operador comprova al banc el tancament definitiu sense càrrec i conserva evidència privada. Aporta per stdin el JSON de 23, amb `bank_verified_unpaid=true`, `bank_final_closed=true`, `ds_order` literal, `bank_reference`, `evidence_sha256`, `verified_at` UTC. `SIF_RECONCILIATION_ACTOR` identifica l'operador. CLI **privada**, fora de `sif/public/`, `SIF_ENV=development/test`; `php sif/scripts/retire-verified-shared-intent.php` és preview. `--apply` existeix però **no executat ni autoritzat aquí**. No servei bancari automàtic ni pantalla administrativa.

1. `VerifiedSharedIntentRetirementService` → motor `VerifiedIntentRetirementService(true)`: preflight InnoDB, intent exacte GRUP/PACK i UUID d'operació congelat. Lock administratiu per operació, després lock d'ordre compartit amb callback/worker, abans de transacció. Dins: operació comercial abans de fila d'intent, respectant l'ordre del checkout. El lock administratiu compartit no és el del checkout: la serialització amb aquest depèn del lock SQL d'operació.
2. Relectura immutable i venciment UTC; prova posterior al venciment. Cap journal signat, notificació (també KO), payment_transaction, claim extern o callback_queue de l'ordre. Replay de la mateixa evidència/actor és idempotent; prova canviada falla.
3. `SharedCommercialInvoiceCoverageRepository::lockCoverage` real de main bloqueja i valida línies comercials, materialitzacions, F1 emeses sense rectificació i assignacions CHARGE confirmades. `VerifiedSharedIntentRetirementPolicy` contrasta IDPAG, operació, saldo, import congelat i claus. GRUP compara `IDPAG:n|PAID_BEFORE:cèntims` i total; PACK compara PACK/IDPAG i `PackSharedProjectedBalanceGuard`. Cap altra intenció no resolta del mateix canal/IDPAG. Es rebutja ledger divergent, refund, sobreassignació, factura no emesa/rectificada i punter inicial aliè.
4. Preview fa rollback sense escriure. Apply registra evidència a `redsys_verified_intent_retirement` i passa només l'intent vell a CANCELLED. Si l'operació encara apunta a aquest intent, deixa UUID_INTENT a NULL; preserva STATUS i UUID_FACTURA. Si apunta al primer rebut ja cobrat, preserva també aquest punter. Cap INSERT/UPDATE de factura, pagament, assignació o matrícula. Error provoca rollback i alliberament de locks.
5. El nou PAY revalida contracte, saldo, consentiment i receptor pels creadors habituals. GRUP (#852) consulta `findUnnotifiedBySource(..., true)`; PACK fraccionat (#856) usa el mateix repositori amb PACK, IDPAG i FOR UPDATE. PACK inicial pot reprendre perquè s'ha deslligat el punter de l'intent vell. Només CANCELLED amb registre durable concordant (UUID, ordre binària, origen, IDPAG i hash) queda exclòs. Sense la taula additiva el lookup manté el bloqueig conservador; altres errors SQL no s'amaguen. La nova ordre és diferent; mai s'allarga l'anterior.
6. Callback tardà d'una ordre retirada requereix REVIEW/conciliació; no passa per renovació. Callback vàlid del nou intent, worker/factura/CHARGE/outbox/projecció segueixen el recorregut dels dossiers 22/23. #962 corregeix el contracte de resultat del worker compartit; no es considera integrada.

El productor PACK inicial anterior no crea `snapshot.payment`: aquesta forma es valida pels ítems congelats (mínim dos, IDPAG exacte per ítem, ID/ordinal/línia UUID únics i suma de totals igual al contracte SIF). Només s'admet com a primer rebut complet, saldo pagat zero i cap factura emesa; no es permet usar l'absència del bloc nou per ocultar fraccions, un pagador aliè o cobertura prèvia. Els snapshots no es reescriuen.

## Consolidació i procedència

| Fitxers necessaris | Classificació / procedència |
|---|---|
| `VerifiedIntentRetirementService`, facades Course/Shared i `VerifiedSharedIntentRetirementPolicy` | Adaptats del motor CURS/USOC #1001; extensió original d'aquest lot. Cap equivalent d'origen reactivat. |
| `RedsysPaymentIntentRepository` | Adaptat del canònic: exclusió durable opt-in, filtre IDPAG i lock. Mateix contingut exacte als tres fronts; #1001 és origen del delta. |
| CLI Course/Shared i `scripts/lib/verified-intent-retirement-cli.php` | Adaptació/factorització del primer executor #1001; helper únic, sortida sense dades sensibles. |
| `SharedCommercialInvoiceCoverageRepository`, `PackSharedProjectedBalanceGuard`, locks d'ordre | Ja consolidats a main; reutilitzats, no substituïts. |
| Creador GRUP i creador PACK | Adaptats només dins #852/#856, preservant escola/multireceptor/UTC i tots els altres deltes. No còpia competidora a #1001. |
| Migració additiva de 23 | Ja preparada en branca; estructura reutilitzada, comentari ampliat. NO APLICADA. |
| Tests, runner, workflow, decisió, registre, dossiers 23/24 i README | Adaptats/revalidats amb el codi; històric conservat. |

`codi-drive` i `original` s'han comparat per als creadors/entrades al dossier 22. No proporcionen el nou ledger de retirada ni aquest motor; les escriptures fiscals antigues i secrets no es promocionen. No s'ha desenvolupat dins aquestes carpetes ni alterat original. Diferències amb aquelles fonts no impliquen defecte.

## Proves i límits

**PASS executat PHP 8.3.6:** workflow exacte, 60 casos existents + 21 estat/productor + 31 retirada CURS/USOC + 26 compartida = **138 casos, 414 execucions** en UTC/Europe-Madrid/Asia-Tokyo. Classes completes, PDO simulat; el lector fiscal compartit és el de main. Lint de tots els PHP del workflow i YAML PASS. Reusos dels candidats exactes #852/#856: 7 GRUP + 8 PACK × 3 zones = 45 PASS addicionals (Reflection/dobles, sense executar guard escola ni planner plural). Les dues CLI rebutgen production abans de config/connexió. Evidència JSON al mateix lot.

**Revisió estàtica:** hunk GRUP habilita exclusió opt-in; hunk PACK conserva filtre de comprador i FOR UPDATE; cap guard propietari eliminat. Aquesta connexió està inspeccionada, no és un PASS de checkout públic. Les 73 proves #962 del dossier 23 segueixen evidència separada.

**NO EXECUTAT / ajornat a final de desenvolupament:** MySQL/DDL, locks simultanis checkout-callback-recuperació, rollback real, evidència bancària real, CLI --apply, nou checkout HTTP, callback signat nou/tardà, worker complet, PDFs, correu/outbox, projecció WEB, AEAT, hosting. CI sense passos no acredita execució. Cal provar almenys primer rebut/fracció, doble operador, competència amb callback, recuperació després de rollback i absència d'efectes fiscals duplicats. No canviar aquesta classificació amb els dobles.

## Dependències i estat de la UC

Codi de recuperació dels canals ordinaris CURS/USOC/GRUP/PACK implementat i provat offline en branques coordinades. No fusionar #852 sencera per obtenir només el hook: manté NO-GO escolar. #856 conserva NO-GO multireceptor. #862 modifica el mateix servei GRUP: en reconciliar l'outbox ha de preservar el nou argument d'exclusió, el guard UTC i l'escola. Aquesta dependència s'anota, no s'implementa un tercer servei alternatiu. #962 segueix pendent d'integració del bridge.

La UC **no s'ha acabat globalment**: integració canònica de les PR i proves d'entorn encara pendents; executor/consentiment fiscal plural correspon a F-01/UC-088 (#856/#679), escola a F-03, no són cobraments autoritzats per aquesta via. Canvis de preu/receptor/contracte requereixen el seu flux comercial i no es resolen allargant l'intent. Eventual UI administrativa absent, no necessària per la CLI privada. UC-115 amb aforament i REGAL continuen pausats. Cap capacitat universal ni caducitat de matrícula nova (DEC-UC106).

**SUPERADA PER dossier 24** la manca de recuperació GRUP/PACK de 23 i de l'anterior README. No supera decisions fiscals ni autoritza merge, migració, flags, FTP o desplegament. DOCUMENTAT/IMPLEMENTAT en branca; PROVAT offline dins els casos indicats; E2E/VERIFICAT/DESPLEGAT no acreditats.
