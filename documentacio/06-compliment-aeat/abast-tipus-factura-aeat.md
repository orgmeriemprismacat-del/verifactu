# Abast de tipus de factura AEAT — exclusió funcional de F3

> **Integració documental de la PR #484 (2026-10-10).** Informe basat en el tall històric indicat. Aquesta PR no integra ni executa la prova PHP F3 proposada a #484, no comprova BD i no habilita producció.\n\n**Decisió:** DEC-AEAT-F3-2026-10-04  
**Versió SIF afectada:** candidata 1.0.0  
**Estat documental:** contrastat amb codi de `main` el 2026-10-10. Decisió funcional acordada; **absència de F3 a la BD desplegada i històric comptable no verificats**. No és una declaració responsable subscrita.

**Origen contrastat:** `documentacio-pendent-validacio/01-compliment-aeat/abast-tipus-factura-aeat.md`; es conserva com a antecedent, sense donar per validada automàticament la resta de documents de la mateixa carpeta.

**Font oficial complementària:** [AEAT — procediments de facturació](https://sede.agenciatributaria.gob.es/Sede/ca_es/iva/sistemas-informaticos-facturacion-verifactu/preguntas-frecuentes/procedimientos-facturacion.html), actualitzada a 21/07/2026. L'article 15.6 del RD 1619/2012 diferencia el canje de les rectificatives.

## 1. Context normatiu

El catàleg tècnic de l'AEAT contempla, entre altres, el tipus de factura `F3`, corresponent a una factura expedida en substitució o canje de factures simplificades prèviament expedides i declarades. Aquest procediment no s'ha de confondre amb una factura rectificativa.

Fonts oficials de contrast:

- AEAT, aplicació gratuïta VERI*FACTU — classificació de la factura: https://sede.agenciatributaria.gob.es/Sede/ayuda/consultas-informaticas/presentacion-declaraciones-ayuda-tecnica/aplicacion-gratuita-verifactu-aeat/emision-facturas.html
- AEAT, FAQ tècniques VERI*FACTU per a desenvolupadors: https://sede.agenciatributaria.gob.es/static_files/AEAT_Desarrolladores/EEDD/IVA/VERI-FACTU/FAQs-Desarrolladores.pdf
- Reglament de facturació, Reial decret 1619/2012.

## 2. Declaració d'abast de PrisMa

Associació PrisMa declara, per a l'abast funcional de la versió candidata `1.0.0`, que:

1. no ofereix als seus canals de venda, intranet ni processos interns un procediment per substituir o canviar factures simplificades ja expedides i declarades per una factura de tipus `F3`;
2. a data 2026-10-04, segons l'operativa de facturació coneguda i declarada per l'entitat, **no ha emès factures de tipus `F3`** ni identifica cap cas de negoci ordinari en què s'hagi d'emetre una factura `F3`;
3. en conseqüència, `F3` queda **fora de l'abast funcional declarat** del SIF PrisMa 1.0.0;
4. aquesta exclusió no implica que `F3` no existeixi al catàleg AEAT, ni permet afirmar que el motor implementa tot el catàleg de tipus de factura de l'AEAT.

Aquesta declaració d'abast recull la decisió funcional expressa de l'entitat sobre l'absència d'ús de `F3`. La frase anterior és una **declaració interna de l'operativa coneguda**, no una auditoria exhaustiva de tot l'històric comptable. Si es vol elevar l'afirmació a evidència d'auditoria, cal executar i conservar una consulta/reconciliació de l'històric que acrediti l'absència de registres `F3`.

## 3. Coherència amb el codi

El validador `sif/src/Service/InvoicePayloadValidator.php` admet actualment:

`F1`, `F2`, `R1`, `R2`, `R3`, `R4`, `R5`.

No admet `F3`. Per a la versió 1.0.0 aquesta absència es considera **intencionada i coherent amb l'abast funcional**, no un defecte de cobertura bloquejant.

Per tant:

- cap DTO, API, pantalla o orquestrador ha d'oferir `F3`;
- una petició amb `type=F3` ha de ser rebutjada mentre aquesta decisió continuï vigent;
- la documentació comercial, tècnica o de conformitat no ha d'afirmar “cobertura completa del catàleg AEAT”.

## 4. Tipus coberts per la versió candidata

| Tipus | Estat 1.0.0 | Observació |
| --- | --- | --- |
| F1 | En abast | Factura ordinària/completa segons el flux aplicable. |
| F2 | Admesa pel contracte tècnic, ús funcional no acreditat | El validador admet `F2`, però els builders ordinaris revisats generen `F1`; el builder manual pot rebre un `type` explícit. No es declara un flux ordinari F2 com a implantat sense prova específica. |
| F3 | **Fora d'abast** | Substitució/canje de factures simplificades ja expedides/declarades. |
| R1 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R2 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R3 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R4 | En abast tècnic | Rectificativa, subjecta al mapper fiscal i proves finals. |
| R5 | En abast tècnic | Rectificativa de factura simplificada; no equival a F3. |

“En abast tècnic” no equival a “verificat en producció”: cada tipus continua sotmès a les proves, evidències i porta de release corresponents.

### 4.1. Precisió sobre F2

La revisió dels builders de negoci mostra que `LegacyCourseInvoicePayloadBuilder`, `LegacyGiftInvoicePayloadBuilder`, `LegacyGroupInvoicePayloadBuilder`, `LegacyPackInvoicePayloadBuilder`, `LegacyUsocInvoicePayloadBuilder` i `InvoiceBeforePaymentServerPayloadAssembler` construeixen `F1`. Les rectificatives utilitzen `R*`.

`ManualInvoicePayloadBuilder` té `F1` com a valor per defecte, però permet un `type` explícit que després passa per `InvoicePayloadValidator`, el qual admet `F2`.

Per tant, aquesta versió **no ha de documentar F2 com un flux de negoci ordinari ja verificat**. El fet que el contracte tècnic admeti el codi `F2` no acredita per si sol tota la semàntica de factura simplificada ni l'existència d'un procediment productiu que la generi. Aquesta observació és independent de la decisió F3: F3 continua fora d'abast mentre PrisMa no ofereixi la substitució/canje de factures simplificades.

## 5. Condició per incorporar F3 en el futur

Si PrisMa decideix oferir en el futur la substitució/canje de factures simplificades, abans d'usar `F3` caldrà, com a mínim:

1. obrir una nova decisió de cobertura i associar-la a una versió del SIF;
2. modelar i conservar les factures simplificades substituïdes i les referències exigides;
3. ampliar el mapper fiscal i la generació XML AEAT;
4. ampliar `InvoicePayloadValidator` i qualsevol DTO/API/pantalla afectats;
5. definir la semàntica d'imports i la prevenció de duplicitats fiscals;
6. afegir proves unitàries, integració, XML/XSD i prova real en l'entorn que correspongui;
7. actualitzar aquesta documentació, la matriu de cobertura i, si afecta la descripció funcional de la versió declarada, la declaració responsable;
8. superar la porta de release abans d'habilitar el procediment en producció.

Fins que aquests passos no s'hagin completat, `F3` continuarà rebutjat pel SIF PrisMa.


## 6. Relació amb rectificatives i subsanacions

La separació entre F3, factures rectificatives R1–R5, subsanacions de registre i anul·lacions queda fixada a [decisió de rectificatives i subsanacions — font pendent de promoció](../../documentacio-pendent-validacio/01-compliment-aeat/decisio-rectificatives-subsanacions-i-recuperacio.md). F3 no s'utilitza com a via de correcció d'una factura ni d'un registre AEAT.


## 7. Evidència reproduïble de l'absència de F3

La verificació de dades del **SIF nou** es realitza amb `sif/scripts/audit-f3-scope.php`, que consulta en mode només lectura la distribució de `factura.TIPUS_FACTURA`. Executar-lo sobre la BD autoritativa o una còpia completa i controlada, amb `f3_count = 0` i `f3_absent = true`, acredita que el SIF versionat no conté registres F3.

Aquest resultat **no acredita per si sol tot l'històric llegat**, perquè la taula antiga `factures` no utilitzava la classificació AEAT `F1/F2/F3`. Per a l'etapa llegada, l'evidència disponible és funcional: revisió del generador i de tots els punts `insertFactura*` del snapshot principal, més la declaració de l'entitat que no operava el procediment de substitució/canje de factures simplificades. Si es requerís una auditoria comptable històrica independent, caldria definir criteris addicionals sobre els registres llegats i contrastar-los amb l'operativa/documentació original.

Vegeu [l'expedient d'evidències AEAT-F3](../05-proves-i-evidencies/AEAT-F3/README.md).


### 7.1. Contrast funcional del sistema llegat

La revisió del snapshot `codi-drive/intranet-actual/Intranet.php` identifica com a únics punts de creació de files de factura:

- `efectuarPagamentRegal()`;
- `efectuarPagamentGrupal()`;
- `efectuarPagamentPack()`;
- `efectuarPagamentInscripcio()`;
- `generarFacturaElectronica_Alumnes()`;
- `anularFactura()`.

El coordinador `efectuarPagament()` assigna sèrie/tipus intern `A` als imports positius i `R` als negatius. `generarFacturaElectronica_Alumnes()` genera explícitament sèrie `A`; `anularFactura()` genera explícitament sèrie `R`. En els snapshots revisats no apareixen literals `F2` o `F3`, ni terminologia de factura simplificada/ticket, ni un procés que rebi factures simplificades anteriors i emeti una nova factura substitutiva.

Aquesta revisió demostra **absència d'un procediment F3 implementat al codi llegat revisat**. No converteix automàticament cada factura antiga en `F1`, perquè el model llegat no guardava la classificació AEAT moderna i la qualificació jurídica de cada document històric no es pot reconstruir només a partir d'un literal de tipus inexistent.


**Matriu tècnica associada:** [inventari de superfícies SIF, web i intranet i criteris de trasllat](matriu-superficies-f3-2026-10-10.md).

**Document declaratiu associat:** [declaració interna d'abast F3 pendent de signatura](declaracio-interna-abast-f3-2026-10-10.md). No substituir-la per una afirmació automàtica de compliment fiscal.

## 8. Estat de la integració i punts no bloquejats per aquesta decisió

Contrast realitzat sobre `main` el 2026-10-10:

- `sif/src/Service/InvoicePayloadValidator.php` rebutja expressament `F3` (codi implementat).
- `sif/src/Service/InvoiceTypeCoverageAuditService.php` i `sif/scripts/audit-f3-scope.php` permeten una auditoria de només lectura (implementada, **no executada a BD autoritativa**).
- `sif/scripts/preflight-aeat-worker.php` comprova `F3`; però **`sif/scripts/run-aeat-worker.php` de main no fa encara la comprovació schema/F3 abans d'enviar**. Correcció preparatòria a [PR #313](https://github.com/orgmeriemprismacat-del/verifactu/pull/313), oberta i DRAFT al tall revisat.
- `sif/public/api/aeat/operations.php` de main encara presenta preflight sense el control schema/F3; correcció a [PR #324](https://github.com/orgmeriemprismacat-del/verifactu/pull/324), DRAFT i dependent de #313.
- `web/`, `intranet/` i les còpies de `codi-drive/` **no s'han mogut ni alterat** per una exclusió que ha de governar el validador central. El contrast del llegat és dirigit, no una inspecció integral de totes les rutes desplegades.

**Per tant:** l'exclusió com a política és vàlida i el validador la implementa; **no** es declara validació end-to-end del worker/API, conformitat global, activació PROD ni una absència històrica provada factura per factura. Abans del GO cal completar PR #313/#324, proves del seu HEAD i evidències reals.
