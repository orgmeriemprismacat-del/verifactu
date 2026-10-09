# UC-012 — Proves, evidències i gates d'integració

**Base del paquet:** `main@f237ad44d5728f9ee6a0f530fe60087fd363307b`. **Execucions realitzades en aquesta revisió:** comparació documental i hashes Git, consulta d'estat de PR/CI; **cap suite PHP/MySQL, SMTP ni E2E executada**. No afirmar PASS funcional.

## 1. Revisió de PR i dependències, abans de cada merge
| Comprovació | Resultat 09/10/2026 | Acció requerida |
|---|---|---|
| PR #140 | Draft, oberta, head `76a57daf46800e2dc50f34fe91ebe51ea58fcf4e`; model `UUID_CLAIM` | Preservar; no merge del seu SQL fins a resoldre arquitectura |
| PR #224 | Draft, oberta, head `1de72fc81b3ecca094cf9d43c182307cb9e6a180`; model `UUID_CASE` | Preservar; no merge sense rebase i validació |
| #224 contra main inspeccionat (eda2f15) | `diverged`: 142 commits ahead / 193 behind, 48 fitxers canviats | Fer PRs petites, rebase/reconciliar amb main més recent; no merge de PR sencera |
| #140 vs #224 | Divergents; models SQL i serveis diferents | Decisió única de persistència, preflight de dades, migració provada |
| Documentació històrica | Desplaçada a `documentacio-pendent-validacio/` a main, mentre que PR #224 edita l'antiga `documentacio/06-fitxes-funcionals/` | No reintroduir els directoris històrics desfasats: portar només conclusions contrastades a `documentacio/04-casos-us/UC-012/` |
| Helpers compartits | `intranet/LegacyInvoiceMutationAuthorization.php` endurit a main; el homòleg de codi-drive és diferent | Reutilitzar el helper integrat, amb comprovació de dependències/permís; no sobreescriure per copia |
| Codi SIF | Main conté UC-024/notification_outbox, però no l'expedient nou UC-012 | Migrar només el model canònic verificat; mantenir un únic nucli `sif/` |

## 2. CI consultada
- Commit #224 `1de72fc81b3ecca094cf9d43c182307cb9e6a180`.
- `SIF checks` run [37805231331](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37805231331): `conclusion=failure`, job `php-and-sif-tests` amb `steps=null`.
- `SIF PHP MySQL tests` run [37805231180](https://github.com/orgmeriemprismacat-del/verifactu/actions/runs/37805231180): `conclusion=failure`, job `sif-tests` amb `steps=null`.
- Interpretació: **infraestructura/execució NO VERIFICADA**; sense passos no hi ha un log de prova PHP per dir que el codi falla o passa. Comprovar capacitat del runner i billing/limits/rules d'Actions abans de fer conclusions sobre la suite. No utilitzar el resultat com a PASS.

## 3. Comandaments realment presents al repositori candidat (NO EXECUTATS AQUÍ)
L'arxiu `sif/tests/run-tests.php` de #224 carrega tests de `Database`, `Integration` i `Unit`, crida `TestDatabase::fresh()` i pren un lock sobre la BD. **Destrueix/recrea dades de les taules de proves. No executar mai contra dades valuoses ni producció.**

Precondicions: entorn `SIF_ENV=test`, MySQL 8 controlat i BD anomenada `sif_test` o `sif_test_*`, extensions `pdo_mysql`/`openssl`/`mbstring`, migració canònica i credencials no exposades. La documentació de #224 (`sif/tests/README.md`) inclou un helper `local-test.ps1` i les instruccions locals.

```bash
php -l sif/src/Service/DebtClaimPolicy.php
php -l sif/src/Service/DebtClaimLifecycleService.php
php -l sif/src/Repository/DebtClaimCaseRepository.php
php -l sif/public/api/debt-claims/manage.php
php -l sif/scripts/preflight-debt-claim.php

# NOMÉS amb SIF_ENV=test i BD DESTRUCTIBLE; abans, backup i introspecció
php sif/scripts/run-migrations.php
php sif/tests/run-tests.php
php sif/scripts/preflight-debt-claim.php
```

Els cinc primers PHP i els dos SQL nous **només existeixen a #224**, per tant els comandaments s'han d'executar en la branca candidata reconciliada, no a main abans de portar el codi. Per a cada execució: registrar `git rev-parse HEAD`, hora, DSN anonimitzat, fingerprint de migracions, exit code i output complet.

## 4. Matriu d'acceptació dirigida
| ID | Escenari | Esperat | Tipus | Estat |
|---|---|---|---|---|
| MR-12-01 | FIRST elegible, doble clic/retry | 1 case, 1 event, 1 outbox, 1 intent com a màxim | MySQL + HTTP + SMTP | PENDENT |
| MR-12-02 | Mateix requestId i payload equivalent | Reutilització, cap segon SMTP | MySQL + HTTP | PENDENT |
| MR-12-03 | Mateix requestId i payload diferent | CONFLICT, sense mutació | MySQL + HTTP | PENDENT |
| MR-12-04 | SMTP acceptat, timeout abans de confirmar | SENDING ambigu, no retry automàtic; revisió | SMTP integrat | PENDENT |
| MR-12-05 | Cobrament real parcial | Case obert, saldo restant exacte, 1 UUID_PAYMENT | MySQL ledger | PENDENT |
| MR-12-06 | Cobrament real total després avís pendent | Case CLOSED, outbox CANCELLED si no enviat | MySQL + outbox | PENDENT |
| MR-12-07 | Sync legacy falla després commit SIF | Pagament no duplicat, reconciliació pendent explícita | MySQL + legacy | PENDENT |
| MR-12-08 | FINAL amb flag actiu | Missatge econòmic; invariants Moodle/baixa/certificat | E2E + read-back | PENDENT |
| MR-12-09 | DEFAULTER abans 30 dies o destinatari inconsistent | Policy BLOCK, cap avis nou | Test + E2E | PENDENT |
| MR-12-10 | COURSE_END fora termini o ja notificat | No envia | Test + E2E | PENDENT |
| MR-12-11 | Feature flag off o rol no autoritzat | Fail closed a API SIF, no side effects | HTTP | PENDENT |
| MR-12-12 | Pròrroga UC-096 activa/indeterminada | Bloquejar fins a autorització explícita | Integració UC-096 | PENDENT |

Les proves de `DebtClaimPolicyTest`, `DebtClaimLifecycleServiceTest`, `DebtClaimSchemaTest`, `DebtClaimInternalApiContractTest`, `NotificationOutboxDeliveryServiceTest` i `ClaimPaymentLegacyBoundaryTest` estan **ESCRITES a #224**; les proves disponibles de #140 utilitzen model diferent i no es donen per equivalents. Cap resultat executable nou acreditat.

## 5. Evidència exigida abans d'acceptar un canvi funcional
1. Ref exacta de `main` abans de rebase i PR d'origen, diff mínim i llista de consumidors compartits.
2. SQL `SHOW CREATE TABLE` / `information_schema` d'una BD de proves **sense secrets**, migració única triada, rollback provat i proves de compatibilitat amb dades existents.
3. Proves HTTP d'autenticació, autorització per pàgina, CSRF i origin/referer absents/cross-site; reintents compatibles i conflictius.
4. Execució positiva real sobre SHA candidat: línia de comanda, hores, proves passades/fallides, exit code, log i versions PHP/MySQL.
5. Read-back abans/després: case/event/outbox/attempt, factura/assignacions, `UUID_PAYMENT`, saldo i traça, i per FINAL invariants acadèmics.
6. Transport SMTP integrat i reconciliació d'estats amb resultat ambigu; no simular `SENT` com a evidència d'entrega.
7. Validació de `SIF_DEBT_CLAIM_LIFECYCLE_ENABLED`, rols `SIF_DEBT_CLAIM_MANAGE_ROLES`, endpoint signat, destinatari real i política de pròrrogues.
8. Confirmació de no regressió de UC-001, UC-002, UC-024, UC-058, UC-072, UC-082 i els helpers compartits.
9. Cap desplegament a producció en aquesta auditoria. Desplegament només amb comprovant diferenciat si s'autoritza en una altra fase.

## 6. Seqüència recomanada de PR petites
- **PR A:** aquest paquet documental de reconciliació (sense funcionalitat ni migració, integrable després de revisió de links).
- **PR B (pendent):** proposta aprovada d'arquitectura claim + **una** migració SQL, test esquema i preflight a MySQL test; no reintroduir migració alternativa.
- **PR C (pendent):** serveis SIF i cobertura dirigida segons migració aprovada.
- **PR D (pendent):** guard/bridge i sis AJAX/JS només amb dependències revisades; migrar a `intranet/`, mai a `original/`; control de permisos i contracte DOM.
- **PR E (pendent):** flux SMTP, cancel·lació, reconciliació postcobrament i E2E. Mantenir flag off fins a la validació operativa.

## 7. Estat actual
- **DOCUMENTAT:** inventari Git verificat, diagrames parcials, traçabilitat inicial i bloquejos.
- **IMPLEMENTAT:** servei de cobrament existent a main; orquestració UC-012 i guard de pantalles **en #140/#224**, no integrats a main.
- **PROVAT:** comparació estàtica de hashes Git i esquema; **cap prova funcional executada en aquest paquet**.
- **VERIFICAT:** existència de fitxers/PR/CI i incompatibilitat d'esquema, no comportament runtime.
- **DESPLEGAT:** NO VERIFICAT.
- **PENDENT:** elecció arquitectura, integració segura, proves, E2E, SMTP i pròrrogues.
- **ENTREGA:** paquet documental per a revisió, **UC-012 NO-GO**.
