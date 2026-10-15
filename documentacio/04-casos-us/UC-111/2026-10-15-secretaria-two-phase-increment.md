# UC-111 — Implementació complementària de la secretaria en dues fases

**Tall contrastat:** `main@6f72def5b5b638e0582733a174190da7717bd9c6` (15/10/2026).
**Dependència:** PR #900, head `c0d48fb49dc6abadcfa1d24d4c45eba38b42b3bd`. Correccions selectives recuperades de PR #878 (`7988c02f3adf5465aebc54a06b8defa8abfecb2c`).
**Estat:** branca de treball, NO-GO de merge/activació, no verifica hosting.

## Què canvia (només A111-03 i proves relacionades)

1. El POST autentica actor/sessió, origen, CSRF, rol i `requestId` abans d'enviar el preclaim signat al SIF.
2. El SIF autentica HMAC/rol, comprova que hi ha exactament una operació JASOM staged, **contrasta abans d'escriure que `inscripcions.DNI` equival a `commercial_operation_party.NIF_CIF` i que `VALIDAT` és 0 o la mateixa decisió**; després registra `REQUESTED` al journal durador **abans de mutar WEB**. Un preclaim fallit impedeix el writer.
3. `LegacyNoviceDecisionWriter` fa el CAS de `VALIDAT=0` sota lock i sense SMTP. No accepta valors corruptes per cast de PHP. El lector també rebutja els valors bruts no canònics.
4. El segon POST signat al SIF **requereix** el preclaim existent. Observa `LEGACY_COMMITTED`, projecta al SIF, valida `SIF_PROJECTED`, encola els **dos** avisos d'acord amb els emails privats de WEB/configuració i confirma `OUTBOX_QUEUED`.
5. No es considera èxit del handler fins que el SIF retorna l'últim checkpoint i la decisió coherent. El JS reutilitza el mateix `requestId` després d'un resultat HTTP incert, en lloc de crear-ne un de nou.
6. L'adreça de secretaria és obligatòria i ve exclusivament de `SIF_NOVICE_SECRETARY_NOTIFICATION_EMAIL`; no s'envia SMTP en aquest recorregut.

## Falla i recuperació

- Error abans de `begin`: cap mutació WEB; repetir amb el mateix `requestId`.
- `REQUESTED` registrat i fallada abans de WEB: repetir amb el mateix actor/request/payload; el journal és idempotent.
- Commit WEB efectuat, SIF inoperatiu: WEB queda decidit, journal `REQUESTED` o `LEGACY_COMMITTED`; el POST no retorna èxit, repetir el **mateix** request amb idempotència. No es pot usar un nou requestId per apropiar-se d'una decisió prèvia.
- Projecció SIF feta i outbox pendent: repetir; la projecció i les dues notificacions tenen idempotència; només `OUTBOX_QUEUED` permet resposta d'èxit.
- Actor/payload divergents, decisió contrària, `REVIEW_REQUIRED` o recipient no configurat: falla tancat; revisar manualment, no fer un segon canvi silenciós.
- SMTP acceptat/timeout: aquesta PR **no inclou** un sender, ni resol el transport real; el journal i l'outbox no són prova que l'avís s'hagi lliurat.

## Compatibilitat i límits

- Dependència de #900 per les classes de transport signat, el handler i el saldo nominatiu; no portar aquestes modificacions directament a `main` sense reconciliar-la.
- #878 aporta també la quarantena WEB de titulació, que **no queda activada ni copiada aquí**. L'upload antic segueix insegur i no s'ha connectat amb `NovicePromotionEvidenceService::store()`. **NO-GO** de circuit complet fins a bridge autenticat, gestió de retenció i recuperació d'UX.
- No s'ha implementat el sender UC-111 amb destinatari resolt, marcadors de transport, reintents SMTP/concurrència ni UI d'intranet-alumne. Tampoc proves HTTP/MySQL/E2E.
- No s'alteren `original/` ni `codi-drive/`, no es muta cap BD ni s'habilita producció. La decisió JASOM de saldo nominatiu és present a #900, encara no integrada a `main`.
- SIF/WEB són bases separades: no es proclama atomicitat distribuïda.
- La concessió del dret continua vinculada al cobrament íntegre de totes les factures JASOM; ni secretaria ni outbox generen diners o drets promocionals.

## Proves del lot

`bash sif/tests/run-uc111-secretary-safe-pure.sh`.

- Guard nou, **15 PASS / 0 FAIL** a PHP 8.4.24 amb fixture pura, executat localment el 15/10.
- Les suites addicionals de writer i entrada API es recuperen sense modificació de PR #878 (històric: 47 i 36 PASS en aquell SHA; cal reexecutar-les sobre el lot publicat).
- PHP MySQL amb dues connexions, HTTP de sessió + CSRF + HMAC, mailer privat, Redsys/fraccionament i navegació: **NO EXECUTATS** en aquest lot.
- La CI de les PR prèvies estava bloquejada sense passos; no confondre això amb prova funcional superada.

**NO-GO:** merge, deploy, flags, SMTP, DDL o migracions sense revisió autoritzada. 
