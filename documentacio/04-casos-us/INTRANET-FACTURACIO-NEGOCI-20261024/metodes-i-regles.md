# Reconstrucció mètode per mètode

Les línies i hashes exactes són a [la matriu](matriu-metodes.md) i l'[inventari](inventari-fonts.json). `O` = `original/intranet/Intranet.php`; `D` = `codi-drive/intranet-actual/Intranet.php`; `C` = `intranet/Intranet.php`. SQL de diccionari i inline reproduït a [l'annex](sql-i-dependencies.md). S'han llegit els intervals sencers, no només els primers resultats de `rg`.

## 1. `guardarDadesFactura_Factures()` — retirar el mutador

**Entrades:** ID físic de `factures`, `factura` (relació comercial), raó, CIF, CP, població, adreça, dos conceptes i observacions. L'AJAX O `guardarDadesFactura_Factures.php` les pren de GET, deserialitza sessió i crida el mètode. El JS O `alumnes-factura.js:350–400` exigeix raó, CIF i primer concepte no buits i comprova un permís d'edició al navegador; això **no** és control backend ni validació fiscal.

**Ordre/SQL/escriptura:** obre `ConnexioWeb`, prepara `updDadesFact`, binding `dssssssssd` (relació i ID com a doubles), `execute`, tanca statement, assigna literal `OK` i desconnecta. L'SQL és `UPDATE factures SET factura_relacionada=?, rao=?, cif=?, adreca=?, CP=?, poblacio=?, concepte1=?, concepte2=?, observacions=? WHERE ID=?`. No canvia l'import, però **reescriu la identitat, el concepte, el vincle i el snapshot d'una factura existent**. Cap factura rectificativa, traça immutable o comprovació d'emissió.

**Controls/transaccions/errors:** no control propi de rol, CSRF, pertinença, afectació exacta d'una fila, factura existent ni versió d'estat. No begin/commit/rollback. Només error de `prepare` explícit 4176; el resultat d'`execute` no es comprova i pot retornar `OK` quan el driver no llança una excepció. Amb driver estricte es pot propagar un error; no assumir rollback. No Moodle, SMTP ni moviment bancari.

**Comparació:** O i D byte-idèntics a nivell de mètode. C incorpora `throw RuntimeException('LEGACY_INVOICE_MUTATION_RETIRED', 410)` com a primera instrucció; el mateix SQL que queda sota el throw és **inabastable**. Endpoints C de guardar/anul·lar retornen 410 sense incloure el monòlit. No s'han d'eliminar aquests tombstones ni tornar a D perquè sembli més complet.

**Regla vàlida/substitut:** poder consultar dades i proposar la correcció d'un error, no editar una factura emesa. UC-007 llegeix; UC-074 proposa/classifica i registra aprovació; UC-005 executa la rectificació quan correspon. Subsanació de registre UC-076 no és sinònim d'editar la raó fiscal. Manca el recorregut de pantalla complet, no un altre `UPDATE factures`.

## 2. `modalAnularFactura_Factures()` — adaptar tota la semàntica

**Entrada i consultes:** ID de factura, `buscarInfoFacturaId` (22 camps de `factures`) i `buscarInfoFactInsc` (DNI, fraccionat/fracció, a pagar/pagat, observacions d'inscripcions unides per `FACTURA_RELACIONADA`). Fa `store_result`, però només `fetch` de la primera fila; no gestiona explícitament factura absent ni agrega múltiples inscripcions. Prepara errors 4185/4186.

**Sortida/dependències:** `Date` transforma data de pagament i proposa ara com a data de devolució. `floatval(import)` preomple «A tornar» amb **l'import de la factura**, no amb saldo bancari retornable verificat. `__mostrarInput`/`__mostrarTextarea` interpolen HTML sense escapament contextual; risc amb dades de factura no fiables. Mostra ID, any/curs, pagat, data, número, import/data de retorn i observacions de la «nova factura». L'avís de múltiples inscripcions i les instruccions per retocar pagaments manualment estan **comentats**; no són un control viu.

**Efectes/recuperació:** només lectura i HTML, sense mutació, transacció, Moodle ni correu. Variables poden quedar sense inicialitzar si no hi ha fila/data. El modal privat `__modalAnularFactura_Factures` crea la carcassa i botó `.confirma-baixa`. AJAX O de mostrar modal usa GET; JS O `mostrarModalAnulaFactura` valida número/data al client, executa anul·lació per GET i dedueix èxit de l'absència de la paraula «error». No verifica causa, tractament, rol fiscal o versió.

**Comparació:** O i D iguals. C només substitueix `ConnexioWeb` per `LegacyConnexioWeb`; **el mètode no està retirat per throw**, malgrat que el JS C ja ha retirat la crida d'anul·lació i el modal AJAX C no existeix al tall. No presentar-lo com una pantalla fiscal segura ni assumir que està desplegat.

**Destí:** consulta UC-007, fets i proposta UC-074, aprovació autoritzada i execució adequada UC-005/075/076. [Contracte de pantalla](pantalles-i-contracte.md). No restaurem «import de factura = diners a tornar» ni un botó que decideixi una R per defecte.

## 3. `anularFactura()` — retirar el writer, preservar la necessitat de resoldre fons

**Entrades:** `$idFact`, `$tornar`, `$dataDevol`, `$obsDev`, totes manipulables per GET a O. No comprova import positiu, límit retornable, motiu real, estat de la factura, duplicació o permisos dins el mètode.

**Seqüència real:**

1. Obre WEB; `buscarInfoFacturaId` recupera original i `buscarInfoFactInsc2` agrupa per IDPAG. El recompte és de **grups IDPAG**, no de persones/inscripcions; `fetch` només el primer. La consulta combina camps no agregats amb SUM i GROUP BY IDPAG: amb `ONLY_FULL_GROUP_BY` pot fallar, amb configuració permissiva pot triar valors arbitraris. Errors 4188/4193.
2. `floatval(0 - floatval(tornar))`; transforma data si present; any i hora locals. `buscarLastOrdreFact` llegeix màxim de sèrie R de l'any i suma 1 sense reserva ni lock. Error 4189. Número `R{any}/{ordre}`; `NUM_COMANDA=NULL`.
3. `insertFacturaAut` crea fila `factures` negativa amb relació comercial i dades fiscals copiades de l'original, data de devolució, observacions noves i E_FACT copiat. No crea relació immutable R→UUID original, hash fiscal, registre AEAT ni evidència bancària. Error 4190.
4. Només si el resultat agrupat té **una fila**: afegeix text «Retornem» amb import negatiu. Per tipus I/R, `updPayInscrByIdPag2` resta l'import a `PAGAMENT` de totes les files IDPAG i `updPagObsByIdPag` actualitza observacions; si queda pendent, `updInscDataPagAnulFact` posa `DATA PAG=NULL` per relació fiscal. Errors 4191/4275/4276.
5. Per P/G recorre `searchMembresGrup2` en ID descendent, només estats 0/1/M, distribuint la resta fins esgotar-la: `updPayInscr2` posa 0 o resta parcial, `updDateInscr` esborra data de pagament a cada membre visitat, segona connexió WEB. Actualitza observacions per IDPAG. No comprova que tot l'import demanat s'hagi pogut distribuir. Errors 4268/4269/4270/4271; `$pagat` llegit per `number_format` no està inicialitzat en aquest àmbit.
6. Si queda pagament positiu inferior a l'import exigit, `updInscFraccAnulFact` posa FRACCIONAT=1 per relació; no normalitza el cas zero ni altres valors anteriors. Error 4195. Si hi ha diversos IDPAG, s'omet el bloc d'inscripcions però igualment s'ha creat la R.
7. `updObsFact` concatena «Retornada» a l'original (**mutació d'una factura emesa**, error 4192) i retorna HTML d'èxit. Cap prova que s'hagi fet una devolució real.

**Transaccions i recuperació:** autocommit; dues connexions locals, cap transacció global ni compensació/idempotència. `$totOK` controla principalment preparacions, no cada execució. Un error posterior pot deixar R inserida, pagaments parcialment rebaixats i original no anotada. Repetir crea una altra R i una altra resta. Cap Moodle ni SMTP; **no crida el banc ni Redsys**.

**Comparació:** O=D exactes. C té throw 410 inicial i ús de `LegacyConnexioWeb` sota codi mort. Retirar definitivament aquest writer; no copiar-ne la numeració o els restadors. La necessitat vàlida és resoldre imports atribuïts I/R/P/G i la traçabilitat dels membres, amb `ManualRectificationService`/`RectificationCommandService`, `ManualRefundService`/`ManualRefundActionService`, `CreditBalanceService` o compensació canònica segons la decisió. **Cap d'aquests serveis converteix automàticament una rectificativa en refund.** L'ordre descendent de repartiment és comportament històric, no una nova regla comercial aprovada.

## 4. `confirmaBaixa_modalDonarBaixa()` — separar acadèmia, fiscalitat, economia i comunicació

**Entrades:** ID d'inscripció, motiu, `$noEnviarCoreu`. Nom històric equívoc: només la cadena `"false"` habilita el correu de confirmació a l'alumne. O AJAX usa GET `enviarCoreu` que ve del checkbox «no enviar». El mètode no té control backend de rol/CSRF ni validació pròpia de motiu.

**Seqüència real:**

1. `buscarDadesBaixaInsc` llegeix edició/aula, imports, usuari Moodle, `INSC CURS`, PERENNE, nom i correu. `buscarParam` llegeix configuració SMTP Secretaria, sense imprimir secrets en aquesta auditoria. Errors 4117/4329; no comprova fila abans del primer fetch.
2. Només per `inscrit == '1'`: shortname `{any}{curs}{mes}{aula}`. Intenta baixa Moodle nou i, si no trobat, antic; si tots dos retornen false, l'error 4118 està comentat. Si PERENNE=1, repeteix per shortname del curs obert i ara sí llança 4119 si cap trobat. No fa la mateixa branca per estat M.
3. També dins `inscrit==1`, `buscarInfoInscCurs` recupera metadades i **sobreescriu** `$motiuBaixa2` amb el motiu antic. Consulta personal del tutor. Si el curs no ha acabat o han passat com a màxim 15 dies, envia còpia de resguard i avís al tutor via `new MailSMTPComvive`. Això succeeix **abans de persistir la baixa WEB** i no depèn de l'opció «no correu alumne». Errors 4155/4156/4070/4071.
4. Cas històric juliol 2023: `cnsSiTePromocioDispo` cerca `PROMOJUL#%` per DNI i dates; `updDataFPromocio` expira promoció no usada. No recuperar aquesta excepció com a política vigent sense decisió.
5. `__donarBaixaRegistreInscripcions(id, motiuAnterior + motiuNou)` obre una altra connexió WEB i executa `updInscBaixaCurs`: estat X, PERENNE X, data, actor de sessió i motiu. **No posa PAGAMENT a zero, no canvia A_PAGAR ni crea saldo, refund o factura.** Per estats diferents d'1 no s'ha llegit el motiu antic, així que es pot perdre l'històric. Error 4046.
6. Si correu habilitat: dades de curs o fallback jornada, text diferenciat segons `PAGAMENT>0` (promet traspassar import a futura edició, però no crea cap dret comptable), cerca curs futur per personalitzar salutació; envia resguard, Inscripcions i alumne. Errors 4157/4120/4121. Retorna «confirma baixa», no un resultat estructurat de cada efecte.

**Recuperació:** Moodle i correus poden haver succeït abans d'un error WEB; error SMTP pot venir després de baixa WEB. Sense outbox, request-id ni transacció distribuïda. Repetició pot duplicar missatges; no interpretar la paraula d'èxit com a evidència bancària o fiscal.

**Comparació:** D habilita lectura de params Consultes, canvia remitent d'avís de tutor i dominis de destinataris; C canvia a `LegacyConnexioWeb` però manté l'algoritme antic, **no té throw de retirada**. AJAX D antic ja exigeix POST, sessió, CSRF `csrf_alumnes_lifecycle`, mateix origen, permisos i `LegacyUsocLifecycleGuard`; bloqueja via directa si baixa SIF genèrica activa sense context USOC. Aquest AJAX **no existeix a C**. No confondre protecció d'un fitxer a D amb protecció del mètode públic C.

**Substitut parcial existent:** `EnrollmentCancellationSnapshotService`, `PreviewService`, `DecisionValidator`, `ExecutionService`, guards fiscals, `FinalizeService`; `Intranet::aplicaBaixaAcademicaSif` no decideix diners ni envia correus, retorna estat d'accés/Moodle i revisió tècnica. AJAX D `confirmacioBaixaSif_DonarBaixa.php` fa fases acadèmica i comunicació amb SIF. Manca promoció/validació conjunta del canal. UC-027/072 exigeix evidència real per una factura emesa; #1313 no autoritza encara el `NO_FISCAL_EFFECT` de baixes.

## 5. `realitzarCanviCurs_modalCanviCurs()` — adaptar l'orquestració, no copiar el monòlit

**Entrades:** ID origen, any/mes/curs destí, número de canvi, preu proposat, pagat, pendent, despeses, observacions/motiu, opció correu, tipus/validació descompte. O AJAX les accepta per GET; `$pendentC` no participa en la decisió econòmica del cos original. No revalida imports amb serveis canònics, plaça/edició, número de canvi o pertinença fiscal. DEBUG `echo` divulga consultes, dades personals i imports.

**Regles comercials observades:** número 0 «No compta», 1 «Primer», 2 «Darrer», 3 «Extraordinari», 4 «Despeses gestió». Els textos de gratuïtat/despeses s'emeten si pagat>0 o preu origen=0, però això no és una comprovació que el canvi sigui permès. Construeix observacions amb edició origen/data i destí, motiu i comptador. Inscriu `A_PAGAR=apagarC+despesesC`, compara aquest total amb pagat per pendent/fraccionament/excés. Excés es promet reservar per un altre curs, sense ledger propi. Les tarifes vigents i l'aprovació d'excepcions s'han de contrastar amb UC-006; no deduir-les del text antic.

**Seqüència real:**

1. Obre WEB i INTRANET (la segona sense SQL del mètode); llegeix `buscarInfoInscCurs` i expira la promoció juliol 2023 com a baixa. Normalitza FACTURA_RELACIONADA buida a null. Construeix texts de canvi i motius. Original genera IDPAG per màxim+1 si era zero, altrament conserva IDPAG existent; no transacció/reserva.
2. Llegeix clau d'enllaç i SMTP de `params`; construeix token AES-128-CBC + HMAC sobre ciphertext per IDPAG i URL fixa productiva `www.prisma.cat/pagament(s)/...`. Dependències `Date`, `Text`, `Template` (O) i OpenSSL. No copiar aquest token com a V2 ni l'URL productiva a DEV.
3. Decideix text de pendent/excés i FRACCIONAT; `insertRegInscCanvi` crea fila destí INSC CURS=0, copia dades personals/usuari, IDPAG, FACTURA_RELACIONADA, forma/fracció, comentaris i imports del client; recupera insert ID. No alta Moodle del destí. Errors 4041/4042/4036/4043.
4. Si origen X/C/0: `updInscCanviCurs` posa PAGAMENT=0, estat C, PERENNE X, data/actor/motiu; X/C amb PERENNE=1 retiren aula oberta de Moodle nou/antic. Si origen M/1: mateixa escriptura, però el motiu calculat detallat **no s'utilitza** (es desa «Canvi de curs»), retira edició Moodle i aula oberta. No trobat a edició té error comentat; aula oberta pot llançar. Estat desconegut llança 4045 **després d'inserir destí**. Errors 4046/4050/4054/4069.
5. Tutor + còpia resguard si curs futur o acabat fa ≤15 dies; alumne + resguard + Inscripcions si opció de correu habilitada. Curs/jornada destí es busca tard, després de mutar dades; fallback jornada omple noms de variables diferents dels que usa el missatge. Errors 4070/4071/4162/4044. No revisa resultat agregat d'enviaments. Desconnecta; O no retorna ID explícit.

**Efecte econòmic/fiscal:** traspassa el pagament només alterant resums d'inscripció; no moviment bancari ni factura nova dins aquest mètode. Conserva relació fiscal antiga al destí encara que canviï prestació/preu. Cap aprovació UC-074, evidència de rectificativa ni atribució de fons. Sense begin/commit/rollback global; error pot deixar dos registres amb imports inconsistents, Moodle retirat o correu duplicat.

**D i C:** afegeixen `$sifManaged`, `$sifPrepareOnly` i retorn ID. En ambdós true, insereixen reserva destí amb pagat 0, data null, FRACCIONAT 0 i retornen **abans de tocar origen/Moodle/correus**; no és una operació totalment read-only. `sifManaged` desactiva correus antics, i prepareOnly evita l'expiració PROMOJUL. D usa `reserveIdPag` amb release; C usa reserva persistent `LegacyConnexioWeb::reserveIdPag()` amb connexió pròpia, `GET_LOCK`, increment `idpag_sequence`, `LAST_INSERT_ID`, autocommit i alliberament finally, no una transacció distribuïda.

**Substitut parcial:** `CourseChangePreviewService`, `CourseChangeCommandService` (confirmació, fiscal/econòmic/acadèmic/status), `CourseChangeEconomicPlanner/ExecutionService`, reconciliació de fons i binding de factura destí. D AJAX `realitzarCanviCurs_CanviCurs.php` ja fa preview/confirmació SIF, reserva destí amb marcador d'esdeveniment i lock, completa economia, projecta imports i finalitza acadèmia. A C hi ha `projectarEconomiaCanviCursSif_modalCanviCurs` (transacció WEB, lock de fila, marcador idempotent, comprova execució i exactament una fila) i `finalitzarCanviCursSif_modalCanviCurs`; el caller AJAX C falta. **Defecte de compatibilitat visible:** aquests adaptadors seleccionen `OBS`/`INSCRIT` al destí mentre `insertRegInscCanvi` declara `OBSERVACIONS`/`INSC CURS`. Cal contrastar esquema efectiu abans de promoció; no certificat d'error executat en MySQL aquí.

## Dependències auxiliars i efectes indirectes

| Dependència | Comportament original recuperat | Límit/destí |
| --- | --- | --- |
| `__donarBaixaRegistreInscripcions` | UPDATE estat X/PERENNE X/data/actor/motiu per ID. Ni PAGAMENT ni factura. | Reutilitzar només com a efecte acadèmic governat per UC-027/072 amb reintent i estat parcial. |
| `__donarBaixaMoodleNou/Antic` | `buscarUsuariMoodle`: primer ID de `mdl_user_enrolments` per shortname i username. DELETE d'aquell ID i DELETE de `mdl_role_assignments` via context/curs/username. Són **escriptures directes a Moodle**, no API d'unenrolment. Retornen bool, excepcions de preparació 4047–4053; diverses falses absències no llancen. | Nou i antic usen prefixos/camps del seu Moodle. No assumir cascades de l'API, neteja de totes les matrícules, logs Moodle o atomicitat; no fer aquests DELETE en proves reals. |
| `buscarPreuAPagar_modalCanviCurs` | Carnet Jove per observació; exalumne per DNI i inscripció anterior pagada/regal; edició curs o jornada → ID_PREU. Prioritat: descompte especial tipus≥10 preservant preu observat; tipus validat 4–8 amb rang temporal de **data d'inscripció**, després Carnet Jove tipus 2/exalumne tipus 1/preu estàndard. Conté SELECT inline de `descomptes`; errors `xxx` indefinits en branques. | Regles de preu a preservar i provar a UC-006/descomptes; no confiar en apagarC del client ni copiar errors. |
| selectors any/mes/curs i `comprovaAlumnaEsMoros` | SELECT d'edicions/cursos/jornades i historial de morositat; UI de canvi mostra aquesta informació. | No creen factura ni constitueixen permís fiscal; no eliminar aquests avisos per migrar la pantalla. |
| `__mostrarInput/textarea`, `mostrarSelect/construirLlistatSelect` | HTML interpolat; select i camp mostren dades del monòlit. | Escapar per context en un futur render; no transportar HTML llegat com a prova d'autorització. |
| `__mostrarDatesIniciFi`, `Date`, `Text`, `Template` | Formaten dates catalanes, majúscules, missatges i opcions de pagament; sense transacció/ledger. | Conservar llengua/context temporal; fixar zona Europe/Madrid al runtime. |
| `ConnexioWeb` O | mysqli UTF-8, prepare/close; no transacció automàtica ni comprovació de cada execute. Carrega configuració privada, que no s'ha llegit ni copiat. | `LegacyConnexioWeb` C té allocator separat; no confondre amb client SIF. |
| `MailSMTPComvive` | El **constructor** configura PHPMailer i crida `send()`; el bool retornat no és controlat pel constructor/caller. Pot fallar sense convertir-se en excepció segons configuració del transport. | Outbox/estat recuperable i destinataris autoritatius; no declarar lliurament només per haver fet `new`. No s'ha enviat cap correu. |

**Conclusió operativa:** no hi ha cinc funcionalitats absents. Hi ha dos writers retirats, un modal semànticament obsolet i dos fluxos de cicle de vida amb peces SIF ja escrites però canals incomplets. Cal conservar regles i evidències d'edició, alumnat, tarifa, diners, permisos i comunicacions, i eliminar la dependència de resums fiscals mutables.
