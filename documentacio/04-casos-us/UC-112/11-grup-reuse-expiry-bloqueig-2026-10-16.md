# UC-112 · Reutilització especialitzada de Redsys i caducitat — 16/10/2026

> **HISTÒRIC DE DEFECTE (16/10/2026):** Estat RED del tall anterior, **SUPERAT PER** la promoció selectiva del control UTC a la PR de consolidació d'UC-112. Preservem proves, orígens i SHA històrics. Vegeu [l'estat vigent](20-integracio-selectiva-grup-pack-2026-10-16.md); els resultats de main antics no descriuen el runtime corregit.


**Tall verificat:** `main@ef5b841bb1c6ae5a734bf4e6fd6fdaed95e86be1` (GitHub), amb la correcció genèrica #875 integrada (commit `46439fa7fc3927cc236812608a6ee2fd4a27fe32`).
**Estat:** revisió estàtica del runtime i regressions dirigides preparades; **NO-GO** per a la garantia uniforme de reús de pagament. No s'han fet merge, desplegaments, DDL, flags ni cobraments.

## Defecte i límit demostrable

L'endpoint signat `sif/public/api/redsys/group-intent.php` (blob `8bc144196a0b9b109a40568703895cbadd2c4dc6`) acaba cridant `RedsysGroupPaymentIntentService::create()`. Quan `findUnnotifiedBySource()` troba una intenció, el servei pot retornar `reuseIntent()` sense passar per `RedsysPaymentIntentService::create()`. El creador genèric de main (blob `4093537bfbc757ba503a2fcd16ba0f6ec28ec658`) ja comprova estrictament la caducitat UTC, però **aquest guard no governa el reús GRUP**.

Al blob canònic de GRUP `97df39103957c7d6090bc76d415f43a003690522`, `reuseIntent()` interpreta `EXPIRES_AT` amb `DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', ...)`, **sense timezone UTC explícita ni roundtrip `format() === input`**. Un calendari impossible com `2099-02-31 10:00:00` es normalitza a març, i un host en una zona diferent d'UTC pot considerar vençuda una hora UTC futura. No s'afirma que l'endpoint GRUP ordinari provoqui aquests valors: actualment aquest endpoint **no transmet** `expires_at`, i per aquest productor les intencions noves poden tenir un `NULL` històric. La política de TTL obligatori és una decisió funcional diferent, encara no aprovada.

**Dependència de propietat:** les PR #852 i #862 modifiquen `sif/src/Service/RedsysGroupPaymentIntentService.php` per altres guardes. No s'ha modificat el runtime des d'UC-112. La correcció s'ha de reconciliar en un sol front i preservar el guard escolar, l'outbox i els controls de confirmació.

## Proves de regressió a la branca UC-112

- `sif/tests/Unit/Uc112GroupIntentReuseExpiryTest.php`: 7 casos purs sobre el reús (calendari invàlid, timezone no UTC, futur correcte, vençut, `NULL`, `REVIEW`, snapshot divergent).
- `php sif/tests/run-uc112-group-intent-reuse-probe.php`: executa aquests casos de forma independent; **no s'ha afegit al CI verd** perquè dues regressions han de continuar fallant fins a la correcció del codi de producció.

**Evidència anterior aportada:** en una reproducció aïllada dels mètodes PHP, 5 PASS / 2 FAIL (calendari i timezone); aplicant el canvi UTC estricte només sobre aquella reproducció, 7 PASS / 0 FAIL. Aquests resultats **no són execució de la classe completa del repositori**. GitHub Actions de les 13 regressions genèriques va registrar jobs sense passos; no és una fallada funcional certificada. PHP sobre el checkout complet, MySQL/Redsys/DEV/PRE/E2E: **NO EXECUTAT** en aquest tall.

## Comparació d'altres variants

| Variant | Blob de main | Estat temporal al reús especialitzat |
| --- | --- | --- |
| GRUP | `97df39103957c7d6090bc76d415f43a003690522` | No UTC explícit ni data estricta; propietat compartida #852/#862 |
| PACK | `188bfcb1ee149020ea357bf22d44d1a75ca15f13` | `existingIntentResult()` usa timezone implícita sense roundtrip |
| REGAL | `92e5db79379bc1079f06e434621b00c24b7ae73e` | Reús i `newExpiry()` amb timezone implícita; validar amb UC-017 |
| CURS | `f9cef8d569831ab192a66012d334d99e9e03190a` | UTC explícit al reús revisat, però falta roundtrip estricte |
| Genèric | `4093537bfbc757ba503a2fcd16ba0f6ec28ec658` | UTC i data estricta integrats per #875, **no reimplementar** |

No assumir que la timezone del hosting és UTC. Tampoc assumir que un drift de format implica automàticament un cobrament real incorrecte.

## Criteri de continuació

1. Reconciliar els guardes de #852/#862 amb el control temporal, sense restaurar sistemes fiscals legacy.
2. Provar GRUP/PACK/REGAL/CURS i casos de reús després de facturació/callback, preservant `REVIEW` i la recuperació.
3. Aplicar la regla funcional de UC-115 del 16/10: cursos ordinaris sense aforament limitat **no** necessiten reserva universal i UC-115 no bloqueja P1. Jornades/tallers realment limitats continuen sense GO fins validar capacitat.
4. El criteri d'UC-106 de conservar matrícula/IDPAG sense caducitat automàtica està documentat a #933 però no es tracta com a implementació integrada mentre aquella PR continuï oberta; mai equiparar matrícula a venciment de la intenció TPV.
5. Demanar evidència PHP/MySQL/CI i eventual E2E d'entorn abans de declarar UC-112 acabada.

**Traçabilitat:** `AGENTS.md`, registre i protocol de decisions, fitxes històriques preservades i `documentacio/04-casos-us/UC-112/README.md` de la mateixa PR. Aquesta fitxa és un annex de revalidació, no substitueix l'històric ni aprova un TTL nou.

## Evidència d'execució incorporada a UC-112 — 16/10/2026

**SUPERADA PER aquesta evidència** la qualificació anterior «només mètodes reproduïts, classe completa no executada» per a la prova **unitària aïllada de GRUP**. S'ha reconstruït localment el fitxer íntegre de `main`, verificat amb Git blob SHA `97df39103957c7d6090bc76d415f43a003690522`, juntament amb el test publicat `ffdce73613a6a57634e5791383d2f3b6ea6acd28` i el runner `90ff4981a2281ddc2746a539e2b5177a1dda6240`. Amb PHP CLI 8.4.24, mètode real `reuseIntent()` invocat mitjançant Reflection i suport aïllat equivalent (no tota la infraestructura d'aplicació): **5 PASS / 2 FAIL, exit 1**, concretament data impossible i timezone. Sobre **còpia temporal** d'aquest mateix servei amb UTC explícit i comparació `format() === raw`, **7 PASS / 0 FAIL, exit 0**, més lint PHP PASS. Les dues branques propietàries #852 i #862 també conserven el guard original sense corregir, comprovat pels seus blobs de servei. No s'ha fet cap commit de runtime ni cap merge.

Evidència estructurada: [`2026-10-16-grup-reuse-expiry-offline.json`](../../../05-proves-i-evidencies/UC-112/2026-10-16-grup-reuse-expiry-offline.json).

**NO EXECUTAT:** les 13 regressions genèriques del runner UC-112 contra el checkout real, la ruta `create()` completa, MySQL, Redsys, HTTP, confirmació fiscal, DEV/PRE, E2E i els jobs CI amb steps. Un FAIL esperat de test RED no equival a error de producció bancària acreditat. Aquesta evidència tampoc autoritza un TTL nou per a la intenció GRUP ni reobre UC-115 ajornada.
