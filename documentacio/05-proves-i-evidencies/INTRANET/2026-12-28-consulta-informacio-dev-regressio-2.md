# Consulta informació — segona correcció de regressió DEV (28/12/2026)

Abast: modal de Consulta informació, no Consulta alumne general; AL-002 i AL-008. Base revisada: `b42f1322dc9495d15bc420dfa9ead34a3289e7d7`. Mode transitori, cap flag activat, cap migració aplicada, cap canvi als propietaris PAY/SIF/CUR-002/FAC044 ni als circuits de baixa.

## Evidència DEV prèvia (abans d'aquesta candidata)

- Consulta de les quatre pestanyes en matrícula individual, PACK i GRUP; reintent del lector acadèmic després de 503 inicial. Descompte dins Inscripció i registre tècnic PACK desplegable.
- Edició personal i d'inscripció: HTTP 503; referències 910a9de52ddaca44, f95415779c3777cd, 523915abd8fdd7e1. No s'ha verificat persistència.
- Campus: CONFIGURATION i accessos no disponibles; referències 6bcb6b7a7cc22dec, d986f464f07b8aee, a7e350b5dba0889f. Seguiment acadèmic no disponible. El main posterior incorpora el connector acadèmic de només lectura amb pin dbmood DEV i les tres consultes exactes; es conserva, no es confirma encara l'ús al hosting.
- PACK: lectura WEB positiva, TPV acreditat; Transferència, Manual i Compensació indisponibles. Historial econòmic amb document, cobrament i assignació. Individual: pendent 80 EUR amb evidència independent; els quatre selectors de mètodes indisponibles. No s'infereix cap mètode ni saldo.
- FAC044 wallet_summary HTTP 503 i destinació CUR-002 consulta no disponible: dependències dels propietaris ja notificades, no modificades aquí.
- En navegador: amplada modal 980 px sense overflow; capçalera efectiva #145680 i botons secundaris blancs, diferents dels colors acordats. Correcció de tancament compartida posterior a main, es conserva.

## Implementació

- Paleta CSS #486aa9 / #f0f8ff només sota el modal amb les pestanyes actives; no es canvia el shell ni els altres modals.
- Edició: si l'esquema confirma absència de correu_curs_superat, la forma de lectura conserva una posició nul·la, no una evidència de certificat. Edició ordinària manté les validacions del journal, secret, Sodium, token, CAS i ACL. Canvis del certificat denegats en aquest estat. Diagnòstic per etapa sense dades personals, credencials o missatges arbitraris. L'absència d'aquesta columna no està confirmada a DEV.
- Seguiment: l'original prova curs i usuari a través de cursos i suspesos. Únicament si MySQL torna 1146 i el catàleg curs acredita l'edició i aula exactes, es reintenta sobre les mateixes files suspesos amb codi complet, usuari i exclusió de DNI contradictori. No es canvien valors ni s'obté seguiment d'una altra edició.
- Pagament: el lector modal pot preservar les dades WEB de la matrícula quan els quatre selectors fallen amb 502/503/504 acreditats i la consulta UC042 independent amb els mateixos permisos acredita FULL i el mateix ID/DNI. Cobertura explícitament parcial; no s'obren accions econòmiques ni s'infereix mètode. Errors de permís, resposta invàlida o font no acreditada fallen tancats. La branca de baixa i els propietaris econòmics queden intactes.
- Preflight privat CLI: només prepara consultes, revisa metadades i configuració efectiva; usa el connector Moodle studentRead i el seu prepare allowlist. No fa escriptures ni consulta files d'alumnes.

## Proves i següent pas

- 44 contractes Node PASS (consulta-informacio*.cjs); node --check del JS PASS. Tres proves PHP sense BD ampliades, no executades (PHP CLI/WASM no disponible en aquesta sessió).
- La nova candidata no ha estat desplegada ni verificada a DEV; no donar per resolt l'error real 503 d'edició ni el campus fins a la relectura i una prova de persistència autoritzada.
- Executar a DEV `php intranet/bin/consulta-informacio-dev-preflight.php` i revisar en els logs privats les etapes INTRA_CONSULTA_INFO_EDIT_CONNECT, INTRA_CONSULTA_INFO_EDIT_SNAPSHOT, INTRA_CONSULTA_INFO_PAYMENT_SELECTOR i INTRA_CONSULTA_INFO_FOLLOWUP_UNAVAILABLE. Compartir només etapa, errno/SQLSTATE i correlació, mai secrets ni dades personals.
- Repetir amb matrícula individual, PACK i GRUP: les quatre pestanyes, els enllaços Moodle, descompte, edició auditada i persistència, pagament complet/parcial, baixa i canvi de curs; comparar CSS efectiva amb HTML acordat. Verificar FAC044 i CUR-002 amb els seus propietaris i el PAY selector.

**NO GO operatiu** fins a verificació PHP, HTTP, MySQL, Moodle i visual real posterior; no confondre integració amb desplegament ni acceptació.
