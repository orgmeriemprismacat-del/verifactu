# UC-009 — Identificador de cua AEAT sense coerció (26/10/2026)

**Candidata:** PR #1297 DRAFT, basada en el HEAD `681df5b38ddd4da70c2f27d708ae566d11c8e969` abans d'aquest canvi. Sense merge, FTP, SQL, SOAP, flags ni desactivació del 503.

## Defecte reproduït

L'endpoint privat `sif/public/api/aeat/operations.php` convertia tres vegades l'entrada JSON `queue_id` amb `(int)`. Amb PHP CLI 8.4.24, `(int) '1e2'` retorna `100`, `(int) '1.9'` retorna `1`, i un enter decimal textual fora del rang queda saturat a `PHP_INT_MAX`. Això podia portar un actor autoritzat amb HMAC/rols a llegir o conciliar una cua diferent de la que havia indicat literalment. **No hi ha evidència d'incident al hosting o reenviament fiscal.**

## Correcció mínima

Nova classe `sif/src/Service/AeatQueueIdInput.php`: només accepta un enter PHP positiu o un text format exclusivament per dígits ASCII decimals. Permet zeros inicials i espais exteriors; normalitza sense fer servir float, i rebutja zero, notació exponencial, decimals, booleans, arrays i qualsevol valor superior a `PHP_INT_MAX`. Llança `SifException::validation` (HTTP 422) abans de la consulta o mutació **fiscal de la cua**; l'autenticació HMAC i la connexió inicial de l'API continuen executant-se abans de validar l'acció.

Els tres accessos de `operations.php` — `detail`, `reconcile`, `reconcile_evidence` — passen ara per aquest parser. Cap canvi al worker, a la cua, al comportament de `REVIEW/UNCERTAIN`, a la firma HMAC o als permisos. L'input del navegador és només de presentació: el backend valida independentment.

## Evidència

- PHP 8.4.24: `php -l` de la classe i del runner **PASS**.
- `sif/tests/run-uc009-queue-id-pure.php`: **21/21 PASS** en arbre aïllat amb `autoload.php` compatible i `SifException.php` real byte-idèntic al blob de GitHub `666b776e462322f5112b52908a178e9a026cc979`. Els blobs exactes de classe i runner són `e929de8062d555207e9ee183b10b701f41d006b4` i `33307effe1eb4d22c3c997b918e1896936cfa0f4`.
- **No executat:** el runner oficial en checkout complet del nou HEAD, el test d'integració HTTP HMAC real, MySQL 8, AEAT TEST, CI ni deploy. No extrapolar els 21 casos purs a la certificació global.

El runner local de la UC-009 passa de 23 a **24 comprovacions**, i el self-test sintètic es recalibra a 24; els resultats de 23 passos anteriors es conserven com a històric. La release PAY declara la nova classe sense copiar cap font històrica. El recompte de fonts PHP/SQL crítiques és ara **858** i les entrades SIF **1.076** (WEB 128, WEB-runtime 678); l'execució dels builders i la resta de proves d'entorn continuen pendents.

## Precisió dels recomptes de release

Al tall de main del 26/10 hi havia **857 fonts PHP/SQL crítiques**; després d'incorporar `AeatQueueIdInput.php` la candidata conté **858**. El checker exigeix ara explícitament `candidate_php_sql_runtime_source_count=858`, mantenint el valor de main de 857 com a dada històrica. Inspecció remota de l'arbre Git del commit `2fef362715a922a6a60c9c4dfd4c13c76376611e`: 858/858 fonts declarades i 179/179 pins coherents, cap ruta absent. **No s'ha executat la suite sobre checkout complet.**
