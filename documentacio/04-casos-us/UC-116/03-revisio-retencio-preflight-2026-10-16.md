> **SUPERADA PER la continuació executable:** [API, lectura, resolució i purga](07-api-revisio-purga-executable-2026-10-16.md). Els dos gates i els 34 tests històrics es conserven; ara hi ha consumidors reals al backend. No implica connexió del formulari WEB, projecció comercial, correus, integració a main o desplegament.

# UC-116 · Lot 3 — Revisió autoritzada i control de retenció sense efectes

**Data:** 16/10/2026 · **Origen:** `main@16e9b300680c1b1f8705ab7a26aabe5f6165d6f8`; dependent de [#958](https://github.com/orgmeriemprismacat-del/verifactu/pull/958) `3cd8126dbf8f896569db223456aaedb77f9cf184` (custòdia privada, NO fusionada). Aquesta PR és **apilada sobre #958, no sobre main**. Antecedent de contenció pública [#950](https://github.com/orgmeriemprismacat-del/verifactu/pull/950), també DRAFT. L'estat desplegat segueix NO VERIFICAT.

**Estat del UC-116: IMPLEMENTAT PARCIAL EN BRANCA / NO-GO FUNCIONAL / NO DESPLEGAT.** Cap canvi de DB, cap servei HTTP activat, cap lectura de bytes ni decisió/SMTP/pagament/supressió executats.

## Fonts i regla vigent

- `AGENTS.md`, `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md` consultats al tall inicial. Les DEC116-01..05 de la [fitxa històrica](../../../documentacio-pendent-validacio/06-fitxes-funcionals/uc-116.md) continuen **sense traça DEC116 localitzada al registre canònic de main**. No tractar una proposta de permisos com a aprovació.
- Secretaria revisa manualment els documents que requereixen prova; accés als justificants i decisió són drets diferents. Gestió/Facturació **no obtenen** permís de lectura o decisió per aparèixer a la matriu de rols.
- No autoritzar pagament en estat pendent; denegació manté la inscripció i obliga a considerar Alumne PrisMa abans de la tarifa ordinària. El càlcul/fallback es desenvolupa en la [PR #963](https://github.com/orgmeriemprismacat-del/verifactu/pull/963), **encara en branca** i solapada amb el JS de la #950: aquest lot no toca WEB/UC-020.
- Després de resolució manual es conserven les proves **tres mesos**, amb política de tractament de finals de mes encara pendent. Cap worker de supressió es considera autoritzat.

## Codi i SHA de blobs publicats

| Fitxer propi | SHA blob Git | Contracte |
| --- | --- | --- |
| `sif/src/Service/DiscountEvidenceReviewGate.php` | `fdd40dfdf6d605349b41de327a329a8d8478c68e` | READ/DECIDE separats, autorització per cas obligatòria, comprovació metadades i integritat; DECIDE exigeix TX i `FOR UPDATE` |
| `sif/src/Service/DiscountEvidenceRetentionGate.php` | `cba0e54466aa39833d7687b029031d76f8e31791` | Preflight *no destructiu* de venciment des de resolució manual i retenció, amb hold |
| `sif/tests/run-uc116-review-retention-pure.php` | `c6640e507255b7d602ab5aea8d5e0b0d98096f1f` | 34 regressions amb PDO simulat; cap driver SQL necessari |

Els tres blobs són **exactament** els executats en PHP 8.4.24 local (hash-object comparat amb GitHub). No es copia ni modifica `original/`, `codi-drive/`, `DiscountEvidenceSubmissionService.php` ni altres classes de #958.

## Recorregut de verificació per a futura revisió

`DiscountEvidenceReviewGate::preview` és una comprovació **sense efectes**. Només s'admet quan el futur controlador ha autenticat l'actor i ha proporcionat llistes de rols **de font fiable**, una política explícita de `READ_EVIDENCE` i un comprovador per expedient/inscripció (closure `scopeAuthorized`). Si manca qualsevol permís, resposta de denegació abans de SQL.

1. Consultar `discount_validation` per `UUID_VALIDATION`; contrastar `UUID_OPERATION`, `SUBJECT_PARTY_KEY`, tipus de descompte documental permès i `STATUS=PENDING`.
2. Obtenir evidències no suprimides; si no n'hi ha, n'hi ha dues o hi ha una evidència incompleta, fallar tancat (cal selecció/conciliació de versió explícita, no triada silenciosa).
3. Exigir `SOCIAL_DISCOUNT_PROOF`, `RESTRICTED`, `DISCOUNT_VALIDATION`, codi de política de retenció fiable, `STORAGE_STATUS=READY`, `STORED_AT`, SHA-256 vàlid i referència opaca UUIDv4.
4. Invocar **verificació real** de bytes `DiscountEvidencePrivateStorage::verifyPrivate` mitjançant adaptador intern; el callback ha de retornar hash, mida i MIME coincidents. Si el fitxer falta, ha canviat o és accessible de manera indeguda, bloquejar i registrar incidència al futur coordinador. **No s'exposa `storage_ref`, bytes, nom d'arxiu ni URL pública.**
5. `assertDecidable` exigeix una **transacció ja oberta** i consultes `FOR UPDATE`. Això és un **preflight**: no executa una decisió, no substitueix CAS del writer, comprovació fiscal, notificació ni registre audit dels accessos. El writer final haurà de resoldre la decisió i el seu efecte comercial dins de les fronteres autoritzades.

**Autorització pendent d'integració:** el paràmetre `scopeAuthorized` és deliberadament obligatori i no hi ha configuració de rols per defecte. Un consumidor HTTP no pot fer-lo servir amb `true` constant: cal validar sessió, actor, rol efectiu i abast del cas al backend; validar una simple capçalera de rols rebuda del navegador és insegur. El resultat del preflight no dona dret a llegir bytes sense un endpoint separat que revalidi els permisos.

## Control de retenció sense purga

`DiscountEvidenceRetentionGate::assertEligible` exigeix una decisió final dins de la llista **configurada explícitament**, actor validador i instant `VALIDATED_AT`, metadades `READY/RESTRICTED`, referència lligada a `UUID_VALIDATION`, política esperada i cap `DELETED_AT`/prova de supressió anterior. El `DELETE_AFTER` de SQL ha de ser **igual** a la data calculada per la política validada, en UTC, i `now` igual o posterior.

Per evitar una supressió anticipada, el preflight contrasta els **tres mesos de calendari** exactes quan existeix el mateix dia al mes de venciment. Per exemple, 15/01 a 15/04 és determinista; 31/01 no té dia 31 a l'abril i queda **bloquejat com a cas ambigu**, sense adoptar silenciosament una regla de final de mes. Les exempcions/holds també bloquegen. El servei **no calcula/escriu DELETE_AFTER**, no obre un fitxer, no emet un token de supressió, no marca `DELETED` ni esborra bytes. La política de finals de mes, terminis d'expedients no resolts, còpies i evidència física d'eliminació necessita la decisió de la responsable de dades/seguretat abans de crear el worker.

**Limitació important:** els valors de llista de finals `APPROVED/DENIED` utilitzats a les proves són **sintètics**, no confirmació d'enums reals ni configuració aprovada. L'estat físic del DDL 000004/000005/000031 a PAY-DEV tampoc s'ha verificat.

## Proves executades i límits

| Prova | Resultat |
| --- | --- |
| `php -l` dels dos serveis i runner | **3/3 PASS** (PHP 8.4.24) |
| `php sif/tests/run-uc116-review-retention-pure.php` | **34/34 PASS** amb SQL PDO simulat, fonts sintètiques, cap efecte HTTP/fiscal |
| Bateria adversarial addicional local de 41 casos | **41/41 PASS** sobre els mateixos 2 blobs de servei; runner més extens local, no forma part del commit |
| Integració amb `DiscountEvidencePrivateStorage` (PR #958) i PDO MySQL real | **NO EXECUTAT** |
| Rol/autenticació/cas WEB–PAY–INTRANET i relectura del justificant | **NO EXECUTAT** |
| Retenció en BD i eliminació física amb prova de supressió | **NO EXECUTAT** |
| UC-020 fallback, UC-014 cobrament, notificació i E2E | **NO EXECUTAT en aquest lot** |

Aquestes proves de política i PDO simulat **no** avalen durabilitat de transaccions MySQL, permisos reals, ni tractament legal de dades en servidor. Els resultats de GitHub Actions s'han de consultar sobre el HEAD de la PR; no inferir PASS dels tests locals.

## Abast i dependències de consolidació

- **#958 → aquest lot 3**: la PR és apilada i no pot operar amb el `main` actual; cal integrar/rebasar en ordre i comprovar que `verifyPrivate` retorna SHA, MIME i mida exactes. No combinar automàticament abans de CI/DB.
- **#950 → WEB**: l'upload històric encara existeix a `main` i la contenció és només en branca. Actualitzar JS/handler/cache conjuntament quan hi hagi autorització, i evitar regressions amb #963 / #957.
- **#900 / #906 / #915**: hi ha feina de `enviarInscripcio.php` i validació INTRANET; el gate backend per descomptes 5–8, lectura de prova, editor de Secretaria i estats de denegació continuen pendents. No construir una implementació competidora.
- **Retenció/privacitat**: inventari privat del directori històric, termes del manteniment legal, custòdia fora HTTP, backups i governança de destrucció. Sense inspeccionar documents personals ni esborrar res.
- **Verificació futura d'entorn:** PHP+PDO MySQL 8, DDL aplicat, permisos mínims, control de rutes, actor/rol, URL pública 403, reintents/races i política efectiva; tot subjecte a aprovació i sense desplegament aquest lot.

**Criteri de tancament:** la UC-116 segueix **NO-GO funcional** fins que s'acrediti el flux complet inscripció → custòdia → lectura autoritzada → decisió manual → oferta/cobrament correcte → supressió auditada. Aquest lot només incorpora els dos guards previs, amb proves, sense cap merge o activació.
