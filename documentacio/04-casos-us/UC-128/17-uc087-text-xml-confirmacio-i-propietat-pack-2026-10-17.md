# UC-128 / UC-087 · Integritat XML de confirmació WEB/PAY i reconciliació PACK

**17/10/2026 · Implementat en PR #945 (CURS/GRUP/REGAL), sense merge.** Complementa [14](14-tipat-pagador-coordinacio-pack-i-evidencia-2026-10-17.md) i preserva els dossiers antics com a tall històric. La #1006 és el **propietari exclusiu** del confirmador PACK; no inventar una segona implementació.

## Codi publicat a la propietària #945

En les confirmacions `CourseBillingConfirmation::normalize` (PAY) i `CourseBillingConfirmationPolicy::normalize` (SIF), els controls de presència Unicode impedien camps **exclusivament** buits/invisibles, però podien acceptar `U+FFFE` o `U+FFFF` incrustats en un nom/adreça amb lletres visibles. El congelador `FiscalTextXmlGuard` del nucli UC087 sí els rebutja; si no se sincronitzen els dos primers controls, una intenció PAY pot acceptar dades que fallaran només després del cobrament o no es poden incorporar a un XML vàlid.

Ara tots dos confirmadors rebutgen explícitament caràcters no permesos per XML 1.0 **abans** de congelar l'intent fiscal, sense alterar noms accentuats legítims ni els controls existents de país, tipus NIF/IDOtro, CP, província o correu.

| Fitxer de #945 | Git blob exacte | Publicació |
|---|---|---|
| `web/inc/CourseBillingConfirmation.php` | `c5312affb2a72e6cd3dc95dd08d8a73c544658f2` | `66c36b02fac9e82e4016d28a5da3aff410b126a1` |
| `sif/src/Service/CourseBillingConfirmationPolicy.php` | `9ff229699b0080d663ed33b3141a2eddc1e84e6e` | `f500d927352da029fd10007688523ba5e968be9c` |
| `web/tests/uc087_checkout_identity_test.php` | `5115172d9625477fa25cf7fcca61a51e6dbd799d` | `ffefdadae0f488416ccd8b97848fb3b4b5f218c7` |

**Proves executades locals (no suite completa):** PHP 8.4.24, cossos reals dels dos mètodes reconstruïts sense canvis en harness amb dependencies simulades. `CourseBillingConfirmation::normalize` 2429 caràcters, FNV32 `7bf4b31a`; `CourseBillingConfirmationPolicy::normalize` 4477 caràcters, FNV32 `a4c55159`. `php -l`: PASS. **31/31 PASS** amb invalidesa XML a nom, adreça, CP, població i província (15 patrons × 2 extrems) i text accentuat vàlid. El runner integrat de WEB/SIF s'ha **ampliat amb 31 assertions**, però **NO EXECUTAT complet** al HEAD nou amb sessions/intent real; tampoc E2E Redsys, XSD o CI remot.

## Propietat PACK reconciliada sense perdre feina

La nostra correcció additiva de PACK sobre #945 va entrar en conflicte de propietat amb la #1006 (que ja gestionava sessions per IDPAG, CSRF abans de normalitzar i arrays de pagador). S'ha corregit a la mateixa #945, sense tocar #1006:

- `web/inc/PackBillingConfirmation.php` retornat al contingut original idèntic a `main`, Git blob **ef5c78eff7da1be465b5b87719a96388425f905a**, commit de reconciliació **c120bc1dac8ed8fedf39c39e47adfb3ab238b8f3**.
- `web/tests/uc015_pack_billing_confirmation_test.php` retornat a `main`, Git blob **b73313ae16c7c57262f6db4ca548b22b866f8320**, commit **28c26b46b622617528664e427862153341fcf9f2**.
- Reforç **nou i exclusiu** de nom de pagador PACK amb XML 1.0 i format Unicode `Cf` publicat a #1006, no a #945. [Dossier del propietari UC015/22](https://github.com/orgmeriemprismacat-del/verifactu/blob/feat/uc015-pack-verified-return-status-20261016/documentacio/04-casos-us/UC-015/22-uc087-guard-xml-pagador-pack-2026-10-17.md). La prova focal de **12/12 PASS** correspon al mètode exacte de la #1006, no prova les seves 41 sessions.
- Els 16 PASS locals que s'havien atribuït a un mètode PACK duplicat de #945 queden com a evidència històrica **NO TRANSFERIBLE** al HEAD de #1006. La #1006 ja inclou el seu propi contracte més complet; no s'ha sobreescrit.

## Dependències i NO-GO

El nucli pur UC087 s'ha integrat a `main` per #1063; el registre de decisions UC069/087/088 per #1065. **No** vol dir que les confirmacions WEB/PAY/SIF de #945, el freeze addicional #942, el renderer PDF #928 i el client UC004 V2 encara candidat estiguin integrats. IDOtro issuance OFF, tipus 07/política internacional i NIF censal pendents, CP no-ES pendent decisió de canal i tests E2E ajornats. Cap merge, deploy, FTP, DDL, dades reals o flags.
