# Evidència de cobertura AEAT — F3 fora d'abast

> **Font d'evidència històrica conservada.** Versió revisada i limitacions del worker/API a [`documentacio/05-proves-i-evidencies/AEAT-F3/README.md`](../../../documentacio/05-proves-i-evidencies/AEAT-F3/README.md). L'estat del worker i de la CI indicat més avall és un snapshot, no l'estat actual del HEAD.

**Decisió relacionada:** `DEC-AEAT-F3-2026-10-04`  
**Data de preparació:** 2026-10-04  
**Estat:** infraestructura d'evidència preparada; verificació sobre BD autoritativa pendent d'execució.

## Objectiu

Acreditar de manera reproduïble la decisió que SIF PrisMa 1.0.0 no ofereix el procediment `F3` —factura expedida en substitució/canje de factures simplificades prèviament expedides i declarades— i detectar qualsevol contradicció en les dades.

## Evidència de codi

La frontera d'emissió `sif/src/Service/InvoicePayloadValidator.php` admet `F1`, `F2` i `R1`..`R5`, però rebutja `F3`. Aquesta exclusió queda protegida per una prova específica a `sif/tests/Unit/InvoicePayloadValidatorTest.php`.

La taula `factura` conserva `TIPUS_FACTURA`, de manera que l'absència o presència de `F3` es pot comprovar amb una consulta read-only.

## Auditor executable

S'ha incorporat:

- `sif/src/Service/InvoiceTypeCoverageAuditService.php`
- `sif/scripts/audit-f3-scope.php`
- `sif/tests/Integration/InvoiceTypeCoverageAuditServiceTest.php`

Execució:

```bash
php sif/scripts/audit-f3-scope.php
```

El procés només fa consultes `SELECT`. Retorna JSON amb:

- nombre total de factures;
- recompte per `TIPUS_FACTURA`;
- `f3_count`;
- `f3_absent`;
- fins a 20 referències tècniques no personals si troba `F3`.

Codis de sortida:

- `0`: auditoria executada i `F3` absent;
- `2`: auditoria executada i s'han detectat registres `F3`;
- `1`: no s'ha pogut executar l'auditoria.

## Revisió dirigida de codi llegat

S'han contrastat explícitament els punts següents del snapshot llegat disponible a `main`:

| Fitxer | SHA |
| --- | --- |
| `codi-drive/intranet-actual/ajax/alumnes/generaFacturaElectronica_Factures.php` | `2367046254fcd9049928264056094cf62b3b6c8a` |
| `codi-drive/intranet-actual/ajax/alumnes/guardarDadesFactura_Factures.php` | `9c460c5f50cc575f85dbb93b0a492a7ce01bf812` |
| `codi-drive/intranet-actual/ajax/alumnes/sifFactures.php` | `6ff4293d020447826ee358abcfcbfbf8847c10ec` |
| `codi-drive/intranet-actual/ajax/alumnes/mostrarModalAnulaFactura_Factures.php` | `b4e57599e88a35bd8734a3466e98b55d6967fa27` |
| `codi-drive/intranet-actual/SifLegacyInvoiceMutationGuard.php` | `97d7a6c5b3665d03692bea2cfdcdf95360bb00ea` |

En aquesta revisió dirigida no s'hi ha identificat una operativa `F3`, ni una lògica de substitució/canje de factura simplificada. Els fluxos llegats revisats treballen amb factura/relació/anul·lació i amb la transició al SIF, no amb una classificació funcional `F3`.

## Límit de l'evidència actual

La revisió de codi **no és una auditoria comptable exhaustiva de tots els registres històrics de producció**. A més, el model llegat `web.factures` no conserva una columna equivalent a `TIPUS_FACTURA=F1/F2/F3`, de manera que l'auditor del SIF nou no pot, tot sol, reconstruir la qualificació AEAT de cada factura antiga.

Per al **SIF nou**, un resultat vàlid de control de dades ha de contenir, com a mínim:

```json
{
  "f3_count": 0,
  "f3_absent": true
}
```

Si `f3_count > 0`, hi ha una contradicció directa amb l'abast declarat del SIF 1.0.0: cal investigar els registres i reobrir la decisió si correspon.

Per a l'**històric llegat**, el tancament es fonamenta en dues peces diferents:

1. declaració funcional de l'entitat que no s'ha utilitzat el procediment de substitució/canje de factures simplificades;
2. revisió del codi de facturació llegat, on no existeix cap flux F3 identificat.

Aquesta combinació acredita l'abast funcional conegut, però no s'ha de descriure com una auditoria fiscal independent factura per factura.


## Integració amb el preflight AEAT

El preflight del worker AEAT consumeix el mateix auditor read-only. Mentre sigui vigent `DEC-AEAT-F3-2026-10-04`:

- `f3_count = 0`: el control d'abast no bloqueja el worker;
- `f3_count > 0`: s'afegeix l'alerta `F3_OUT_OF_DECLARED_SCOPE` i el preflight queda en NO-GO.

Això converteix la decisió documental en un invariant operatiu de release: una contradicció a la BD no pot passar silenciosament a producció.


## Resultat de la revisió estructural del llegat

Snapshot principal revisat: `codi-drive/intranet-actual/Intranet.php`.

Punts que creen files a `factures`:

| Funció | Comportament observat |
| --- | --- |
| `efectuarPagamentRegal()` | Emissió associada a pagament de regal; tipus/sèrie rebuts del coordinador. |
| `efectuarPagamentGrupal()` | Emissió o continuació de factura relacionada del grup. |
| `efectuarPagamentPack()` | Emissió o continuació de factura relacionada del pack. |
| `efectuarPagamentInscripcio()` | Emissió o continuació de factura relacionada de la inscripció. |
| `generarFacturaElectronica_Alumnes()` | Nova factura amb sèrie interna `A`. |
| `anularFactura()` | Document de devolució/anul·lació amb sèrie interna `R`. |

`efectuarPagament()` assigna `A` quan l'import és positiu i `R` quan és negatiu. La cerca estructural als snapshots `intranet-actual/Intranet.php`, `intranet-actual/IntranetProva.php` i `intranet-nova-canvis-verifactu/Intranet.php` dona zero aparicions de literals `F2`, `F3`, “factura simplificada” i “ticket”.

La marca visual `ÉS CÒPIA` del generador correspon a una regeneració/còpia del mateix document; no s'ha trobat un procés que seleccioni factures simplificades anteriors i generi una factura nova de substitució/canje.


## Verificació CI a main

Verificació executada el 2026-10-04 sobre els commits que introdueixen el guard i la prova:

| Commit | Canvi | Workflow | Run | Resultat |
| --- | --- | --- | --- | --- |
| `77ec93279d8075b98a7221cd6c811f08447c036e` | Integració del control F3 a `preflight-aeat-worker.php` | SIF PHP MySQL tests | `37222943438` | **SUCCESS** |
| `53e825a21c94aadf67f109a325e229c025ab1a75` | Contract test del guard F3 | SIF PHP MySQL tests | `37222946437` | **SUCCESS** |
| `53e825a21c94aadf67f109a325e229c025ab1a75` | Regressió transversal | UC-014 SIF course checks | `37222946424` | **SUCCESS** |
| `53e825a21c94aadf67f109a325e229c025ab1a75` | Regressió transversal | UC-111 integration verification | `37222946402` | **SUCCESS** |

Per tant, l'exclusió F3 està **documentada, implementada i verificada a `main`** a nivell de codi i proves automatitzades.

Resta separada la comprovació de dades de l'entorn desplegat: quan es disposi de la BD autoritativa de l'entorn corresponent, executar `audit-f3-scope.php` i conservar el JSON resultant.


## Observació adjacent: F2

La revisió dels builders fiscals no ha identificat cap canal ordinari que assigni `F2`; els builders de curs, pack, regal, grup, USOC i factura abans de pagar generen `F1`. `ManualInvoicePayloadBuilder` permet, tanmateix, un `type` explícit i el validador general admet `F2`.

Això s'ha de llegir com **capacitat tècnica parcial/admesa**, no com a prova que PrisMa tingui un flux productiu de factura simplificada. No afecta la resolució de F3: la substitució/canje continua sense estar implementada ni oferta.
