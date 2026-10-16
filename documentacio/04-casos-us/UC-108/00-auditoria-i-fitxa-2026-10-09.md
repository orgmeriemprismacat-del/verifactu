# UC-108 — Sol·licitar i gestionar un tastet gratuït

<!-- functional-review-139:2026-10-16 -->
> **Revisió funcional parcial 16/10/2026 · UC-108.** L'alta gratuïta no genera factura ni cobrament; consentiment, confirmació i matrícula continuen essent estats diferenciats. Les PR de recuperació i bloqueig d'altes no es donen per integrades.
> [Contrast, UML, fonts i criteri específic](revisio-funcional-2026-10-16.md). Tall `5693958af0e6f79311f35b75797d9f0b5db231cd`; no certifica totes les afirmacions de la fitxa ni proves/producció. Els estats antics es conserven com a antecedents del seu tall.
<!-- /functional-review-139 -->
**Auditoria reconciliada · 09/10/2026.** Base de contrast: `main@3b50a7b5bbc08c70bb552cd4af3856e1ed1c2078`.
**Semàfor:** BLOQUEJADA per integrar el flux mutador; documentació reconciliada parcial. Cap prova de producció ni de desplegament.

## 1. Procedència i no duplicació
- Històric preservat: `documentacio-pendent-validacio/06-fitxes-funcionals/uc-108.md`, `documentacio-pendent-validacio/07-uml-integrat/uc-108-*.md`. Documents de 29/09; les descripcions ACTUAL d'alguns UML són prèvies als merges.
- Desenvolupat: `codi-drive/web-actual/` (són còpies de contrast, NO equivalent a desplegament).
- ORIGINAL: `original/web/`, sense canvis.
- PR ja fusionades: #8 documentació (merge `4c6ee238`), #9 primer hardening (merge `e0dcfd01`), #10 hardening complementari (merge `a6c6b143`). No crear noves PR que repeteixin aquests diffs.
- `web/` contenia només un marcador abans d'aquesta reconciliació. Aquesta branca promou exclusivament `Uc108Validation.php` i el test sense executar un cutover.
- Dependències externes: MySQL legacy `reptes`, `inscripcions_reptes`, `mailing`, `params`; SMTP de `MailSMTPComvive`; Moodle/campus amb operació manual de secretaria; possible decisió futura SIF subjecta a DEC-108-06.

## 2. Fitxa funcional contrastada
**Objectiu:** un visitant consulta un tastet gratuït, emplena el formulari, envia la petició i rep una confirmació de *sol·licitud*, sense equivalència amb activació acadèmica.

**Actors:** visitant/participant; secretaria (tramita i activa campus manualment); Isa i desenvolupament (escalat d'incidències de credencials); servei SMTP; Moodle; UC-125 per mailing/baixes.

**Precondicions:** repte existent i publicat amb `reptes.ESTAT=1`; identificació i correu vàlids; no existència d'una altra petició pendent/accés actiu bloquejant segons estat autoritatiu (actualment no acreditat). El web NO pot suposar que la persona té accés al campus.

**Flux FINAL:** P-TAS-01 llistat → P-TAS-02 fitxa → P-TAS-03 formulari i POST validat al servidor → inserció/reutilització atòmica d'una petició → notificació/outbox idempotent i subscripció comercial segons decisions → P-TAS-04 confirmació de recepció → secretaria tramita en 24–48 h laborals → activa Moodle manualment i registra venciment exactament set dies després de l'activació efectiva. Si la incidència impossibilita l'accés, set dies nous des de la resolució.

**Alternatives / excepcions:** recurs inactiu → no admetre petició; camps invàlids → no escriure; petició pendent o accés actiu → no duplicar; accés caducat → desbloqueig persona+tastet i *nova* petició web; baixa/denegació → nova petició segons política i historial; error SMTP després del commit → persistir incidència i no afirmar lliurament; peticions concurrents → exactament una inserció/efecte; token incorrecte o fora de ruta → rebutjar sense filtrar dades personals.

**Mailing i decisions:** DEC-108-04: el tastet gratuït comporta alta al butlletí i es permet baixa posterior; el mateix retry no pot reactivar baixa. DEC-108-07: avisos de tastets i butlletí general són una única subscripció, no dos canals independents. **Obert:** tastet A → baixa → tastet B (política de supressió); DEC-108-01 expiració/retirada de tokens; DEC-108-06 integrar o no FREE_SAMPLE al SIF. Cap d'aquestes qüestions es dona per implementada.

**Postcondicions de la petició:** petició duradora identificable i confirmació de recepció; zero obligació de pagament, zero factura i zero registre AEAT per aquest formulari mentre DEC-108-06 segueix oberta. No acreditar pas a Moodle ni SMTP sense prova d'entorn.

## 3. Quatre estats
| Àrea | ORIGINAL | ACTUAL PRODUCCIÓ | DESENVOLUPAT a main | FINAL |
|---|---|---|---|---|
| Llistat P-TAS-01 | `original/web/Tastets.php` hash `a7c7102` | NO VERIFICAT | mateixa còpia a `codi-drive`, sense diferències de blob | llistar només reptes actius |
| Fitxa P-TAS-02 | `Tastet.php` hash `8fa65e6` | NO VERIFICAT | `codi-drive/.../Tastet.php` hash `89372a5` | no dependre d'un curs original actiu |
| Formulari P-TAS-03 | `InscripcioTastet.php` hash `6bf6fa6` | NO VERIFICAT | hash `891e967` i JS hash `71ef7c6` | validació coherents client/servidor |
| Mutació POST | `ajax/enviarInscripcioTastet.php` hash `6c3357c` | NO VERIFICAT | hash `bb36968` amb bloquejos crítics | atòmic, idempotent, resposta tipificada, outbox |
| Confirmació P-TAS-04 | confirmador original hash `1dcae17` | NO VERIFICAT | endpoint hash `a271900` i classe `Uc108ConfirmationToken` hash `588dd6c` | v2 verificat, ruta vinculada i política d'expiració |
| Mailing | `MailSMTPComvive.php` hash `ebf6ecc` | NO VERIFICAT | hash `8fd9d1f`; no outbox | enviament verificable, reintents idempotents, supressió respectada |
| Campus | no acreditat per codi web | NO VERIFICAT | no consta integració executable segura | alta manual amb estat i 7 dies exactes |

**Important:** els SHA curts són SHA de blob, no SHAs de commit. La base de commit comuna és la de capçalera.

## 4. Evidències i regressions crítiques trobades en el desenvolupat
| ID | Fitxer i línies a main | Defecte contrastat | Estat |
|---|---|---|---|
| 108-B01 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:21,51-63` | s'assigna `$request`, però es consulta `$input` i `$esPost` sense assignació local; no es pot acreditar validació servidor del POST | P1, BLOQUEJAT |
| 108-B02 | `codi-drive/web-actual/js1619773569/mostrarInscripcionsTastets.min.js:837-853` | el POST no envia `email_conf` ni `tipus_doc`, tot i existir a la UI | P1, BLOQUEJAT |
| 108-B03 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:408-456` | bloc `mailing` repetit, `try` intern i control d'errors aparentment no tancats; `echo` token dues vegades (393 i 447) | P1, lint i correcció requerits |
| 108-B04 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:345-355` | INSERT sense garantia atòmica davant de dues peticions competidores; manca consulta de l'esquema/índexs real | P1, esquema requerit |
| 108-B05 | `codi-drive/web-actual/ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php:14-57` | espera `$_GET['keyEncr']` i valida CBC llegat manualment; no usa el verificador v2 importat | P1, bloquejat |
| 108-B06 | `codi-drive/web-actual/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js:135-154` | el token del fragment torna a enviar-se a la **query string** tot i fer POST | P1, filtració de credencial URL |
| 108-B07 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:338-350` | `USUARI_MDL` derivat de dígits del document i `DATA_INSC=CURRENT_TIME`; verificar contracte Moodle i tipus real de columna | P2, NO VERIFICAT |
| 108-B08 | `codi-drive/web-actual/Uc108ConfirmationToken.php:8-76` | token v2 amb `iat` però sense caducitat; la classe és auxiliar, no integració activa comprovada | DEC-108-01 oberta |
| 108-B09 | `codi-drive/web-actual/ajax/enviarInscripcioTastet.php:409-435` | accés a mailing sense política acreditada de baixa/supressió i sense retry idempotent | DEC-108-04/07 parcial |
| 108-B10 | `documentacio-pendent-validacio/07-uml-integrat/uc-108-*.md` | UML ACTUAL històric encara explica GET amb PII / precheck i altres passos que PR #9 va modificar | substituït per nous UML amb evidència, no reescrit l'històric |

## 5. Trasllat selectiu i dependències
- **Promoguts sense canviar bytes:** `Uc108Validation.php` i el test corresponent a `web/` perquè no existeixen a l'original i són autocontinguts; la còpia de contrast queda preservada. Codi NO connectat a pàgines fins a una PR posterior de cutover.
- **No copiar** `Tastets.php`, `pagina_tastets.php`, `pagina_tastet.php`, `mostrarTastets.min.js` ni `mostrarTastet.min.js`: SHA idèntic a ORIGINAL; inventariar només.
- **Candidats amb canvis però sense promoure encara:** `Tastet.php`, `InscripcioTastet.php`, `PaginaConfirmacioTastet.php`, endpoints `ajax/*Tastet*`, JS de formulari/confirmació, plantilles `pagina_inscripcions_tastets.php`, `pagina_confirmacio_tastets_automatic.php`, `.htaccess`, `MailSMTPComvive.php`. Cal reparar el contracte complet, verificar `ConnexioBBDDSTMT`, `Text`, `Curs`, `Url`, `Imatge`, PHPMailer, loader i versió JS abans de promoure i activar.
- **Token v2:** no promoure com a flux actiu fins que emissor, verificador, JS POST, compatibilitat històrica i DEC-108-01 siguin coherents.
- **SIF i altres carpetes d'intranet:** no modificar sense consumidor demostrable; no duplicar cap nucli compartit.

## 6. Proves i criteri d'acceptació
- Evidència executada sobre els **bytes SHA coincidents** de `Uc108Validation.php` i `uc108_validation_test.php`: `php -l` OK en tots dos; script 10/10 assercions OK. Això valida exclusivament la unitat pura.
- **NO EXECUTAT/NO VERIFICAT:** lint del handler complet, tests PHP dels tokens en aquesta represa, integració HTTP, MySQL amb esquema real, concurrència, CSRF si aplica, navegador, SMTP, Moodle, dades de producció, GitHub Actions i desplegament.
- Gates per a entrega: lint i proves del handler i JS; contracte POST explícit; verificació de token sense URL sensible; garantia única per persona+tastet+estat sota concurrència; outbox SMTP; baixa UC-125; prova de reintents/replays; consulta de schema/índexs; manual Moodle/7 dies; comparació de PR amb main i CI o evidència manual equivalent.

**Conclusió:** documentada parcialment, desenvolupat existent però el flux d'alta és **NO-GO**. No fer merge de controladors ni desplegar fins superar aquests gates.
