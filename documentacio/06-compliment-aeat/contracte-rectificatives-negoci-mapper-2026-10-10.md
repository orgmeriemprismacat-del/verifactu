# Contracte de rectificatives: decisió de negoci → snapshot → AEAT

> **Integració documental de la PR #526, sense execució PHP ni canvi de runtime.** Els controls proposats per al builder, línies mixtes, mappers i proves continuen a la branca de desenvolupament #526 fins validar-los. Aquest text és un contracte de disseny i un registre de mancances, no la descripció de funcionalitat ja integrada a `main` ni un GO de desplegament.

**Tall:** 2026-10-10. **Estat:** correcció defensiva de font fiscal a la branca `fix/aeat-rectification-immutable-origin-2026-10-10`; no acredita cap execució sobre PRE/PROD ni resposta AEAT TEST.

## 1. Tres procediments que no s'han de confondre

| Procediment | Fet desencadenant | Emissió | Efecte econòmic |
| --- | --- | --- | --- |
| Factura rectificativa R | Error substantiu de factura, import, servei, receptor o base amb obligació de document rectificatiu | Nova factura R amb número i registre alta propis; factura original immutable | **No** crea per si mateixa retorn, cobrament ni saldo |
| Subsanació de registre | Error corregible del registre AEAT, sense causa de nova factura rectificativa | Nou registre alta amb `Subsanacion=S` i `RechazoPrevio` acreditat; es conserva registre anterior | Cap moviment de diners |
| Anul·lació de registre | Alta indeguda segons la causa admesa | `RegistroAnulacion` i traça de l'alta original | Cap devolució automàtica |

L'operació de negoci de baixa, canvi de curs, descompte o correcció de receptor ha de decidir **separadament** si emet nova R, si rectifica un registre, si anul·la un registre i si origina retorn/compensació/cobrament. El nom d'un botó «anul·lar» no és una decisió fiscal.

## 2. Contracte canònic per a UC-074 → UC-005 → UC-001/009

1. **Classificació funcional (UC-074):** `reason_code` justificat, tipus R admès i aprovat, modalitat `DIFERENCIES` o `SUBSTITUCIO`, identificador de decisió, versió de política, fingerprint d'original i permís. **No** deduir R1 només del signe de l'import ni de la paraula «baixa».
2. **Font:** factura SIF i **alta AEAT immutable exactament de la mateixa factura**. Identitat `NumSerieFactura` i `FechaExpedicionFactura` coherents; el `source_fingerprint` ha de continuar vigent fins a l'emissió.
3. **Importació de dades:** `ManualRectificationPayloadBuilder` produeix `type`, `mode`, `billing`, `totals`, `lines` i `rectification.invoices[]` NORMALITZATS. No accepta camps natius `aeat_fields`, `aeat_header` ni `aeat_desglose` des de la petició.
4. **I / diferències:** `totals.total`, base i quota són el **delta signat**; `rectification.original_amounts` s'omet. Exemple d'original exempt 120 € i disminució 40 €: total R = -40 €, base = -40 €, quota = 0 €.
5. **S / substitució opció 1:** `totals.total`, base i quota representen el **valor final corregit**, no un delta. `rectification.original_amounts` representa els imports rectificats originals. Exemple d'original exempt 120 € i valor correcte 100 €: total R = 100 €, base = 100 €, `original_amounts.taxable_base=120.00`. La variació econòmica és -20 €, **no** l'import facial de la R.
6. **AEAT:** `FiscalSnapshotFactory → Prisma\\Sif\\Aeat\\FiscalMapper → RegistrationSnapshot → RecordFactory → XmlCodec` converteix el snapshot immutable en `TipoRectificativa=I/S`, `FacturasRectificadas`, `ImporteRectificacion` només per S, i `Desglose` agregat de les línies. El protocol AEAT no és l'autoritat per decidir el motiu de negoci.
7. **Emissió:** s'han de vincular original i R, guardar totes les línies, registre i cua; separar documents XML/PDF/QR dels moviments `payment_transaction` i `payment_allocation`.

**Font AEAT:** [FAQ VERI*FACTU, procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), apartats de rectificació per substitució i per diferències.

## 3. Seguretat del snapshot original

Quan hi ha snapshot AEAT original, **no** és vàlid llegir `BASE_IMPOSABLE`/`IVA_IMPORT` de la fila SIF i emetre aquestes xifres com `BaseRectificada`/`CuotaRectificada` si no coincideixen amb l'alta congelada. El builder verificat ara pren els imports del desglossament AEAT, compara les columnes emmagatzemades i falla tancat si difereixen. També comprova número/data de factura.

Les dades comercials originals poden tenir capçaleres comptables, però el registre AEAT congelat és la font per construir `ImporteRectificacion` una vegada existeix. Si la prova d'origen no és coherent o l'estat AEAT no és apte, no s'ha d'emetre ni remetre.

## 4. Escenaris PrisMa i contractes que encara falten

| Escenari | Dada de negoci imprescindible | Tractament / límit actual |
| --- | --- | --- |
| Baixa total o parcial d'un curs | Servei prestat, quantitat/part a rectificar, cobrament real, dret de devolució | Si s'aprova I, delta signat; retorn és UC-006/028 separat; **no** confondre S amb import de refund |
| Canvi de curs A → B, igual preu | Servei origen/destí, data i concepte | No declarar «sense efecte fiscal» només perquè `delta=0`; el builder actual rebutja total zero |
| Canvi A → B → C | Historial de factures R i fonts originals | Requereix política explícita de cadena i no reutilitzar idempotència d'A→B |
| Canvi CIF/raó social | Identitat incorrecta/correcta, motivació i elegibilitat | Pot requerir correcció documental sense canvi d'import; **no** inferir delta -original |
| Descompte posterior | Import/condicions originals i nous, línia i titular | Decidir fiscalment I/S; el reemborsament real és operació separada |
| Pack amb diferents cursos | Import, impostos i descompte **per component** | El builder actual crea una sola línia; NO està acreditat per perfils amb múltiples desglossaments |
| Grups i empreses | Receptor, participants, línies i imports per responsable | No convertir automàticament una baixa de participant en correcció de tota la factura |
| USOC amb dos pagadors | Dos titulars, factures i ledger separats | PR #522 rebutja S quan l'entrada és un delta negatiu; cal E2E per pagador |
| Regals | Comprador vs beneficiari | No duplicar factura al bescanvi; decidir correcció del receptor conscientment |
| Morositat / factura abans de pagament | Estat servei, base original i intent de cobrament | Impagament no comporta automàticament R3 ni abonament |

La [matriu de 94 variants de negoci](matriu-prisma-casos-reals-variants-postemissio-2026-10-10.md) ja és consultable al dossier de `main`; la PR [#520](https://github.com/orgmeriemprismacat-del/verifactu/pull/520) conserva el treball de procedència i revisió. La presència del document no equival a proves executades per a les 94 variants.

## 5. Límits d'abast que no s'han d'amagar

- El `main` de referència disposa d'un `ManualRectificationPayloadBuilder` **mono-línia**. Aquesta branca de PR incorpora **una ruta explícita i limitada** `fiscal_lines[]` amb `fiscal` concordant, identificador `reference` i alta original AEAT immutable. Només s'admeten `EXEMPT + E1-E8` i línies gravades classificades `GENERAL/TAXABLE/SUBJECT/VAT + S1/S2`; no s'accepta `aeat_fields` ni `aeat_desglose` del client. Això no equival a orquestrar automàticament els participants, packs o grups.
- `type=R1` per defecte és una decisió insegura en qualsevol flux que no passi per la classificació UC-074; requereix bloqueig/consum de decisió estricte abans d'habilitar totes les superfícies d'emissió.
- La substitució amb total final zero segueix bloquejada, incloses correccions només de dades que no puguin expressar-se amb valor facial no zero segons la política.
- La política `EXEMPT + E1` acreditada té reforços pendents a la PR [#501](https://github.com/orgmeriemprismacat-del/verifactu/pull/501), i l'exclusió operativa R2/R5 a la PR [#510](https://github.com/orgmeriemprismacat-del/verifactu/pull/510).
- No eliminar ni reubicar fonts `codi-drive/`/originals fins que l'auditoria de cada UC hagi identificat consumidors reals i migració de rutes.

## 5.1. Contracte opt-in `fiscal_lines` (branca #526; PENDENT de validació runtime)

Només la via explícita del constructor manual/UC-005, amb `fiscal` i `fiscal_lines` i un registre alta original immutable recuperat del servidor. **No** deduir línies de `amount` ni confiar en un desglose AEAT aportat pel navegador.

| Camp | Condició |
| --- | --- |
| `reference` | Identificador idempotent únic d'aquesta correcció |
| `type` | Tipus R explícit provinent de la classificació UC-074; sense R1 implícit en el contracte multilínia |
| factura original | Alta AEAT immutable vinculada a una factura original F1; altres orígens no acreditats |
| `fiscal` | Total d'import base, base, quota i import final amb precisió 2 decimals |
| `fiscal_lines[]` | De 1 a 100 línies amb concepte, base, quota, import i classificació fiscal explícita |
| `tax_code` / `tax_regime_key` | Clau de dos dígits a cada línia; mai inferida a partir de la fiscalitat d'una altra línia |
| `EXEMPT` | `exemption_reason=E1..E8`, `iva_pct=0`, `iva_import=0` |
| `GENERAL/TAXABLE/SUBJECT/VAT` | `tax_qualification=S1/S2` explícita, sense causa d'exempció |
| Totals | Suma exacta de totes les línies = `fiscal.import_base/taxable_base/iva_import/total`; `base+iva=total` en cada línia |
| Capçalera amb classificacions diferents | `iva_regim=MIXED`, `iva_pct=0.00` com a marcador **intern**, sense `exemption_reason` de capçalera |

En una capçalera `MIXED`, `IVA_PCT=0.00` no significa que no existeixi IVA: els impostos són per línia. L'AEAT rep la classificació dels `DetalleDesglose`; la capa PDF, els reports i qualsevol exportació no poden presentar el marcador de capçalera com a tipus fiscal global efectiu. **Aquesta verificació documental/PDF encara no està acreditada**.

Totes les quantitats del bloc `fiscal` s'han de rebre com a decimals amb un màxim de dues posicions **abans** de la normalització del constructor; un import de tres decimals és rebutjat i no arrodonit.

Les línies utilitzen import net corregit (descompte ja incorporat); no s'admeten imports amb més de dos decimals, causes implícites o camps desconeguts. No hi ha tractament per `NOT_SUBJECT/N1/N2` fins acreditar persistència i mapper específics. `source_type/source_id` continuen relacionant les línies amb la factura original: manca el vincle fiable **per inscripció/participant i línia d'origen** per als perfils de pack/grup.

Aquest nou contracte disposa de proves unitàries i fixture MySQL proposades, però no s'ha executat encara una prova runtime positiva. No habilitar `fiscal_lines` a la UI fins validar UC-074, permisos, documentació fiscal, control d'identitat i el read-model del PDF.

## 6. Evidències i portes de tancament

**Prova local sense MySQL (per executar):** `php sif/tests/run-rectification-aeat-contract-pure.php`. Comprova builder, integritat d'origen, mapper, `RecordFactory` i XML per I/S. Que existeixi el runner **no** vol dir que hagi passat.

**Test E2E necessari (NO ACREDITAT):** a `sif_test`, emetre F1 real → guardar alta → acceptació AEAT TEST → classificar UC-074 → preview/confirm UC-005 → F1/R4 I i F1/R4 S separadament → comprovar `factura`, línies, relacions, `factura_rectificacio`, `factura_registres`, cua, XSD/XML, transport i resposta AEAT → PDF/QR custodiats → reintent i comprovació idempotent → conciliació de moviments econòmics separada. Completar després `sif_pre` i intranet `intra_pre` amb dades sintètiques i evidències.

**Evidència de producció:** NO-GO fins que s'executin aquestes portes en entorn real controlat i es revisi fiscalment cada perfil activat.
