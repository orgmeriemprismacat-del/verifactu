# UC-088 — Canonicalitat NIF al planificador pur PACK (18/10/2026)


> **CONCILIACIÓ SELECTIVA SOBRE MAIN VIGENT (18/10/2026):** `main@ad46034fa540eb50013149d2db46b833623e7eac`. La PR #1164 s'ha reconstruït amb `git tree` nou i un únic pare `main`, sense merge ni canvi del contingut funcional; commit inicial reconciliat `484fd687531da62c396a5a22234f2ba91661c248`. 3 paths originals, blobs preservats; planner 3de5b27da26237a352190173a1862d5cd2b39e52; test d1a64295b39756bf5e456190c90159e378fba051. L'HEAD previ ha quedat preservat en una branca `archive/` específica. El compare posterior a la reconstrucció era **1 commit davant / 0 darrere** i cap path aliè. Aquesta anotació **SUPERADA PARCIALMENT** les bases històriques citades més avall, que es conserven com a procedència. Ni aquests commits ni la reconciliació acrediten la suite PHP completa, MySQL/REDSYS/AEAT/SMTP/HTTP ni desplegament; la UC-088 multireceptor continua NO-GO.

**Base revalidada:** `main@2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Abast:** només el contracte de partició pur, la regressió i aquest dossier. **UC-088 multireceptor: NO-GO.** Aquest lot no habilita un executor N F1/1 CHARGE, ni un gate, ni un tipus nou d'identificació fiscal.

## Decisions, abast i dependències

- [Registre de decisions](../../../00-control/01-governanca/registre-decisions.md), [DEC-UC088-PAGAMENT-CONJUNT-MULTIRECEPTOR-2026-10-16-01](../../../00-control/01-governanca/DECISIONS-UC088-PERIMETRE-MULTIRECEPTOR-2026-10-16.md): un cobrament real pot correspondre a N factures fiscalment legítimes, amb assignacions exactes i **un únic CHARGE**; **PENDENT VALIDACIÓ FISCAL** dels receptors i casos.
- [DEC-UC087-DADES-FACTURACIO-2026-10-16-01](../../../00-control/01-governanca/DEC-UC087-DADES-FACTURACIO-2026-10-16.md): el país no acredita tipus documental; el contracte NIF que avui admet el mapper SIF és **9 caràcters ASCII alfanumèrics**, mentre `IDOtro` continua amb gate OFF/pendent de classificació. Aquesta comprovació és sintàctica i **no prova el NIF ni l'adequació censal**.
- [DEC-FRAC i decisió PACK/GRUP](../../../00-control/01-governanca/DECISIONS-FRACCIONAMENT-2026-10-11.md): import/propietat real de cada lot i no duplicar cobraments. Receptor fiscal diferent de pagador, alumne i responsable.
- **Variant amics APARCADA** (#948); llibres històrics d'una altra societat (#UC-098), venda actual inactiva. Cap canvi en aquests canals.

## Defecte i correcció defensiva

El planificador **pur i encara desconnectat** `sif/src/Service/PackMultiRecipientReceiptPartitionPlanner.php` a main, blob `a1d2ec6f39caf9902603212b1f1ad979feae1821`, acceptava `recipient_key=NIF:ABCDE` i `NIF:ABCDEFGHIJ` per la regex `/^NIF:[A-Z0-9]{5,20}$/D`. El guard consentiment fiscal propietari de #856 ja exigia 9 caràcters, igual que el seu lector `sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php` **només a la PR #856**, blob `d7c873823bb45f4bbcb36727bd79c14fbe32f39d`; `main` mantenia `{5,20}` al lector. No es promociona ni duplica aquell fitxer reservat.

**Delta del planificador:** únicament exigeix ara `/^NIF:[A-Z0-9]{9}$/D` per a cada bucket congelat. Exemples rebutjats: NIF curt/llarg, espais, minúscules i `IDOtro:`; les claus de nou caràcters ja autoritzades mantenen el seu ordre d'inscripció, repartiment de cèntims i clau idempotent. **No** es classifiquen documents estrangers ni es verifica el dígit de control/cens; `NIF:` és només el camí tècnic actual.

**Regressió:** `sif/tests/Unit/PackMultiRecipientReceiptPartitionPlannerTest.php::testRejectsNonCanonicalOrForeignRecipientKeysBeforePlanning` amplia el runner existent `php sif/tests/run-pack-multi-recipient-no-db.php` sense canviar-ne el bootstrap o workflow `.github/workflows/uc015-pack-multi-recipient-preflight.yml`. La nova prova comprova els errors 422 i el resultat 1 CHARGE dels identificadors vàlids, inclòs `NIF:B12345678`.

## Recorregut, persistència i recuperació

`WEB/PAY → intent Redsys signat → snapshot/conformitat fiscal → SIF locked coverage (#856) → PackMultiRecipientReceiptPartitionPlanner::plan() → executor N F1/1 CHARGE (encara absent)`.

Aquest component **no cobra ni factura**. Retorna una proposta amb `existing_invoice_allocations`, `new_invoice_partitions`, `enrollment_allocations`, `required_charge_count=1` i repartiment exacte de cèntims. Un `recipient_key` no canònic provoca **422 abans d'obtenir pla**, sense un canvi de saldo ni documents. Un cobrament bancari ja realitzat que requereixi revisió s'ha de conciliar al worker existent; aquest planner mai no inventa un segon cobrament ni modifica el resultat de callback.

La implementació futura requerirà, dins de transacció, `payment_transaction`, `payment_allocation`, `factura`, `factura_linia`, `factura_registres`, `operation_line_invoice_link`, `fact_rels`, cues fiscal/outbox i recuperació documental, **sense donar-los per integrats per l'existència del planner**. Notificacions/PDF/QR/AEAT/visibilitat individual continuen dependències.

## Matriu de fitxers i procedència

| Fitxer | SHA a main abans del delta | Estat/acció |
| --- | --- | --- |
| `sif/src/Service/PackMultiRecipientReceiptPartitionPlanner.php` | `a1d2ec6f39caf9902603212b1f1ad979feae1821` | **Adaptat** defensivament en aquesta branca, cap executor |
| `sif/tests/Unit/PackMultiRecipientReceiptPartitionPlannerTest.php` | `112457f38fa1bd8d00a28097d681ac19a73f2c24` | **Adaptat**: test negatiu additiu |
| `sif/src/Repository/PackMultiRecipientLockedCoverageRepository.php` | `52ffe9971295f93bd71b7b3e9d480428f7067e75` | **Pendent promoció #856** del guard de 9 caràcters, NO TOCAT |
| `sif/src/Service/PackMultiRecipientAtomicResultGuard.php` | `a2b0dd191120aede33dd68088f5b87ba4cab7fc6` | **Ja consolidat com a guard pur**, no executor |
| `sif/src/Service/SharedSingleRecipientWorkerBoundary.php` | Integrada de #962; enduriment nou a #1144 DRAFT | **Pendent integració #1144**, NO TOCAT |
| `sif/src/Service/SharedReceiptFiscalDocumentReader.php` | `8d9536a8868a76844280c96f61b2b575a4967783` | **Ja consolidat**, també reservat en PR #976; NO TOCAT |
| Codi de canals `web/`, `original/`, `codi-drive/` | Vegeu dossiers UC-088/00 i UC-088/04 | **Cap promoció**: aquest delta és només una frontera SIF, origen històric no autoritza fiscalitat nova |

**SUPERADA PARCIALMENT** la interpretació de la regex `NIF:{5,20}` com a acceptable per al planificador de NIF actual. El format estranger `IDOtro` **no** està superat ni aprovat; continua bloquejat. No copiar el document #932 (SHA històrics superats) sense revalidació.

## Evidència separada i gates

- **Verificat estàticament en GitHub:** els blobs de main i de #856 i els noms reals de les classes; patrons i cobertura del test afegit; el workflow actual ja enumera el fitxer del planificador i executa el runner pur per aquest camí.
- **PHP 8.4.24 local aïllat:** script de contrast de l'expressió de la mateixa forma, **9/9 PASS** i lint de l'script PASS. **NO** és execució del runner ni classe de producció sobre checkout complet.
- **NO EXECUTAT:** `php sif/tests/run-pack-multi-recipient-no-db.php` contra el HEAD, suite PHPUnit/MySQL, concurrència/rollback, Redsys, HTML/HTTP, XML/AEAT, PDF/QR, correus/outbox, DEV/PRE/PROD, verificació de dades reals. Respectat ajornament de proves d'entorn.
- **NO-GO:** falta constructor/congelació de receptor per inscripció, integració selectiva #856/#1099, executor N noves F1 i una sola transacció econòmica, política fiscal i acceptació; cap merge/desplegament/FTP/migracions/flags.

**Cap fitxer d'un front competidor, `original/` o `codi-drive/` modificat.**
