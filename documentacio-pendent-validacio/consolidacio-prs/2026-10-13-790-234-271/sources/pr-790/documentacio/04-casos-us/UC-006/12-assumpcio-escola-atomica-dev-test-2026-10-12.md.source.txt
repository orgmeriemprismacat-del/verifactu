# UC-006 · Etapa A: assumpció atòmica GRUP particulars → escola (12/10/2026)

**Addenda Work:** #775 ja fusionada i #790 reorientada a main. Les limitacions històriques següents es revaliden al [dossier del connector](13-connector-administratiu-escola-work-2026-10-12.md): actor/decisió/evidència administrativa i historial preparats, PHP executat; concurrència, nou PAY escolar, lifecycle i desplegament pendents.

Relacionat amb [#679](https://github.com/orgmeriemprismacat-del/verifactu/issues/679), [#702](https://github.com/orgmeriemprismacat-del/verifactu/issues/702), [#741](https://github.com/orgmeriemprismacat-del/verifactu/issues/741) i PR #747 (MERGED a main). Aquesta PR és **STACKED** sobre #775: no integrar-la per separat a main abans de #775.

## Implementat en aquesta branca

- `group_school_payer_assumption` (migració additiva `2026_10_12_000015`) és un registre **nou i immutable** del responsable del deute pendent del GRUP. Conserva hash de tota la família fiscal/econòmica, snapshot, document/decisió administrativa, actor, versió, import i participants.
- `GroupSchoolPayerTakeoverCommitService::commit()` és un **punt d'entrada intern, sense endpoint públic**. Requereix una decisió administrativa ja autoritzada (aquest servei NO la certifica), hash exacte de la previsualització, SIF DEV/TEST real, opt-in `SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=1` i família simple íntegrament facturada i reconciliada pel lector de #775. Cap import prové del navegador.
- En **una transacció SIF**: bloquejos per matrícula i operació, revalidació de la fotografia, cancels Redsys PENDING sense notificació ni CHARGE, auditoria a `redsys_payment_intent_revocation`, bloqueig de les dues vies CURS/USOC originals per inscripció, revocació dels `payment_link` genèrics actius, i inserció del registre de la nova responsabilitat. Si falla qualsevol pas, **ROLLBACK de tot**.
- `RedsysGroupPaymentIntentService`, `PaymentLinkService`, `InvoiceService` (legacy i servei mixt) i `RedsysGroupInvoiceService` consulten el nou guard. Després d'una assumpció COMMITTED, els enllaços GRUP originals no creen nous intents ni CHARGE ni F1; els reintents de rebuts ja CONFIRMED només poden seguir el replay antic amb verificació completa. El guàrdia continua actiu a SIF DEV/TEST un cop existeix la taula encara que s'apagui el flag de COMMIT.
- Un callback Redsys signat posterior a la revocació arriba com a **REVIEW i incident** pel tractament de `RedsysCallbackService` existent, en lloc d'una emissió automàtica. Cal provar carrera real amb dues sessions.
- No modifica `inscripcions.PAGAMENT` ni esborrarà F1/CHARGE, lots o història de pagadors. L'únic valor que canvia és l'assumpció **del deute encara descobert**, no la titularitat de diners ja ingressats.

## Abast expressament limitat / NO-GO

**Aquesta etapa encara NO tanca el cicle econòmic real**:
- Només família GRUP simple amb F1 completa vigent i cobraments `CONFIRMED/CHARGE`, sense rectificatives, devolucions, compensacions, crèdits, transferències o fragments no facturats. Aquests casos han de passar per #702/#679 i no es desbloquegen eliminant guards.
- Mode fiscal `PRESERVE_ORIGINAL` obligatori: es preserva el destinatari existent de les factures F1; si l'escola ha de figurar com a destinatari fiscal, cal la decisió/rectificació explícita abans d'aplicar-la. Canviar responsable de pagament no reescriu factures.
- No hi ha UI/Intranet que acrediti encara les facultats de l'actor o el consentiment de l'escola. **No exposar aquest servei** a un POST públic ni fer servir l'actor d'un camp de navegador.
- No existeix encara el connector de nou enllaç PAY escola, confirmació fiscal renovada i Redsys `SOURCE_TYPE` escola. `can_start_redsys=false` i `can_issue_new_school_invoice=false` són deliberats. No reutilitzar el GRUP original després del traspàs.
- No hi ha sincronització de l'assumpció escola cap a WEB ni notificacions/outbox de responsabilitat de deute. La projecció econòmica de pagaments WEB no canvia perquè encara no hi ha un nou pagament.
- Encara no s'ha acreditat el càlcul de saldo de lifecycle per famílies rectificades. El reader #775 rebutja aquests casos. Les autoritzacions de baixa #747 i intents de curs en origen es preserven / revaliden per separat.
- Migracions, code lint, proves PHP runner, MySQL 8 amb dues connexions, E2E PAY, Redsys TEST, FTP, phpMyAdmin, outbox, AEAT i PDF/QR **no executats** en aquesta continuació. No afirmar PASS.
- En cap cas desplegar PRE/PROD ni canviar flags productius. Aquesta branca és **DRAFT**.

## Validació necessària

1. `php -l` de tots els PHP modificats; `php sif/tests/run-school-payer-assumption-pure.php` i suites actuals GRUP/UC006/021.
2. A DEV/TEST migrat: grup A=100 €/40 € confirmats, B=100 €/0 €; autorització per 160 €. Comprovar `group_school_payer_assumption.ASSUMED_OUTSTANDING=160.00`, 40 € originals immutable, 1 registre + blockers/revocacions, sense F1 o CHARGE nou.
3. Doble execució idèntica => replay; variació d'escola/actor/evidència/hash/versió => 409; alteració de la família des de preview => 409 sense escriure.
4. Concurrència MySQL 8 amb **2 connexions**: checkout nou vs assumpció; callback signat vs cancel·lació; dos actors intentant passar el mateix IDPAG a escoles diferents; errors abans del COMMIT; els locks han d'impedir històries dobles o bé revertir tots els canvis.
5. PAY i token genèric prèviament actiu: després del COMMIT antiga URL rebutjada; callback tardà VALIDATED→REVIEW i incident, sense CHARGE; callback d'un DS_ORDER ja facturat segueix replay immutable.
6. Revisar migració/rollback manual via phpMyAdmin en còpia SIF DEV/TEST, ordre de fitxers FTP i compatibilitat de contractes d'Intranet i WEB abans d'activar el flag.

## Decisions de governança

Continuen **PENDENTS**: rol autoritzant real, prova d'assumpció signada per escola, compatibilitat fiscal quan l'escola vol la factura al seu nom, pagaments fraccionats després d'un canvi i polítiques de devolució/compensació. No interpretar el nou marcador `COMMITTED` com a fiscalitat aprovada ni possibilitat de pagar.

La font canònica de decisions pendents segueix `00-control/01-governanca/DEC-UC006-GRUP-ESCOLA-2026-10-12-PENDENT.md` (#775). Aquest document no eleva decisions pendents a aprovades.


## Enduriment posterior: no ressuscitar enllaços CURS/USOC

El 12/10 s'ha detectat que `PaymentLinkSourceBlockGuard` deixava de consultar
`payment_link_source_block` si `SIF_PAYMENT_LINK_REVOCATION_ENABLED=0`.
Després d'una assumpció escolar COMMITTED això és insuficient: el deute podria
tenir una nova persona responsable i alhora un checkout antic accessible.

**Ara el guard** consulta sempre la taula de responsabilitat escolar quan
aquesta existeix a DEV/TEST i refusa tant l'enllaç GRUP com CURS/USOC de
qualsevol ID_INSC afectat, fins i tot amb el flag de revocació apagat. El
nivell baix de creació d'intents Redsys CURS/USOC també comprova aquesta
invariant. Una fila malformada o una matrícula que no coincideix amb la
família de l'IDPAG produeix 409, no una autorització parcial.

Però hi ha també un **bypass fora del SIF** si la WEB serveix encara el
circuit legacy. Per això `GroupSchoolPayerTakeoverCommitService` exigeix,
a més de `SIF_GROUP_SCHOOL_TAKEOVER_COMMIT_ENABLED=1`, aquestes
precondicions al runtime SIF DEV/TEST:

- `SIF_PAYMENT_LINK_REVOCATION_ENABLED=1`
- `SIF_REDSYS_COURSE_CUTOVER_ENABLED=1`
- `SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1`

Són **necessàries, no suficients**: abans d'executar una assumpció real cal
verificar per HTTP que WEB/PAY desplegades també tenen el tall correcte, les
mateixes decisions de configuració, els guards contra les URLs antigues i
el callback signat de Redsys. No pressuposem que els flags del SIF acrediten
automàticament els flags de WEB; el gate extern continua NO-GO.

### Proves addicionals

1. Assumpció COMMITTED de GRUP/IDPAG 940 amb ID_INSC 101 i 102; apagar
   posteriorment `SIF_PAYMENT_LINK_REVOCATION_ENABLED`: tots dos intents
   antics han de seguir rebutjats per SIF. Cap cobrament ni factura nova.
2. Intent directe `RedsysPaymentIntentService::create` de tipus CURS i
   USOC_ALUMNE amb ID_INSC original: 409 després de l'assumpció.
3. IDPAG sense assumpció: el checkout no queda bloquejat pel nou guard.
4. Ledger COMMITTED amb `PARTICIPANTS_JSON` malformat, duplicat o sense
   l'ID_INSC consultat: 409; mai pagament autoritzat.
5. Flag de revocació o qualsevol flag del tall WEB desactivat: COMMIT escolar
   rebutjat abans de tocar la BD; comparar els estats abans/després.
6. Dues sessions MySQL 8: COMMIT escolar en curs vs intent CURS/USOC
   concurrent, i callback tardà. Repetir amb els flags en ambdós estats.

Proves amb FakePDO preparades: `GroupSchoolPayerTakeoverGuardTest` i
`GroupSchoolPayerTakeoverCommitServiceTest`. Encara no són equivalència
d'InnoDB ni acrediten una execució E2E.


## Etapa B · previsualització financera d'Intranet (sense execució)

S'ha afegit la ruta **només de lectura**
`POST /api/groups/school-debt-preview.php` en la branca de #790,
implementada per `GroupSchoolDebtReadService` /
`GroupSchoolDebtReadModel`. Utilitza el mateix lector SIF sota locks
(`GroupSchoolTakeoverLockedSnapshotReader`) i fa `ROLLBACK` de la
transacció de consulta. No rep ni registra una escola com a nou pagador,
ni un nou enllaç, ni factura, ni `CHARGE`.

Requisits: `SIF_ENV=DEV/TEST`, activació separada i desactivada per
defecte `SIF_GROUP_SCHOOL_DEBT_PREVIEW_ENABLED=1`, connexió física
`sif_dev/sif_test`, HMAC signat per Intranet, rol financer configurat
a `SIF_PAYMENT_LINK_REVOCATION_WRITE_ROLES`. Es denega un actor amb
`PAYMENT_CHANNEL`, fins i tot si porta altres rols. No s'ha creat
cap controller públic de sessió Intranet; només s'ha connectat el client
`SifInternalApiClient::previewGroupSchoolDebt()` i el mètode
`SifPaymentLinkAdminService::previewGroupSchoolDebt()`. El futur
controller necessita sessió vàlida, `same-origin POST`, CSRF i
autorització del rol; no cridar el servei des del navegador directament.

El payload admès és exclusivament `action=preview`,
`uuid_operation` i `idpag` verificats; retorn: total d'obligació,
`historic_confirmed`, pendent per matrícula en cèntims exactes,
fingerprint de família SIF i els marcadors:
`read_only=true`, `can_commit_takeover=false`,
`can_start_redsys=false`, `can_issue_invoice=false`,
`can_issue_payment_link=false`. Fins i tot en un grup simple no es
concedeix una aprovació fiscal o administrativa de l'assumpció.

**Limitació deliberada:** només GRUP amb F1 completa, assignacions
CONFIRMED/CHARGE i identitats reconciliades; els canvis, baixes,
devolucions, crèdits i rectificatives segueixen en 409 fins a #702.
La lectura amb locks pot efectuar `INSERT IGNORE` de files de coordinació
dins la transacció, que es reverteix amb `ROLLBACK`. Cal verificar
a MySQL que no queda cap escriptura persistida després de consultar.

Manifest FTP/auditoria **sense autorització de publicació**:
`sif/config/group-school-debt-preview-dev-manifest.json`.
No posar el nou endpoint a PRE/PROD ni anunciar-lo a la WEB. No hi ha
evidència encara de php-l, PDO MySQL, autenticació HTTP real o E2E.
