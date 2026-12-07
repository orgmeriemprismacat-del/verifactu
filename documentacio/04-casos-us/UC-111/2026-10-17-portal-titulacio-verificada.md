# UC-111 A111-02 · Pujada JASOM des del portal Moodle amb vinculació verificada

**Estat de lliurament:** codi preparat en branca, inactiu per defecte; no s'ha fusionat, desplegat, aplicat SQL ni activat cap flag. S'ha revalidat el `main` i els HEAD dels fronts #1044, #1018, #965, #878 i #1054. Cap connexió real WEB/PAY/portal ha estat executada.

## Regles i límits

- **DEC-USOC-JASOM-SALDOS-2026-10-15-01, ACORDADA:** la prova de titulació és una evidència per a secretaria, no concedeix saldo ni habilita el pagament. La concessió nominativa única només es fa després de JASOM totalment cobrat i conciliat; el codi és opcional. La retenció documental ha de tenir una política legal/comercial registrada i configurada per entorn; no se'n pressuposa el període.
- **UC-106** exigeix binding `uc106_campus_enrollment_binding` explícit, individual, `VERIFIED`, no revocat i concordant amb `inscripcions.ID/IDPAG/USUARI`. Un username, DNI, email o ID Moodle aportat pel navegador no acredita titularitat. Es reutilitza `CampusPaymentSession::principal()` i `Uc106VerifiedCampusAccess::assertBoundEnrollment` sense modificar-los.
- **UC-107** conserva la confirmació V2 per a la seva finalitat. **No** es reutilitza el seu bearer V2 com a token de pujada de titulació. No s'exporta el secret intern SIF a Moodle ni es barregen claus UC-107/UC-111.
- La ruta vella `web/ajax/enviarImatgeSocRecentTitulat.php` de main, blob `5719ff2b...`, coincideix amb `codi-drive/web-actual/` al tall antic; accepta noms/extensió pública i SMTP: **no reutilitzar**. #878 conserva la quarantena 503 pendent de consolidar. `original/` manté el valor històric, mai executiu.
- #965 és propietària de MIME/bytes i de `FilesystemNovicePromotionPrivateEvidenceStorage`/`NovicePromotionEvidenceService`; les seves versions auditades **han d'estar integrades** abans d'activar ingress. Aquesta modificació en #1044 només adapta el payload d'actor WEB verificat, sense substituir aquestes classes.

## Recorregut preparat

1. **GET `/intranet-alumne/titulacio-docent-novell.php`:** flag `UC111_PORTAL_EVIDENCE_ENABLED=1` obligatori; sessió Moodle actual i binding de matrícula `VERIFIED` consultat per `Uc106VerifiedCampusAccess::courses`. Només es mostren matrícules JASOM verificades i individuals. És presentació, no aprovació.
2. **POST `intranet-alumne/ajax/cursos/enviarTitulacioNovell.php`:** `sesskey` Moodle + same-origin + matrícula literal. El servidor rep `$_FILES` real, verifica owner per UC106, MIME via `finfo` i mida <=5 MiB. No accepta cap `DNI`, `canonical_party_key` o rol del navegador.
3. **Portal → WEB signat:** `Uc111PortalEvidenceSignedProtocol` limita el cos, exigeix HMAC SHA-256 amb domini `prisma:uc111:campus-evidence:v1`, timestamp 90 s, nonce i payload tipat; secret propi `UC111_PORTAL_EVIDENCE_HMAC_SECRET` mai equivalent al de PAY. `Uc111PortalEvidencePrivateClient` requereix HTTPS de WEB exacte per entorn i no segueix redirects.
4. **POST WEB `/ajax/uc111PortalEvidenceInternal.php`:** flag OFF per defecte, host/HTTPS revalidats, signatura abans de tocar BD; preflight InnoDB a `inscripcions`, `recent_titulat` i `uc106_campus_enrollment_binding`. Dins d'una transacció WEB, `assertBoundEnrollment(..., true)` fa `FOR UPDATE` i llegeix una única fila JASOM amb `VALIDAT=0` real. **PAY no torna a bloquejar aquesta mateixa fila des d'una connexió independent**, perquè WEB no pot alliberar-la fins que PAY respongui. Denega si s'ha revocat, s'ha aprovat o s'ha canviat el titular. Manté el lock fins que PAY ha respost; cap INSERT a WEB.
5. **WEB → PAY per `SifNovicePrivateEvidenceClient` de #1044:** signatura HMAC pròpia de WEB i action `WEB_VERIFIED_CAMPUS`; PAY fa una lectura WEB **sense FOR UPDATE** de l'origen signat, perquè el handler WEB ja conserva els locks InnoDB de binding i matrícula durant el transport; evita l'espera circular entre dues connexions WEB diferents. PAY associa el document a l'única validació pendent/participant de SIF, comprova `PARTY_KEY == SUBJECT_PARTY_KEY` i identitat DNI concordant amb WEB. La clau de titular SIF **no es genera a partir del DNI, username ni formulari**. Desa bytes/hash/MIME a la custòdia privada immutable de #965, i respon només `READY`/booleà. Cap publicació a `/ajax/resguards` ni SMTP.
6. **Timeout / error ambigu:** no reenviament automàtic ni segona aprovació/grant. El navegador deshabilita el formulari després d'un intent incert; cal inspecció manual de `discount_evidence` i custòdia SIF, mai esborrar fitxers sense prova.

## Fitxers nous / modificats

| Camí | Funció | Estat |
|---|---|---|
| `web/inc/Uc111PortalEvidenceSignedProtocol.php` | contracte curt de signatura, esquemes, domini i input | nou, backend |
| `web/inc/Uc111PortalEvidencePrivateClient.php` | Moodle → WEB HTTPS/HMAC, sense secret PAY | nou, backend |
| `web/inc/Uc111PortalEvidenceAdmission.php` | InnoDB/lock JASOM pending | nou, WEB |
| `web/ajax/uc111PortalEvidenceInternal.php` | receptor signat, doble validació owner i crida PAY | nou, OFF |
| `intranet-alumne/titulacio-docent-novell.php` | pàgina independent amb llistat verificat i sesskey | nou, OFF |
| `intranet-alumne/ajax/cursos/enviarTitulacioNovell.php` | POST amb sessió i fitxer, sense relació inferida | nou, OFF |
| `intranet-alumne/js/uc111-novice-evidence.js` | formulari sense auto-retry o exposició de secrets | nou |
| `intranet-alumne/tests/uc111_portal_evidence_offline.php` | HMAC/hosts/inputs/default OFF | nou |
| `web/inc/SifNovicePrivateEvidenceClient.php` (#1044) | nova entrada privilegiada de bytes verificats per WEB; conserve l'entrada existent | adaptat, owner de #1044 |
| `sif/src/Service/NovicePromotionEvidenceIngress.php` (#1044) | contracte `WEB_VERIFIED_CAMPUS` amb titular derivat del mateix SIF, identity WEB revalidada | adaptat, owner de #1044 |

## Proves i comprovacions ajornades

**Executades:** lint PHP de nous fitxers, JS `node --check`; 41 assercions offline (HMAC vàlid/alterat, temps, reutilització de secret, hosts, payloads, default OFF) sobre fonts sintètiques. No impliquen TLS, navegador real, MySQL, MIME de PDF real, sessions Moodle real ni compliment de retenció.

**No executat / pendent fins a entorn autoritzat:** php.ini `post_max_size/upload_max_filesize`, cookies/HTTPS, Moodle real, binding VERIFI­ED físic, dos locks MySQL, `SIF_LEGACY_DB` i permisos, API signatures contra PAY, idempotència de càrregues concurrents, documents PDF/JPEG/PNG adversaris, antivirus, política de protecció de dades, retenció i neteja legal, host DEV/PRE, SMTP ni E2E. El flag segueix OFF; el nou URL no apareix automàticament al menú legacy compartit (front #1054), per evitar solapament. Integrar un enllaç al menú quan la pantalla i les dependències estiguin revisades.

**Veredicte:** A111-02 disposa d'una ruta autenticada *en codi de branca*, no de lliurament final; UC-111 global continua NO-GO fins a consolidar #1018/#915/#965/#878/#970 i els connectors de consum/baixes.
