# Consulta alumne #2023 — desament aïllat i revisió OTP (candidata DEV)

## Decisió i límits

Continuació de #2206, #2099 i #2111. No és acceptació de #2023. El mode per
defecte continua sent consulta/previsualització sense desament. Cap flag,
DDL, migració, correu, desplegament ni dada real s'ha executat o activat.

La ruta POST `identity_save` és una implementació real de correcció limitada
a una matrícula individual aïllada que compleix **totes** les comprovacions
del servidor, amb IDPAG=0, A_PAGAR=0 i PAGAMENT=0, sense pagador, compte
Moodle (usuari=0), registre fiscal/econòmic, certificat, avisos, notes,
pagaments, descompte, REGAL, relacions de grup, curs o promocions. No calcula
cap import; només verifica els valors originals de WEB. No canvia documents
de les factures o el contacte autoritzat del pagador. No és una fusió de
persones i no reassigna IDPAG.

Una matrícula amb IDPAG positiu, pagaments pendents, historials, relacions
d'identitat o propietat UC130 **no es pot desar amb aquesta candidata**.
Aquests casos necessiten el coordinador durable d'autoritat WEB/SIF, inclosa
la revalidació del grant i del context dins de cadascuna de les fronteres
d'admissió de PAY, checkout legacy i UC130. No s'ha suposat que #2099
ja resolgui aquest contracte. No es modifica el motor econòmic o els
motors de canvi de curs, baixes o devolucions.

## Contracte

- POST JSON autenticat amb WRITE de la ruta i CSRF. Cap DNI/correu al query
  string. La fitxa general identifica la darrera matrícula; el modal, la
  seleccionada. No hi ha actualització múltiple.
- Preview: el servidor torna a validar document/correu, motiu, capacitat física
  i relacions. La proposta només rep un ticket HMAC de fins a 5 minuts quan
  la comprovació transaccional és favorable. Vincula actor, matrícula, àmbit,
  identitat anterior, proposta normalitzada, motiu, revisió i caducitat.
- Save: revalidació sota locks UC130 admission, OTP CURS i curs, en aquest
  ordre, i una transacció RR InnoDB. Bloqueig de fila, comprovacions de
  referències amb lectures bloquejants, CAS de bytes i revisió, readback i
  INSERT d'auditoria a la mateixa transacció. Qualsevol error fa rollback.
  La revisió ha d'avançar exactament una unitat. No s'admet replay d'un ticket
  consumit. Cap contacte PAY, fila SIF ni INTRA es modifica.
- El frontend separa revisió/desament, manté una única mutació, invalida
  proposta en editar un camp, descarta respostes obsoletes, reclama una
  reconsulta en cas de resultat incert i recarrega pel DNI retornat pel
  servidor. La matrícula seleccionada es reobre si continua visible.
- PAY OTP CURS: lectura de revisió WEB, MAC amb domini propi, lligam al
  repte i sessió, tres relectures abans d'enviament, verificació sota lock
  i grant. Canvi DNI/correu, inclòs ABA, invalida el grant anterior; quan es
  presenta un repte amb altra revisió es marca invalidat i s'audita, si el
  seu esquema ho admet. No canvia el pagador autoritzat. REGAL i TALLER
  mantenen el MAC anterior. Amb flags apagats es manté el contracte previ.

## Prerequisits NO executats

- Revisió i aprovació del DDL manual
  `../05-bases-de-dades/PROPOSTA-2023-ACADEMIC-IDENTITY-ISOLATED-DEV.sql`.
  No aplicar també la proposta #2099 si la revisió ja existeix. Verificar
  l'ordre dels triggers i tots els writers, imports, restauracions,
  REPLACE/DELETE+INSERT i reutilització d'ID; una restauració no pot
  ressuscitar grants. Verificar codi d'auditoria OTP a l'esquema real.
- Connexió dedicada, **mateix servidor MySQL autoritatiu** amb web_dev,
  sif_dev i intra_dev reals (no còpies, rèpliques, ni altres DB homònimes),
  permisos SELECT limitats a les famílies referenciades al writer,
  UPDATE exclusivament DNI/CORREU i INSERT d'auditoria WEB sense
  UPDATE/DELETE. Si les autoritats reals estan en servidors separats,
  aquesta candidata no és aplicable; cal protocol distribuït durable.
  Validar inventari de totes les referències reals (incloent serveis externs,
  baixa V5, devolucions, importadors i identitats Moodle) i índexs de les
  consultes bloquejants abans d'autoritzar cap ús. La comprovació de
  famílies conegudes no és una prova d'absència de relacions desconegudes.
- Configuració privada: `INTRA_ACADEMIC_IDENTITY_DEV_DSN`,
  `INTRA_ACADEMIC_IDENTITY_DEV_USER`, `INTRA_ACADEMIC_IDENTITY_DEV_PASSWORD`,
  `INTRA_ACADEMIC_IDENTITY_AUDIT_KEY` (mínim 32 bytes). No incorporar secrets
  al repo, logs o payloads. Clau d'auditoria estable i política d'accés/retenció.
  El motiu queda en auditoria privada; DNI/correu no es registren en clar.
- Els tres gates DEV han de continuar apagats fins a acceptació:
  `INTRA_ACADEMIC_IDENTITY_PREVIEW_ENABLED`,
  `INTRA_ACADEMIC_IDENTITY_WRITE_CANDIDATE_ENABLED`,
  `SIF_PAYMENT_ACADEMIC_REVISION_ENABLED`. No desactivar el guard OTP després
  d'acceptar canvis sense revocar/drenar sessions i reptes existents.

## QA

Proves executables Node sense HTTP/BD: contracte de seguretat, contracte
d'identitat, curs ECON, curses AJAX, desament únic, invalidació de proposta,
matrícula obsoleta, recàrrega DNI nou, resposta inconsistent, cancel·lació
i resultats incerts. Les proves pures PHP queden preparades (PHP CLI no
disponible en aquest entorn). Les 21 proves SQLite existents del filtre
«Com ha pagat» continuen essent regressions, no equivalen a MySQL.

QA d'acceptació obligatòria en BD sintètica DEV abans d'habilitar:
1. Sense flags: identitat en consulta, POST refusa.
2. WRITE/READ, CSRF, origen, actor, entrada addicional i ticket manipulat.
3. DNI/correu individual sense IDPAG: previsualització i persistència,
   revisió incrementada, una auditoria, recerca nou DNI i matrícula.
4. CAS antic, ticket caducat, ABA, doble clic, dupli­cat concurrent,
   rollback forçat en auditoria, resposta perduda després de COMMIT.
5. Cada relació bloquejant, historial, IDPAG>0 (pagat o pendent), regal,
   PACK/GRUP, pagador tercer, UC130, promoció i USUARI.
6. Reptes antics i grants antics, canvi de DNI únic, canvi de correu,
   canvi A→B→A, invitació obsoleta, REGAL/TALLER, schema absent,
   revalidació en intents PAY i prova de concurs amb canvi de curs.
7. Provar MySQL real, locks i plans d'índex, compatibilitat de schema,
   DOM real, PDF i observacions de certificació. Cap prova en dades reals.

No s'ha fet merge, desplegament ni activació.
