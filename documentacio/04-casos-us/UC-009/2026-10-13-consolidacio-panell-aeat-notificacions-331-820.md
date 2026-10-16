> **Vigència 16/10/2026:** [reauditoria independent i correcció executable](2026-10-16-reauditoria-release-metadata.md). **SUPERADA PER aquest tall** només la descripció de #825 com a candidata: ja és integrada a main; pàgina i bridge continuen 503. Evidències i pendents històrics preservats, sense heretar PASS ni autoritzar activació.

# Panell AEAT i notificacions d’intranet — consolidació #331/#820

DEC-PR-HYGIENE-2026-10-12-01, continuació autoritzada per «continua unint prs». Candidata DRAFT, sense merge funcional a main.

Els 71 paths de #820 es conserven exactes. Dels 10 paths de #331, vuit es conserven exactes (client i runner ja integrats a main), i dos es bloquegen amb HTTP 503 incondicional abans de carregar sessió/config/dependències: sif-registres-aeat.php i ajax/sif/sifAeat.php. Cap flag pot activar aquesta barrera. El cos preparat del panell i el pont queda preservat després de la barrera; no es publica cap entrada de menú. SifAuthenticatedActor compartit es conserva exacte a main. No es modifica el worker AEAT, ni cap regla fiscal, ni s'afegeix transport entre panell i notificacions.

Els pendents de #723/#732 (requisits, permisos, menú, sessió real, reconciliació i tall coordinat), #819 (feed alternatiu, UUID, inventaris originals), #311/#755 (journal, cutover i SMTP) continuen oberts. Els inventaris source597.txt continuen sent text processat, no CSV originals. Els DDL de la candidata no s’han aplicat. Els PASS històrics dels dossiers font no adquireixen validació d’entorn nova.

PHP 8.3.6: 204 comprovacions locals PASS: 138 de #820, 41 assertions estàtiques del panell, 17 constructors/fronteres del client i 8 invocacions locals GET/POST/PUT/HEAD de les dues entrades bloquejades. 53 lint PHP PASS, sintaxi JS i parseig YAML PASS. Aquestes proves no executen MySQL, HTTP real, AEAT, SMTP, banc, migracions, flags, hosting o desplegament. El runner de barrera comprova les entrades sense bootstrap de sessió disponible; cap dependència es carrega.

DOCUMENTAT i CODIFICAT a candidata; PROVAT LOCALMENT només segons l’abast anterior. VERIFICACIÓ D’ENTORN i DESPLEGAMENT pendents. NO-GO runtime. Branques originals preservades; els dos heads seran pares Git de la candidata i el manifest registra els blobs exactes/adaptats. Els altres fluxos actius romanen separats.
