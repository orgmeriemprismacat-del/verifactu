# UC-111 A111-02 · Pont privat WEB→PAY per a titulació JASOM

**Tall d'origen:** `main@89859625f94629c56d83649cf7c62358a962f22d` (17/10/2026, 00:19 Europe/Madrid). **Estat:** implementació complementària en branca, **OFF / NO-GO**, sense merge, desplegament, DDL aplicat, correu ni dades reals.

## Regla vigent i procedència

- Governança `AGENTS.md`, `00-control/01-governanca/registre-decisions.md` i `PROTOCOL-DECISIONS-2026-10-11.md`. Regla aprovada `DEC-USOC-JASOM-SALDOS-2026-10-15-01`: validar titulació no crea encara saldo; només després de JASOM **íntegrament facturat, cobrat i conciliat** es concedeix un dret nominatiu. Les decisions fiscals i el període de retenció documental concret no s'infereixen: configuració explícita per entorn, pendent de confirmació legal/privacitat.
- `original/web/ajax/enviarImatgeSocRecentTitulat.php` (blob `7be648bf2cf8b8b8375e782c6eaaf5d731f1e3b1`) i `codi-drive/web-actual/ajax/enviarImatgeSocRecentTitulat.php` / `web/ajax/enviarImatgeSocRecentTitulat.php` del tall anterior (`5719ff2b7d198f2a19ba8634141ebd9f2d1df476`): antiga pujada pública amb extensió del client i efectes SMTP. **No reutilitzar ni activar.** #878 és l'únic front de quarantena de l'endpoint vell.
- A `main`, `NovicePromotionEvidenceService` (blob `47544cff...`) ja gestiona PREPARED→READY, idempotència i errors de custòdia. #965 (OPEN/DRAFT) implementa `NovicePromotionEvidenceMimeGuard`, comprovació real de MIME i storage immutable; **dependència obligatòria abans d'activar el pont**. Aquesta PR no duplica ni copia els seus fitxers.
- #1018 (OPEN/DRAFT) és propietària del staging HMAC WEB→PAY JASOM i del validador estricte de `VALIDAT`, #915 de secretaria/outbox/SMTP, #970 de la consulta, #950 del JS de descomptes compartit. No s'ha modificat cap fitxer d'aquestes PR.

## Nou recorregut candidat, amb trust boundary explícita

1. **WEB, futur consumer autentificat (NO connectat):** sessió/identitat i rebut de matrícula UC-107 V2 verifiquen al servidor que la persona és titular de l'ID_INSC. `SifNovicePrivateEvidenceClient::submitAuthorizedUpload()` exigeix un resolutor de propietat server-side; no accepta `PARTY_KEY` ni rol ni import del navegador. Només admet una pujada PHP real (`is_uploaded_file`), mida inspeccionada i MIME per `finfo`.
2. **WEB→PAY:** POST privat HTTPS amb host/entorn exactes, path `/api/novice-promotion/evidence.php`, HMAC signat sobre cos SHA-256, timestamp, actor `web-novice-evidence`, rol canal i nonce v4. Sense redireccions ni exposició de secrets en URL. Payload base64 màxim **5 MiB de bytes originals**, només PDF/JPEG/PNG si configurats; el client limita resposta a 16 KiB i no reenvia automàticament després de timeout incert.
3. **PAY, receptor OFF per defecte:** rebutja GET/altres amb 405, POST amb flag OFF amb 503 **abans de configurar credencials i connectar BD**. Amb autorització futura, limita entrada, autentica HMAC i exigeix rol explícit i actor fix. El client no és accessible directament al navegador.
4. **Vinculació autoritativa:** SIF exigeix exactament una operació comercial JASOM amb `discount_validation=PENDING`, `op=PENDING_VALIDATION` i participant/`SUBJECT_PARTY_KEY` concordants amb el `canonical_party_key` signat; WEB comprova la fila de `inscripcions` + `recent_titulat.VALIDAT=0`, DNI igual al participant SIF, exclusivitat i motors **InnoDB** de les dues taules; manté bloqueig WEB `FOR UPDATE` durant la persistència privada. No inventa alta, no decideix ni concedeix saldo.
5. **Custòdia:** arrel existent privada fora del DocumentRoot PAY, tempfile 0600, hash verificat, MIME dels bytes verificat per #965. `NovicePromotionEvidenceService::store()` usa clau idempotent del hash de contingut i `UUID_VALIDATION`, no emmagatzema ni retorna nom original. `RETENTION_POLICY_CODE` i `RETENTION_DAYS` s'han de definir expressament; no hi ha termini legal inventat. El resultat extern és només `READY` i si era reutilitzat, mai path, DNI, UUID ni document.
6. **Fallades i recuperació:** sense owner, WEB pendent, document invàlid, flags OFF, MIME absent, MyISAM, root públic, HMAC erroni o dades divergents → fail closed. Si la persistència SIF es completa però falla la resposta/commit WEB, el client no reintenta a cegues; un nou upload dels mateixos bytes reutilitza el registre idempotent un cop revisat. No s'emet cap factura, cobrament, concessió, codi, avís SMTP o modificació de la decisió de secretaria.

## Fitxers de l'increment

| Fitxer | Classificació | Propòsit |
| --- | --- | --- |
| `sif/src/Service/NovicePromotionEvidenceIngress.php` | **NOU / adaptació complementària** | Envelope, relació SIF/WEB, dades, locks, custòdia privada amb serveis existents |
| `sif/public/api/novice-promotion/evidence.php` | **NOU / inactiu** | Ruta HMAC interna, permisos, mides i resposta mínima |
| `web/inc/SifNovicePrivateEvidenceClient.php` | **NOU / inactiu** | Transport signat WEB; propietat obligatòria via resolver |
| `sif/tests/run-uc111-evidence-ingress-offline.php` | **NOU** | Fixtures PDO sintètiques, errors i OFF sense DB |
| `web/tests/uc111-private-evidence-client-offline.php` | **NOU** | Orígens HTTPS i OFF sense network |
| `original/`, `codi-drive/`, antiga ruta d'upload, storage #965, staging #1018, secretaria #915, consulta #970 | **INTACTES** | Sense restaurar vies retirades ni competir amb altres fronts |

## Configuració futura (no aplicada en aquest increment)

- WEB i PAY: `SIF_NOVICE_EVIDENCE_INGRESS_ENABLED=1` **només després d'autorització**, actualment absent/OFF. `SIF_ENV` per pin del host, `SIF_INTERNAL_API_BASE_URL`, `SIF_INTERNAL_API_KEY_ID`, `SIF_INTERNAL_API_SECRET` en runtime privat, separats per entorn. WEB requereix endpoint/session-owner real i token UC-107 V2 validat; aquest consumidor **encara falta** i no es pot habilitar la pantalla actual.
- PAY: `SIF_NOVICE_EVIDENCE_WRITE_ROLES=NOVICE_EVIDENCE_CHANNEL` després de configurar un actor/canal específic; `SIF_NOVICE_EVIDENCE_MAX_BYTES` entre 1 i 5242880, `SIF_NOVICE_EVIDENCE_ALLOWED_MIME` subset de `application/pdf,image/jpeg,image/png`, `SIF_NOVICE_EVIDENCE_PRIVATE_ROOT` existent i fora DocumentRoot, `SIF_NOVICE_EVIDENCE_RETENTION_POLICY_CODE` (codi acordat legalment) i `SIF_NOVICE_EVIDENCE_RETENTION_DAYS` (1…3650, definit per política). No copiar secrets ni documents al repositori.
- SIF: contractes/migracions `discount_evidence` d'A111-02 existents, `NovicePromotionEvidenceMimeGuard` i custòdia de #965 **integrats abans del GO**; DB WEB `inscripcions`/`recent_titulat` InnoDB i accés SELECT/lock del lector independent.

## Proves i límits

- **Executades localment PHP 8.4.24 (fonts del nou lot, sense checkout integral del repositori):** `php -l` de 5 PHP = **5 PASS/0 FAIL**. Runner SIF offline **34 PASS/0 FAIL**, PDO sense connexió real i resposta 503 OFF; runner WEB offline **15 PASS/0 FAIL**, pin HTTPS i OFF abans del resolver. El scaffold local d'autoload, `SifException` i `JsonResponse` és mínim i temporal; **no forma part de la PR**.
- **NO EXECUTAT / ajornat:** servei de custòdia real amb MySQL 8, concurrència dues sessions, hash/MIME d'un document legal real, política de retenció, HTTP/HMAC/HTTPS real, DEV/PRE, sessió i owner de navegador, proves de malware i antivirus, desplegament/flags/migracions, SMTP, Redsys, AEAT i E2E. Cap prova dels heads #965/#1018/#915 queda implícitament superada.
- **Bloqueig global d'A111-01:** `web/ajax/enviarInscripcio.php` al main anterior insereix `recent_titulat` després del COMMIT (sense comprovar execute), mentre #1000/#973/#978 i altres fronts porten aquest escriptor. No s'hi intervé: cal atomitzar/validar per l'owner de matrícula i provar fallada de l'INSERT amb replay UC107. Aquest pont no pot servir com a reparació d'una matrícula òrfena.

**Veredicte:** pont de codi implementat però no connectat a un consumer autenticat de WEB, amb dependències #965 i #1018 no integrades a main. UC-111 global encara **PARCIAL / NO-GO**. Preparar codi no equival a provar-lo en un entorn real ni a activar-lo.
