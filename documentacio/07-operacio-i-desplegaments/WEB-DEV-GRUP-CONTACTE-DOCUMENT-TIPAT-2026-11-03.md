# WEB-DEV · Document de contacte tipat a GRUP (UC-118)

**Data:** 03/11/2026. **Estat:** codi preparat; no executat en hosting.
**Objectiu:** selector del contacte igual que als cursos, amb conservació
del tipus i país emissor. No habilita cap pagament ni reconeixement fiscal.

## Recorrregut verificable

1. WEB GET de grup → POST pas 2 (curs amb tarifes vigents) → POST pas 3
   (contacte) → POST pas 4 (previsualització contacte i grup).
2. A pas 3, persona física: selector DNI/NIF, NIE, passaport,
   document d'identitat estranger o altre document acreditatiu.
   DNI/NIE tenen emissor ES bloquejat; documents estrangers exigeixen
   país emissor editable i validat. La classificació i números estan
   validades al servidor per `Uc087StudentDocument`.
3. Centre escolar: es manté CIF com a document de l'organització
   i s'hi associa expressament tipus `CIF`, emissor `ES`.
4. El pas 4 conserva la fila històrica del contacte (9 posicions),
   i afegeix als índexs 9 i 10 el tipus i país canònics.
   El resum torna a validar-los i deixa clar que no defineixen
   pagador ni destinatari fiscal. La seva variació invalida l'oferta
   revisada (`groupQuoteFingerprint`).
5. La nova alta verifica l'esquema de `respGrups` abans de reservar IDPAG,
   efectuar SMTP o escriure, i desa número/tipus/país amb el responsable
   dins del mateix COMMIT de grup. El checkout PAY continua demanant
   **de manera independent** la identificació del pagador i la del
   destinatari fiscal del rebut/factura, amb els camps `id_type`
   i `id_country` del contracte UC087 fiscal.
6. Cap camp de document acadèmic s'ha de convertir silenciosament a
   classificació AEAT `IDOtro` ni s'ha de donar per verificat el titular
   de la targeta Redsys.

## Incidència phpMyAdmin: #1109 a information_schema (03/11/2026)

La consulta antiga de recompte de responsables acabava amb
`FROM respGrups` sense qualificar l'esquema. Si la pestanya SQL de
phpMyAdmin continuava amb `information_schema` com a base activa,
MySQL retornava `#1109 - Unknown table 'RESPGRUPS' in information_schema`.

Això **no demostra l'absència de la taula a WEB-DEV**. El diagnòstic
s'ha corregit perquè les consultes inspeccionin `web_dev` i el
recompte faci `FROM `web_dev`.`respGrups``. Com a comprovació
mínima de només lectura, executar:

```sql
SELECT DATABASE() AS bd_activa;
SELECT TABLE_SCHEMA, TABLE_NAME, ENGINE
FROM information_schema.TABLES
WHERE TABLE_SCHEMA='web_dev' AND LOWER(TABLE_NAME)='respgrups';
SELECT COUNT(*) AS responsables_existents,
       MAX(CHAR_LENGTH(DNI)) AS amplada_maxima_actual
FROM `web_dev`.`respGrups`;
```

Si la consulta a `web_dev` dona un altre error, revisar primer el
nom físic exacte que torni `information_schema.TABLES` i els
privilegis de connexió. No executar l'ALTER de migració fins que
l'existència, el motor InnoDB i la forma de les columnes s'hagin
verificat. El script de migració conserva el seu guard
`DATABASE() IN (...)`, de manera que requereix seleccionar
expressament la BD WEB abans de preparar DDL.

## Preflight i migració d'esquema

Fitxer preparat, **NO EXECUTAT**:
`web/database/migrations/2026_11_03_uc118_group_contact_document.sql`.

- Esquema `web_dev`, després de còpia de seguretat. Comprovar motor de
  `respGrups` i aturar l'alta de grup durant l'ALTER.
- **UC118 exigeix InnoDB**, i el bootstrap històric tenia
  `respGrups` com a MyISAM. El script aborta si la taula efectiva
  no és InnoDB: la conversió de motor és una tasca separada, que s'ha
  de revisar dins de la migració general dels writers UC118 i no
  s'executa implícitament aquí.
- No intentar la migració si ja hi ha una estructura parcial.
  El script consulta metadades i prepara un únic `ALTER` que amplia
  `DNI` a mínim 30 caràcters, afegeix
  `TIPUS_DOCUMENT VARCHAR(24) NULL` i
  `PAIS_EMISSOR_DOCUMENT CHAR(2) NULL`. Aquestes dues columnes són
  NULL per a registres històrics; no fer UPDATE per classificar-los.
- Revisar la cadena SQL emesa a `reviewed_migration_statement` a
  phpMyAdmin abans de fer `PREPARE / EXECUTE`. DDL fa commit implícit.
  Comparar preflight/postflight i no autoritzar noves altes si
  `Uc118GroupContactSchemaGuard` encara falla.
- La migració de documents dels alumnes a `inscripcions` és separada
  (`2026_10_24_uc087_student_document_type.sql`); no confondre
  totes dues ni reexecutar-la sense revisar l'estat.

## Fitxers FTP de WEB

| GitHub | Destinació hosting |
| --- | --- |
| `web/app/DescompteGrup.php` | `htdocs/app/DescompteGrup.php` |
| `web/app/inc/Uc118GroupContactDocument.php` | `htdocs/app/inc/Uc118GroupContactDocument.php` |
| `web/app/inc/Uc118GroupContactSchemaGuard.php` | `htdocs/app/inc/Uc118GroupContactSchemaGuard.php` |
| `web/public/ajax/mostra_dades_curs_i_grup.php` | `htdocs/public/ajax/mostra_dades_curs_i_grup.php` |
| `web/public/js1619773569/mostrarDescompteGrup.min.js` | `htdocs/public/js1619773569/mostrarDescompteGrup.min.js` |
| `web/public/css1619773569/descompte-grup.min.css` | `htdocs/public/css1619773569/descompte-grup.min.css` |
| `web/public/pagina_descompte_grup.php` | `htdocs/public/pagina_descompte_grup.php` |

Comprovar que ja existeixen en hosting les dependències:
`web/app/inc/Uc087StudentDocument.php` i
`web/app/inc/uc087/AeatRecipientCountryCatalog.php`.
Si la branca desenvolupada no s'ha desplegat, fer servir només la
promoció selectiva i preservar la versió anterior. No pujar
`original/` ni `codi-drive/`.

## Tests i criteris d'acceptació

- `php web/tests/uc118_group_contact_document_no_db.php` (cinc tipus
  personals, CIF, format i país, males peticions).
- `php web/tests/uc118_group_contact_schema_guard_no_db.php`.
- `node web/tests/uc118_group_contact_browser_no_db.cjs`.
- `node web/tests/uc118_group_contact_wiring_no_db.cjs`.
- `node web/tests/group-personal-data-transport-release-guard.cjs`.
- `node web/tests/public_group_direct_bootstrap_no_db.cjs`
  i proves de sessió UC118.
- `php -l` dels fitxers PHP modificats i prova HTTP real: mateixa cookie,
  pas 3 i 4, CSRF, retorn als passos, país ES no editable o país estranger
  explícit, resposta 422 per tipus/país invalidat al servidor.
- Després de la migració: comprovar que a `respGrups` s'ha desat
  exactament la declaració del contacte, i no s'ha sobreescrit la
  identitat fiscal confirmada a PAY. Per al pagament, provar pagador
  diferent del contacte, receptor fiscal diferent del pagador, DNI/NIE
  i document estranger. No executar un cobrament de prova real fins
  autorització explícita i reversibilitat controlada.

**DOCUMENTAT:** sí. **IMPLEMENTAT A GITHUB:** en PR, merge per confirmar.
**PROVAT:** simulacions JS i comprovacions de font limitades.
**VERIFICAT PHP+MySQL8/HTTP:** NO. **DESPLEGAT:** NO.
**MIGRACIÓ EXECUTADA:** NO. **ACTIVACIÓ DE PAGAMENT:** NO-GO.
Validació d'entorn ajornada a #1368.

## Avís sobre dades personals

No copiar noms, DNI/NIE, passaports o correus dels participants a
issues públiques, captures o logs. El test ha d'usar identitats sintètiques.
