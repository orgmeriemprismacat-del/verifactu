# UC-023 — Matriu fiscal VERI*FACTU / SIF: requisit → responsabilitat → codi → prova

**Tall de codi:** `main@6a92f061ab17684dd98edcfbee0cf2b31fc5a7f7`, 29/10/2026. **Qualificació:** documentació tècnica i de compliment *pendents de validació fiscal i d'entorn*, no dictamen tributari ni certificació. La UC-023 **no té una declaració responsable individual**: depèn del document i de la versió del SIF global. Aquest annex no habilita rutes, BD ni AEAT.

## 1. Fonts oficials i jerarquia

1. [RD 1007/2023, text consolidat BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2023-24840): requisits dels SIF i dels registres de facturació. Consultar **versió consolidada vigent** i disposicions transitòries cada vegada que es modifiqui l'abast d'aplicació.
2. [Ordre HAC/1177/2024, text BOE](https://www.boe.es/buscar/act.php?id=BOE-A-2024-22138): desenvolupament de dades, formats i especificacions tècniques de facturació, QR i registres.
3. [AEAT — Modalitats VERI*FACTU / NO VERI*FACTU](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/cuestiones-generales/modalidades-cumplimiento-obligaciones.html) i [FAQ AEAT registre d'esdeveniments](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/caracteristicas-requisitos-sif-registro-eventos_.html): remissió i controls diferencials segons modalitat.
4. [Llei 37/1992 de l'IVA](https://www.boe.es/buscar/act.php?id=BOE-A-1992-28740), article 20.Uno.9º: l'exempció s'avalua per l'operació concreta, no pel nom del producte ni pel fet de ser formació.
5. [RD 1619/2012 — obligacions de facturació](https://www.boe.es/buscar/act.php?id=BOE-A-2012-14696): emissió, contingut i correccions quan pertoqui.

**No fixem aquí una data d'obligatorietat futura** mentre continuï el seguiment de possibles modificacions: les dates han de citar una disposició consolidada exacta, amb identificació de subjecte i abast, no un comunicat. Les obligacions del **sistema** i les regles d'IVA/facturació tenen fonts i condicions diferents.

## 2. Classificació de l'impacte fiscal

| Subflux | Impacte | Acció fiscal real que cal contrastar |
| --- | --- | --- |
| Cobrament parcial sobre F1/A ja existent i elegible | **Indirecte** sobre registre fiscal | Imputació monetària `payment_transaction/payment_allocation`, **sense nova alta de factura pel sol cobrament** |
| Primera F1 manual, rebut sense cobertura prèvia i emissió fiscal exigible | **Directe** | Un sol emissor SIF: F1, sèrie/número, alta/empremta/encadenament, document/QR i cues segons el mode |
| Rebut mixte F1 existent + nova cobertura o PACK/GRUP amb N inscripcions | **Directe o indirecte segons fracció** | Separar cobertura existent de nova emissió, titular/receptor/assignacions correctes, sense doble tributació |
| Baixa, devolució, canvi o compensació posterior | **Indirecte; eventualment directe** | No confondre reemborsament amb rectificativa ni anul·lació de registre; derivar a UC pròpies |
| Lectura d'operació, previsualització de destinatari i revisió bancària | **No crea efecte fiscal** | No registrar alta, cobrament, document fiscal ni enviament per aquests passos |

## 3. Matriu de requisits fiscalment aplicables

**Llegenda:** `CODI` = classe/taula localitzada, *no* prova de compliment; `PENDENT` = manca evidència específica de la UC-023 i la versió de SIF; `COMPARTIT` = la responsabilitat pertany al sistema general.

| ID | Requisit / principi | Titular d'implementació i evidència de codi | Prova exigible | Estat |
| --- | --- | --- | --- | --- |
| VF-023-01 | Decidir si s'ha d'emetre F1 nova o només imputar a F1 anterior | `Uc023CommercialScopeReadModel`, `ManualInstallmentPaymentService`, DEC-FRAC | F1 existent, fracció nova, factura rectificada, operació amb dues cobertures | CODI/PENDENT |
| VF-023-02 | Factura amb emissor, receptor i dades fiscals correctes | `Uc023FiscalApprovalProposal`, `Uc023FiscalApprovalRecorder`, `uc023_fiscal_approval`; UC-087 compartida | Empremta del receptor, població/província/país/NIF, casos divergents i receptor guardat | CODI/PENDENT |
| VF-023-03 | Data i naturalesa del cobrament/operació i qualificació fiscal E1 | `Uc023FirstManualSettlementDispatcher::scopeFromFrozenOperation` i snapshot TAX/PRICE | `ON_RECEIPT`; `ADVANCE|POST_SERVICE`, data d'operació, contingut i obligació d'expedir factura | CODI/PENDENT VALIDACIÓ FISCAL |
| VF-023-04 | Bases, preu, descomptes, imports i impostos/exempció | DEC-FRAC, `PRICE_SNAPSHOT_JSON`, `TAX_SNAPSHOT_JSON`, builder fiscal canònic | Cèntims exactes, desglose, descompte per fracció, exempció art. 20.Uno.9 aplicable al curs | CODI/PENDENT VALIDACIÓ FISCAL |
| VF-023-05 | Unicitat de sèrie/número i ordre fiscal | `ManualFirstFractionCanonicalIssuer` i serveis compartits d'emissió/numeració | MySQL dues sessions, rollback de seqüència, número final i traçabilitat | COMPARTIT/PENDENT |
| VF-023-06 | Registre fiscal d'alta quan es genera una F1 | Emissor canònic, `factura`, `factura_registres` i lògica global de registres | Alta creada a la mateixa transacció lògica, dades obligatòries, F1 sense registre rebutjada | COMPARTIT/PENDENT |
| VF-023-07 | Empremta/hash i encadenament de registres | Fiscal chain SIF (autoritat global), `ManualFirstFractionCanonicalIssuer`; `run-uc023-fiscal-record-hash-no-db.php` | Reproduir hash i enllaç real contra registre i ordre; canvis físics rebutjats | COMPARTIT/PENDENT |
| VF-023-08 | Inalterabilitat i traça de modificacions | Locks/rechecks SIF, auditoria d'aprovació, `fact_rels`; controls SIF global | Repetició, COMMIT incert, F1 anul·lada/rectificada, intents de modificació històrica | COMPARTIT/PENDENT |
| VF-023-09 | Registres d'anul·lació i rectificatives quan legalment procedeixi | UC-005/007/030/074 i serveis fiscals comuns | Devolució≠rectificativa, emissió correctiva tipificada, fonts originals | DEPENDÈNCIA/PENDENT |
| VF-023-10 | QR i document fiscal identificable/recuperable | Serveis PDF/QR/documents globals (`InvoicePdfJobRecoveryService`, `AeatInvoiceQrUrlBuilder`); `factura_documents` | PDF/QR d'F1 actual, recuperació, OCR/readback opcional, verificació identificadors | COMPARTIT/PENDENT |
| VF-023-11 | Emmagatzematge i exportació de registres de facturació | Nucli fiscal SIF, repositoris de registre i consultes | Conservació/export read-only segons versió, seqüència i traça sense filtracions | COMPARTIT/PENDENT |
| VF-023-12 | Cua i comunicació AEAT segons modalitat | `fiscal_queue` i serveis AEAT del SIF; UC-054/076 | Payload XML/UTF-8, reintents, acceptat/rebutjat, conciliació i env TEST | COMPARTIT/PENDENT |
| VF-023-13 | Mode VERI*FACTU vs NO VERI*FACTU | Configuració/arquitectura global SIF, no decisió UC-023 | Activació modalitat, requisits de remissió/signatura/esdeveniments correctes segons mode | COMPARTIT/NO VERIFICAT |
| VF-023-14 | Versió, components i declaració responsable del SIF | `documentacio/00-governanca-documental/02-compliment-fiscal.md` i esborrany històric | Declaració de la versió efectiva, responsables i annexos revisats i signats, no per UC | COMPARTIT/PENDENT |
| VF-023-15 | Separació d'entorns i protecció de credencials/dades | `sif/config/ENVIRONMENTS.md`, HMAC/ACL, flags, documentació de desplegament | TEST/PRE/PROD físics, secrets, permisos SQL, accessibilitat del document i logs | CODI/PENDENT |
| VF-023-16 | Recuperació sense duplicació de registre ni diners | `ManualFirstFractionAtomicHandoff`, `Uc023FamilyPostcommitRecovery`, UC-047/058 | ACK perdut, WEB fallida, outbox pendent, relectura d'UUID originals | CODI/PENDENT |

**Risc d'interpretació:** `fiscal_queue`, `factura_registres` i `factura_documents` són noms compartits del projecte; comprovar al checkout i en migracions la taula/columnes reals exigides per la versió efectiva. No convertir un nom citat en prova de persistència fiscal correcta.

## 4. Obligatori vs enginyeria interna

| Aspecte | Naturalesa |
| --- | --- |
| Exigències dels registres de facturació, integritat, QR, dades i modalitat del SIF en àmbit | **Normativa**, segons abast i subjecte |
| Registre d'esdeveniments propi de la modalitat NO VERI*FACTU | **Normativa específica de modalitat**, no obligatori per VERI*FACTU segons FAQ AEAT |
| Signatura addicional dels registres per NO VERI*FACTU | **Normativa específica de modalitat**, contrastar amb ordre i mode efectiu |
| Declaració responsable | **Del SIF/versionat**, no una per cadascuna de les UC |
| `UUID_REVIEW`, sessions `DISPATCH_UNCONFIRMED`, fingerprint, HMAC, flags OFF, `retry_payment=false` | **Controls d'enginyeria**, traçabilitat/seguretat i robustesa interna |
| PlantUML, ER, matrius de proves, logs d'acceptació, SHA de PR | **Governança i evidència interna**, útil per demostrar el compliment però no formularis legals autònoms |

El hash de registre fiscal es produeix segons les especificacions tècniques; no afegir el hash al QR com si fos dada reglamentària del codi tributari. La [FAQ AEAT sobre hash](https://sede.agenciatributaria.gob.es/Sede/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/huella-hash.html) diferencia comprovacions addicionals exigides als SIF no verificables.

## 5. Riscos fiscals específics i evidència no disponible

1. **Dades històriques incompletes:** `TAX_SNAPSHOT_JSON` / `PRICE_SNAPSHOT_JSON` poden no contenir la qualificació E1, temps i descompte comercial necessaris. No modificar silenciosament l'històric; estat REVIEW.
2. **Pagador, receptor i beneficiari diferents:** empresa/entitat guardada, USOC finançament ≠ afiliació; no atribuir IVA, destinatari ni import simplement al pagador bancari. Validació especialitzada pendent.
3. **Factura prèvia o parcial:** aplicar imports només a cobertura disponible; no emetre nova F1 si ja existeix document fiscal que cobreix legalment la fracció.
4. **Baixa/canvi/refund:** diners, estat acadèmic i correcció fiscal són actes diferents; traça original immutable i factura rectificativa quan realment correspon.
5. **Numeració, chain i PDF/QR:** la sola presència de codi en main no acredita hash conforme, PDF custodiat ni comprovació de l'AEAT.
6. **Mode i declaració global:** la consulta de la FAQ en data de tall no certifica el mode efectivament configurat al hosting ni la declaració del SIF instal·lat.

**Estat fiscal UC-023:** especificació i referències preparades, *proves d'entorn, normativa aplicable a casos especials i conformitat de versió pendents*. No hi ha declaració responsable independent per aquest cas d'ús. [Criteris de prova](2026-10-29-matriu-acceptacio-i-casos-limit.md) i [índex general de compliment](../../06-compliment-aeat/README.md).
