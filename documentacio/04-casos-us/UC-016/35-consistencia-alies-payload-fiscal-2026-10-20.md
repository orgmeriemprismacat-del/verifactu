# UC-016 · Consistència dels àlies al payload fiscal GRUP (20/10/2026)

**Tall verificat:** `main@0e2d556e8c12c67d9f3e128f37069dbf1ea2de54`. **Codi propietari:** [PR #976](https://github.com/orgmeriemprismacat-del/verifactu/pull/976) (DRAFT), candidata de consolidació [#1099](https://github.com/orgmeriemprismacat-del/verifactu/pull/1099) (DRAFT). Aquesta correcció no afecta `original/`, `codi-drive/`, SQL, secrets, flags ni entorns.

## Defecte i contracte vigent

`LegacyGroupInvoicePayloadBuilder::lineAmounts()` consumia el primer nom de camp del snapshot i ignorava els altres. Això permetia construir una factura a partir de `TOTAL=11.00` tot i coexistir `A_PAGAR=10.00`, o ignorar un brut/descompte malformat o contradictori quan només era un àlies secundari. `payment.idpag` i `payment.IDPAG`, o `inscription.IDPAG` i `inscription.idpag`, també podien coexistir amb identitats diferents sense detecció. **No s'ha verificat que aquests registres contradictoris existeixin en producció.**

La política existent `DEC-SIF-2026-10-12`, `DEC-FRAC-2026-10-11-01..06` i `DEC-INT-PACK-GRUP-2026-10-12-01` exigeix imports en cèntims exactes, traça de procedència i cobertura fiscal coherent. La regla general de factura única per `IDPAG` queda **SUPERADA PER** la decisió de cobertura; no la restaura aquest canvi.

## Implementació

La font `sif/src/Service/LegacyGroupInvoicePayloadBuilder.php@a26a734f7b48ae92341b2cfeb6129c5b4d8f8449` ara comprova tots els àlies d'import del mateix camp de preu net (`TOTAL/total/A_PAGAR/a_pagar`), brut (`IMPORT_BASE/.../PREU_BASE`) i descompte (`DESC_IMPORT/.../DESCOMPTE`). Els imports numèricament equivalents es comparen amb `DecimalAmount::cents()` i són acceptats, sense exigir el mateix format textual. Un camp contradictori dona conflicte 409; un import amb precisió/tipus invàlid dona 422. Un àlies primari explícitament buit no pot amagar un valor secundari present.

Els àlies `idpag/IDPAG` del pagament i de cada inscripció s'analitzen com a enters positius literals i han de coincidir si coexistixen. Es preserva l'herència històrica de l'`IDPAG` de la primera inscripció només quan el camp de pagament està realment absent, tal com estableix l'anterior control, i es conserven les validacions de membres duplicats, cobertura i brut-descompte-net.

**No es calcula cap descompte nou**: la manca de brut congelat amb descompte no zero continua sent una validació fallida. Tampoc s'alteren les assignacions CHARGE, PDF, outbox ni AEAT.

## Proves i estats separats

- Runner versionat: `sif/tests/run-uc016-group-payload-money-no-db.php@b25e550c57abac91e5f3d611202eb619bc6b4a46`, amb **12 casos addicionals** de conflictes, formats invàlids, àlies idèntics i identitats. El runner real de GitHub, que inclou la resta de proves, encara **NO EXECUTAT** contra aquest HEAD.
- **Execució local PHP 8.4.24:** `php -l` PASS, `php /tmp/uc016_alias_probe.php` **17/17 PASS**, `php -n /tmp/uc016_alias_probe.php` **17/17 PASS**. S'han reproduït els mètodes de consistència amb helpers equivalents; **no és la classe de producció completa**. L'evidència JSON delimita aquest abast.
- **NO EXECUTAT:** PHP full checkout + runner, MySQL 8 amb dues connexions/locks, HMAC Redsys, concurrència i replays, correus SMTP, PDF/QR, AEAT, builder PAY `--require-complete`, DEV/TEST/PRE/PROD.

**Estat:** codi implementat i documentat en branca DRAFT; UC-016 global **PARCIAL / NO-GO**. En detectar contradiccions, bloquejar l'emissió i passar a conciliació, mai completar-les fent casts o factures addicionals.
