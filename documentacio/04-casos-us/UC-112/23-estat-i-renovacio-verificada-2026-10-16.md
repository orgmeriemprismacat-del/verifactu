# UC-112 · Estat i recuperació verificada · 16/10/2026

**Base:** `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`, inclou #989 (`726ed81a341ee891dea50e3a531860d5bb35a4ec`) i #988. Codi en branca; cap merge, desplegament o modificació de BD en aquest lot.

La responsable demana continuar la implementació i selecciona **«Nou intent verificat»**. Decisió registrada: [DEC-UC112-RENEWAL-2026-10-16-01](../../../00-control/01-governanca/DEC-UC112-RENEWAL-2026-10-16-01.md). Conserva DEC-UC106: matrícula persistent i UC-115 PAUSADA. **SUPERADA PER aquest lot** la manca d'executor de recuperació verificada del dossier 22 per al subconjunt CURS/USOC que es descriu aquí. No supera els límits dels altres productes, fiscalitat o proves d'entorn.

## Recorregut implementat

1. **Estat CURS:** una intenció PENDING sense callback, caducada o amb venciment malformat, retorna REVIEW. UTC i calendari exactes; NULL/empty històrics conserven compatibilitat sense TTL inventat. És una lectura: no cancel·la la matrícula, no escriu ni genera ordres. Un cobrament VALIDATED en termini continua PROCESSING/CONFIRMED encara que el worker acabi després del venciment. ERROR/REVIEW/CANCELLED mantenen el seu contracte. DS_ORDER es compara literalment després de l'índex SQL i no es retalla.
2. **Entrada del productor:** existia un trim anterior al helper `dsOrder()`, que provar només el helper privat no detectava. L'entrada pública CURS/USOC valida ara l'ordre literal abans de llegir/stagejar. Ordre buida conserva generació servidor. No canvia imports, classificació, lector #938 o snapshot fiscal.
3. **Verificació bancària:** l'operador comprova al banc que l'ordre exacta està definitivament tancada i impagada, custodia evidència privada i aporta referència, SHA-256, data UTC i actor. **No hi ha una consulta automàtica al banc.** Caducitat, silenci de callback o retorn del navegador no són prova d'impagament.
4. **Preflight administratiu:** `VerifiedCourseIntentRetirementService` comprova explícitament InnoDB a les tres taules que modifica i a la taula de coordinació acadèmica. Adquireix primer el mateix lock de matrícula que PAY i després el lock d'ordre compartit amb callback/worker, abans d'obrir transacció. Rellegida bloquejada de l'intent i de l'operació. Exigeix CURS/USOC_ALUMNE, PENDING vençut abans de la comprovació, operació INTENT_CREATED encara no facturada, cap cobertura prèvia UC-021 i exactament un intent no resolt per matrícula. El lock de fila acadèmica es comparteix amb la facturació abans del cobrament; si falta, no es crea una fila fictícia per a un intent legacy.
5. **Denegacions:** qualsevol journal signat, callback —també ERROR—, payment_transaction, reclamació externa o job impedeix aquesta via sense callback. També bloquegen ordre/origen divergent, REVIEW/CANCELLED sense registre verificat, venciment absent/malformat, evidència incompleta i factura vinculada. S'utilitzen aleshores els circuits existents de conciliació; no es fabrica una notificació bancària negativa.
6. **Commit únic:** insereix `redsys_verified_intent_retirement`; passa l'ordre vella a CANCELLED; deslliga només aquella UUID_INTENT de l'operació no facturada, retornant-la a READY_FOR_PAYMENT. Preserva snapshot, preus, parts, matrícula, saldo i fiscalitat. Error → rollback. Replay amb la mateixa prova/actor/data reutilitza; divergència → 409. Per defecte és preview amb rollback i cap INSERT/UPDATE.
7. **Nou checkout:** `createForPayCheckout()` usa l'opció de lectura que exclou només CANCELLED amb registre verificat coincident en UUID, DS_ORDER literal, IDPAG, origen i hash del snapshot. Si manca la taula additiva (MySQL 42S02/1146), conserva la consulta antiga i el bloqueig; no oculta altres errors SQL. Els callers que no demanen aquesta opció conserven el contracte anterior.
8. PAY revalida la mateixa matrícula, condicions i confirmació, genera una nova DS_ORDER i vincula la nova intenció a l'operació original. **La CLI no crea l'ordre ni cobra.** Si les condicions ja no coincideixen, el stager continua retornant conflicte; no hi ha reoferta amb preu/parts nous ni modificació de l'oferta vella. Un callback tardà de l'ordre retirada conserva la via CANCELLED/REVIEW i la conciliació de l'ingrés real.

## Entrada administrativa i configuració posterior

`sif/scripts/retire-verified-course-intent.php` és **CLI privada DEV/TEST**, no una URL ni una pantalla de secretaria. Usa la configuració SIF i l'actor administratiu `SIF_RECONCILIATION_ACTOR`. La frontera de confiança és el procés administratiu amb credencials de BD; no s'ha creat un endpoint públic ni un permís per a alumnes.

JSON per stdin: `ds_order`, `bank_verified_unpaid=true`, `bank_final_closed=true`, `bank_reference`, `evidence_sha256` (64 hex minúscules), `verified_at` (UTC `Y-m-d H:i:s`, no futur i posterior al venciment). Sense `--apply`, només preview; amb `--apply`, repeteix les comprovacions i retira. Stdout no mostra ordre, referències, evidència o dades personals. No s'ha executat contra cap BD, banc o dada real.

Migració preparada: `sif/database/migrations/2026_10_16_000001_add_verified_course_intent_retirement.sql`, InnoDB, registre únic per ordre/UUID_INTENT, sense seeds o backfill. **No aplicada.** Cal comparar-la amb l'esquema efectiu abans d'autoritzar-ne ús. L'operació es nega si qualsevol taula d'escriptura manca o no és InnoDB; no converteix engines automàticament. L'històric ja migrat no es tracta com una migració encara pendent.

## Propietat i procedència

| Fitxer/conjunt | Classificació i font |
| --- | --- |
| Status CURS | Adaptat del canònic `0e703aaba7572f0a1d069222be9166ce6a3cfe0f`; cap callback legacy promocionat |
| CoursePaymentIntentService | Adaptat sobre #984 `feb885e16323a0910437b066a2b7553d997af254`; preserva #938, confirmació, precisió, vigència i snapshot |
| PaymentIntentRepository | Adaptat sobre `a22cc9073b0cd692fb3f7f0d72454c9a697bfd80`; nova opció conservadora, per defecte contracte intacte |
| Servei/CLI/migració | Nous, derivats de la decisió expressa; no còpies de codi-drive/original |
| Registre/dossier/CI/tests | Actualitzats junts; històric 20/21/22 preservat amb SUPERADA PER limitada |
| #852/#856/#862 | Escola, consentiment plural i outbox GRUP: no es modifiquen els seus fitxers compartits |
| #962 | Bridge/resultat fiscal: encara oberta a `477a20406560a09c3128502e1ec09039702ba989`; provada aquí, no copiada ni integrada |

S'han contrastat els paths dels fronts #874/#881/#885/#852/#856/#862; no porten el servei d'estat ni els altres runtime modificats aquí. `original/` i `codi-drive/` no s'han modificat. La classificació comparativa del llegat continua al dossier 22; no s'ha restaurat cap via fiscal retirada.

## Proves i evidència

[Ordres, stdout i límits](../../05-proves-i-evidencies/UC-112/2026-10-16-course-status-expiry-php83.json).

- **PASS PHP 8.3.6:** 60 regressions preexistents + 21 estat/entrada pública + 31 recuperació = **112 casos × tres zones UTC/Madrid/Tokyo = 336 execucions**. Classes completes, repositoris i lock canònics, PDO simulat. Executades les ordres exactes del workflow, inclòs lint. No és MySQL ni E2E de la nova ordre.
- **Abans de corregir:** el primer runner de 20 casos donava 14 PASS/6 FAIL (venciment/calendari/format/timezone i ordre SQL divergent/retallada). La prova pública addicional detecta el trim anterior al helper; no es compta només el helper com a cobertura del productor.
- **#962:** runners i classes originals amb dependències canòniques de main: **33 + 21 + 9 + 10 = 73 PASS**, bridge lint PASS. El primer muntatge no tenia DecimalAmount; recuperada la classe original, els quatre runners s'han reexecutat. No acredita el worker ni el commit MySQL.
- **Preparats / NO EXECUTAT:** tres casos MySQL afegits a `RedsysCoursePaymentStatusServiceTest`: caducitat sense modificar l'intent, lookup amb case diferent i VALIDATED després del venciment. També pendents DDL, engines reals, locks/concurrència/rollback, banc, CLI real, nou checkout després de retirada, HTTP/HMAC, callback tardà/contradictori, worker, projeccions, SMTP, PDF/AEAT i DEV/PRE.

El nou test de recuperació prohibeix escriptures inesperades fora dels tres objectes i comprova preview, replay, absència de diners, refusos i rollback simulat quan falla el segon UPDATE. Això no demostra una carrera real MySQL. CI PHP 8.2/8.4 pendent d'evidència amb passos executats.

## Límits d'implementació i acceptació posterior

Implementat en aquest lot: estat i entrada literal, retirada administrativa CURS/USOC no facturat, lectura PAY que permet la nova ordre estàndard. **No es declara implementació total d'UC-112.** Pendents de codi/integració: bridge #962; recuperació específica GRUP/PACK amb les seves claus/locks i propietaris; consentiment/executor fiscal plural; reoferta amb termes diferents; eventual UI administrativa per a qui no disposi de runner privat. REGAL i UC-115 continuen pausats.

Proves d'entorn **al final del desenvolupament**: esquema/engines/permisos, digest PHP↔MySQL i UTC; evidència real de banc; preview/commit/replay/rollback, callback contra retirada i doble operador; mateixa matrícula i nova DS_ORDER; caiguda postcommit, successió de retirades i canvi de preu; conciliació de cobrament tardà sense duplicar CHARGE/factura/correus. Cap migració, activació, worker o desplegament està autoritzat per la mera existència del servei.

**DOCUMENTAT / IMPLEMENTAT en branca; PROVAT offline dins aquesta cobertura; VERIFICACIÓ E2E i DESPLEGAMENT no acreditats. UC-112 global PARCIAL.**
