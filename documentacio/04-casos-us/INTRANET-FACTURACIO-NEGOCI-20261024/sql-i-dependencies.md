# SQL i dependències: transcripció estàtica

No executar aquest annex. La sagnia d'aquest annex s'ha expandit a espais per llegibilitat; els literals amb bytes originals són a `inventari-fonts.json`. Els literals SQL provenen del text dels diccionaris i dels `prepare` inline, sense carregar la classe. No inclou configuració ni secrets. Les definicions duplicades es conserven; una clau de diccionari no garanteix execució (especialment darrere dels throw 410). Les descripcions funcionals i la distinció de vies inabastables són a `metodes-i-regles.md`.

## original/intranet/Intranet.php

21 mètodes i helpers; 48 definicions SQL. Les crides, línies i hashes de tots els helpers consten a l'inventari JSON.

### `consultesBD_Web.cnsExMoros` — línia 119

```text
"SELECT ID FROM inscripcions WHERE
                                             DNI = ? AND `INSC CURS`= 'M' AND (ENTITAT != '' AND ENTITAT IS NOT NULL)
                                             LIMIT 1"
```

### `consultesBD_Web.buscarCursSegEd` — línia 127

```text
"SELECT NOM_CURS, DATAI, DATAF, HORES, ID_PREU
                                            FROM curs WHERE ANY = ? AND MES = ? AND CURS = ?"
```

### `consultesBD_Web.buscarJorSegEd` — línia 129

```text
"SELECT TITOL, DATAI, DATAF, HORES, ID_PREU
                                            FROM jornades WHERE ANY = ? AND MES = ? AND CODI_CURS = ?"
```

### `consultesBD_Web.buscarPreuCar` — línia 131

```text
"SELECT IMPORT FROM preu WHERE ID = ?
                                             AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarPreuDescompte` — línia 134

```text
"SELECT PREU FROM descomptes WHERE ID_PREU = ?
                                             AND TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarIdSegonsObsID` — línia 142

```text
"SELECT ID FROM inscripcions WHERE OBSERVACIONS LIKE ? AND ID = ?"
```

### `consultesBD_Web.buscarDataInscDNISegID` — línia 143

```text
"SELECT DATA_INSC, DNI FROM inscripcions WHERE ID = ?"
```

### `consultesBD_Web.inscrEsAlumneCanvi` — línia 144

```text
"SELECT ID FROM inscripcions WHERE DNI = ? AND
                                    ( (A_PAGAR > 0 AND PAGAMENT > 0) OR
                                    (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%') )
                                            AND UPPER(`INSC CURS`)!='D' AND UPPER(`INSC CURS`)!='M' AND ID!= ? AND DATA_INSC<=?"
```

### `consultesBD_Web.buscarInfoInscCurs` — línia 148

```text
"SELECT i.ANY, i.MES, i.CURS, Grup, DATA_INSC, NOM, COGNOMS,
                                            CORREU, DNI, ADRECA, Codi_Postal, Poblacio, TELEFON, i.OBSERVACIONS,
                                            i.PERFIL, Titulacio, `INSC CURS`, TIPUS_INSC, INSC_MAILING, A_PAGAR,
                                            PAGAMENT, `DATA PAG`, IDPAG, FACTURA_RELACIONADA,
                                            FRACCIONAT, FRACCIO, COMENTARIS, pag_observacions,
                                            CONEGUT, MOTIU_BAIXA, usuari, PERENNE, HORES,
                                            ID_PREU, NOM_CURS, DATAI, DATAF, DNI_TUTOR
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY = c.ANY AND i.CURS = c.CURS AND i.MES = c.MES
                                            INNER JOIN aula AS a ON c.ID_AULA = a.ID_AULA AND
                                            i.Grup = a.AULA INNER JOIN rel_cuho AS r ON a.ID_CUHO = r.id_cuho
                                            INNER JOIN honoraris AS h ON r.id_hono=h.ID
                                            WHERE i.ID = ? AND PUBLIC = 1 AND h.PERFIL = 'tutor'"
```

### `consultesBD_Web.buscarIdPagInsc` — línia 161

```text
"SELECT IDPAG FROM inscripcions ORDER BY IDPAG DESC LIMIT 1"
```

### `consultesBD_Web.buscarParam` — línia 162

```text
"SELECT VALOR FROM params WHERE TIPUS = ?
                                            AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarPersonal` — línia 171

```text
"SELECT NOM, COGNOMS, MAIL_PRISMA, MAIL_PERSONAL
                                            FROM personal WHERE DNI = ?"
```

### `consultesBD_Web.buscarInfoCanviCurs` — línia 268

```text
"SELECT i.ANY, i.CURS, i.MES, i.OBSERVACIONS, DATA_INSC,
                                            A_PAGAR, PAGAMENT, DATEDIFF(CURRENT_DATE, DATAI),
                                            DATEDIFF(DATA_BAIXA, DATAI), MOTIU_BAIXA, DNI,
                                            FACTURA_RELACIONADA, CERTIFICAT, IDPAG, TIPUS_DESC,VALID_DESC
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY=c.ANY AND i.CURS=c.CURS AND i.MES=c.MES
                                            WHERE ID = ?"
```

### `consultesBD_Web.buscarInfoCanviJor` — línia 275

```text
"SELECT i.ANY, i.CURS, i.MES, i.OBSERVACIONS, DATA_INSC,
                                            A_PAGAR, PAGAMENT, DATEDIFF(CURRENT_DATE, DATAI),
                                            DATEDIFF(DATA_BAIXA, DATAI), MOTIU_BAIXA, DNI,
                                            FACTURA_RELACIONADA, CERTIFICAT, IDPAG
                                            FROM inscripcions AS i INNER JOIN jornades AS j ON
                                            i.ANY=j.ANY AND i.CURS=j.CODI_CURS AND i.MES=j.MES
                                            WHERE i.ID = ?"
```

### `consultesBD_Web.buscarCanvisUser` — línia 282

```text
"SELECT i.ANY, i.MES, DATA_INSC, PAGAMENT, i.OBSERVACIONS,
                                            `DATA PAG`, MOTIU_BAIXA, DATAI, DATEDIFF(DATA_BAIXA,DATA_INSC),
                                            DATEDIFF(DATA_BAIXA,DATAI)
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY=c.ANY AND i.CURS=c.CURS AND i.MES=c.MES
                                            WHERE DNI = ? AND i.CURS = ? AND ID != ? AND UPPER(`INSC CURS`) != 'D'
                                            AND ((i.ANY>=2015 AND i.FACTURA_RELACIONADA=?) OR
                                            (i.ANY<2015 AND `DATA PAG` IS NOT NULL))
                                            ORDER BY i.ANY DESC, i.MES DESC"
```

### `consultesBD_Web.buscarAnysDispoCurs` — línia 291

```text
"SELECT ANY FROM curs WHERE ANY >= ?  AND ESTAT != '0' GROUP BY ANY ORDER BY ANY"
```

### `consultesBD_Web.buscarMesosDispoCurs` — línia 292

```text
"SELECT MES FROM curs WHERE CURS = ? AND ANY = ?  AND ESTAT != '0' GROUP BY MES ORDER BY MES"
```

### `consultesBD_Web.buscarCursosDispoAny` — línia 294

```text
"SELECT CURS FROM curs WHERE ANY = ? AND ESTAT != '0' GROUP BY CURS ORDER BY CURS"
```

### `consultesBD_Web.buscarAnysDispoJor` — línia 297

```text
"SELECT ANY FROM jornades WHERE ANY >= ? GROUP BY ANY ORDER BY ANY"
```

### `consultesBD_Web.buscarMesosDispoJor` — línia 298

```text
"SELECT MES FROM jornades WHERE CODI_CURS = ? AND ANY = ? GROUP BY MES ORDER BY MES"
```

### `consultesBD_Web.buscarJorDispoAnyMes` — línia 299

```text
"SELECT CODI_CURS FROM jornades WHERE ANY = ? AND MES = ? GROUP BY CODI_CURS ORDER BY CODI_CURS"
```

### `consultesBD_Web.buscarDadesBaixaInsc` — línia 349

```text
"SELECT ANY, MES, CURS, Grup, A_PAGAR, PAGAMENT,
                                            usuari, `INSC CURS`, PERENNE, NOM, CORREU
                                            FROM inscripcions WHERE ID = ?"
```

### `consultesBD_Web.buscarSiTeCursFutur` — línia 352

```text
"SELECT DATAF FROM inscripcions AS i INNER JOIN curs AS c
                                            ON ( i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS )
                                            INNER JOIN aula AS a ON c.ID_AULA=a.ID_AULA AND i.Grup = a.AULA
                                            WHERE usuari = ? AND (`INSC CURS`='0' OR `INSC CURS`='1')
                                            AND DATAF > now() ORDER BY i.ANY DESC, i.MES DESC LIMIT 1"
```

### `consultesBD_Web.buscarLastOrdreFact` — línia 358

```text
"SELECT ordre FROM factures WHERE ANY=? AND TIPUS = ?
                                            ORDER BY any DESC, ordre DESC LIMIT 1"
```

### `consultesBD_Web.buscarInfoFacturaId` — línia 407

```text
"SELECT id, factura_relacionada, any, ordre,
                                            num, data, data_pagament, generada, rao, cif,
                                            adreca, cp, poblacio, concepte1, concepte2,
                                            import, entitat, forma_pagament, curs, hores,
                                            observacions, E_FACT
                                            FROM factures WHERE id = ?"
```

### `consultesBD_Web.buscarInfoFactInsc` — línia 419

```text
"SELECT DNI, FRACCIONAT, FRACCIO, A_PAGAR, PAGAMENT, pag_observacions
                                            fROM factures AS f INNER JOIN inscripcions as i
                                            ON f.factura_relacionada=i.FACTURA_RELACIONADA
                                            WHERE f.ID LIKE ?"
```

### `consultesBD_Web.buscarInfoFactInsc2` — línia 423

```text
"SELECT DNI, TIPUS_INSC, FRACCIONAT, FRACCIO, SUM(A_PAGAR), SUM(PAGAMENT), IDPAG, pag_observacions
                                            FROM factures AS f INNER JOIN inscripcions as i ON
                                            f.factura_relacionada=i.FACTURA_RELACIONADA WHERE
                                            f.ID LIKE ? GROUP BY IDPAG ORDER BY A_PAGAR DESC"
```

### `consultesBD_Web.searchMembresGrup2` — línia 628

```text
"SELECT ID, A_PAGAR, PAGAMENT, FACTURA_RELACIONADA
                                            FROM inscripcions WHERE TIPUS_INSC = ? AND
                                            (`INSC CURS` = '0' OR `INSC CURS` = '1' OR
                                            `INSC CURS` = 'M') AND IDPAG = ? ORDER BY ID DESC"
```

### `consultesBD_Web.cnsSiTePromocioDispo` — línia 926

```text
"SELECT CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED, DATAI, DATAF
                                            FROM promocions
                                            WHERE CODI_DESCOMPTE LIKE ? AND DNI = ? AND USED = 0 AND DATAI<=CURRENT_TIME AND DATAF>=CURRENT_TIME"
```

### `consultesBD_Web.insertRegInscCanvi` — línia 1008

```text
"INSERT INTO inscripcions (ANY, MES, CURS,
                                            DATA_INSC, NOM, COGNOMS, CORREU, DNI, ADRECA,
                                            Codi_Postal, Poblacio, PERFIL, Titulacio, TELEFON,
                                            A_PAGAR, FRACCIO, PAGAMENT, `DATA PAG`,
                                            FACTURA_RELACIONADA, `INSC CURS`, TIPUS_INSC,
                                            OBSERVACIONS, COMENTARIS, pag_observacions,
                                            FRACCIONAT, usuari, INSC_MAILING, CONEGUT,
                                            IDPAG, TIPUS_DESC, VALID_DESC)
                                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
```

### `consultesBD_Web.insertFacturaAut` — línia 1024

```text
"INSERT INTO factures (factura_relacionada, TIPUS, ANY,
                                            ORDRE, NUM, DATA, data_pagament, NUM_COMANDA, RAO, CIF, ADRECA,
                                            CP, POBLACIO, CONCEPTE1, CONCEPTE2, IMPORT, ENTITAT,
                                            FORMA_PAGAMENT, CURS, HORES, observacions, E_FACT)
                                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
```

### `consultesBD_Web.updInscCanviCurs` — línia 1041

```text
"UPDATE inscripcions SET PAGAMENT = 0, `INSC CURS`
                                            = 'C', PERENNE = 'X', DATA_BAIXA=?, QUI_BAIXA=?,
                                            MOTIU_BAIXA=? WHERE ID = ?"
```

### `consultesBD_Web.updInscBaixaCurs` — línia 1044

```text
"UPDATE inscripcions SET `INSC CURS` = 'X', PERENNE = 'X',
                                            DATA_BAIXA=?, QUI_BAIXA=?, MOTIU_BAIXA=? WHERE ID = ?"
```

### `consultesBD_Web.updDadesFact` — línia 1062

```text
"UPDATE factures SET factura_relacionada=?, rao=?,
                                            cif=?, adreca=?, cp=?, poblacio=?, concepte1=?,
                                            concepte2=?, observacions=? WHERE id=?"
```

### `consultesBD_Web.updInscDataPagAnulFact` — línia 1084

```text
"UPDATE inscripcions SET `DATA PAG` = NULL
                                            WHERE FACTURA_RELACIONADA=?"
```

### `consultesBD_Web.updInscFraccAnulFact` — línia 1086

```text
"UPDATE inscripcions SET FRACCIONAT = 1
                                            WHERE FACTURA_RELACIONADA=?"
```

### `consultesBD_Web.updObsFact` — línia 1088

```text
"UPDATE factures SET observacions=? WHERE ID=?"
```

### `consultesBD_Web.updPagObsByIdPag` — línia 1092

```text
"UPDATE inscripcions SET pag_observacions=? WHERE IDPAG=?"
```

### `consultesBD_Web.updDateInscr` — línia 1093

```text
"UPDATE inscripcions SET `DATA PAG`=? WHERE ID=?"
```

### `consultesBD_Web.updPayInscr2` — línia 1096

```text
"UPDATE inscripcions SET PAGAMENT=? WHERE ID=?"
```

### `consultesBD_Web.updPayInscrByIdPag2` — línia 1099

```text
"UPDATE inscripcions SET PAGAMENT=? WHERE IDPAG=?"
```

### `consultesBD_Web.updDataFPromocio` — línia 1133

```text
"UPDATE promocions SET DATAF=CURRENT_TIME WHERE CODI_DESCOMPTE LIKE ? AND DNI = ? AND USED = 0 AND DATAI<=CURRENT_TIME AND DATAF>=CURRENT_TIME"
```

### `consultesBD_Moodle.buscarUsuariMoodle` — línia 1216

```text
"SELECT ID FROM mdl_user_enrolments WHERE
                                            enrolid = (SELECT e.id FROM `mdl_enrol` AS e
                                            WHERE enrol='manual' AND courseid =
                                            (SELECT c.id FROM `mdl_course` AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM `mdl_user` AS u
                                            WHERE username = ?)"
```

### `consultesBD_Moodle.deleteMdlUserEnrol` — línia 1222

```text
"DELETE FROM mdl_user_enrolments WHERE ID = ?"
```

### `consultesBD_Moodle.deleteMdlRoleAssig` — línia 1223

```text
"DELETE from mdl_role_assignments WHERE
                                            contextid in (SELECT id FROM mdl_context WHERE
                                            contextlevel = 50 and instanceid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `consultesBD_MoodleAntic.buscarUsuariMoodle` — línia 1250

```text
"SELECT ID FROM mdl_user_enrolments WHERE
                                            enrolid = (SELECT e.id FROM mdl_enrol AS e
                                            WHERE enrol = 'manual' AND courseid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `consultesBD_MoodleAntic.deleteMdlUserEnrol` — línia 1256

```text
"DELETE FROM mdl_user_enrolments WHERE ID = ?"
```

### `consultesBD_MoodleAntic.deleteMdlRoleAssig` — línia 1257

```text
"DELETE from mdl_role_assignments WHERE
                                            contextid in (SELECT id FROM mdl_context WHERE
                                            contextlevel = 50 and instanceid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `buscarPreuAPagar_modalCanviCurs` SQL inline — línia 8346

```text
"SELECT ID FROM descomptes where tipus >= 10 and curs = ? and mes = ? and datai <= ? and ( ? <= dataf or dataf is null) and preu = ?"
```

### `buscarPreuAPagar_modalCanviCurs` SQL inline — línia 8362

```text
"SELECT PREU FROM descomptes
                    WHERE tipus = ? AND ID_PREU = ? AND (curs = ? OR curs = 'TOTS') AND
                    (mes = ? OR mes = 'TOTS') AND datai <= ? AND ( ? <= dataf or dataf is null)"
```

## codi-drive/intranet-actual/Intranet.php

24 mètodes i helpers; 47 definicions SQL. Les crides, línies i hashes de tots els helpers consten a l'inventari JSON.

### `consultesBD_Web.cnsExMoros` — línia 119

```text
"SELECT ID FROM inscripcions WHERE
                                             DNI = ? AND `INSC CURS`= 'M' AND (ENTITAT != '' AND ENTITAT IS NOT NULL)
                                             LIMIT 1"
```

### `consultesBD_Web.buscarCursSegEd` — línia 127

```text
"SELECT NOM_CURS, DATAI, DATAF, HORES, ID_PREU
                                            FROM curs WHERE ANY = ? AND MES = ? AND CURS = ?"
```

### `consultesBD_Web.buscarJorSegEd` — línia 129

```text
"SELECT TITOL, DATAI, DATAF, HORES, ID_PREU
                                            FROM jornades WHERE ANY = ? AND MES = ? AND CODI_CURS = ?"
```

### `consultesBD_Web.buscarPreuCar` — línia 131

```text
"SELECT IMPORT FROM preu WHERE ID = ?
                                             AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarPreuDescompte` — línia 134

```text
"SELECT PREU FROM descomptes WHERE ID_PREU = ?
                                             AND TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarIdSegonsObsID` — línia 142

```text
"SELECT ID FROM inscripcions WHERE OBSERVACIONS LIKE ? AND ID = ?"
```

### `consultesBD_Web.buscarDataInscDNISegID` — línia 143

```text
"SELECT DATA_INSC, DNI FROM inscripcions WHERE ID = ?"
```

### `consultesBD_Web.inscrEsAlumneCanvi` — línia 144

```text
"SELECT ID FROM inscripcions WHERE DNI = ? AND
                                    ( (A_PAGAR > 0 AND PAGAMENT > 0) OR
                                    (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%') )
                                            AND UPPER(`INSC CURS`)!='D' AND UPPER(`INSC CURS`)!='M' AND ID!= ? AND DATA_INSC<=?"
```

### `consultesBD_Web.buscarInfoInscCurs` — línia 148

```text
"SELECT i.ANY, i.MES, i.CURS, Grup, DATA_INSC, NOM, COGNOMS,
                                            CORREU, DNI, ADRECA, Codi_Postal, Poblacio, TELEFON, i.OBSERVACIONS,
                                            i.PERFIL, Titulacio, `INSC CURS`, TIPUS_INSC, INSC_MAILING, A_PAGAR,
                                            PAGAMENT, `DATA PAG`, IDPAG, FACTURA_RELACIONADA,
                                            FRACCIONAT, FRACCIO, COMENTARIS, pag_observacions,
                                            CONEGUT, MOTIU_BAIXA, usuari, PERENNE, HORES,
                                            ID_PREU, NOM_CURS, DATAI, DATAF, DNI_TUTOR
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY = c.ANY AND i.CURS = c.CURS AND i.MES = c.MES
                                            INNER JOIN aula AS a ON c.ID_AULA = a.ID_AULA AND
                                            i.Grup = a.AULA INNER JOIN rel_cuho AS r ON a.ID_CUHO = r.id_cuho
                                            INNER JOIN honoraris AS h ON r.id_hono=h.ID
                                            WHERE i.ID = ? AND PUBLIC = 1 AND h.PERFIL = 'tutor'"
```

### `consultesBD_Web.buscarParam` — línia 162

```text
"SELECT VALOR FROM params WHERE TIPUS = ?
                                            AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarPersonal` — línia 171

```text
"SELECT NOM, COGNOMS, MAIL_PRISMA, MAIL_PERSONAL
                                            FROM personal WHERE DNI = ?"
```

### `consultesBD_Web.buscarInfoCanviCurs` — línia 268

```text
"SELECT i.ANY, i.CURS, i.MES, i.OBSERVACIONS, DATA_INSC,
                                            A_PAGAR, PAGAMENT, DATEDIFF(CURRENT_DATE, DATAI),
                                            DATEDIFF(DATA_BAIXA, DATAI), MOTIU_BAIXA, DNI,
                                            FACTURA_RELACIONADA, CERTIFICAT, IDPAG, TIPUS_DESC,VALID_DESC
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY=c.ANY AND i.CURS=c.CURS AND i.MES=c.MES
                                            WHERE ID = ?"
```

### `consultesBD_Web.buscarInfoCanviJor` — línia 275

```text
"SELECT i.ANY, i.CURS, i.MES, i.OBSERVACIONS, DATA_INSC,
                                            A_PAGAR, PAGAMENT, DATEDIFF(CURRENT_DATE, DATAI),
                                            DATEDIFF(DATA_BAIXA, DATAI), MOTIU_BAIXA, DNI,
                                            FACTURA_RELACIONADA, CERTIFICAT, IDPAG
                                            FROM inscripcions AS i INNER JOIN jornades AS j ON
                                            i.ANY=j.ANY AND i.CURS=j.CODI_CURS AND i.MES=j.MES
                                            WHERE i.ID = ?"
```

### `consultesBD_Web.buscarCanvisUser` — línia 282

```text
"SELECT i.ANY, i.MES, DATA_INSC, PAGAMENT, i.OBSERVACIONS,
                                            `DATA PAG`, MOTIU_BAIXA, DATAI, DATEDIFF(DATA_BAIXA,DATA_INSC),
                                            DATEDIFF(DATA_BAIXA,DATAI)
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY=c.ANY AND i.CURS=c.CURS AND i.MES=c.MES
                                            WHERE DNI = ? AND i.CURS = ? AND ID != ? AND UPPER(`INSC CURS`) != 'D'
                                            AND ((i.ANY>=2015 AND i.FACTURA_RELACIONADA=?) OR
                                            (i.ANY<2015 AND `DATA PAG` IS NOT NULL))
                                            ORDER BY i.ANY DESC, i.MES DESC"
```

### `consultesBD_Web.buscarAnysDispoCurs` — línia 291

```text
"SELECT ANY FROM curs WHERE ANY >= ?  AND ESTAT != '0' GROUP BY ANY ORDER BY ANY"
```

### `consultesBD_Web.buscarMesosDispoCurs` — línia 292

```text
"SELECT MES FROM curs WHERE CURS = ? AND ANY = ?  AND ESTAT != '0' GROUP BY MES ORDER BY MES"
```

### `consultesBD_Web.buscarCursosDispoAny` — línia 294

```text
"SELECT CURS FROM curs WHERE ANY = ? AND ESTAT != '0' GROUP BY CURS ORDER BY CURS"
```

### `consultesBD_Web.buscarAnysDispoJor` — línia 297

```text
"SELECT ANY FROM jornades WHERE ANY >= ? GROUP BY ANY ORDER BY ANY"
```

### `consultesBD_Web.buscarMesosDispoJor` — línia 298

```text
"SELECT MES FROM jornades WHERE CODI_CURS = ? AND ANY = ? GROUP BY MES ORDER BY MES"
```

### `consultesBD_Web.buscarJorDispoAnyMes` — línia 299

```text
"SELECT CODI_CURS FROM jornades WHERE ANY = ? AND MES = ? GROUP BY CODI_CURS ORDER BY CODI_CURS"
```

### `consultesBD_Web.buscarDadesBaixaInsc` — línia 349

```text
"SELECT ANY, MES, CURS, Grup, A_PAGAR, PAGAMENT,
                                            usuari, `INSC CURS`, PERENNE, NOM, CORREU
                                            FROM inscripcions WHERE ID = ?"
```

### `consultesBD_Web.buscarSiTeCursFutur` — línia 352

```text
"SELECT DATAF FROM inscripcions AS i INNER JOIN curs AS c
                                            ON ( i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS )
                                            INNER JOIN aula AS a ON c.ID_AULA=a.ID_AULA AND i.Grup = a.AULA
                                            WHERE usuari = ? AND (`INSC CURS`='0' OR `INSC CURS`='1')
                                            AND DATAF > now() ORDER BY i.ANY DESC, i.MES DESC LIMIT 1"
```

### `consultesBD_Web.buscarLastOrdreFact` — línia 358

```text
"SELECT ordre FROM factures WHERE ANY=? AND TIPUS = ?
                                            ORDER BY any DESC, ordre DESC LIMIT 1"
```

### `consultesBD_Web.buscarInfoFacturaId` — línia 413

```text
"SELECT id, factura_relacionada, any, ordre,
                                            num, data, data_pagament, generada, rao, cif,
                                            adreca, cp, poblacio, concepte1, concepte2,
                                            import, entitat, forma_pagament, curs, hores,
                                            observacions, E_FACT
                                            FROM factures WHERE id = ?"
```

### `consultesBD_Web.buscarInfoFactInsc` — línia 425

```text
"SELECT DNI, FRACCIONAT, FRACCIO, A_PAGAR, PAGAMENT, pag_observacions
                                            fROM factures AS f INNER JOIN inscripcions as i
                                            ON f.factura_relacionada=i.FACTURA_RELACIONADA
                                            WHERE f.ID LIKE ?"
```

### `consultesBD_Web.buscarInfoFactInsc2` — línia 429

```text
"SELECT DNI, TIPUS_INSC, FRACCIONAT, FRACCIO, SUM(A_PAGAR), SUM(PAGAMENT), IDPAG, pag_observacions
                                            FROM factures AS f INNER JOIN inscripcions as i ON
                                            f.factura_relacionada=i.FACTURA_RELACIONADA WHERE
                                            f.ID LIKE ? GROUP BY IDPAG ORDER BY A_PAGAR DESC"
```

### `consultesBD_Web.searchMembresGrup2` — línia 634

```text
"SELECT ID, A_PAGAR, PAGAMENT, FACTURA_RELACIONADA
                                            FROM inscripcions WHERE TIPUS_INSC = ? AND
                                            (`INSC CURS` = '0' OR `INSC CURS` = '1' OR
                                            `INSC CURS` = 'M') AND IDPAG = ? ORDER BY ID DESC"
```

### `consultesBD_Web.cnsSiTePromocioDispo` — línia 932

```text
"SELECT CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED, DATAI, DATAF
                                            FROM promocions
                                            WHERE CODI_DESCOMPTE LIKE ? AND DNI = ? AND USED = 0 AND DATAI<=CURRENT_TIME AND DATAF>=CURRENT_TIME"
```

### `consultesBD_Web.insertRegInscCanvi` — línia 1014

```text
"INSERT INTO inscripcions (ANY, MES, CURS,
                                            DATA_INSC, NOM, COGNOMS, CORREU, DNI, ADRECA,
                                            Codi_Postal, Poblacio, PERFIL, Titulacio, TELEFON,
                                            A_PAGAR, FRACCIO, PAGAMENT, `DATA PAG`,
                                            FACTURA_RELACIONADA, `INSC CURS`, TIPUS_INSC,
                                            OBSERVACIONS, COMENTARIS, pag_observacions,
                                            FRACCIONAT, usuari, INSC_MAILING, CONEGUT,
                                            IDPAG, TIPUS_DESC, VALID_DESC)
                                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
```

### `consultesBD_Web.insertFacturaAut` — línia 1030

```text
"INSERT INTO factures (factura_relacionada, TIPUS, ANY,
                                            ORDRE, NUM, DATA, data_pagament, NUM_COMANDA, RAO, CIF, ADRECA,
                                            CP, POBLACIO, CONCEPTE1, CONCEPTE2, IMPORT, ENTITAT,
                                            FORMA_PAGAMENT, CURS, HORES, observacions, E_FACT)
                                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
```

### `consultesBD_Web.updInscCanviCurs` — línia 1047

```text
"UPDATE inscripcions SET PAGAMENT = 0, `INSC CURS`
                                            = 'C', PERENNE = 'X', DATA_BAIXA=?, QUI_BAIXA=?,
                                            MOTIU_BAIXA=? WHERE ID = ?"
```

### `consultesBD_Web.updInscBaixaCurs` — línia 1050

```text
"UPDATE inscripcions SET `INSC CURS` = 'X', PERENNE = 'X',
                                            DATA_BAIXA=?, QUI_BAIXA=?, MOTIU_BAIXA=? WHERE ID = ?"
```

### `consultesBD_Web.updDadesFact` — línia 1068

```text
"UPDATE factures SET factura_relacionada=?, rao=?,
                                            cif=?, adreca=?, cp=?, poblacio=?, concepte1=?,
                                            concepte2=?, observacions=? WHERE id=?"
```

### `consultesBD_Web.updInscDataPagAnulFact` — línia 1090

```text
"UPDATE inscripcions SET `DATA PAG` = NULL
                                            WHERE FACTURA_RELACIONADA=?"
```

### `consultesBD_Web.updInscFraccAnulFact` — línia 1092

```text
"UPDATE inscripcions SET FRACCIONAT = 1
                                            WHERE FACTURA_RELACIONADA=?"
```

### `consultesBD_Web.updObsFact` — línia 1094

```text
"UPDATE factures SET observacions=? WHERE ID=?"
```

### `consultesBD_Web.updPagObsByIdPag` — línia 1098

```text
"UPDATE inscripcions SET pag_observacions=? WHERE IDPAG=?"
```

### `consultesBD_Web.updDateInscr` — línia 1099

```text
"UPDATE inscripcions SET `DATA PAG`=? WHERE ID=?"
```

### `consultesBD_Web.updPayInscr2` — línia 1102

```text
"UPDATE inscripcions SET PAGAMENT=? WHERE ID=?"
```

### `consultesBD_Web.updPayInscrByIdPag2` — línia 1105

```text
"UPDATE inscripcions SET PAGAMENT=? WHERE IDPAG=?"
```

### `consultesBD_Web.updDataFPromocio` — línia 1139

```text
"UPDATE promocions SET DATAF=CURRENT_TIME WHERE CODI_DESCOMPTE LIKE ? AND DNI = ? AND USED = 0 AND DATAI<=CURRENT_TIME AND DATAF>=CURRENT_TIME"
```

### `consultesBD_Moodle.buscarUsuariMoodle` — línia 1222

```text
"SELECT ID FROM mdl_user_enrolments WHERE
                                            enrolid = (SELECT e.id FROM `mdl_enrol` AS e
                                            WHERE enrol='manual' AND courseid =
                                            (SELECT c.id FROM `mdl_course` AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM `mdl_user` AS u
                                            WHERE username = ?)"
```

### `consultesBD_Moodle.deleteMdlUserEnrol` — línia 1228

```text
"DELETE FROM mdl_user_enrolments WHERE ID = ?"
```

### `consultesBD_Moodle.deleteMdlRoleAssig` — línia 1229

```text
"DELETE from mdl_role_assignments WHERE
                                            contextid in (SELECT id FROM mdl_context WHERE
                                            contextlevel = 50 and instanceid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `consultesBD_MoodleAntic.buscarUsuariMoodle` — línia 1256

```text
"SELECT ID FROM mdl_user_enrolments WHERE
                                            enrolid = (SELECT e.id FROM mdl_enrol AS e
                                            WHERE enrol = 'manual' AND courseid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `consultesBD_MoodleAntic.deleteMdlUserEnrol` — línia 1262

```text
"DELETE FROM mdl_user_enrolments WHERE ID = ?"
```

### `consultesBD_MoodleAntic.deleteMdlRoleAssig` — línia 1263

```text
"DELETE from mdl_role_assignments WHERE
                                            contextid in (SELECT id FROM mdl_context WHERE
                                            contextlevel = 50 and instanceid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `projectarEconomiaCanviCursSif_modalCanviCurs` SQL inline — línia 9142

```text
"SELECT A_PAGAR, PAGAMENT, `INSC CURS`, OBS,
                        pag_observacions
                 FROM inscripcions
                 WHERE ID = ?
                 LIMIT 1
                 FOR UPDATE"
```

### `projectarEconomiaCanviCursSif_modalCanviCurs` SQL inline — línia 9229

```text
"UPDATE inscripcions
                 SET PAGAMENT = ?, `DATA PAG` = ?, FRACCIONAT = ?,
                     pag_observacions = ?
                 WHERE ID = ? AND `INSC CURS` = '0'"
```

### `finalitzarCanviCursSif_modalCanviCurs` SQL inline — línia 9330

```text
"SELECT ANY, MES, CURS, DNI, OBS, INSCRIT FROM inscripcions WHERE ID = ? LIMIT 1"
```

### `buscarPreuAPagar_modalCanviCurs` SQL inline — línia 8354

```text
"SELECT ID FROM descomptes where tipus >= 10 and curs = ? and mes = ? and datai <= ? and ( ? <= dataf or dataf is null) and preu = ?"
```

### `buscarPreuAPagar_modalCanviCurs` SQL inline — línia 8370

```text
"SELECT PREU FROM descomptes
                    WHERE tipus = ? AND ID_PREU = ? AND (curs = ? OR curs = 'TOTS') AND
                    (mes = ? OR mes = 'TOTS') AND datai <= ? AND ( ? <= dataf or dataf is null)"
```

## intranet/Intranet.php

24 mètodes i helpers; 47 definicions SQL. Les crides, línies i hashes de tots els helpers consten a l'inventari JSON.

### `consultesBD_Web.cnsExMoros` — línia 120

```text
"SELECT ID FROM inscripcions WHERE
                                             DNI = ? AND `INSC CURS`= 'M' AND (ENTITAT != '' AND ENTITAT IS NOT NULL)
                                             LIMIT 1"
```

### `consultesBD_Web.buscarCursSegEd` — línia 128

```text
"SELECT NOM_CURS, DATAI, DATAF, HORES, ID_PREU
                                            FROM curs WHERE ANY = ? AND MES = ? AND CURS = ?"
```

### `consultesBD_Web.buscarJorSegEd` — línia 130

```text
"SELECT TITOL, DATAI, DATAF, HORES, ID_PREU
                                            FROM jornades WHERE ANY = ? AND MES = ? AND CODI_CURS = ?"
```

### `consultesBD_Web.buscarPreuCar` — línia 132

```text
"SELECT IMPORT FROM preu WHERE ID = ?
                                             AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarPreuDescompte` — línia 135

```text
"SELECT PREU FROM descomptes WHERE ID_PREU = ?
                                             AND TIPUS = ? AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarIdSegonsObsID` — línia 143

```text
"SELECT ID FROM inscripcions WHERE OBSERVACIONS LIKE ? AND ID = ?"
```

### `consultesBD_Web.buscarDataInscDNISegID` — línia 144

```text
"SELECT DATA_INSC, DNI FROM inscripcions WHERE ID = ?"
```

### `consultesBD_Web.inscrEsAlumneCanvi` — línia 145

```text
"SELECT ID FROM inscripcions WHERE DNI = ? AND
                                    ( (A_PAGAR > 0 AND PAGAMENT > 0) OR
                                    (A_PAGAR = 0 AND OBSERVACIONS LIKE '%CURS REGAL%') )
                                            AND UPPER(`INSC CURS`)!='D' AND UPPER(`INSC CURS`)!='M' AND ID!= ? AND DATA_INSC<=?"
```

### `consultesBD_Web.buscarInfoInscCurs` — línia 149

```text
"SELECT i.ANY, i.MES, i.CURS, Grup, DATA_INSC, NOM, COGNOMS,
                                            CORREU, DNI, ADRECA, Codi_Postal, Poblacio, TELEFON, i.OBSERVACIONS,
                                            i.PERFIL, Titulacio, `INSC CURS`, TIPUS_INSC, INSC_MAILING, A_PAGAR,
                                            PAGAMENT, `DATA PAG`, IDPAG, FACTURA_RELACIONADA,
                                            FRACCIONAT, FRACCIO, COMENTARIS, pag_observacions,
                                            CONEGUT, MOTIU_BAIXA, usuari, PERENNE, HORES,
                                            ID_PREU, NOM_CURS, DATAI, DATAF, DNI_TUTOR
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY = c.ANY AND i.CURS = c.CURS AND i.MES = c.MES
                                            INNER JOIN aula AS a ON c.ID_AULA = a.ID_AULA AND
                                            i.Grup = a.AULA INNER JOIN rel_cuho AS r ON a.ID_CUHO = r.id_cuho
                                            INNER JOIN honoraris AS h ON r.id_hono=h.ID
                                            WHERE i.ID = ? AND PUBLIC = 1 AND h.PERFIL = 'tutor'"
```

### `consultesBD_Web.buscarParam` — línia 162

```text
"SELECT VALOR FROM params WHERE TIPUS = ?
                                            AND DATAI <= CURRENT_TIMESTAMP AND
                                            (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)"
```

### `consultesBD_Web.buscarPersonal` — línia 171

```text
"SELECT NOM, COGNOMS, MAIL_PRISMA, MAIL_PERSONAL
                                            FROM personal WHERE DNI = ?"
```

### `consultesBD_Web.buscarInfoCanviCurs` — línia 268

```text
"SELECT i.ANY, i.CURS, i.MES, i.OBSERVACIONS, DATA_INSC,
                                            A_PAGAR, PAGAMENT, DATEDIFF(CURRENT_DATE, DATAI),
                                            DATEDIFF(DATA_BAIXA, DATAI), MOTIU_BAIXA, DNI,
                                            FACTURA_RELACIONADA, CERTIFICAT, IDPAG, TIPUS_DESC,VALID_DESC
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY=c.ANY AND i.CURS=c.CURS AND i.MES=c.MES
                                            WHERE ID = ?"
```

### `consultesBD_Web.buscarInfoCanviJor` — línia 275

```text
"SELECT i.ANY, i.CURS, i.MES, i.OBSERVACIONS, DATA_INSC,
                                            A_PAGAR, PAGAMENT, DATEDIFF(CURRENT_DATE, DATAI),
                                            DATEDIFF(DATA_BAIXA, DATAI), MOTIU_BAIXA, DNI,
                                            FACTURA_RELACIONADA, CERTIFICAT, IDPAG
                                            FROM inscripcions AS i INNER JOIN jornades AS j ON
                                            i.ANY=j.ANY AND i.CURS=j.CODI_CURS AND i.MES=j.MES
                                            WHERE i.ID = ?"
```

### `consultesBD_Web.buscarCanvisUser` — línia 282

```text
"SELECT i.ANY, i.MES, DATA_INSC, PAGAMENT, i.OBSERVACIONS,
                                            `DATA PAG`, MOTIU_BAIXA, DATAI, DATEDIFF(DATA_BAIXA,DATA_INSC),
                                            DATEDIFF(DATA_BAIXA,DATAI)
                                            FROM inscripcions AS i INNER JOIN curs AS c ON
                                            i.ANY=c.ANY AND i.CURS=c.CURS AND i.MES=c.MES
                                            WHERE DNI = ? AND i.CURS = ? AND ID != ? AND UPPER(`INSC CURS`) != 'D'
                                            AND ((i.ANY>=2015 AND i.FACTURA_RELACIONADA=?) OR
                                            (i.ANY<2015 AND `DATA PAG` IS NOT NULL))
                                            ORDER BY i.ANY DESC, i.MES DESC"
```

### `consultesBD_Web.buscarAnysDispoCurs` — línia 291

```text
"SELECT ANY FROM curs WHERE ANY >= ?  AND ESTAT != '0' GROUP BY ANY ORDER BY ANY"
```

### `consultesBD_Web.buscarMesosDispoCurs` — línia 292

```text
"SELECT MES FROM curs WHERE CURS = ? AND ANY = ?  AND ESTAT != '0' GROUP BY MES ORDER BY MES"
```

### `consultesBD_Web.buscarCursosDispoAny` — línia 294

```text
"SELECT CURS FROM curs WHERE ANY = ? AND ESTAT != '0' GROUP BY CURS ORDER BY CURS"
```

### `consultesBD_Web.buscarAnysDispoJor` — línia 297

```text
"SELECT ANY FROM jornades WHERE ANY >= ? GROUP BY ANY ORDER BY ANY"
```

### `consultesBD_Web.buscarMesosDispoJor` — línia 298

```text
"SELECT MES FROM jornades WHERE CODI_CURS = ? AND ANY = ? GROUP BY MES ORDER BY MES"
```

### `consultesBD_Web.buscarJorDispoAnyMes` — línia 299

```text
"SELECT CODI_CURS FROM jornades WHERE ANY = ? AND MES = ? GROUP BY CODI_CURS ORDER BY CODI_CURS"
```

### `consultesBD_Web.buscarDadesBaixaInsc` — línia 349

```text
"SELECT ANY, MES, CURS, Grup, A_PAGAR, PAGAMENT,
                                            usuari, `INSC CURS`, PERENNE, NOM, CORREU
                                            FROM inscripcions WHERE ID = ?"
```

### `consultesBD_Web.buscarSiTeCursFutur` — línia 352

```text
"SELECT DATAF FROM inscripcions AS i INNER JOIN curs AS c
                                            ON ( i.ANY=c.ANY AND i.MES=c.MES AND i.CURS=c.CURS )
                                            INNER JOIN aula AS a ON c.ID_AULA=a.ID_AULA AND i.Grup = a.AULA
                                            WHERE usuari = ? AND (`INSC CURS`='0' OR `INSC CURS`='1')
                                            AND DATAF > now() ORDER BY i.ANY DESC, i.MES DESC LIMIT 1"
```

### `consultesBD_Web.buscarLastOrdreFact` — línia 358

```text
"SELECT ordre FROM factures WHERE ANY=? AND TIPUS = ?
                                            ORDER BY any DESC, ordre DESC LIMIT 1"
```

### `consultesBD_Web.buscarInfoFacturaId` — línia 413

```text
"SELECT id, factura_relacionada, any, ordre,
                                            num, data, data_pagament, generada, rao, cif,
                                            adreca, cp, poblacio, concepte1, concepte2,
                                            import, entitat, forma_pagament, curs, hores,
                                            observacions, E_FACT
                                            FROM factures WHERE id = ?"
```

### `consultesBD_Web.buscarInfoFactInsc` — línia 425

```text
"SELECT DNI, FRACCIONAT, FRACCIO, A_PAGAR, PAGAMENT, pag_observacions
                                            fROM factures AS f INNER JOIN inscripcions as i
                                            ON f.factura_relacionada=i.FACTURA_RELACIONADA
                                            WHERE f.ID LIKE ?"
```

### `consultesBD_Web.buscarInfoFactInsc2` — línia 429

```text
"SELECT DNI, TIPUS_INSC, FRACCIONAT, FRACCIO, SUM(A_PAGAR), SUM(PAGAMENT), IDPAG, pag_observacions
                                            FROM factures AS f INNER JOIN inscripcions as i ON
                                            f.factura_relacionada=i.FACTURA_RELACIONADA WHERE
                                            f.ID LIKE ? GROUP BY IDPAG ORDER BY A_PAGAR DESC"
```

### `consultesBD_Web.searchMembresGrup2` — línia 634

```text
"SELECT ID, A_PAGAR, PAGAMENT, FACTURA_RELACIONADA
                                            FROM inscripcions WHERE TIPUS_INSC = ? AND
                                            (`INSC CURS` = '0' OR `INSC CURS` = '1' OR
                                            `INSC CURS` = 'M') AND IDPAG = ? ORDER BY ID DESC"
```

### `consultesBD_Web.cnsSiTePromocioDispo` — línia 932

```text
"SELECT CODI_DESCOMPTE, DNI, MES, CURS, PERCENTATGE, USED, DATAI, DATAF
                                            FROM promocions
                                            WHERE CODI_DESCOMPTE LIKE ? AND DNI = ? AND USED = 0 AND DATAI<=CURRENT_TIME AND DATAF>=CURRENT_TIME"
```

### `consultesBD_Web.insertRegInscCanvi` — línia 1014

```text
"INSERT INTO inscripcions (ANY, MES, CURS,
                                            DATA_INSC, NOM, COGNOMS, CORREU, DNI, ADRECA,
                                            Codi_Postal, Poblacio, PERFIL, Titulacio, TELEFON,
                                            A_PAGAR, FRACCIO, PAGAMENT, `DATA PAG`,
                                            FACTURA_RELACIONADA, `INSC CURS`, TIPUS_INSC,
                                            OBSERVACIONS, COMENTARIS, pag_observacions,
                                            FRACCIONAT, usuari, INSC_MAILING, CONEGUT,
                                            IDPAG, TIPUS_DESC, VALID_DESC)
                                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
```

### `consultesBD_Web.insertFacturaAut` — línia 1030

```text
"INSERT INTO factures (factura_relacionada, TIPUS, ANY,
                                            ORDRE, NUM, DATA, data_pagament, NUM_COMANDA, RAO, CIF, ADRECA,
                                            CP, POBLACIO, CONCEPTE1, CONCEPTE2, IMPORT, ENTITAT,
                                            FORMA_PAGAMENT, CURS, HORES, observacions, E_FACT)
                                            VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)"
```

### `consultesBD_Web.updInscCanviCurs` — línia 1047

```text
"UPDATE inscripcions SET PAGAMENT = 0, `INSC CURS`
                                            = 'C', PERENNE = 'X', DATA_BAIXA=?, QUI_BAIXA=?,
                                            MOTIU_BAIXA=? WHERE ID = ?"
```

### `consultesBD_Web.updInscBaixaCurs` — línia 1050

```text
"UPDATE inscripcions SET `INSC CURS` = 'X', PERENNE = 'X',
                                            DATA_BAIXA=?, QUI_BAIXA=?, MOTIU_BAIXA=? WHERE ID = ?"
```

### `consultesBD_Web.updDadesFact` — línia 1068

```text
"UPDATE factures SET factura_relacionada=?, rao=?,
                                            cif=?, adreca=?, cp=?, poblacio=?, concepte1=?,
                                            concepte2=?, observacions=? WHERE id=?"
```

### `consultesBD_Web.updInscDataPagAnulFact` — línia 1090

```text
"UPDATE inscripcions SET `DATA PAG` = NULL
                                            WHERE FACTURA_RELACIONADA=?"
```

### `consultesBD_Web.updInscFraccAnulFact` — línia 1092

```text
"UPDATE inscripcions SET FRACCIONAT = 1
                                            WHERE FACTURA_RELACIONADA=?"
```

### `consultesBD_Web.updObsFact` — línia 1094

```text
"UPDATE factures SET observacions=? WHERE ID=?"
```

### `consultesBD_Web.updPagObsByIdPag` — línia 1098

```text
"UPDATE inscripcions SET pag_observacions=? WHERE IDPAG=?"
```

### `consultesBD_Web.updDateInscr` — línia 1099

```text
"UPDATE inscripcions SET `DATA PAG`=? WHERE ID=?"
```

### `consultesBD_Web.updPayInscr2` — línia 1102

```text
"UPDATE inscripcions SET PAGAMENT=? WHERE ID=?"
```

### `consultesBD_Web.updPayInscrByIdPag2` — línia 1105

```text
"UPDATE inscripcions SET PAGAMENT=? WHERE IDPAG=?"
```

### `consultesBD_Web.updDataFPromocio` — línia 1139

```text
"UPDATE promocions SET DATAF=CURRENT_TIME WHERE CODI_DESCOMPTE LIKE ? AND DNI = ? AND USED = 0 AND DATAI<=CURRENT_TIME AND DATAF>=CURRENT_TIME"
```

### `consultesBD_Moodle.buscarUsuariMoodle` — línia 1222

```text
"SELECT ID FROM mdl_user_enrolments WHERE
                                            enrolid = (SELECT e.id FROM `mdl_enrol` AS e
                                            WHERE enrol='manual' AND courseid =
                                            (SELECT c.id FROM `mdl_course` AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM `mdl_user` AS u
                                            WHERE username = ?)"
```

### `consultesBD_Moodle.deleteMdlUserEnrol` — línia 1228

```text
"DELETE FROM mdl_user_enrolments WHERE ID = ?"
```

### `consultesBD_Moodle.deleteMdlRoleAssig` — línia 1229

```text
"DELETE from mdl_role_assignments WHERE
                                            contextid in (SELECT id FROM mdl_context WHERE
                                            contextlevel = 50 and instanceid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `consultesBD_MoodleAntic.buscarUsuariMoodle` — línia 1256

```text
"SELECT ID FROM mdl_user_enrolments WHERE
                                            enrolid = (SELECT e.id FROM mdl_enrol AS e
                                            WHERE enrol = 'manual' AND courseid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `consultesBD_MoodleAntic.deleteMdlUserEnrol` — línia 1262

```text
"DELETE FROM mdl_user_enrolments WHERE ID = ?"
```

### `consultesBD_MoodleAntic.deleteMdlRoleAssig` — línia 1263

```text
"DELETE from mdl_role_assignments WHERE
                                            contextid in (SELECT id FROM mdl_context WHERE
                                            contextlevel = 50 and instanceid =
                                            (SELECT c.id FROM mdl_course AS c WHERE shortname = ?))
                                            AND userid = (SELECT u.id FROM mdl_user AS u
                                            WHERE username = ?)"
```

### `projectarEconomiaCanviCursSif_modalCanviCurs` SQL inline — línia 9137

```text
"SELECT A_PAGAR, PAGAMENT, `INSC CURS`, OBS,
                        pag_observacions
                 FROM inscripcions
                 WHERE ID = ?
                 LIMIT 1
                 FOR UPDATE"
```

### `projectarEconomiaCanviCursSif_modalCanviCurs` SQL inline — línia 9224

```text
"UPDATE inscripcions
                 SET PAGAMENT = ?, `DATA PAG` = ?, FRACCIONAT = ?,
                     pag_observacions = ?
                 WHERE ID = ? AND `INSC CURS` = '0'"
```

### `finalitzarCanviCursSif_modalCanviCurs` SQL inline — línia 9325

```text
"SELECT ANY, MES, CURS, DNI, OBS, INSCRIT FROM inscripcions WHERE ID = ? LIMIT 1"
```

### `buscarPreuAPagar_modalCanviCurs` SQL inline — línia 8354

```text
"SELECT ID FROM descomptes where tipus >= 10 and curs = ? and mes = ? and datai <= ? and ( ? <= dataf or dataf is null) and preu = ?"
```

### `buscarPreuAPagar_modalCanviCurs` SQL inline — línia 8370

```text
"SELECT PREU FROM descomptes
                    WHERE tipus = ? AND ID_PREU = ? AND (curs = ? OR curs = 'TOTS') AND
                    (mes = ? OR mes = 'TOTS') AND datai <= ? AND ( ? <= dataf or dataf is null)"
```
