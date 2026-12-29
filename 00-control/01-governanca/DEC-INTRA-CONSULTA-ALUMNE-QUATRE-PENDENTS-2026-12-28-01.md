# DEC-INTRA-CONSULTA-ALUMNE-QUATRE-PENDENTS-2026-12-28-01

**Acord exprés de Meriem, 28/12/2026:** corregir els quatre pendents de Consulta alumne, contrastar DEV i integrar en mode transitori, sense activar cap flag. Aplicació de la decisió V12 i del registre INTRA existent; no s'aprova cap nova regla fiscal ni se supera la independència del journal o l'acreditació del saldo.

## Evidència DEV observada, no acceptació de la candidata

- Reproducció autenticada de l'editor seleccionat, lectura wallet, detall GRUP i pestanya Pagament, sense desar canvis. La pantalla servia una referència d'assets anterior a la de #2705; Meriem confirma haver desplegat #2705 i migrat el journal, amb les tres variables del journal i els permisos SELECT/INSERT/UPDATE configurats. No s'infereix el motiu del journal a partir d'aquestes declaracions.
- Editor: HTTP 503, `AUDIT_JOURNAL`, ref `016b2c2416ab529c`; log INTRA del 28/12 23:27:04. El checkpoint intern de l'owner no figura en les línies facilitades.
- Wallet: HTTP 503, ref INTRA `bcd08f0301402fa2` i PAY `47b8a407d68a26ee`, log OWNER/SHARED_OWNER_CONFIG 23:27:16. Meriem confirma que no existeix `private/config/fac044-projection-owner.php` a PAY DEV. Aquesta és una dependència de desplegament real, **no** una absència de diners.
- GRUP: HTTP 409, relació de família no acreditada; no s'ha obtingut l'etapa exacta del servidor. No es declara que el grup concret tingui un duplicat.
- Pagament: import pendent verificat al panell independent, detall WEB complet no visible; no es declara confirmació de tots els mètodes.

## Codi

- AL-003/004/006: diagnòstic tancat, no sensible, del journal INTRA; es preparen les mateixes sentències SELECT, INSERT i UPDATE del circuit real abans d'oferir editar, sense executar DML. Secret, perfil independent, entorn, InnoDB, fila seleccionada, CAS, intent durable UNKNOWN i ACK continuen intactes. L'operador tècnic veu l'etapa segura; no es publica cap credencial ni SQL.
- AL-002/024: INTRA i PAY poden llegir un conjunt acotat de contactes responsables **exactament iguals** de `respGrups`, ordenat per ID. Qualsevol diferència, absència o més de 500 files obliga a revisió; es manté relectura, prova de família i límits d'ACL. No es modifica el WEB ni es dedueix titularitat monetària.
- AL-008/025: si tots els selectors fallen i n'hi ha en 409, el modal només admet la lectura WEB parcial amb una resposta independent FULL d'imports de la mateixa matrícula i reconfirmació de total/pagat. El 409 no és una indisponibilitat, ni una autorització. 401/403, evidència invàlida i discrepància continuen bloquejant. Sense escriptura de pagament, pagador ni condicions a partir d'una lectura parcial. Botó de reconsulta; no s'afegeixen avisos a cada fila.
- AL-008/025/FAC-044: PAY distingeix owner absent, permisos insegurs i contracte invàlid quan falla **la càrrega de l'owner** després de FULL ACL; INTRA conserva REVIEW amb sis imports null. No es canvien resultats de fallades de BD, denegacions, cleanup ni locks. No es crea una disponibilitat fictícia, no es modifica el compte WEB ni s'amplien permisos. El servei es pot reconsultar quan la configuració estigui provisionada. Asset versionat; es conserva el disseny aprovat.
- Alternatives descartades: permetre editar sense registre durable; triar arbitràriament un responsable; interpretar 409/503 com a zero o com a autorització; crear un callback de cobertura que retorni true sense verificar els escriptors llegats.

## Pas necessari de desplegament i acceptació

PAY DEV necessita el fitxer fix fora del DocumentRoot `private/config/fac044-projection-owner.php`. El contracte real és `SharedTransitionalProjectionFence::fromPrivateConfiguration`: array amb `all_channel_coverage` (Closure d'autoritat de desplegament), opcionalment les parelles de providers de cancel·lació/retenció existents i el bundle `web_writer` si l'àmbit no permet reutilitzar el WEB central. Per FAC044 DEV el codi ja reusa el bundle central quan `SifDatabaseCredentialBoundary::sharedDevOwner` ho acredita. No crear un altre usuari ni canviar flags per aquest canvi. La Closure ha d'acreditar en les sessions i l'àmbit exactes la participació real dels ingressos i escriptors WEB/INTRA, sense mutació/locks addicionals; **no** s'admet una Closure constant ni un provider inventat. El directori i fitxer han de ser no modificables pel procés PHP; no symlinks, no permisos grup/altres d'escriptura. El codi no pot provisionar aquesta autoritat per FTP ni verificar-la al hosting des del repositori. En les dades que necessiten prova externa de recepció/propietat, també cal la custòdia ja exigida pel circuit FAC044; cap bypass.

Pujar els fitxers canviats dels dos canals, comprovar referència `four-blockers-20261228`, obrir el modal personal i veure el codi d'etapa si encara falla; comprovar el DSN efectiu de DEV i grants reals amb el preflight existent sense DML. Repetir GRUP (si 409, log `INTRA_STUDENT_ENROLLMENT_KIND_REVIEW` i l'etapa PAY), Pagament (imports i mètodes, sense edicions a resultat parcial), wallet (només imports acreditats quan l'owner real estigui disponible). Acceptació funcional/HTTP/MySQL/FTP d'aquesta candidata **NV**; no hi ha simulacions a DEV ni activació de flags.

## Proves locals

Tres runners PHP WASM sense BD (editor, selectors/lectura parcial i quatre bloquejos), lint PHP i sintaxi JS. Contracte Node de wallet PASS. Layout Chromium SKIP per manca d'executable configurat. No són execució del motor fiscal/MySQL ni prova visual de la candidata a DEV.
