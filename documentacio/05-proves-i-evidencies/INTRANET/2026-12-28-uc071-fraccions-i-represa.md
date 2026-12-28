# UC071 / AL-010 i AL-011 — Canvi de curs 9.23: fraccions, identitat i bloquejos

**Àmbit:** continuació de la [paritat V9 aprovada](../../../00-control/01-governanca/DEC-INTRA-CANVI-V9-PARITAT-2026-12-28-01.md) i de la [9.22](2026-12-28-uc071-descomptes-i-historial.md). No s'aprova cap regla nova de facturació, devolució, concessió de permisos o activació de flags.

## Implementat

- Previsualització V9 de diverses factures/fraccions: només quan tots els F1/F2 són directes, exclusius, diferents, no històrics, postcobrament, sense rectificacions, amb línies i cobraments nets exactament conciliats amb WEB. Si canvia el total, mostra la possible rectificativa de cada document i l'import total de destí cobert, pendent i excés orientatius. No agrega rebuts, pagadors ni fraccions en una nova factura fictícia; el SIF ha de resoldre el document i l'atribució per cobrament. Si coincideix el total, cal revisar conceptes i edicions; si l'evidència és incompleta, no es mostra cap rectificativa prevista. Sense efectes fiscals.
- Identitat immutable en el controlador: ID i edició de la matrícula d'origen; any, mes i codi del destí; la naturalesa curs/jornada i l'empremta de les jornades d'origen/destí no poden canviar entre la consulta i la revisió. Una resposta incompatible invalida el càlcul i demana reconsultar, fins i tot si els imports i versió aparent coincideixen. Manté la confirmació i l'autorització canònica de servidor.
- En el command owner WEB es verifica que cada bloqueig nominal s'ha alliberat abans d'invocar el següent propietari (cancel·lació/preparació, SIF RPC). La llista de neteja conserva els bloquejos incerts i la connexió es tanca al finally; en fallada no s'avança ni es repeteix una operació incerta. No es canvien els locks, els checkpoints, les ACL ni els gates aprovats. L'estat del proveïdor local reflecteix la mateixa ruta regular, no enllaçada i llegible que accepta l'executor; no s'executa el fitxer en una lectura.
- Avís específic per diari INTRA d'avisos (NOTICE_JOURNAL) i indicació prudent del proveïdor local. Versió JS 9.23; CSS, shell, capçalera blau #486aa9, botons secundaris #f0f8ff i icones V9 intactes.

## Provat localment

- node --check intranet/public/js/alumnes-canvi-curs.js: PASS.
- node intranet/tests/course-change-v9-read-review.cjs: PASS. Inclou controlador real amb fixtures DOM, sis respostes d'identitat incompatibles, múltiples factures i casos negatius de document no exclusiu, històric, duplicat, parcial, rectificat o incomplet; comprovació estàtica de l'ordre dels locks. Sense navegador, BD ni connexió real als propietaris.
- node intranet/tests/course-change-v9-partition.cjs: PASS (85 repartiments, 108 despeses successives, 7 ajustos/3 fiscals, 91 projeccions course-first, 21+264 treballs fiscals, reserves FAC044).
- PHP/competició real de locks: no executada al workspace (runtime PHP absent). Cal executar les regressions PHP i les proves concurrents DEV corresponents.

## Estat DEV — NO GO operatiu

Últim smoke autenticat anterior: 9.21; la sessió ha retornat 401, no ha estat possible repetir la prova real de 9.22/9.23. El codi i els fitxers desplegats són estats independents. Els bloquejos reals anteriors continuen pendents de contrast: tarifa INTRA 40 h INVALID (no s'inventa el valor), perfil WEB WRITER_PROFILE_MISSING, històric INTRA i conciliació de la factura neta. El diagnòstic de només lectura existent és `php intranet/scripts/audit-course-change-dev.php 40`; no cal compartir cap credencial.

La represa no es pot substituir per un callback inventat. El responsable autoritzat ja disposa del CLI natiu `sif/scripts/process-transitional-course-change.php`, amb fases `--prepare`, `--new`, `--recover-projection`, `--academic`, `--close-web` i `--resume-academic` sobre la clau original. Requereix paquet aprovat independent, perfil qualificat, entorn DEV i fences vigents; documentar/verificar la provisió i la fase abans de res. No s'ha executat el CLI d'escriptura ni ampliat la seva autoritat. No s'activen flags, no s'apliquen migracions, no es desplega ni s'envien correus. Cal validar el circuit complet al hosting amb els propietaris reals, incloent-hi execució, idempotència, reintents, Moodle, PAY, SIF, FAC044 i comunicacions.
