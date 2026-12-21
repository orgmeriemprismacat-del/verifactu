# #2023 — correu acadèmic amb accés PAY independent (candidata DEV)

Continuació de PR #2206, sense merge ni activació. Amplia parcialment la
[candidata IDPAG](INTRA-DEV-2023-IDENTITAT-IDPAG-PAY-2026-12-19.md).
No dóna per aprovada cap fusió d'identitats, transferència econòmica,
rectificació fiscal, modificació d'expedient o nou consentiment.

## Defectes corregits

1. `enrollment_payment_flow_lock` no és un moviment ni un intent: el
   [repositori canònic](../../sif/src/Repository/EnrollmentPaymentFlowLockRepository.php)
   crea un sentinella persistent amb `INSERT IGNORE` i reté la seva PK
   `(SOURCE_TYPE, SOURCE_ID)` amb `FOR UPDATE`. La presència del registre
   no és motiu per denegar una correcció. El writer acadèmic conserva
   l'autoritat transaccional i fa una lectura bloquejant `FOR SHARE` de
   l'única clau `INSCRIPCIO` (o del seu rang absent). No escriu la taula,
   no desbloqueja operacions i no interpreta els identificadors d'altres
   tipus com a matrícula. La resta de referències econòmiques continua
   sent impeditiva. Si no es pot adquirir el lock o hi ha deadlock, no es
   desa la correcció.
2. Matrícula ordinària individual activa (`INSC CURS=1`) amb IDPAG positiu,
   impagada i no vinculada a Moodle, pot superar la precondició base igual
   que una matrícula en estat `0`. No es modifica el seu estat ni es
   calcula el deute. S'apliquen tots els altres bloquejos de la candidata.
3. L'accés autoritzat de Secretaria (UC1764) és diferent de l'assumpció del
   pendent i de la proposta fiscal. Per a **correu acadèmic sense canvi
   de DNI**, es pot corregir la matrícula si els registres V2 són
   exclusivament d'accés, exactament del mateix ID/IDPAG, sense assumpció
   ni proposta fiscal, amb una única autorització activa coherent i amb
   totes les tasques de correu/directori terminals (`NONE`/`SENT`,
   `NONE`/`DONE`) i concordants amb el perfil. S'exigeix que cada rotació
   tingui exactament la feina i autorització originals; una última
   revocació no és tractada com a enllaç actiu. Qualsevol event DEBT,
   tasca pendent/REVIEW, perfil incomplet, ACL no acreditada, UUID/hash
   inconsistent, feina/rotació òrfena o volum superior al límit és 409.
   No s'edita res a `course_payer_event`, `course_payer_v2` ni
   `payment_access_contact`. No es reenvia ni es gira cap enllaç.
4. La proposta HMAC inclou la modalitat i empremta exacta de l'evidència
   del pagador. Una modificació del pagador, tasca o enllaç entre preview
   i desament invalida la proposta, encara que l'estat nou també fos
   elegible. El destinatari autoritzat roman intacte; mai es traspassa al
   correu nou de l'alumne. El missatge de la UI diferencia OTP acadèmic,
   pagador independent i revocació. No mostra PII addicional ni valors
   econòmics nous. Revisió monotònica i frontera PAY de la passada anterior
   continuen vigents: re-OTP al contacte canònic, no un nou consentiment.
5. Autoritat física: abans del writer, es comproven l'UUID del servidor i
   el mode no-read-only del PDO dedicat, i es contrasten nom i UUID de
   les connexions WEB i INTRA que usa l'aplicació. No és suficient que
   una connexió alternativa indiqui `web_dev`; un host divergent o sense
   evidència falla tancat. La frontera de PAY de la passada anterior
   contrasta l'autoritat WEB/SIF del seu runtime. Cal verificar el
   desplegament i totes les connexions reals; no s'han obert en aquesta QA.

## Matriu de comportament (precondicions server-side, no GO)

| Cas | Decisió candidata |
|---|---|
| IDPAG 0, cap relació, ordinària pendent | Admet proposta DNI o correu |
| IDPAG únic positiu, `0`/`1`, sense moviment/intent/factura/vincle | Admet proposta DNI o correu dins els gates previs |
| Correu només, altres inscripcions del mateix DNI sense col·lisió impeditiva | Admet fila seleccionada, no propaga altres |
| Contacte OTP independent, V2 d'accés resolt, LINK coherent | Admet només correu sense reassignar el pagador |
| Contacte revocat sense V2/LINK, cap altre vincle | No reactiva PAY; revocació preservada |
| DNI amb V2/LINK, perfil fiscal/deute, feina en vol/REVIEW, prova discordant | Bloqueig; conciliació específica |
| Pagat, factura emesa, intent anterior, devolució, baixa/canvi, PACK/GRUP/REGAL/USOC, UC130 o Moodle | Bloqueig; no es reescriu història ni s'autoritza cap operació econòmica |
| UUID servidor diferent, esquema/taula/índex o locks no acreditats | Error de disponibilitat/conflicte; no hi ha desament |

## Proves i pendents

- 14 suites Node executades (contractes i simulació de transport incloent
  `consulta-alumne-identity-payer-scope-contract.test.cjs` i ampliació de
  `consulta-alumne-identity-race.test.cjs`), sintaxi JS i 21 casos SQLite
  de fragments del filtre «Com ha pagat»: PASS. No són execució del writer
  PHP o dels locks MySQL.
- `test-student-identity-write-candidate.php` i
  `test-student-identity-payer-scope.php`: fixtures sintètiques pures
  preparades per PHP CLI (no disponible aquí). Comprovar 0/1 i gates,
  identitat vs contacte, enllaç orfe, doble rotació, DEBT, fiscal, hash,
  seqüència terminal, estats pendents/REVIEW, ABA i ticket antic.
- QA MySQL amb dos clients sintètics: fila sentinella existent i absent,
  `FOR SHARE` vs `FOR UPDATE`, inserció concurrent, timeout/rollback,
  múltiples connexions amb UUID divergent i mateix UUID; comprovar que
  les altres taules romanen byte a byte intactes. Repetir el test OTP
  i confirmació fiscal amb pagador tercer, antigues sessions i correu
  acadèmic corregit. Verificar que la invitació existent no canvia, no
  s'envia correu i el codi nou no va al correu acadèmic nou si hi ha
  autorització independent. Si el serialitzat, BD o preflight no
  coincideix, no habilitar.
- El DDL anterior continua manual i no executat; mantenir els grants
  de lectura de referències SIF/INTRA i únic UPDATE/DNI/CORREU WEB;
  validar MySQL 8 i locks amb aquest perímetre, no ampliar permisos SIF.
- #2023 no tancada: historial monetari, factures emeses, canvis de
  document vinculats, Moodle i casos complexos requereixen circuit i
  evidència específics; el bloqueig és funcional i explícit. No és
  paritat visual/funcional total. PHP, PDF real, HTTP, MySQL, SMTP i
  navegador real no verificats.

Sense merge, desplegament, migrations, flags ni dades reals. Actions ignorades.
