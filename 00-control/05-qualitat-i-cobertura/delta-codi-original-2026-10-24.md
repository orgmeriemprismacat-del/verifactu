# Revisió selectiva del commit de codi original — 24/10/2026

**Origen:** [commit bbe3a01055aeff07df8d5fa8b1a5268e2a178647](https://github.com/orgmeriemprismacat-del/verifactu/commit/bbe3a01055aeff07df8d5fa8b1a5268e2a178647) («Canvis en el codi original»). **Base de treball de `main`:** `0393b9b277791c08b3c16e25749151492b6e775a`. **Regla:** `original/` és procedència, no s'ha de copiar en bloc ni substituir adaptacions de SIF/WEB/INTRANET.

## Matriu de destinació i estat

| Origen modificat | Destí o consumidor | Resultat de la revisió |
|---|---|---|
| `original/web/RegalCurs.php` | `web/RegalCurs.php` | **CANDIDAT**: `require_once __DIR__ . '/Template.php'` abans d'instanciar `Template`; sense activar REGAL ni alterar el writer de cobrament. |
| `original/web/realitzaPagamentAutomatic.php` | `web/realitzaPagamentAutomatic.php` | **CANDIDAT**: eliminat un missatge que pressuposa que la matrícula ja figura a «Els meus cursos»; preservats guards PAY i Redsys. |
| `original/intranet/Intranet.php` | `intranet/Intranet.php`, `intranet/IntranetProva.php` | **CANDIDAT parcial**: corregit `mailto` amb `$emailInsc`, inicialitzat indicador de PACK i emprades les hores del primer curs a la consulta de paràmetres del PACK. L'últim punt també s'harmonitza amb `IntranetProva.php` per no deixar un comportament divergent. |
| `original/intranet/IntranetProva.php` | `intranet/IntranetProva.php` | **JA PRESENT**: cap text abans del `<?php` inicial al destí. |
| `original/intranet/Intranet.php` (4 substitucions de text per plantilla) | `intranet/Intranet.php` | **PENDENT DEPENDÈNCIES**: l'original usa `Template.php` + `templates/dades/pagaments/missatgeTextManeresPagar.php`, però al canal final aquestes peces no estan completes. No inserir crides amb dependències inexistents ni duplicar imports/IBAN sense revisió. `IntranetProva.php` ja contenia cinc crides similars: això tampoc acredita que el runtime sigui complet. |
| `original/web/ajax/mailingNou.php` | `web/ajax/mailingNou.php` | **REBUTJAT TEMPORALMENT**: `$comprovaSpam = ''` immediatament després de llegir l'entrada elimina la comprovació anti-spam. Conservar el control del canal i investigar falsos positius sense bypass. |
| `original/intranet-tutor/IntranetTutor.php` i `cobraments/...` | `intranet-tutor/` (portal col·laboradors) | **PENDENT PROMOCIÓ DEL RECORREGUT**: l'origen canvia `facturacio@formacio.prisma.cat` per `facturacio@prisma.cat`. La carpeta canònica encara no conté les tres classes/pàgines corresponents; no copiar cobraments legacy, escriptures o permisos sense auditar abans la integració. |
| `web/Nuevo Documento de texto.txt` | Cap fitxer executable | **NO PROMOCIONAR**: fitxer auxiliar sense canvi funcional relacionat. |
| Sense origen directe en aquest commit | `sif/`, `intranet-alumne/` | **SENSE CANVIS**: conservar la frontera fiscal i el portal alumne, revisar únicament dependències indirectes en les proves generals de canal. |

## Controls estàtics aplicats a la candidata

- Canvis exclusivament als dos fitxers WEB i dos fitxers del monòlit INTRANET esmentats. Cap codi legacy substituït sencer.
- Comprovació de coincidència exacta de cada punt de transformació; si la font ha canviat, el procediment ha d'aturar-se en lloc de sobreescriure.
- `getTemplate_Inscripcions_Pagaments_MissatgeTextManeresPagar` no afegit a `Intranet.php` fins a completar dependències. `mailingNou.php` no es modifica.
- El selector del PACK utilitza una consulta específica `buscarParamHoresPack` amb filtres `TIPUS` i `VALOR LIKE`, `ORDER BY VALOR ASC LIMIT 1` fix i dos paràmetres vinculats: evita confiar en `ORDER BY ?` (no ordena per una columna vinculada). **Pendent** verificar amb la BD els valors reals de `params`, el patró per hores i el cas de cap coincidència abans de donar el recorregut per complet.

## Estat i comprovacions pendents

**DOCUMENTAT / CODI CANDIDAT**, però **no provat amb PHP natiu, MySQL ni navegador; no verificat al hosting; no desplegat**. GitHub Actions no es considera disponible per certificar.

Pendent: `php -l` dels quatre fitxers; comprovació de comprovació de `mailto`; prova de PACK amb cursos de diferents hores, `params` amb múltiples files i consulta SQL verificable, sense activar cap via de pagament real; prova de REGAL/confirmació campus en DEV sense Redsys real; dependències/templates INTRANET, porteria del col·laborador i verificació del control anti-spam a WEB. En cap cas s'ha fet un cobrament, enviat un correu ni canviat la base de dades.
