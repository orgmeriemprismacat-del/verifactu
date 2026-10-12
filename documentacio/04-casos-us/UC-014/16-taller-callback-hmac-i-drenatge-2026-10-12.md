# UC-014 TALLER: nou pont limitat i gates de callbacks legacy

Data: 12/10/2026. Branca `feat/uc014-taller-legacy-boundary-20261012`. Origen de controls: #753, sobre main actual.

## Enduriment preparat
- Iniciació HTTP només POST amb import i saldo reconstruïts del servidor, i sandbox Redsys explícit. No es permet iniciar pagaments de producció per aquesta via provisional.
- Sense credencial literal Redsys al codi de preparació ni callback; el secret pertany al runtime privat.
- Signatura Redsys V1 validada abans d'efectes; merchant/terminal/divisa contrastats.
- `TallerLegacyCallbackToken` HMAC vincula IDPAG, DS_ORDER, import, fraccionament i caducitat (48h). Les noves MerchantURL no inclouen DNI. El callback carrega DNI/CURS des de BD després de verificar token i Redsys.
- Els callback V1 anteriors **NO incorporen prova HMAC**: si es desplega això sense inventariar-los quedaran rebutjats i requeriran conciliació manual. Drenatge/compatibilitat pendent, no GO.
- Els ordres nous usen aleatorietat en sandbox, però no hi ha ledger que garanteixi idempotència o bloqueig de replay; cap cobraments reals validats.

## Falta per complir la decisió fiscal
- Migrar TALLER a la seqüència WEB → confirmació editable PAY → intent SIF immutable → Redsys V2 → callback SIF → CHARGE/assignacions → factura/PDF/QR/AEAT.
- Cal servei SIF TALLER que rellegeixi cobertura autoritativa, bloquegi enllaços revocats, reconegui factures anteriors/fraccions, atribueixi el pagador del canal i tingui worker idempotent.
- No reutilitzar la factura numèrica legacy ni `SELECT MAX(ordre)+1`. No considerar el callback V1 autenticat una evidència suficient de titularitat econòmica o de cobertura fiscal.
- Drenatge antic: inventari signat de V1 pendents, política de conciliació manual/REVIEW, sense reactivar handlers que creen factures. Fins a aquest gate NO desplegar la substitució del callback en un entorn amb pagaments antics pendents.
- Proves PHP lint, `php web/tests/uc014_taller_callback_hmac_test.php`, node wiring, MySQL 8, dues sessions, Redsys sandbox, callback tardà/replay i E2E real, FTP i navegador, encara NO executades.

**Bloqueig addicional de seguretat:** la branca exigeix a la preparació i al callback V1 `SIF_REDSYS_TALLER_SANDBOX_ONLY=1`, Redsys TEST i SIF_ENV DEV/TEST; en PRE/PROD respon 503 sense efectes, i els callbacks antics necessiten conciliació separada. Aquesta restricció és deliberada: el nou HMAC no proporciona ledger de replays ni substitueix el treballador SIF.

**NO-GO PRE/PROD**. `SIF_REDSYS_TALLER_SANDBOX_ONLY=0` per defecte a tots els entorns. Seguiment #779 i #780. #753 continua com a font de treball original.

## Bloqueig at-most-once del callback sandbox (fase no desplegada)

- `TallerLegacyCallbackClaimGate` insereix `DS_ORDER` a una taula WEB DEV/TEST amb clau primària única **abans** de qualsevol correu, pagament o numeració fiscal legacy; segon callback rebutjat sense mutacions.
- Esquema candidat: `web/database/schema-next/2026_10_12_taller_legacy_callback_claim.sql`. **No aplicat** ni a DEV ni a TEST; per tant, amb aquest codi, si falta la taula la via sandbox es bloqueja (fail-closed).
- L'estat inicial `CLAIMED_REVIEW_IF_INTERRUPTED` NO implica cobrament/factura completats; si PHP cau després de reservar la clau, la notificació va a revisió manual, sense repetir automàticament els efectes.
- La taula no resol la concurrència de dos intents/ordres diferents sobre la mateixa inscripció, ni el registre de titularitat dels fons, ni la integració fiscal SIF. Cap GO fins treballador SIF, migració, proves MySQL dues sessions i conciliació de callbacks V1 previs.
