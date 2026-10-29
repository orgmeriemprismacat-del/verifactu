# UC-014 — Revalidació del recorregut després de cinc fusions a main (16/10/2026)


> **Revalidació FINAL DE CODI · 16/10/2026:** posterior a la fotografia de les cinc fusions: #947 fusionada com `94c00768ee1e04074305431adf3d19035f5b4e6d`; #951 fusionada com `7953aaea0cf8ab52aa799a7030ce5b412f9967b9`. La PR #952 afegeix el contracte estricte del productor de notificacions CURS i aquest dossier de tancament del desenvolupament. **Quan #952 sigui `merged=true`, cap dels tres blocs de codi identificats quedarà en una PR pendent de promoció.** El recorregut funcional ordinari està cobert pel codi integrat, pendent únicament de qualificació/acceptació operativa i d'eventuals defectes que es detectin després. Les referències inferiors que descriuen #947/#951/#952 com a pendents corresponen a un tall anterior i són **SUPERADES PER aquesta addenda**. No s'han executat proves.
>
> **Criteri acordat:** `desenvolupament complet` és diferent de `verificat` i `desplegat`. No utilitzar la manca d'evidència E2E, migració #838 sense aplicar, flags OFF, SMTP/AEAT pendents o el codi d'altres UC per reobrir automàticament el desenvolupament ordinari de CURS.


> **Actualització seqüencial de fusió (16/10/2026):** #947 ha passat a **merged=true**, `main@94c00768ee1e04074305431adf3d19035f5b4e6d`. La seva correcció cURL/billing/lector PAY està integrada. Les referències inferiors de la fotografia inicial que encara descriuen #947 com a oberta queden SUPERADES PER aquesta actualització. La correcció de notificacions terminal #951 i l'enduriment del productor #952 són encara PRs en curs d'integració en aquest tall. No s'han executat proves, migracions, FTP, ni flags.


**Tall verificat de GitHub:** `main@ec5b776ce2a7c9146a2577744c2adc0c705aa092`, arbre `ef30c7839be01d49e049a98bdf40d98f4b5be69d`. Aquesta nota revalida **integració de codi**, no l'execució del recorregut econòmic. Les proves romanen expressament ajornades mentre no hi hagi codi publicat als entorns autoritzats. La versió de `main` no és equivalent a PROD.

## 1. SHA de les PR fusionades i què ha canviat

| PR | Merge SHA | Estat tècnic actual |
| --- | --- | --- |
| #949 | `d5357ec7d10e2c90b33c91283d8d4b0c29c85d72` | PAY valida credencials de comerç abans de crear intenció SIF i visualitza l'import de cobrament autoritzat sense float. |
| #835 | `3563a81dd50bb685c123d277e6b64abcdc294973` | Cèntims, línies de descompte i repartiment acumulatiu (inclòs rebut mixt) incorporats als serveis fiscals. |
| #838 | `9539fa74eddb3e400434df3e6d68ed56f3698fe5` | Writer/outbox WEB–SIF, worker CLI i migració SQL additiva **només versionada**, no executada. |
| #875 | `46439fa7fc3927cc236812608a6ee2fd4a27fe32` | `DS_ORDER` exacte al consumer callback i rebuig de reús d'intencions genèriques caducades. |
| #909 | `ec5b776ce2a7c9146a2577744c2adc0c705aa092` | Worker SMTP CURS prepara configuració/HTML/text abans de reclamar PENDING; no confirma entrega. |

A més, #812/#898/#901/#904/#913 ja consten integrades al tall. La [PR #947](https://github.com/orgmeriemprismacat-del/verifactu/pull/947) **continua oberta en draft**: la correcció addicional al retorn de `curl_setopt_array` NO és a `main`. No recrear la seva implementació en un altre lot.

## 2. Recorregut i autoritats

`InscripcioCurs`/WEB i autoritat de preu → `PagamentCursAutomatic` → `/confirmarFacturacioAuto/` amb confirmació fiscal server-side → `/efectPagAuto/` amb token/DB guard → client PAY HMAC/TLS → `/api/redsys/course-intent.php` i `RedsysCoursePaymentIntentService` → Redsys signat i callback SIF → journal/cua/worker → `RedsysCourseSettlementHandler`, factura existent o nova cobertura, `payment_transaction` i `payment_allocation` → projecció de `inscripcions.PAGAMENT` i outbox WEB `fact_rels` (només quan s'habilitin els flags i la migració) → outbox CURS i worker SMTP → retorn del navegador amb selector opac i consulta d'estat SIF.

L'URL OK del banc continua sense provar liquidació. Un reintent o error de WEB/SMTP no autoritza un nou `CHARGE` ni factura. El saldo acadèmic i la cobertura fiscal són diferents. Segons DEC-FRAC-2026-10-11-01..06, hi pot haver múltiples rebuts/factures; es conserva la factura vàlidament preemesa i es factura només el descobert quan pertoqui.

## 3. Estat de fitxers canònics després de les fusions

| Fitxer o servei | Estat |
| --- | --- |
| `web/pagina_efectuar_pagament_automatic.php` | JA INTEGRAT #949, blob `0b98f5f6588dcda8f0381b8480ff15d5858a9fc3`. |
| `sif/src/Service/CourseInstallmentDiscountComponentsAllocator.php` | JA INTEGRAT #835, blob `b8edb7b2066f0a43315401e05b542e035fe571a7`. |
| `sif/src/Repository/InvoiceRepository.php` | JA INTEGRAT #838, blob `5b988e6b8e0ff79b30ffc26389d732c21689f100`; outbox condicionada a flag. |
| `sif/database/migrations/2026_10_14_000001_add_web_invoice_relation_outbox.sql` | JA VERSIONADA #838, blob `fe9ec542e9e3151a0d9a6b2a3fc86de6923be092`, **no aplicada**. |
| `sif/src/Service/RedsysCallbackService.php` | JA INTEGRAT #875, blob `fbbbe4430615c08f9d7e659bae877c82e54a1221`. |
| `sif/src/Service/RedsysPaymentIntentService.php` | JA INTEGRAT #875, blob `4093537bfbc757ba503a2fcd16ba0f6ec28ec658`. Compartit amb #852 en branca. |
| `sif/scripts/process-course-notification-outbox.php` | JA INTEGRAT #909, blob `ed68b2143cd2d897332975106e3012a74baa1c1e`. [Límit conegut i canvi posterior proposat](../UC-058/2026-10-16-consulta-terminal-curs-sense-smtp.md). |
| `web/SifRedsysCourseIntentClient.php` | Client estricte de #913 JA INTEGRAT, però l'enduriment de `curl_setopt_array` segueix **PENDENT #947**. |

Els fitxers `original/` i `codi-drive/` es conserven intactes. La comparació històrica amb fonts WEB/PAY de l'auditoria del 14/10 continua útil per procedència, no com a codi que cal restaurar. La diferència del codi canònic actual respecte a legacy no implica defecte.

## 4. Correccions i deutes separats

**Codi publicat en altres fronts però no necessàriament integrat:** #947 (client cURL) i #902 (transport PACK/REGAL fora del CURS ordinari). La consulta read-only de notificació CURS `SENT/SENDING/FAILED/CANCELLED` sense necessitat de preparar SMTP és una correcció nova a la branca d'aquest dossier: no es compta com integrada. No duplicar l'emissió, la custòdia fiscal ni els workers.

**Configuració i BD posteriors:** revalidar l'host WEB-DEV→PAY-DEV, el contracte de secrets independents WEB/SIF, dades sintètiques `web_dev`/`sif_dev`, migració additiva de #838 i `web.fact_rels`, flags `SIF_WEB_FACT_RELS_OUTBOX_ENABLED`/`SIF_WEB_FACT_RELS_WORKER_ENABLED` (per defecte OFF), tall Redsys i drenatge legacy, credencials sandbox, cron/worker CLI, SMTP redirigit a QA i custòdia PDF/QR. El dump històric poblat del 13/10 no autoritza cap bootstrap ni backfill indiscriminat.

## 5. Evidència i acceptació

- **Revisió estàtica:** estat merged=true de les cinc PR, blobs principals presents a `main`, lectures dels serveis i rutes. No equival a prova d'execució.
- **Proves executades aquesta continuació:** **NO EXECUTAT**, per ajornament expressament indicat per la responsable. Les regressions i els tests MySQL/Redsys/SMTP dels diferents fronts continuen versionats per a la fase autoritzada.
- **Verificació d'entorn, migracions, desplegament i activació:** **NO EXECUTAT**.
- **Criteris per acabar UC-014:** reconciliar #947, executar regressions en executor segur quan es permeti, recorregut HTTP real CURS amb import/descomptes/fraccions/factura preemesa, callback/replay/recovery, comprovacions ledger→WEB, outbox/SMTP/PDF i validació separada d'AEAT quan pertoqui.

**Conclusió:** CODI DE LES CINC PR INTEGRAT A `main`, però UC-014 encara **OBERTA i NO-GO operatiu**. La documentació datada abans del 16/10 que descriu #835/#838/#875/#909 com a no integrades queda **SUPERADA PER aquesta revalidació d'estat**; se'n preserven decisions i històric.

## 6. Criteri de tancament de DESENVOLUPAMENT, separat de les proves

Per instrucció expressa de la responsable, **les proves i l'evidència dels entorns WEB-DEV/PAY-DEV/PRE/PROD no són una precondició del tancament del desenvolupament** mentre el codi no s'hagi publicat. Tampoc ho són executar migracions, activar el cutover Redsys, enviar correus, processar cron o demostrar AEAT. Aquests són gates d'operació posteriors, no programes que falten desenvolupar.

Encara sí que són pendents de **consolidació de codi** les PR:
- **#947:** fallada de configuració cURL abans del transport, resposta fiscal `billing` opcional però validada abans del retorn, inicialització de `$vistaPag`, SQL per IDPAG sense doble i absència d'`echo` en error de duplicat.
- **#951:** consulta informativa d'estat terminal CURS sense dependències SMTP ni WEB, preservant el claim exclusiu de PENDING.
- **#952:** productor d'outbox de CURS amb `IDPAG`/`ID_INSC` canònics, DS_ORDER exacte, cèntims sense float i UUID fiscal/econòmic validat.

**Condició per declarar el desenvolupament complet a `main`:** comprovar que les tres PR s'han fusionat amb els seus blobs i sense sobreescriure la feina dels altres fronts, actualitzar aquest tall, i no identificar altres absències de codi en el recorregut ordinari UC-014. Els fitxers i proves ja versionats s'executaran quan la responsable autoritzi la fase d'entorn. Sense cap fusió implícita en aquesta addenda.
