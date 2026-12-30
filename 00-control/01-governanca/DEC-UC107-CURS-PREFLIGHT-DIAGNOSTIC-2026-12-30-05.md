# DEC-UC107-CURS-PREFLIGHT-DIAGNOSTIC-2026-12-30-05

Data: 2026-12-30. Seguiment tècnic dels acords UC107 i PR #2830; cap canvi de regla fiscal, flags, DDL, accés o control d'autorització.

## Evidència real

WEB DEV retornà CURS_PREPARATION_FAILURE ref=c8da010dc7612c5b. El log de 30/12/2026 10:40:43 CET indica stage=BEFORE_UC107 exception=RuntimeException committed=0 mysql_errno=0 sqlstate=NONE. El codi s'emet abans d'adquirir UC107, reservar IDPAG o enviar SMTP. La causa exacta no està acreditada: l'anterior etiqueta comuna no diferencia autorització, configuració/permisos, esquema documental/adreça o la consulta d'informació de curs.

## Implementació

Separar les etapes prèvies, classificar les excepcions conegudes amb codis explícits i deixar al log exclusivament motius de llista tancada i fitxer/línia/primer caller de llista tancada (mai excepció lliure, SQL, credencials, dades personals ni arguments de la traça). La connexió oberta es tanca també en errors pre-UC107. UC087 tracta els noms de columna com MySQL (sense distingir majúscules/minúscules) però preserva totes les exigències de tipus/longitud/nullabilitat. La prelectura CURS exigeix una única combinació activa de títol/tipus; les repeticions equivalents no alteren la resposta, els resultats buits/conflictius no continuen. Es manté el guard de writer, els controls fiscals i UC107.

Paritat del codi WEB i còpia privada PAY, respectant els seus perfils de connexió existents; manifest PAY actualitzat. No és una acreditació de l'esquema allotjat, dels permisos, d'un pagament o de la causa exacta de l'incident.

## Proves i FTP

PHP 8.3 WASM: lint de 7 fitxers PHP i 106 comprovacions del test existent uc107_course_failure_diagnostic_test.php PASS, incloses classificació de preflight, secretes no exposats, esquema compatible amb noms en minúscula i rebuig de document truncat. Sense BD/SMTP/TPV ni E2E.

WEB DEV: pujar app/inc/Uc107CourseFailureDiagnostic.php, app/inc/Uc087EnrollmentSchemaGuard.php i public/ajax/enviarInscripcio.php. PAY DEV: sincronitzar els tres equivalents de la seva còpia privada i release-manifest.json. No pujar tests ni documentació al DocumentRoot. Si l'alta continua fallant, la nova línia UC107_COURSE_FAILURE amb stage, reason, source i caller identifica el punt que cal arreglar (sense enviar dades de l'alumne). Si revela un esquema pendent, aplicar únicament la migració aprovada i verificada a web_dev; si revela el guard de writer, revisar configuració i grants sense activar cutovers o forçar un escriptor.
