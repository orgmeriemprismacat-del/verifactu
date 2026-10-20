# UC-002 — Consumidor del modal antic sense mutacions GET

**Data:** 18/10/2026 · **Candidata funcional:** [PR #903](https://github.com/orgmeriemprismacat-del/verifactu/pull/903), DRAFT; **pàgina Consulta alumne:** PR #1114, **script històric:** PR #1130. **main inspeccionat:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. Cap deploy, merge, activació de flag o cobrament.

## Contracte llegat comprovat amb font exacta

La font immutable `codi-drive/intranet-actual/Intranet.php` (Git blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`) s'ha llegit a través del blob GitHub íntegre, sense restaurar-la com a font executable. L'endpoint `guardarDadesPagament_ConsultaInformacio.php` cridava `guardarDadesPagament_modalsresultatCerca` per actualitzar directament WEB.inscripcions: `A_PAGAR`, `PAGAMENT`, `DATA_PAG`, `IDPAG`, `PAG_OBS`, `FRACCIO`, `COM_FRACCIO`, `FACTURA_RELACIONADA`, `DATA_REC` i `REC`. Aquest GET barrejava resum econòmic i observacions, i no és recuperable com a writer SIF.

`guardarEnviarDadesPagament_ConsultaInformacio.php` repetia el writer i, a continuació, cridava `enviarNotificacioObsPagament_modalsresultatCerca`: SMTP separat a Secretaria i a l'alumne indicant **l'acord/forma de fraccionament**, `PAG_OBS` i recordatori opcional. El saldo pendent es calculava amb `A_PAGAR - PAGAMENT` enviats pel navegador, sense llegir SIF. **No és una confirmació de pagament real** ni prova bancària i **no és substituïble** per `MANUAL_COURSE_RECEIPT` de l'outbox de #903.

Els dos endpoints canònics anteriors resten `410`. El JS original de `codi-drive` (blob `e2c11a4db8b19b3783ac859a46fabe1ea91dec95`) encara té handlers `guardarPagamentInfo('save'/'save-send')` que criden els GET retirats. La PR #1130 n'ha portat selectivament una font al camí canònic, però **no es poden copiar els 115 KB ni obrir mutacions legacy per recuperar-la**.

## Consumidor de lectura existent i correccions addicionals

La PR #903 ja té com a propietaris:
- `intranet/Uc002LegacyPaymentModalReadModel.php`: cercador/visor SIF de factura per matrícula, no reconstrueix saldo de matrícula des d'una factura compartida.
- `intranet/ajax/alumnes/uc002ModalConsulta.php`: POST autenticat, ACL, origin/CSRF, amb **503 incondicional abans de carregar sessió o codi**.
- `intranet/js/uc002-legacy-modal-consumer.js`: consulta preparada; denega `save`/`send` antics en fase de captura i no envia mai diners, antic GET o correu.
- `intranet/Uc002LegacyModalPageTag.php`: bootstrap de pàgina opt-in amb CSRF, `SIF_UC002_LEGACY_MODAL_READ_ENABLED` desactivat per defecte.

**Enduriment propi publicat en #903:** el consumidor rebutja `NO_SIF_INVOICE` si retorna factures i `READ_ONLY_SIF` si en retorna zero. A més dels clics, intercepta `submit` capturat del formulari de pagaments antic —inclosa la tecla Retorn— sense interferir amb altres formularis. Blobs Git actuals: `intranet/js/uc002-legacy-modal-consumer.js@65e60443fed1b31f1ea66bdd9adf375216f8615f` i `intranet/tests/uc002-legacy-modal-ui.test.cjs@2fe30c8f0241910be3c3adc07ed5a5dae9deaea5`.

**Prova real executada amb el JavaScript de blob exacte en V8:** **10/10 PASS** de lectura, coherència de `resolution`, captura de clic/submit, aïllament de formularis i absència de crides als GET antics. Fitxer Node canònic ampliat a **12 casos redactats**; el runner complet no s'ha executat en un checkout real en aquesta continuació.

## Integració real de la pàgina, sense competir amb altres fronts

La pàgina `intranet/alumnes-mostrar-alumne.php` pertany a [PR #1114](https://github.com/orgmeriemprismacat-del/verifactu/pull/1114) (descomptes) i el JS llegat de consulta a [#1130](https://github.com/orgmeriemprismacat-del/verifactu/pull/1130). S'ha fet un **canvi mínim al fitxer propietari #1114**, no una còpia:
- El HEAD de la pàgina comprova `SIF_UC002_LEGACY_MODAL_READ_ENABLED=1` **i** existència de classe i JS propietaris #903 abans d'importar `Uc002LegacyModalPageTag::render()`, que genera meta CSRF i script `defer`.
- Sense els dos fitxers #903, no activa el consumidor. Amb flag OFF, cap canvi efectiu de la UI. Amb flag ON però HTTP encara a 503, bloqueja mutació llegat i mostra indisponibilitat de lectura, no activa API de diners.
- Test estàtic nou a #1114: `intranet/tests/uc002-legacy-modal-page-bootstrap-static.php` amb 7 assertions del gate, propietat i absència de GET. **Escrit, execució PHP no acreditada**.

## Pendents funcionals que el lector NO substitueix

Aquesta integració deixa resolt **en codi de branca** el muntatge condicional del lector canònic i la retirada segura del consumidor GET; **NO** conserva encara una via d'edició aprovada per les observacions `PAG_OBS`/condicions de fraccionament ni el correu d'**acord de fraccionament** a Secretaria i alumne.

Qualsevol nova acció `DESAR OBSERVACIONS` hauria de ser independent de `registerPayment` i actualitzar només dades no monetàries a través d'un writer WEB autoritzat amb revisió, auditoria, control d'identitat i idempotència, sense escriure `A_PAGAR/PAGAMENT/DATA_PAG/FACTURA_RELACIONADA` del navegador. `DESAR I ENVIAR` requeriria un outbox **d'acord**, amb destinatari resolt al servidor, no el de confirmació del rebut; la seva identitat, coherència amb l'observació persistida i acceptació per Secretaria s'han de tancar per especificació, sense duplicar SMTP.

No s'han activat permisos, SMTP, flags ni mutat WEB/SIF. La pàgina #1114 i el consumidor #903 no estan encara junts a main; cal composició i proves realment autenticades abans de treure els 503. **UC-002 no es declara completa.**
