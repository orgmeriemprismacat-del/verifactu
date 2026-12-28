# Emissor independent d'evidències externes UC028 (DEV transitori)

Implementa [DEC-UC004-MULTILINIA-EMISSOR-EXTERN-2026-12-28-01](../../00-control/01-governanca/DEC-UC004-MULTILINIA-EMISSOR-EXTERN-2026-12-28-01.md).
No es desplega a PAY, WEB o INTRANET. Executar únicament en la màquina
independent de l'autoritat que ja té el justificant bancari verificat i els
drets/reserves aprovats. PHP 8.1+ de 64 bits, mbstring i Sodium; directori
privat real amb suport d'enllaços durs (publicació exclusiva i completa).
Copiar la versió alineada del repositori: el CLI importa el validador canònic
de `sif/src`, però **no llegeix configuració SIF, no connecta BD, no crea
autoritzacions, no inicia una operació bancària i no activa flags**.

## Entrada de l'autoritat independent

`REVIEW.json` és el manifest revisat `UC028-REVIEWED-REFUND-v1` amb:
- `review_version`: literal `UC028-REVIEWED-REFUND-v1`.
- `receipt`: totes les dades de la capçalera del sobre UC028-EXTERNAL-REFUND-v1,
  menys `allocations` i `signature`. Ha d'incloure `source_evidence_sha256`
  calculat sobre els bytes originals ja revisats, `external_refund_id`,
  `key_id`, `provider`, `method`, `reference`, `bank`, `status: SETTLED`,
  `amount`, `currency: EUR`, `environment: development`, `settled_at`,
  `verified_by`, `verified_at`, `beneficiary` (type, ref, name,
  destination_sha256), i `notification` (null o correu/evidence_ref). Si
  REDSYS, també `redsys_origin` amb `uuid_payment` i `ds_order` del
  **cobrament original acreditat**, no l'ordre del retorn.
- `parts`: llista de registres adjacents (cap join per import/posició entre
  fitxers). Cada registre conté `kind`, `allocation` i el selector específic.

`allocation` conté els camps originals: `uuid_factura`, `source_enrollment_id`,
`amount` (cadena DECIMAL amb dos decimals), `origin_payment_uuids`,
`owner_type`, `owner_ref`, `ownership_basis`, `ownership_evidence_ref`,
`consent_evidence_ref`, `uuid_credit: null` i, si escau,
`credit_ownership_bindings` amb els drets signats del crèdit intermedi.
No incloure selectors dins d'allocation: els insereix el productor a partir
del registre revisat corresponent.

| kind | Identitat i selectors obligatoris |
| --- | --- |
| MEMBER (CURS/PACK/GRUP i altres lots de matrícula acreditats) | ID matrícula positiu; `pending_refund_reservations` amb una entrada per expedient i llista de lots; els imports sumen exactament la part. |
| NATIVE | `source_enrollment_id: null`, `uc004_entity_line` ≥ 2; rebut original propi. |
| FREE (línia lliure indirecta) | `source_enrollment_id: null`, `uc004_entity_line` ≥ 1, un binding de crèdit i `uuid_application` explícit per cada aplicació (parts separades). |
| USOC (quota entitat) | ID matrícula finançada positiu; el productor posa `usoc_entity_account: true`; si és indirecta, un binding i `uuid_application` obligatori. |

Exemple de part MEMBER (valors il·lustratius, **no evidència operativa**):

```json
{
  "kind": "MEMBER",
  "allocation": {
    "uuid_factura": "44444444-4444-4444-8444-444444444444",
    "source_enrollment_id": 12,
    "amount": "8.00",
    "origin_payment_uuids": ["55555555-5555-4555-8555-555555555555"],
    "owner_type": "ENTITY",
    "owner_ref": "NIF:EXEMPLE",
    "ownership_basis": "DIRECT",
    "ownership_evidence_ref": "REFERENCIA-ACREDITADA",
    "consent_evidence_ref": null,
    "uuid_credit": null
  },
  "pending_refund_reservations": [
    {"case_id": "11111111-1111-4111-8111-111111111111", "lots": [{"uuid_movement": "33333333-3333-4333-8333-333333333333", "amount": "3.00"}]},
    {"case_id": "22222222-2222-4222-8222-222222222222", "lots": [{"uuid_movement": "33333333-3333-4333-8333-333333333333", "amount": "5.00"}]}
  ]
}
```

No usar dades inventades ni extreure autorització d'una coincidència d'import.
El validador garanteix coherència, no prova que un justificant sigui real: ho
ha d'acreditar l'autoritat independent. L'operador PAY revalida el graf monetari,
el saldo, el dret del beneficiari, l'ACL i les reserves abans de registrar-lo.

## Execució externa i custòdia

Fitxers absoluts privats amb permisos 0600; directori de sortida 0700,
sense symlinks. `PUBLIC_KEYS.json` és la còpia autoritzada de la llista de
claus públiques de PAY (mateix key_id, environment, methods, providers i
public_key_hex). No posar claus privades en aquest fitxer ni al servidor.

1. Preparar i revisar el contingut exacte, sense signar:

```sh
php tools/uc028-evidence-attestor/issue.php --prepare \
  /private/review.json /private/receipt.source /private/public-keys.json /private/out
```

Retorna `payload_sha256` i comptadors; fitxers
`<payload_sha256>.payload.json` i `<payload_sha256>.message` (missatge binari
exacte: domini UC028 + NUL + JSON canònic segons Verifier::signingMessage).
Aquest pas és **UNSIGNED_REVIEW_ONLY**, no és importable. El responsable ha
de revisar el contingut i aprovar aquell digest exacte.

2. Signar amb la clau Ed25519 **ja autoritzada** de l'autoritat (fitxer
   0600 de 128 dígits hex que representen els 64 bytes de secret key de
   Sodium; no passar el secret a la línia d'ordres ni inventar/recrear claus).

```sh
php tools/uc028-evidence-attestor/issue.php --sign \
  /private/review.json /private/receipt.source /private/public-keys.json /private/out \
  PAYLOAD_SHA256_APROVAT /private/secret-key.hex
```

Alternativament, per a signador separat/HSM, signar els bytes exactes
del fitxer .message amb Ed25519 (no prehash), exportar la signatura detached
en Base64 canònic en un fitxer privat i adjuntar:

```sh
php tools/uc028-evidence-attestor/issue.php --attach \
  /private/review.json /private/receipt.source /private/public-keys.json /private/out \
  PAYLOAD_SHA256_APROVAT /private/signature.base64
```

Ambdós modes exigeixen el mateix digest revisat, la clau pública pinada i
verifiquen la signatura amb el verificador de PAY abans de publicar res.
Només aleshores produeixen la parella `<evidence_id>.source`,
`<evidence_id>.json` immutable; un reintent idèntic és segur. No modificar
ni tornar a signar una evidència ja importada amb selectors diferents; a
PAY s'ha de mantenir la custòdia original i revisar l'expedient.

3. Transferir **només** aquests dos fitxers a l'staging privat PAY amb
   el mecanisme autoritzat existent (mai la clau, el manifest o la
   preparació). L'endpoint privat `refund-evidence-import.php` rep el
   digest amb HMAC/ACL existents; o, si es disposa de CLI PAY, utilitzar
   `sif/scripts/import-refund-evidence.php --check|--import` sobre els dos
   fitxers. No modificar flags per provar-ho. Escriptura només si els
   gates existents autoritzen el context.

## Compatibilitat i límits

Els sobres UC028 v1 històrics sense els selectors nous conserven la
lectura/custòdia existent; els nous emesos amb aquest productor no
permeten selectors implícits. No canviar els emissors d'acreditació
FAC044/DIRECT, d'aprovació d'anul·lació o UC090, que són contractes
diferents i no poden acreditar un retorn extern UC028.

Proves: `php sif/tests/uc028-external-attestor-no-db.php` i
`node sif/tests/uc028-external-attestor-crypto.cjs` des de l'arrel. El
segon exercita criptografia Ed25519 nativa amb missatge generat per PHP.
L'execució nativa completa amb Sodium i sistema de fitxers amb hardlink,
proveïdors reals i QA DEV continua pendent; no desplegar l'emissor a PAY.
