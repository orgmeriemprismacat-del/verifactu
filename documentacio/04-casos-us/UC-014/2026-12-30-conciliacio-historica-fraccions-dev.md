# Continuïtat del fraccionament històric · DEV · 30/12/2026

## Abast i regles vigents

Correcció tècnica sol·licitada per Meriem, mantenint el mode transitori, sense activar cap flag, sense migrar ni emetre ni cobrar. Aplica DEC-FRAC-2026-10-11-01 i DEC-FRAC-2026-10-11-05: el pagament acreditat no es torna a cobrar, la suma de les assignacions i dels fons ha de quadrar exactament i no es dedueix un cobrament únicament de WEB.PAGAMENT. No introdueix una decisió fiscal nova.

## Evidència DEV observada

- CURS 125449, IDPAG 3000049: 56 EUR a pagar, 10 EUR pagats a WEB, 46 EUR pendents. A la consulta SIF i als mètodes de pagament no apareixen factura, transacció, lot ni mètode acreditats. Això no demostra l'absència d'un cobrament bancari: cal consultar-ne l'evidència original. No s'ha modificat la matrícula.
- CURS 125446, IDPAG 3000047: 180 EUR a pagar, 0 EUR pagats, sense factura WEB; no acredita una fracció històrica pagada.

## Correccions

- El lector de cobertura històrica compta cada CHARGE físic una sola vegada. Valida totes les assignacions positives de tipus permès a la mateixa factura i la seva suma exacta. Rebutja assignacions duplicades, alienes, insuficients o excessives i errors SQL. Continua exigint la resta de proves i controls preexistents.
- La preparació OTP dels enllaços històrics carrega únicament els codecs de la família i format de token corresponents. No depèn de components aliens a la ruta. Manté flags, autenticació, validació criptogràfica, revocació i OTP.
- Diagnòstic DEV de lectura per IDPAG: família WEB, rebuts SIF, assignacions, moviments i origen fiscal, intents, notificacions i diari signat de Redsys. No aprova operacions ni extreu PII, tokens, referències bancàries o payloads. Limita consultes i files; exigeix sif_dev, web_dev i transaccions de lectura.

## Diagnòstic pendent de desplegament

Després de desplegar els fitxers PAY, obrir https://pay-dev.prisma.cat/api/dev-course-preflight.php. Autoritzar a la pròpia pàgina amb el token privat preexistent (no compartir-lo). Seleccionar «Fraccionament històric · IDPAG (només lectura)» i introduir 3000049. Desar únicament l'informe JSON. Si el preflight no està habilitat amb la configuració existent, no activar cap flag per aquest diagnòstic. Un informe amb discrepància o font absent requereix conciliació amb l'evidència original; no és permís per tornar a cobrar, marcar com pagat, inventar assentaments ni obrir el circuit.

## Verificació

PHP 8.4 en executor WASM sense MySQL: lint dels fitxers PHP, 54 assertions de cobertura històrica CURS, runner del diagnòstic (incloses discrepàncies, notificacions sense rebut, límits de lectura i redacció) i runner de selecció de codecs. No s'ha provat amb DB MySQL real ni callback/TPV ni el nou HTTP desplegat. No es declara acceptació E2E. La consulta d'Intranet DEV s'ha fet només en mode lectura; no hi ha cap canvi de disseny ni funcionalitat Intranet.
