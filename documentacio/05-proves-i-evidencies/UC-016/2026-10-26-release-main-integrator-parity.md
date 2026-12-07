# UC-016 · Auditoria de paritat del release SIF/WEB entre main i la integradora

**Tall verificat el 26/10/2026** · `main@c9cea28632b15d041b5e1bd3fd20cf9daa1f6a45` · integradora `#1099@701d17a22eb9cf5f3315e412dcbe052151b95132` · candidata acotada `#1312` (derivada de #1099).

Aquest és un **inventari de només lectura** per a reconciliació del front integrador, no una ordre d'executar DDL, importar fitxers d'altres UC ni desplegar. La comparació de GitHub mostra 32 commits nous de main fora de #1099, que és DRAFT i `mergeable=false`. No es força el merge de main des de #1312.

## Resultat de comparar manifests

| Manifest | main | #1099/#1312 | Main-only | Integrator-only | Unió |
|---|---:|---:|---:|---:|---:|
| `sifFiles` | 1071 | 1053 | 23 | 5 | 1076 |
| `webFiles` | 128 | 128 | 0 | 0 | 128 |
| `webRuntimeFiles` | 678 | 683 | 2 | 7 | 685 |

Cap llista no té duplicats. Blobs de manifest: main `1f7275932d5d82f162a2c9b657c4e6250f5b38bd`; #1099 i #1312 `9bf5e22de62d203a7221dd94f8a26eaa7171d78f`.

### Main-only SIF: onze fitxers **absents físicament** de #1099

- `public/uc130-checkout.php`
- `src/Service/Uc130BillingConsentService.php`
- `src/Service/Uc130CheckoutLaunch.php`
- `src/Service/Uc130CourseCheckoutConsumer.php`
- `src/Service/Uc130CourseCheckoutContext.php`
- `src/Service/Uc130CourseReceiptScope.php`
- `src/Service/Uc130LegacyCheckoutOwnershipGuard.php`
- `src/Service/Uc130CheckoutWaitLimits.php`
- `src/Service/Uc130ReceiptFence.php`
- `src/Database/WebInvoiceRelationOutboxMigrationGuard.php`
- `database/migrations/2026_10_14_000000_prepare_web_invoice_relation_uuid_compat.sql`

**No** afegir només les onze rutes al manifest sense copiar fonts revisades i comprovar dependències. Pertanyen sobretot a UC-130 i al front de projecció WEB, no a una modificació funcional autoritzada per UC-016. El front propietari ha de promocionar-les selectivament de main, conservar-ne els blobs i controlar-ne el cablejat.

### Main-only SIF: dotze fitxers **ja presents** a #1099, byte-idèntics a main, però no declarats al manifest

- `database/migrations/2026_10_12_000015_group_school_payer_assumption.sql`
- `database/migrations/2026_10_12_000016_group_school_administrative_evidence.sql`
- `database/migrations/2026_10_24_000001_uc023_fiscal_approval.sql`
- `public/api/groups/school-payer.php`
- `src/Repository/PackRecipientCommercialPartyLockedPreviewRepository.php`
- `src/Repository/Uc023FrozenFiscalApprovalRepository.php`
- `src/Service/GroupSchoolPayerTakeoverCommitService.php`
- `src/Service/PackRecipientCommercialPartyMutationGuard.php`
- `src/Service/PackRecipientCommercialPartyPreparation.php`
- `src/Service/PackRecipientCommercialPartyReferenceGuard.php`
- `src/Service/PackRecipientHistoricalAllocationProjection.php`
- `src/Service/PackRecipientSubsequentReceiptLedgerPolicy.php`

La ruta declarada i la migració executada són estats diferents: **cap DDL no s'ha executat** amb aquesta auditoria. El responsable del manifest ha d'afegir les rutes preservant les cinc entrades SIF exclusives de la integradora.

### WebRuntime main-only

`inc/PayPackReturnContext.php` i `inc/PayPackStatusClient.php`: **ambdues fonts presents** a la integradora amb blobs idèntics a main, però mancants de la llista `webRuntimeFiles`. Preservar les set rutes exclusives de la integradora quan es reconcilïi l'inventari.

## Contracte de sortida del front de release

1. Revalidar el HEAD de main i #1099 immediatament abans de qualsevol reconciliació; els SHA anteriors són un tall fixat.
2. Distingir els onze fitxers físicament absents dels catorze presents sense declarar (dotze SIF, dos WEB-runtime); no confondre una ruta declarada amb una font disponible.
3. Portar únicament els blobs de main que realment falten, amb procedència i dependències; **no** copiar `original/` o `codi-drive/`, no generar stubs.
4. Unir additivament manifests sense esborrar les cinc rutes SIF i set WEB-runtime que aporta #1099.
5. Reexecutar builder estricte `--require-complete`, inventari físic/no-duplicats i suites PHP/Node del release.
6. Integrar la PR #1312 després d'actualitzar-ne la base de forma segura i autoritzada, conservant els canvis d'altres fronts. Després validació E2E a DEV, com a fase separada.

## Estat

- **UC-016:** quatre runners natius amb 61/61 PASS locals, més runner del projector de 15 escenaris encara pendent d'executar en la versió vigent; workflow propi afegit a #1312, però GitHub Actions no consta executat.
- **Release global:** NO-GO acreditat mentre faltin les onze fonts a la candidata i el manifest sigui incomplet. Aquesta anàlisi no certifica tota la resta del release ni el builder.
- **Operacions realitzades:** auditoria de lectura, documentació i workflow; sense merge, DDL, FTP, flags, Redsys ni deploy.
