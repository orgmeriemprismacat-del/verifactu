# CUR-010 · Contrast de DEV: estil, PENDENT i ANUL·LAT (28/12/2026)

Evidència aportada per Meriem: quatre captures de la UI i resultat del lot amb LING ACTIU → PENDENT confirmat, LOGO ACTIU → ANUL·LAT no iniciat. Ref LOGO ea9b1d6631ba685ca86a2957d11d4c9a, incidència 5999b39a633ff628, stage WEB_SCHEMA, Cur010IntranetEconomicPort.php:133, SQLSTATE 42S22, errno 1054.

## Interfície
- Les captures tenen el nou HTML/JS de #2502, però el contorn discontinu, les taules compactades i els diàlegs natius no concorden amb el CSS de main (ja sense aquest contorn, amb capçalera/fons/peu i taula). El shell ja versiona per hash SHA256 de cada fitxer. No s'ha pogut verificar resposta HTTP/CSS de DEV; desplegament parcial o recurs desactualitzat és la hipòtesi, no un fet acreditat.
- Polir ressaltat de fila sense contorn persistent (focus visible conservat), columnes de resum, diàlegs i resultat, amb el mateix shell i paleta. Comprovació CSS/JS de revisió via custom property i avís només si no coincideix. No canviar el circuit real, ACL, flags, CSP o rutes.
- FTP: publicar **conjuntament** intranet/public/css/cursos-previ-inici-cursos-estat-cursos.css i intranet/public/js/cursos-previ-inici-cursos-estat-cursos.js a DocumentRoot (/css i /js), a més dels PHP actualitzats a intranet/app. Comprovar que el CSS servit conté --cs-ui-revision:20261228-2, i que el JS compara aquest valor. Si no, comprovar ruta FTP, virtualhost i caches; no atribuir-ho automàticament a navegador.

## Avisos de PENDENT
Contrast amb desarCanvisEstatEnviarMsg_PreviIniciCursos de Intranet.php: cerca tutor actiu de l'aula A, exclou NOM PENDENT. Per cada tutor envia al resguard de Secretaria i al correu corporatiu; avís alumnes és independent (Avís cursos pendents). Cur010ActivationPendingEffects, Cur010ActivationNoticeSnapshot i CourseStatusCommunicationPlanner preserven selecció i lot de dos sobres; DEV redirigeix a QA i no marca ACK natural. LING va acreditar canvi i 0 lots seleccionats, no un error SMTP; sense dades físiques no podem certificar si tutor absent o placeholder. Resultat ara explica que no hi havia tutor elegible, identifica l'apartat d'avís als alumnes i parla de lots, no missatges. No reenviar ni repetir LING.

Consulta només lectura a web_dev per verificar el cas actual (sense exposar contactes):
```sql
SELECT c.CURS, c.ESTAT, COUNT(DISTINCT CASE
    WHEN p.DNI IS NOT NULL AND p.DNI <> '' AND UPPER(TRIM(COALESCE(p.NOM,''))) <> 'PENDENT'
    THEN p.DNI END) AS tutors_elegibles
FROM curs c
LEFT JOIN aula a ON a.ID_AULA=c.ID_AULA AND a.AULA='A'
LEFT JOIN rel_cuho r ON a.ID_CUHO=r.id_cuho
LEFT JOIN honoraris h ON r.id_hono=h.ID AND h.PERFIL='tutor'
LEFT JOIN personal p ON h.DNI_TUTOR=p.DNI AND p.ESTAT=1
WHERE c.`ANY`=2027 AND c.MES='01' AND c.CURS='LING'
GROUP BY c.CURS,c.ESTAT;
```

## ANUL·LAT
La consulta concreta és SELECT CUR010_ADMISSION_REQUEST FROM curs WHERE 1=0: errno 1054 identifica columna absent. El canvi LOGO es rebutja abans d'efectes, no és un altre problema de flags ni HMAC. Codi segur específic CUR010_ADMISSION_COLUMN_REQUIRED; no saltar fence ni executar DDL runtime. L'excepció d'esquema general continua per taula absent. La migració coordinada existent i l'inventari de prerequisits són a [Correcció 503](2026-12-28-cur010-correccio-503.md). Revisar instal·lació parcial, journals, triggers/definer, arrels pendents, còpia de seguretat i parar escriptors abans de DDL. No executar un ALTER aïllat ni els scripts cegament. Acreditar funcions readiness i propietaris. La responsable no ha delegat l'execució física.

## Evidència
PHP WASM lint quatre fitxers i contractes UI/diagnòstic PASS; node --check PASS. No navegador DEV, MySQL, HMAC, SMTP ni DDL executats. PENDENT confirmat per evidència aportada; anul·lacions continuen pendents de migració/proves. Mode transitori, cap flag activat, cap simulació operativa.
