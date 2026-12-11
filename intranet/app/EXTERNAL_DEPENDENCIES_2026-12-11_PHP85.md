# INTRANET · Auditoria PHP 8.5, lot PDF/fitxers/llibreries · 11/12/2026

**Candidat #2168. Revisió dirigida, no certificació integral.** Font: arbre complet de la branca consolidada i lectura de les dues classes principals, resolutors privats, imatges de perfil i endpoints de document SIF. Sense canvi de negoci, ACL, flags, DDL, dades, WEB/PAY/Moodle o hosting.

## PDF i dependències

- Dompdf: quatre blocs per classe (generaFactura, generaCertificat digital i sobre, generaFacturaProforma). No hi ha paquet Dompdf versionat al vendor de la intranet. No afirmar la versió del hosting ni habilitar la càrrega global. El canvi de PHP 8.5 consta a la release 3.1.1: https://github.com/dompdf/dompdf/releases/tag/v3.1.1. Per FTP, verificar release estable vigent i paquet complet amb dependències, conservar còpia anterior. Ruta candidata privada per a la prova: private/vendor/dompdf/autoload.inc.php. No és una ruta de producció aprovada ni un loader d'aplicació.
- La descàrrega fiscal retirada (app/ajax/alumnes/descarregaFactura.php) no es reactiva. UC080 app/ajax/alumnes/sifDocument.php i SifUc004DocumentResponseGuard mantenen el circuit de document immutable SIF; no regenerar PDF fiscal en INTRANET.
- Risc preexistent: alguns mètodes antics actualitzen BD abans de renderitzar i escriuen fitxers amb noms relatius. No corregir automàticament ni executar aquestes operacions en QA. Abans de recuperar-los: revisar propietat fiscal, ordre d'escriptura/confirmació, custòdia privada, neteja i errors; proves específiques de certificat/proforma no fiscal. No canviar isRemoteEnabled del negoci en aquest lot.
- PHPExcel/PhpSpreadsheet: cap referència trobada a les dues classes principals i cap paquet versionat identificat sota private/vendor. No concloure absència global, no instal·lar fins que hi hagi un consumidor confirmat.
- CSV/TXT: les classes principals construeixen CSV manualment i conserven ISO-8859-1 en exportacions concretes; no substituir per una llibreria ni canviar codificació, delimitadors, noms o contracte Moodle/Ensenyament/FISS. Revisar pèrdua Unicode, delimitadors, errors d'escriptura i lectures en la recuperació funcional. Cap crida directa fgetcsv/fputcsv/str_getcsv detectada en aquestes dues classes; en futurs consumidors exigir escape explícit, preservar el contracte del fitxer.
- Imatges: IntranetProfileImages usa objecte finfo; no usa finfo_close, per tant no requereix substitució d'aquesta API. Disponibilitat FileInfo/GD i ruta física a hosting pendents. No modificar les imatges ni els permisos.
- Google API: quatre requires explícits a les dues classes. Actualització ajornada; no incloure credencials ni carregar el client al diagnòstic.
- PHPMailer 7.5.0 ja és candidat a #2168; el document EXTERNAL_DEPENDENCIES_2026-11-04.md és històric, no és l'estat actual de la versió de correu.

## Validació local i hosting (sense Actions)

1. Executar php intranet/tools/check-php85-runtime-dependencies.php sota PHP 8.4 i 8.5. Exit 0: les extensions base del llistat són presents i el runtime està dins del rang. Exit 1: mancança o prova PDF fallida. Exit 2: ús incorrecte/no CLI. GD/ZIP/Intl/XML/SimpleXML informatius; elevar a requerits segons funcionalitat.
2. Amb paquet Dompdf privat de confiança instal·lat al path candidat i dependències disponibles: afegir --pdf. Renderitza només HTML sintètic local amb xarxa i PHP embegut desactivats; no crida classes de negoci. Verifica prefix PDF i absència de diagnostics, no equival a validar maquetació, fonts o certificats.
3. Amb hosting només FTP, comprovar extensions/versionat al panell i demanar execució CLI al proveïdor si no hi ha terminal. No publicar el diagnòstic ni phpinfo. No copiar scripts QA al DocumentRoot.
4. Escàner ampliat: marca crides CSV i finfo_buffer per revisió (també les correctes), mètodes màgics i delimitadors backtick. No detecta totes les invocacions dinàmiques; no és PHPCompatibility. Revisar cada troballa manualment.
5. Validació final DEV: PDF SIF immutable, imatges de perfil, exportacions amb fixtures sense dades personals, plantilles, SMTP, i regressions de les funcionalitats efectivament recuperades.

Fonts: https://www.php.net/manual/en/migration85.deprecated.php · https://www.php.net/manual/en/migration85.incompatible.php · https://www.php.net/manual/en/migration84.deprecated.php.

**NO-GO:** prova amb PHP 8.5, versions/extensions de hosting, paquet PDF real i paritat funcional encara no acreditats. No desplegar ni fusionar per aquesta auditoria.
