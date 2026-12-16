# INTRANET · Recuperació de funcionalitats i compatibilitat PHP

Aplicar també les instruccions de l'AGENTS.md arrel. D'acord amb DEC-INTRA-PHP85-2026-12-11-01, mantenir PHP 8.4 i 8.5 a intranet/; no tocar WEB, PAY/SIF, Moodle ni portals alumne/tutor per aquesta migració.

En cada promoció des de original/intranet o codi-drive/intranet-*:
- Consultar l'inventari viu i preservar les adaptacions de main, permisos, contractes i decisions. No sobreescriure classes completes amb còpies antigues ni modificar les fonts de referència.
- Executar `php intranet/tools/check-php85-compatibility.php` al checkout complet i revisar cada troballa; si falla, corregir o documentar justificadament abans de fusionar. Es pot passar una carpeta de referència per auditar-la sense modificar-la. No desplegar els scripts de QA.
- Executar lint i proves dels fitxers afectats amb PHP 8.4 i PHP 8.5 i PHPCompatibility (quan estigui disponible) per al rang 8.4-8.5. La comprovació dirigida no cobreix tota la semàntica, invocacions dinàmiques, vendor, tests ni configuració.
- No reintroduir curl_close, $http_response_header ni càrregues PHPMailer llegades. Conservar les signatures dels wrappers de correu. Adoptar la nova versió PHPMailer només després de validar la decisió específica i la PR corresponent; Google API continua ajornada.
- No considerar la integració a main equivalent a desplegament o proves d'entorn.
