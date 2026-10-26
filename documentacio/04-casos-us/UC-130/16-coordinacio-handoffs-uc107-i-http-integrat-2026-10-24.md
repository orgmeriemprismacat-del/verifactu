# UC-130 · Continuació connectada i verificació HTTP integrada

**Continuació de #1315 DRAFT sobre `9061e53d1c3fafb4257f89fae1eab533bc7f09fa`.**
Els documents 11–15 conserven les fotografies dels increments previs.
**SUPERADA PARCIALMENT** la qualificació «fence absent / només callback / UC107
només navegació / cap prova navegador→PHP→BD»: aquest lot n'implementa els
components i el recorregut local que segueix. No equival a activació del hosting.

## Confirmació comercial amb protecció concreta

El runtime deixa de confiar en un callback genèric: un `confirmation_fence`
configurat és rebutjat. La configuració privada pot seleccionar
`receipt_fence_code`, fora del DocumentRoot, amb la classe canònica SIF
`Uc130ReceiptFence`. El bootstrap la construeix amb el **mateix PDO SIF** del
lector i la combina amb `WebCommercialReadFence` sobre el **mateix PDO WEB**.

La classe SIF verifica la instal·lació dels 27 triggers i el mutex abans del
callback i exclou DML durant la confirmació. Els locks de metadades impedeixen
eliminar triggers o fer TRUNCATE durant la finestra; cascades no cobertes,
instal·lació alterada, rèplica entrant, taula no InnoDB o permisos insuficients
donen 503. La transacció WEB manté bloquejades les matrícules, aules/edicions,
preus i trams aplicables, inclosa inserció d'un tram concurrent. Les lectures
WEB dins la confirmació són current reads FOR UPDATE, no un snapshot RR antic.

El repositori comercial també verifica InnoDB/MDL abans d'escriure, incloses les
taules auxiliars de handoff/UC107. Usa READ COMMITTED i locks de grup/versió;
una instal·lació mixta MyISAM s'ha reproduït i rebutjat abans del primer escrit.
Si es perd una connexió de lectura després d'un COMMIT comercial conegut,
la resposta no transforma aquell COMMIT en un rollback fictici.

**Protocol candidat pendent de revisió tècnica**, especialment càrrega global i
permisos TRIGGER/REPLICATION CLIENT: [DEC-UC130-...-05](../../../00-control/01-governanca/DEC-UC130-RECEIPT-FENCE-2026-10-24-05.md).
No s'ha aplicat al hosting. La classe nova i el seu SQL són fitxers aïllats; no
s'ha modificat cap emissor/worker ni manifest compartit dels propietaris #976/#1099.
La inclusió eventual al paquet PAY/SIF és una dependència explícita del seu owner.

## UC107: matrícula creada i adscripció reprenable

`Uc107CommercialAssociation` comprova la matrícula existent contra un rebut
UC107 COMMITTED autoritatiu, sense llegir ni transportar el token de confirmació.
Registra READY abans de preparar l'adscripció. `resume` reutilitza aquell ID,
controla versions i elegibilitat pel circuit corresponent i prepara el mateix
esborrany comercial; no torna a donar d'alta ni anul·la l'alumne.
Les places i l'alta acadèmica continuen sent validades pel circuit UC107 propietari.

Un error deixa REVIEW amb motiu i traça, conservant matrícula i IDPAG. Un
timeout després del stage es resol amb el journal comercial abans de repetir.
El lock d'aquest workflow i el journal auxiliar impedeixen afirmar NOT_FOUND
mentre l'operació encara és en curs. Reprendre després de descartar un esborrany
torna a proposar el mateix ID, sense una segona matrícula.

**STAGED vol dir «a l'esborrany», no adscripció efectiva**; el camp `effective`
només es deriva dels membres confirmats. Registrar la traça d'una matrícula ja
creada és possible mentre el grup és bloquejat, però reprendre la composició
comercial continua rebutjant el cobrament/REVIEW al backend.

API: GET `associations`, POST `association_register` / `association_resume`.
P3 permet consultar estats i reprendre amb requestId estable; nova taula
candidata `uc130_uc107_association`. La matrícula acadèmica nova continua sent
responsabilitat exclusiva del circuit UC107 existent.

## Preparació econòmica immutable i comprovació de l'owner

`CommercialPaymentSnapshot` construeix una instantània de **membres efectius,
versió i imports comercials confirmats** per al subconjunt seleccionat.
El receptor fiscal prové de confirmacions fiscals SIF persistides, no del CIF
d'empresa ni d'una selecció inventada al navegador. Receptors diferents es
rebutgen; una confirmació fiscal absent o ambigua no es converteix en consentiment.

`CommercialPaymentHandoff` desa la preparació i el resultat idempotent en dues
taules comercials candidates. Exigeix la versió que ha revisat l'actor i rebutja
un esborrany pendent. Com que és una preparació/consulta, no una edició comercial
ni un cobrament, el bloqueig de l'editor no impedeix gestionar les fraccions
legítimes d'una versió efectiva. `payment_authorized` sempre és **false**.

`verifyOwnerIntent` llegeix un `redsys_payment_intent` **realment persistit** i
compara IDs, imports, receptor, versió i prova d'edició exacta. Exigeix ID_CURS
en la font congelada o el payload UC130 complet dins d'aquella instantània de
l'owner. Un snapshot legacy que omet aquesta prova retorna 409, encara que els
imports coincideixin. No existeix un «ack=true» confiat al browser.

L'ACK s'audita, però no acredita cobrament. Cada consulta rellegeix l'owner;
si ha canviat, falta o la versió comercial ha avançat, la UI mostra REVIEW i
**no** manté el badge «Verificada» antic. Els requestId de prepare i verify
tenen operació vinculada; un journal de prepare no pot fer-se passar per verify.

API/UI P5: GET `payment_handoffs`, POST `payment_prepare` / `payment_verify`;
GET `continuation_journal` recupera aquestes operacions i les d'UC107 després
d'un timeout. Actor, CSRF, origen, àmbit d'empresa i camps del servidor es
controlen al mateix endpoint que la resta d'UC130. La UI no envia imports ni
receptors com a prova fiscal.

**Límit conservat:** l'outbox/exportador produeix el payload i pot comprovar un
intent existent amb proves suficients, però no canvia els creadors GRUP/PAY
propietaris ni genera un CHARGE/enllaç nou amb A_PAGAR antic. El consum automàtic
del payload i l'emissió de nous enllaços amb aquella nova versió segueixen sent
una integració pendent del front econòmic. No s'ha resolt amb una via alternativa.

## Verificació nova i errors reproduïts

- **HTTP complet: 42 PASS**, Chromium → pàgina/JS/API PHP reals → tres esquemes
  MySQL8 amb CREATE de fonts exactes, protocol SIF amb els triggers candidats i
  locks WEB reals. No hi ha fetch/route mock. Només el bootstrap de credencials
  és sintètic; els rols es llegeixen de MySQL i la revocació real provoca 403.
- **Protocol SIF: 52 PASS** amb connexions/processos independents. Exclou
  escriptures I/U/D, bloqueja DROP TRIGGER/TRUNCATE, comprova instal·lació,
  cascades, permisos i conserva un resultat comercial conegut en perdre la connexió.
- **Locks WEB: 9 PASS** sobre esquemes font exactes: UPDATE de tarifa i INSERT
  d'un tram competidor esperen/fallen pel lock; s'alliberen en èxit/error.
- **UC107: 32 PASS MySQL**, conservació acadèmica, reintents, crash després de
  commit de stage, descart/represa, permisos i recuperació d'historial.
- **Snapshot: 28 PASS PHP; handoff: 33 PASS MySQL**, receptor únic, preus/edició
  exactes, outbox/journal, conflictes i recuperació amb procés separat.
- **UI de continuació: 34 PASS** amb transport fixture, separada de la prova
  HTTP completa; cobreix errors, recovery, paid-lock i badge REVIEW desactualitzat.
- Regressions comercials, HTTP/CSRF, fonts, lint i sintaxi segons evidència JSON.

La prova HTTP va reproduir un **409 SOURCE_CHANGED fals**: MySQL reordena claus
JSON d'un pacte i el hash de font anterior depenia d'aquell ordre. El hash ara és
canònic; crear/pactar/confirmar amb persistència real passa. També es corregeix
l'import WEB que es perdia en enriquir el detall i el runner de locks WEB que
referenciava una columna absent de l'esquema real.

Fixtures, comptes/grants i triggers només temporals en MySQL **8.4.13**;
PHP **8.4.27**. Cap migració, grant, flag, banc, SMTP, AEAT, merge ni desplegament
operatiu. Les 17 proves UC107 expressament ajornades continuen ajornades.
La creació real UC107 i els callbacks de banc entre servidors no es dedueixen
d'aquestes fixtures. Host DEV/PRE/PROD: **NO VERIFICAT / NO DESPLEGAT**.
