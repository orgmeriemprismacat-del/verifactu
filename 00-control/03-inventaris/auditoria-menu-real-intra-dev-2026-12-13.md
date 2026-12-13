# INTRANET DEV · contrast real dels 115 apartats i 44 funcionalitats de la portada

**Data de l'evidència:** 13/12/2026 (resultats de phpMyAdmin aportats per la responsable).  
**Base del codi:** `main@e087b897b329ecec5bf5c972782d4028f562fac5`, comprovada el 13/12.  
**Estat:** inventari i auditoria estructural; **NO ÉS VALIDACIÓ DE FUNCIONAMENT, PERMISOS, HTTP NI DESPLEGAMENT**.  
**Àmbit:** completar l'inventari viu de 252 accions de [#2183](https://github.com/orgmeriemprismacat-del/verifactu/pull/2183) amb la configuració real del catàleg de menú. **Consulta alumne, els seus modals/certificats i el seu JS resten expressament EXCLOSOS**: desenvolupaments d'altres xats, sense cap modificació ni proposta d'integració aquí.

## 1. Fonts i fitxers complets d'aquesta passada

- [115 apartats, amb jerarquia, rols i enllaç potencial per cadascun](intra-dev-apartats-reals-2026-12-13.csv). Conté les 115 files de l'export, incloent-hi agrupadors i les quatre URL truncades en la visualització phpMyAdmin. **No conté el contingut de la BD, dades personals ni secrets**.
- [44 funcionalitats de `home`, relacionades amb els ID de `apartats`](intra-dev-funcionalitats-home-2026-12-13.csv). No s'ha rebut la columna `funcionalitats.ROLS`; no es pot certificar quines targetes veu cada usuari.
- [32 desajustos de visibilitat fill/pare per rol](intra-dev-rols-fills-sense-pare-2026-12-13.csv). Es tracta de compatibilitat de navegació per **rol aïllat**, no d'una fallada demostrada de l'autorització del controlador.
- Codi utilitzat: `intranet/app/IntranetDevHome.php` (mètodes `link`, `tree` i `render`), `intranet/app/ajax/menu.php` (mètode `nav`) i `intranet/public/.htaccess`. Aquestes fonts tenen responsabilitats diferents i no s'han d'unificar sense reconciliar-ne ACL, flags, rutes i dependències.

L'inventari global existent continua sent [inventari-funcional-intranet.md](inventari-funcional-intranet.md). Aquest annex **no crea altres 115 IDs de funcionalitat**; cada registre d'`apartats` és una entrada de navegació, no necessàriament una funcionalitat independent.

## 2. Resultats de l'export de `apartats`

| Indicador | Resultat | Interpretació |
| --- | ---: | --- |
| Apartats totals | **115** | Concorda amb `COUNT(*)` |
| Amb URL NULL/buida | **0** | Tots tenen valor; **no** garanteix que la ruta funcioni |
| ID únics | **115** | No s'han vist ID repetits |
| Nivell 0 / 1 / 2 / 3 | **1 / 15 / 53 / 46** | Perfil té nivell 0; el menú s'ordena per jerarquia |
| Registres amb pare absent de l'export | **0** | La jerarquia d'IDs existeix, independentment de la visibilitat per rol |
| URLs truncades a la còpia phpMyAdmin | **4** | IDs **28, 34, 96, 124**; obtenir URL literal abans de comparar/corregir |
| Registres amb `||` als rols | **3** | IDs **71 (Web), 109 (Mailing), 110 (Calendari Mailing)**; no canviar ACL sense acord |
| Registres amb rol EDITAR no informat en la còpia | **4** | Pot ser absència deliberada de permís, no un defecte |
| Registres amb rol ENVIAR_MSG no informat | **5** | Revisar només si una acció SEND necessita aquests permisos |

### Distribució de les 115 entrades per apartat principal

| Àmbit del menú | Files | Família de l'inventari viu |
| --- | ---: | --- |
| Perfil | 1 | ACC |
| Inici | 1 | ACC |
| Calendari | 1 | CAL |
| Màrqueting | 2 | CAL |
| XXSS | 3 | CAL |
| Developer | 4 | ACC/CAL |
| Mailing | 2 | CAL |
| Alumnes | 7 | AL/FAC; **Consulta alumne exclosa** |
| Cursos | 8 | CUR |
| Gestió de cursos | 41 | CUR/COM |
| Tutors | 5 | TUT |
| Campus | 5 | CUR/CAL |
| Estadístiques | 4 | DAT |
| Dades | 6 | DAT/AL |
| Facturació | 12 | FAC |
| Web | 13 | WEB |
| **Total** | **115** | Mateixos IDs de menú de l'export |

### Enllaços al codi, no pas funcionalitat provada

- **11** URL tenen un enllaç contemplat a `IntranetDevHome::link()`; **8** són contemplades per l'adaptador `app/ajax/menu.php`. La unió és **14** URL diferents.
- **101** entrades no tenen un enllaç canònic definit en cap dels dos renderitzadors; d'aquestes, **24** són agrupadors amb fills i **77** són fulles sense enllaç al codi revisat. Això **no significa 77 funcionalitats eliminades**: poden ser parts ajornades, rutes traslladades o pendents de QA/activació.
- D'aquestes 14 URL hi ha el **Perfil** (accés per capçalera, no menú lateral) i **Consulta alumne** (fora de l'auditoria actual). A més, un enllaç pot acabar en 403/503 si manca autorització, flag o servei.
- **Inconsistència de presentació:** els cinc calendaris i `Gestionar accessos` es poden enllaçar des de `IntranetDevHome` però no des del menú AJAX; `Pagaments` i `Consulta / Edició factura` s'enllacen al menú AJAX però no a `IntranetDevHome`. Consulta alumne també està a la segona categoria, **sense intervenir-hi**. La reconciliació ha de preservar els bloquejos i verificar els dos menús per rol.
- La BD ja conté `ID 130 · /developer/registre-accessos/` amb rol 78, però la ruta i el controlador són de la PR candidata [#2166](https://github.com/orgmeriemprismacat-del/verifactu/pull/2166), no un apartat habilitat a main. **No duplicar-lo ni reobrir-lo aquí**.
- `/notificacions/` i `/regals/gestio/` tenen preparació de ruta al codi actual, però **no consten entre les 115 URL exportades**. Això deixa pendent l'alta/conciliació exacta de l'ACL i les corresponents gates; no concedir rols ni activar flags automàticament.

## 3. Resultats de les 44 files de `funcionalitats`

| Indicador | Resultat | Observació |
| --- | ---: | --- |
| Total funcionalitats de la portada | **44** | És la taula d'accessos de la portada, **no** el cens complet de 252 accions |
| `APARTAT=97` — Home actual | **28** | El codi consulta només `funcionalitats WHERE APARTAT=?` amb ID de `/home/`, és a dir, 97 |
| `APARTAT=102` — no apareix entre 115 `apartats` | **16** | Referència sense apartat pare identificat; possiblement històrica, **no esborrar** |
| Targetes amb `ID_APARTAT_FUNCIO=0` | **4** | Són dues «Inici de cursos» i dues «XXXXX», una parella per home |
| Files `APARTAT=97` amb destí enllaçable per `IntranetDevHome` | **5 de 28** | Quatre calendaris temàtics i Validar descomptes; subjectes a `funcionalitats.ROLS` |
| Files `APARTAT=97` sense aquest enllaç | **23 de 28** | El shell sol mostrar-ne «Contingut pendent de desplegar a DEV», si el rol permet veure la targeta |
| Possibles duplicats exactes dins del mateix `APARTAT=97` | **3 parelles / 6 files** | 1a Reclamació (IDs 33/52), Baixes 2a setmana (34/53), Recordatori final (35/54); revisar `ROLS`, no esborrar |

**Important:** a l'export aportat no s'inclou `funcionalitats.ROLS`; dues files amb el mateix títol/destí poden estar separades per rols. Per això es documenten com a **duplicats potencials**, sense deduplicar dades ni atribuir un error funcional abans de la consulta SQL.

## 4. Visibilitat entre pares i fills (31+1 casos a revisar)

Hi ha **32 entrades** per a les quals algun rol de `ROLS_VISUALITZAR` del fill no apareix al pare directe. **29** afecten el rol 8, i els altres casos són: `ID 128` Històric (rols 3/4/5), `ID 88` imatges de sliders (rol 7), `ID 96` avisos de tots els pendents (rol 3).

Amb un únic d'aquests rols, el menú recursiu pot no mostrar el fill si no es construeix el pare. En canvi, amb diversos rols simultanis la navegació pot funcionar. `IntranetDevHome` ja té un tractament excepcional per afegir agrupadors estructurals a l'Històric de descomptes; **no equiparar el desajust teòric d'Històric amb una errada comprovada de pantalla**.

**Acció:** revisar per cada rol real quin menú es genera, mantenint la distinció entre *visibilitat de menú*, READ, EDITAR i ENVIAR_MSG. **No afegir el rol 8 a tots els pares**, perquè podria obrir pantalles que no li pertoquen.

## 5. Blocs de treball realment afectats (sense duplicar els altres xats)

| Grup a conciliar | Evidència real i proper control | Propietat/precedent |
| --- | --- | --- |
| Cursos i gestió de cursos (**49 entrades**) | 8 sota `/curs/` i 41 sota `/cursos/`. Sense enllaços a les rutes originals al shell. Contrastar alta/modificació, edicions, curs/mes/campus, inici, fi, informes i comunicacions | CUR-001–030, COM-001–007; Consulta curs té candidata [#2073](https://github.com/orgmeriemprismacat-del/verifactu/pull/2073). No reimplementar-la |
| Tutors (**5 entrades**) | Proposta, assignació, confirmació, consulta de dades i alta; cap enllaç funcional revisat al shell | TUT-001–005. No confondre amb `intranet-tutor/` |
| Campus (**5 entrades**) | Eines informàtiques, dates de fòrums, calendari, agenda i permisos | CUR/CAL; revisar contracte Moodle i dades reals abans de write |
| Comunicats i avisos | Comunicats de cursos, certificat, IA, tancament, obertura, incidències i avisos generals | COM-001–007; l'avís individual WEB-first té propietari [#1957](https://github.com/orgmeriemprismacat-del/verifactu/pull/1957), l'avís «tots» no es considera resolt per això |
| Facturació (**12 entrades**) | Recordatoris, morositat, comprovació IDPAG, baixes segona setmana i enllaços econòmics; separar avisos administratius de registres monetaris | FAC-023, 025–028; #2179 (notes), #2180 (UC028), #2181 (devolucions V5), #1954 (F1 manual). **Mode transitori** i gates existents |
| WEB (**13 entrades**) | Cursos disponibles/creació, sliders i trobades; revisió d'imatges i textos | WEB-001–009; cal determinar si l'editor actual és un servei WEB o si segueix a Intranet |
| Calendaris i tasques | 5 calendaris enllaçables com a consulta. Publicacions mensuals i edició de tasques originals no acreditades | CAL-001–009; mantenir les operacions WRITE desactivades fins a QA |
| Estadístiques i dades | Resum anual, ingressos, previsió, enquestes, nombre alumnes i històrics | DAT/CAL/FAC; SQL de lectura acotada abans de paritat |
| Accessos | Gestionar accessos en MAIN amb ACL/flag; Registre d'accessos és candidata | ACC-006–011; [#2166](https://github.com/orgmeriemprismacat-del/verifactu/pull/2166) |
| Compatibilitat PHP | Fonts de la intranet i plantilles originals que es recuperin | [#2168](https://github.com/orgmeriemprismacat-del/verifactu/pull/2168) és el propietari de PHP 8.5 i PHPMailer; **no tocar aquí** |

El circuit de baixa, canvi de curs i pagadors de la fitxa de l'alumne es desenvolupa en altres xats/PR; només se'n registra l'existència a l'inventari. **No s'ha obert, editat ni reimplementat Consulta alumne.**

## 6. SQL SELECT addicional per completar la comprovació

Aquestes consultes són **només lectura**. Les dades de `apartats` ja són suficients per a l'inventari estàtic; els següents resultats només són necessaris per distingir casos ambigus i comprovar els rols de cada targeta.

```sql
-- Verificar les 4 URL que phpMyAdmin havia retallat en copiar el resultat:
SELECT ID, NOM, URL FROM apartats WHERE ID IN (28,34,96,124) ORDER BY ID;

-- Saber si les 16 funcionalitats del grup 102 continuen orfes:
SELECT f.ID, f.ID_FUNCIO, f.NOM_FUNCIO, f.APARTAT
FROM funcionalitats AS f
LEFT JOIN apartats AS a ON a.ID=f.APARTAT
WHERE a.ID IS NULL
ORDER BY f.APARTAT,f.ID;

-- Comparar les targetes aparentment duplicades sense perdre el filtre del rol:
SELECT ID, ID_FUNCIO, NOM_FUNCIO, APARTAT, ID_APARTAT_FUNCIO, ORDRE, ROLS
FROM funcionalitats
WHERE APARTAT IN (97,102)
ORDER BY APARTAT,ORDRE,ID;

-- Verificar rutes amb codi preparat però sense entrada a l'export:
SELECT ID, NOM, URL, ROLS_VISUALITZAR
FROM apartats
WHERE URL IN ('/notificacions/', '/regals/gestio/');

-- Separadors dobles d'ACL:
SELECT ID, NOM, URL, ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG
FROM apartats
WHERE ROLS_VISUALITZAR LIKE '%||%'
   OR ROLS_EDITAR LIKE '%||%'
   OR ROLS_ENVIAR_MSG LIKE '%||%';
```

No executar `UPDATE`, `DELETE` o migracions per netejar els grups, rutes o rols. Aquesta auditoria no identifica el rol que té cada persona ni comprova una sessió autèntica. Les proves de navegador, permisos, MySQL d'integració, PHP 8.5 i SMTP queden pendents a les PR propietàries.

## 7. Estat i acceptació

- **DOCUMENTAT:** sí; 115/115 apartats, 44/44 targetes i 32 desajustos potencials de jerarquia/ACL incorporats com a annex de [#2183](https://github.com/orgmeriemprismacat-del/verifactu/pull/2183). Els 252 IDs de l'inventari viu es preserven.
- **IMPLEMENTAT:** només els fitxers documentals, cap nova ruta ni canvi de rol ni de codi PHP/JS.
- **PROVAT:** controls estàtics i coherència de cens; no tests funcionals.
- **VERIFICAT ENTORN:** export facilitat per l'operadora i comparació amb GitHub. Cap accés SQL propi al hosting.
- **DESPLEGAT:** no, cap merge a `main`, FTP, DDL, flag, correu ni registre SIF/AEAT.

**Prioritat de continuació:** contrast per rol del menú (ACC-002/003), després recuperar els blocs no econòmics de CUR/TUT/COM/WEB/CAL segons dependències, i deixar la fiscalitat al mode transitori dels seus propietaris. **No-GO** d'obertura massiva de rutes.
