# FAC-044 DEV: de la titularitat acreditada a l'expedient operatiu

## Límits i ordre

No executar SQL per atribuir titularitat, inventar cobrament, crear una baixa,
rectificativa, justificant o una reserva. No reutilitzar els quatre casos
DEV-QA de consulta com a autoritzacions. No canviar els gates pel desplegament.

1. PAY privat: desplegar les classes i scripts segons el manifest (fora del
   DocumentRoot). Provisionar `htdocs/private/fac044-course-owner/` i
   `htdocs/private/fac044-course-owner/incoming/` mode 0700, arxius 0600,
   sense enllaços ni accés HTTP. Les claus **públiques** existents
   `SIF_FAC044_DIRECT_REQUEST_PUBLIC_KEY_B64` i
   `SIF_FAC044_DIRECT_OWNERSHIP_PUBLIC_KEY_B64` han de correspondre a
   dues autoritats independents RSA >= 2048. No copiar claus privades a PAY.
2. Amb un CHARGE real, individual, CURS, confirmat i amb atribució fiscal
   completa, el propietari privat pot executar
   `php scripts/process-fac044-course-owners.php --prepare <id_insc> <uuid_payment>`.
   Retorna un abast **sense signar**, amb rollback (també del FLOW inicial).
   No necessita activar l'escriptor; no acredita el titular. Si només hi ha
   FTP/cron, el propietari de custòdia puja `draft-roster.json` (0600)
   al directori privat, amb una llista de fins a 100 objectes de dos camps
   `id_insc` enter i `uuid_payment` string, seleccionats del cens real.
   Executar el cron privat `scripts/cron/devolucions-preparar-titularitat.php`
   i recuperar `draft-result.json` (0600) per FTP privat; el log només té
   recomptes. El fitxer conté drafts sense signar i referències REVIEW.
   **Comvive sense sortida:** el cron escriu també
   `htdocs/private/fac044-course-owner-draft-status.json` (0600) des de
   l'arrencada, o el mateix nom dins `private/fac044-course-owner/` si
   el directori privat arrel no és escrivible però el de titularitat sí.
   `COMPLETED` / `REVIEW_REQUIRED` amb `result_written=true` confirma
   l'escriptura del resultat de **la mateixa execució** (inclou SHA-256).
   `ERROR` inclou l'etapa, classe/codi i, quan pertoqui, mode/permisos i
   índex del selector, sense credencials, missatges SQL, dades de cobrament
   ni proves. Si no es genera cap dels dos fitxers d'estat, verificar que
   Comvive realment executa el PHP CLI de PAY-DEV i pot escriure en un
   directori privat; una execució interrompuda abans del bootstrap no
   es pot registrar. No considerar un `draft-result.json` antic com
   l'èxit d'una execució nova. No es canvien flags ni permisos automàticament.
   Si hi ha candidats REVIEW, l'estat incorpora `details.review_reasons`
   (recompte per codi) i `details.review_cases` (índex 1-based del roster,
   causa i comprovacions tècniques disponibles). Els checks procedeixen
   de la mateixa transacció FE/FLOW: tipus d'assignació, cobertura fiscal,
   reversions, presència de l'operació a la instantània, estat de la
   procedència comercial i correspondència CURS. Només indicadors i
   comptadors; no dades personals, UUID de cobrament, imports ni contingut
   de la instantània. `OTHER_DOMAIN_REVIEW` continua bloquejat i requereix
   més anàlisi, no autoritza una excepció. El format operatiu de
   `draft-result.json` no canvia; no s'obtenen ni se signen proves amb
   aquest diagnòstic.
3. Reconciliar a la font real del proveïdor/banc o comptabilitat, i obtenir
   l'autorització de petició de l'actor real. Els dos propietaris independents
   signen els documents descrits a sota. Si falta prova, aturar i deixar REVIEW.
4. Via FTP de custòdia, pujar el parell complet al directori incoming amb el
   nom de 64 hex de `proof_reference` (sense el prefix) + `.json`. Pujar
   primer amb extensió temporal i fer rename només un cop completat.
   El cron privat `scripts/cron/devolucions-acreditar-titularitat.php`
   publica i incorpora només parells signats vigents si
   `SIF_COURSE_OWNER_CERT_DEV` ja és habilitat pel responsable. Alternativa
   CLI: `--publish <proof_reference> < parell.json` i
   `--apply <proof_reference>`. No es registra cap moviment.
   El cron processa fins a 100 entrades; un fitxer .processing es conserva
   davant error/resultat incert: NO esborrar-lo/reintentar a cegues. Contrastar
   journal i petició original; .done és custòdia privada, no cua.
5. Crear la petició de negoci real: baixa autoritzada (propietaris UC-006/CUR-010),
   reducció UC-090 ja efectiva o petició directa autoritzada. Per a peticions
   directes, utilitzar el mecanisme existent
   `publish-fac044-intake.php prepare` / `prepare-native-reduction` i
   `issue-fac044-source.php` en les autoritats independents. L'abast
   de titularitat nou és llegit pel mateix `SharedReceiptVerifiedOwnerResolver`,
   `CourseTermsFundEvidence` i preparador FAC-044; la signatura de certificat
   no substitueix cap d'aquestes peticions.
6. Si només hi ha FTP/cron, provisionar `private/fac044-intake/incoming`
   (0700). Cada `<request-uuid>.json` (0600) conté exactament els camps
   `actor` (actor V1 o null V2), `previous_sha256` (null per primera
   publicació, digest exacte per renovació) i `pair` (string JSON del parell
   FAC044 DIRECT ja signat). El nou cron privat
   `scripts/cron/devolucions-publicar-peticions.php` invoca el publicador
   existent, amb el mateix gate DIRECT_PUBLISH. No crea una aprovació.
   La incorporació real segueix el cron existent de la intranet
   `scripts/cron/devolucions-incorporar-peticions.php` amb els seus permisos,
   gates i reserves. No programar-los ni habilitar-los per defecte.
7. Validar visualment els casos creats i les accions segons estat i permisos.
   Mantenir les dades de cobrament existents. No executar moviments bancaris,
   facturar, alliberar reserves o registrar decisions via aquest importador.

## Contracte de la font de titularitat

Parell JSON amb exactament quatre strings `request`, `request_signature`,
`ownership`, `ownership_signature`. Cada document és JSON UTF-8 i la
signatura RSA-SHA256 base64 de **bytes exactes**:
`SIF/DEV/FAC044/COURSE-OWNER/1/REQUEST\n` + request i
`SIF/DEV/FAC044/COURSE-OWNER/1/OWNERSHIP\n` + ownership (LF real).
No reutilitzar signatures DIRECT/1. Les fonts signen únicament documents
revisats, amb l'evidència original en custòdia autoritzada, mai un esborrany
autoemplenat per PAY.

- REQUEST: `schema=FAC044_COURSE_OWNER_V1`, `issued`, `expires` (Unix
  enters, màxim 900 s), `request_id` UUID, `actor` persona/servei autoritzat,
  `action` ISSUE/REVOKE, `uuid_payment`, `scope`.
- ISSUE scope: els set camps exactes del draft: uuid_payment,
  receipt_reference, uuid_operation, idpag, enrollment_id,
  confirmed_charge_cents, coverage_fingerprint. No reconstruir-los amb SQL.
- OWNERSHIP: schema igual, issued/expires, request_sha256 (digest exacte
  dels bytes request) i proof. ISSUE proof: verified true, scope idèntic,
  proof_reference determinista del draft, proof_hash SHA-256 de l'evidència
  real en custòdia, valid_until UTC `YYYY-MM-DD HH:MM:SS.ffffff`,
  payer_type/ref, owner_type/ref, basis DIRECT/THIRD_PARTY/ASSIGNMENT,
  evidence_source PROVIDER_VERIFIED/ACCOUNTING_APPROVED. Tipus PERSON/ENTITY,
  referències canòniques opaques, no IBAN/PAN ni document original.
- REVOKE scope: enrollment_id, receipt_reference, certificate_fingerprint,
  issue_event (del journal original). Nou request_id. Proof: verified true,
  context (action, request_id, els quatre camps scope i proof_reference
  original), proof_hash de la revocació independent. La font revocada no
  es pot reemplaçar per ISSUE. Revocació del certificat, no del cobrament.
- Custòdia: conservar els fitxers publicats i els seus locks estables; no
  modificar-los per FTP ni eliminar evidència activa. Només publicador privat.
  Les signatures de l'acció es comproven dins la finestra inicial; els
  consumidors posteriors exigeixen certificat no revocat, prova signada
  original exacta vigent, font present, fingerprint i abast real idèntics.
  No renovar el certificat canviant hashes o terminis.

## Estat

No hi ha acreditacions independents adjuntes ni connexió a la BD/hosting en
aquesta entrega. Els 29 CHARGE Redsys confirmats del cens DEV no tenen
titularitat acreditada en la consulta facilitada: no es poden donar per
operatius fins al pas 3. Es manté el mode transitori. Cap flag, cron, secret
o moviment activat. Els cobraments compartits, migrats, bancaris o amb
atribució incompleta necessiten el seu propietari especialista existent.

## Seguiment del resultat privat (28/12/2026)

El resultat de cron aportat per DEV indica `result_written=true`, 0 drafts,
15 revisió: 13 `COMMERCIAL_PAYER_LINEAGE_REVIEW` amb PAYER/link absents i
cobertura completa, 2 `CONFIRMED_CHARGE_REQUIRED`. El productor i consumidor
individual FAC044 comparteixen ara l'abast del cobrament directe CURS
congelat, amb operació nativa, CHARGE Redsys únic, matrícula i IDPAG
coincidents, sense origen monetari contradictori. No es creen PAYER ni links
sintètics. Els diagnòstics `DIRECT_CURS_CHARGE_REVIEW`,
`DIRECT_CURS_OPERATION_REVIEW`, `DIRECT_CURS_FUND_ORIGIN_REVIEW` mantenen
els casos no acreditats en revisió.

Desplegar PAY `src/Service/LateDiscountChargeDeclaredPayerSource.php`,
`src/Service/LateDiscountVerifiedReceiptPayerReader.php` i
`scripts/process-fac044-course-owners.php`; repetir el mateix cron privat
de preparació i recuperar el status. Els dos CHARGE no confirmats requereixen
consulta de només lectura del rebut a sif_dev abans de corregir el roster.
Un draft no és un certificat, cap baixa ni un expedient operatiu: s'han de
lliurar encara les autoritzacions i acreditacions reals per completar-lo.
Cap migració, flag nou o moviment econòmic.
