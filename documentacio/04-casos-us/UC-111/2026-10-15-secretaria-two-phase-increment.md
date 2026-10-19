# UC-111 — Implementació complementària de la secretaria en dues fases

## Continuació estructural 18/10/2026 — contracte VALIDAT cru

**HEAD anterior:** `afd6d6c4ed46f16c5711ce677949e645a6cef404`; commit d'aquest control: `0f908c882b98de24bc243ec52df5714da155313f`. La #878 ha estat reconciliada a partir de `main@6d7e5b1195bd6b6c7a79166f973bcdd3b176fec6` i ara es responsabilitza únicament de la quarantena d'upload WEB.

**Defecte reproduïble per revisió estàtica:** el writer real d'aquesta #915 ja és el blob segur `4d545b38b5059abc92149b08139acb8036d2d98b`, que exigeix `in_array($current, [0, 1, 2, '0', '1', '2'], true)`. Tanmateix, el test estructural heretat de main, blob `80c7abcba12d1ddd9c189e917564339b194d0c97`, encara exigeix el literal `in_array($current, [0, 1, 2], true)` i produiria FAIL encara que el writer sigui correcte. **Correcció en la mateixa PR propietària de Secretaria:** s'hi afegeix `intranet/tests/uc111-legacy-decision-writer-structural-test.php` com a blob exacte `776dcd6314a4abff4f9bb4b4c33a46e078ad22db`, provinent de l'HEAD arxivat #878, mantenint la lògica sense SMTP i sense regressar el writer.

Això és una **alineació de la prova amb el contracte existent**, no un canvi funcional ni un pas de cutover. Revisió de bytes Git i condicions literals: PASS estàtic. Prova estructural integral amb el monòlit complet, MySQL/dues sessions, POST signat, HMAC, SMTP, flags i navegador: **NO EXECUTADA en aquesta continuació**. Els PASS històrics de #915 no s'atribueixen a aquest nou HEAD. Cap merge, DDL, enviament, flag o deploy; #311/#755 continuen obertes. **UC-111 NO-GO.**

---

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

## Revalidació 16/10/2026 — reparació del candidat de secretaria (sense activació)

- Sobre el HEAD `4c9b53b3c2827c694e62927b0bd0a0e93f62f9ef` s'ha detectat a `sif/public/api/novice-promotion/manage.php` una **doble declaració** de `use NoviceSecretaryDecisionJournalRepository` i `use NoviceSecretaryDecisionJournalPolicy`. PHP respon amb error fatal de sintaxi, abans d'autenticar HMAC. Aquest lot elimina només les declaracions duplicades, conservant l'API en dues fases i les validacions.
- El handler de la branca importava `ConnexioMoodle.php`, `ConnexioMoodleAntic.php` i `Date.php`, absents del canal canònic, i feia `unserialize()` de la sessió abans de revalidar credencials/rols. Ara usa `LegacyInvoiceReadContext::open('/alumnes/validar-descomptes/')` i `LegacyInvoiceMutationAuthorization::assertCanEdit()` amb rols i contrasenya comprovats al backend. Això no restaura cap `Intranet::sendMsgValidatCurosProfessorNovell()` amb SMTP.
- `SIF_NOVICE_SECRETARY_DECISION_ENABLED` és una porta **nova, OFF per defecte**, abans de qualsevol include/session. No s'ha activat a cap host. La resposta és 503 amb `mutation_performed=false` i `notification_queued=false` fins a autorització posterior. L’endpoint només retorna un missatge genèric i estat HTTP no-2xx davant fallades, evitant que el client interpreti com a èxit un HTML ambigu.
- Nou test `intranet/tests/uc111-secretary-disabled-http-test.php`: GET/POST/PUT amb `SIF_NOVICE_SECRETARY_DECISION_ENABLED=0`, sense carregar sessió ni SIF/WEB/SMTP, i runner pur ampliat. Lint PHP i execució del runner de la branca pendents d'acreditar en checkout íntegre; la CI GitHub pot continuar fallant abans dels passos.
- **Dependència de pantalla:** la ruta `intranet/alumnes-validar-descomptes.php` no és a main; el codi de `codi-drive` fa `/ajax/mostrarMain.php`, que a main només autoritza la ruta UC-001, per tant no es pot considerar UI integrada. Cal una pàgina/consumidor canònic amb CSRF i rols, sense reactivar dispatch genèric.
- **NO EXECUTAT:** MySQL, POST HMAC, dues sessions de secretaria, certificat i entorn, correu, migracions, navegador i E2E. Cap merge ni desplegament. La #915 continua DRAFT/NO-GO.


## Continuació 16/10 — destinatari SMTP i perímetre de PAY
- L’API `sif/public/api/novice-promotion/manage.php` exigeix ara `SIF_NOVICE_SECRETARY_DECISION_ENABLED=1` al PAY després del control de mètode i **abans** de HMAC/connexions. Ambdós canals (INTRA i PAY) continuen **OFF** en tots els entorns; no s’ha activat res. El GET rebutja 405; POST OFF retorna 503.
- `SifInternalNovicePromotionClient` reutilitza `SifInternalIncidentClient` per reforçar host PAY corresponent a `SIF_ENV`, HTTPS, ruta HMAC exacta, sense redirects, credencials a la URL, query ni fragment. No s'altera el client compartit USOC.
- `sif/scripts/process-uc111-secretary-outbox.php` és un worker CLI independent, desactivat per `SIF_UC111_SECRETARY_SMTP_ENABLED` (OFF per defecte), sense cron activat. Resoldre adreça d'alumne/secretaria a l'origen privat, comprovar el SHA-256 del destí contra outbox, construir el SMTP abans del claim i reclamar `PENDING` sota `NoviceSecretaryOutboxDeliveryGate`. Just abans d'enviar, tornar a resoldre destinatari i executar `NoviceSecretarySmtpRecipientGuard` sobre el journal `OUTBOX_QUEUED`, la projecció SIF, l'intent `SENDING`, la plantilla i el hash destinatari. El contingut de les quatre plantilles és estàtic, sense NIF, UUID, codi ni dades personals; aprovar no afirma concessió de saldo sense cobrament íntegre. En DEV es redirigeix obligatòriament a una bústia de prova vàlida.
- Amb SMTP acceptat, `NotificationOutboxDeliveryService::complete()` marca SENT. Amb timeout, excepció o valor de retorn incert, deixa **SENDING** i obliga revisió humana, sense reintentar automàticament. Si canvia l'adreça entre claim i preflight, no s'envia, l'intent es marca FAILED o conserva SENDING si falla el registre. Cap segona mutació WEB, factura ni grant.
- Runners nous `run-uc111-secretary-mail-template-pure.php` (7 casos), `run-uc111-secretary-mail-worker-disabled.php` (dos controls, subprocess sense SMTP/BD) i `uc111-novice-client-host-contract.php` (7 hosts/rutes, sense xarxa); runner global pur actualitzat. Test del handler OFF corregit per no enviar headers abans de completar el bucle.
- Requeriments pendents d'entorn: SMTP/PHPMailer vendored, DB i migracions de journal/outbox, destinatari de secretaria, claus privades i versió, servidor HMAC, política fiscal, concurrència amb dos workers, decisió WEB→SIF, bústia de prova i E2E. NO FET: migració, flags, SMTP real, merge, deploy, FTP o cron. `main` no és una publicació. Aquesta PR continua DRAFT / NO-GO.
