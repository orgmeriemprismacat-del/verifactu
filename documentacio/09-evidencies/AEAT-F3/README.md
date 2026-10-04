# Evidència de cobertura AEAT — F3 fora d'abast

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

La revisió de codi **no és una auditoria exhaustiva de tots els registres històrics de producció**. Per elevar la declaració “no s'han emès factures F3” a evidència de dades cal executar l'auditor sobre la BD autoritativa o sobre una còpia completa i controlada, conservar el JSON resultant i associar-lo al commit/versió verificats.

Un resultat vàlid de tancament ha de contenir, com a mínim:

```json
{
  "f3_count": 0,
  "f3_absent": true
}
```

Si `f3_count > 0`, aquesta evidència **no permet tancar l'exclusió com a absència històrica**: cal investigar els registres, determinar si són dades migrades, classificació incorrecta o ús real del procediment F3, i reobrir la decisió d'abast si correspon.


## Integració amb el preflight AEAT

El preflight del worker AEAT consumeix el mateix auditor read-only. Mentre sigui vigent `DEC-AEAT-F3-2026-10-04`:

- `f3_count = 0`: el control d'abast no bloqueja el worker;
- `f3_count > 0`: s'afegeix l'alerta `F3_OUT_OF_DECLARED_SCOPE` i el preflight queda en NO-GO.

Això converteix la decisió documental en un invariant operatiu de release: una contradicció a la BD no pot passar silenciosament a producció.
