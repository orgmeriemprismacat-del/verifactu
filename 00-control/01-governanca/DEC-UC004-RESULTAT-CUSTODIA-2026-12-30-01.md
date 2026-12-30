# DEC-UC004-RESULTAT-CUSTODIA-2026-12-30-01 — Evidència de la cua i custòdia de l'enllaç

**Encàrrec de Meriem, 30/12/2026:** verificar disseny i funcionament de factura abans de pagar, corregir errors i integrar a main, sense reemetre A2026/2967 ni activar flags. Continuació tècnica de DEC-INTRA-SHELL-COMU-2026-12-25-01, DEC-INTRA-UC004-LINK-COVERAGE-2026-12-25-01 i DEC-UC004-GRUP-DENEGACIO-SIGNADA-2026-12-30-01. No nova regla fiscal ni nova autorització econòmica.

## Evidència DEV

Consulta autenticada només lectura, pel número original: emissió fiscal emesa, PDF preparat, WEB inicial confirmada, còpia d'arxiu acceptada, correu destinatari en cua i enllaç pendent de publicar; 154,00 €, A2026/2967. Verificació visual de passos 1 i 5: shell comú, hamburguesa, sessió/tancament, fons gris clar, cinc passos i targetes diferenciades; sense banda transitòria redundant. No s'han disparat confirmacions, cobraments, publicacions, correus o modificacions. No hi ha informe privat posterior al 30/12 17:01 CET anterior a #2874; no es pot atribuir el 409 residual per factura ni confirmar el desplegament dels tres fitxers de #2874.

## Correctiva

- Lector SIF de custòdia: valida també SQLSTATE després de fetchAll; un error PDO silenciós no acredita absència de moviments, intents, historial de versions ni registres. Manté la fallada explícita 503 i no modifica queries de cobrament, fences, permisos o transaccions.
- Resultat UC004: en absència de fila d'enllaç, consulta l'historial existent. Amb esdeveniments supervivents queda REVIEW_REQUIRED, no pas pendent de primera publicació. L'expiració ACTIVE només s'accepta amb data UTC exacta vàlida; error de lectura o data incoherent queda en revisió. No es reconstrueix cap token.
- Cada reserva de correu es consulta amb identitat exacta, unívoca, factura i plantilla de la decisió original, incloent NEXT_ATTEMPT_AT; no es llegeixen continguts o adreces. Per a PENDING informa DUE, DEFERRED i hora de següent intent, o UNKNOWN; mateixa semàntica civil Europe/Madrid del cron. SENT significa acceptació del servidor, no lectura del destinatari. No es crea una nova reserva ni es força un reintent. No s'infereix el motiu del 409 a partir de l'horari.
- Pas 5 conserva el disseny aprovat i el text de darrera consulta; només afegeix informació útil de reintent i alerta de revisió quan correspon. Si una resposta d'una release mixta manca la informació del gate d'enllaç, no s'afirma evidència completa. Refresc acotat original, ACL, CSRF, HMAC, lectura només i controls de PDF intactes.

Alternatives descartades: publicar automàticament malgrat historial orfe, modificar cobertura fiscal, eliminar registres, reemetre o reenviar manualment, afirmar enviament per la còpia d'arxiu. No s'ha recuperat el 409 de cobertura amb una excepció no acreditada.

## Proves i desplegament

15 proves Node del resultat PASS, 19 assercions PHP WASM amb PDO de lectura aïllat PASS, 4 suites existents de denegació GRUP, correu integrat, enllaç compartit i token/pla PASS. Lints PHP i JS PASS. No acredita MySQL8, concurrència, SMTP, TPV o desplegament. DEV pre-correctiva consultat, no verificació física de la nova release. FTP selectiu: `sif/src/Service/InvoicePaymentLinkService.php`, `sif/src/Service/Uc004IssuedResultStatus.php` i `intranet/public/js/alumnes-genera-factura-abans-pagar.js`; l'asset es versiona pel hash existent. Sense flags ni DDL. NO GO operatiu fins a ACTIVE i SENT verificats de la factura original i prova de checkout autoritzada sense efectuar cobrament.

### Reprova física DEV — 30/12/2026, 19:06–19:08 CET (després de #2898)

- Informe privat aportat: cron de 19:06:01 CET SUCCEEDED / BATCH_DEFERRED, 0 seleccionats, 0 processats, 2 pendents i ajornats, 0 fallits, 0 en curs. Última espera 19:05:01 CET: 2 MAIL_PUBLISH / 409 a SharedInvoicePaymentLinkScope.php:80, sense SQLSTATE/errno d'error. Abans 3 esperes, una a EnrollmentFamilyHistoryEvidenceReader.php:337; ja no apareix en aquesta mostra. No acredita que s'hagi lliurat el tercer correu ni atribueix errors agregats a una factura concreta.
- Consulta autenticada de l'original A2026/2967 sense escriptures: emesa, PDF preparat, WEB confirmada, còpia d'arxiu acceptada, primari en cua i enllaç pendent de publicar. El pas 5 mostra el següent intent programat (19:08 CET) dins el disseny aprovat; desplegament funcional del marcador de #2898 observat. No s'acredita de forma independent la versió de tots els fitxers PHP, SMTP ni checkout.
- El control compartit compara membres congelats amb cobertura fiscal materialitzada i factura original. Cal evidència només lectura de commercial_operation, commercial_operation_line, operation_line_invoice_link i factura_linia per distingir cobertura incompleta, associació incorrecta o adaptador defectuós. Sol·licitada a la responsable; sense accés directe a BD ni reconstruir relacions fiscalment no acreditades. No es modifica el PHP, l'emissió, la cua, la cadena fiscal ni el gate. NO GO fins a ACTIVE/SENT i verificació autoritzada de checkout.
