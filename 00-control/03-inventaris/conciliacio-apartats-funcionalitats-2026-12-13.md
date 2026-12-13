# Conciliació dels catàlegs apartats i funcionalitats — 13/12/2026

**Fonts:** còpies de phpMyAdmin aportades per la responsable en el xat del 13/12; [apartats, CSV preservat](intra-dev-apartats-reals-2026-12-13.csv) i [funcionalitats, CSV preservat](intra-dev-funcionalitats-home-2026-12-13.csv). Contrast amb [inventari viu](inventari-funcional-intranet.md), main `e087b897b329ecec5bf5c972782d4028f562fac5` i el dispatcher original. Els noms dels CSV ja existien a #2183; el text aportat no identifica inequívocament servidor/entorn, per tant no s'atribueix aquesta còpia a PROD original, DEV o PRE sense confirmació.

Aquest annex és una conciliació **nominal i de catàleg**, no una auditoria dels permisos efectius ni una autorització per implementar, desplegar o retirar rutes. Els IDs d'inventari són agrupacions funcionals i no corresponen un a un als IDs de BD. Els agrupadors tenen correspondències de navegació i àmbit, no acrediten pàgines pròpies. Les fulles configuren rutes però poden ser marcadors o pantalles mai acabades. Es conserven les ACL literals als CSV; no es normalitzen rols, no es fan canvis a la BD.

## Resum

| Concepte | Recompte |
| --- | ---: |
| Apartats aportats, IDs únics | 115 |
| Agrupadors (tenen fills al catàleg) | 24 |
| Fulles (sense fills al catàleg) | 91 |
| Nivells 0 / 1 / 2 / 3 | 1 / 15 / 53 / 46 |
| Registres funcionalitats aportats | 44 |
| ID_FUNCIO diferents | 25 |
| Registres APARTAT=97 / APARTAT=102 | 28 / 16 |
| Apartats amb correspondència nominal | 115 / 115 |
| Registres funcionalitats amb correspondència per ID_FUNCIO | 44 / 44 |
| Files de seguiment després de la conciliació | 277 |

Es manté l'abast de l'inventari anterior, més 25 files: 23 REVISAR (rutes/ús, placeholders i coherència del tauler) i 2 PENDENT (contingut dinàmic de les targetes d'imatges de cursos nous i sliders). No tots aquests elements es poden considerar funcionalitats originals operatives. No es dóna cap d'ells per finalitzat.

## Conciliació apartats

Nivell / pare / ordre són literals del catàleg; les URL amb ellipsi són truncades a la còpia. Per consultar ACL completes tal com es van aportar, vegeu el CSV (ROLS_VISUALITZAR, ROLS_EDITAR, ROLS_ENVIAR_MSG). No expandir ACL ni fer deduplicacions basant-se en aquest document.

| ID BD | Nom | URL exportada | Nivell / pare / ordre | Tipus | IDs d'inventari relacionats | Nota |
| --- | --- | --- | --- | --- | --- | --- |
| 91 | Perfil | `/perfil/mostra-perfil/` | 0 / 0 / 1 | Fulla | ACC-004, ACC-005 | — |
| 97 | Inici | `/home/` | 1 / 0 / 0 | Fulla | ACC-003, ACC-014 | — |
| 114 | Calendari | `/calendar_meriem/` | 1 / 0 / 0 | Fulla | CAL-001 | — |
| 103 | Màrqueting | `/marqueting/` | 1 / 0 / 1 | Agrupador | ACC-002, CAL-003 | — |
| 104 | XXSS | `/xarxes/` | 1 / 0 / 1 | Agrupador | ACC-002, CAL-005, CAL-006 | — |
| 108 | Developer | `/devolper/` | 1 / 0 / 1 | Agrupador | ACC-002, ACC-006, ACC-011, CAL-002 | — |
| 109 | Mailing | `/mailing/` | 1 / 0 / 1 | Agrupador | ACC-002, CAL-004 | ACL amb delimitador doble: revisar sense ampliar rols |
| 2 | Alumnes | `/alumnes/` | 1 / 0 / 2 | Agrupador | ACC-002, AL-001 | — |
| 3 | Cursos | `/curs/` | 1 / 0 / 3 | Agrupador | ACC-002, CUR-001, CUR-002 | — |
| 9 | Gestió de cursos | `/cursos/` | 1 / 0 / 4 | Agrupador | ACC-002, CUR-010, CUR-015, CUR-018, CUR-024 | — |
| 4 | Tutors | `/tutors/` | 1 / 0 / 5 | Agrupador | ACC-002, TUT-001 | — |
| 5 | Campus | `/campus/` | 1 / 0 / 6 | Agrupador | ACC-002 | — |
| 6 | Estadístiques | `/estadistiques/` | 1 / 0 / 7 | Agrupador | ACC-002 | — |
| 7 | Dades | `/dades/` | 1 / 0 / 8 | Agrupador | ACC-002, DAT-001, DAT-002 | — |
| 8 | Facturació | `/facturacio/` | 1 / 0 / 9 | Agrupador | ACC-002, FAC-021, FAC-025, FAC-028 | — |
| 71 | Web | `/web/` | 1 / 0 / 10 | Agrupador | ACC-002, WEB-001, WEB-003, WEB-005, WEB-007 | ACL amb delimitador doble: revisar sense ampliar rols |
| 10 | Consulta -  Modifica | `/alumnes/mostrar-alumne/` | 2 / 2 / 1 | Fulla | AL-001, AL-002, AL-003, AL-004, AL-005, AL-006, AL-007, AL-008, AL-009, AL-010, AL-011, AL-012, AL-021, AL-025, AL-026, AL-027, AL-028, AL-029, AL-030, AL-031, AL-032, AL-033, AL-034, AL-035, AL-036, AL-037, AL-038, AL-039, AL-040, AL-041, AL-042, AL-043, AL-044, AL-045, AL-046 | Fora d'abast: altres xats |
| 20 | Consulta - Modifica dades | `/tutors/dades/` | 2 / 4 / 1 | Fulla | TUT-001 | — |
| 24 | Consulta informació | `/curs/mostrar-curs/` | 2 / 3 / 1 | Fulla | AL-029, CUR-002, CUR-028 | — |
| 38 | Informàtiques | `/campus/informatiques/` | 2 / 5 / 1 | Agrupador | ACC-002 | — |
| 42 | Resum anual | `/estadistiques/resum-anual/` | 2 / 6 / 1 | Fulla | EST-001 | — |
| 45 | Suma de pagaments | `/dades/suma-pagaments/` | 2 / 7 / 1 | Fulla | DAT-003 | — |
| 82 | Cursos disponibles | `/web/cursos-disponibles/` | 2 / 71 / 1 | Agrupador | ACC-002, WEB-003, WEB-004 | — |
| 98 | 1a Reclamació Pagament | `/facturacio/primera-reclamacio/` | 2 / 8 / 1 | Fulla | FAC-025 | — |
| 105 | Calendari | `/marqueting/calendar/` | 2 / 103 / 1 | Fulla | CAL-003 | — |
| 106 | Calendari | `/xarxes/calendar/` | 2 / 104 / 1 | Fulla | CAL-005 | — |
| 107 | Calendari | `/devolper/calendar/` | 2 / 108 / 1 | Fulla | CAL-002 | — |
| 110 | Calendari | `/mailing/calendar/` | 2 / 109 / 1 | Fulla | CAL-004 | ACL amb delimitador doble: revisar sense ampliar rols |
| 121 | Publicacions mensuals | `/xarxes/mensual/` | 2 / 104 / 1 | Fulla | CAL-006 | — |
| 11 | Pagaments | `/alumnes/pagaments/` | 2 / 2 / 2 | Fulla | FAC-001, FAC-002, FAC-003, FAC-031, FAC-033, FAC-055 | — |
| 17 | Dona d'alta - Modifica | `/curs/alta-modificar/` | 2 / 3 / 2 | Fulla | CUR-001 | Contrast d'equivalència amb 37. |
| 25 | Previ Inici Cursos | `/cursos/previ-inici-cursos/` | 2 / 9 / 2 | Agrupador | ACC-002, CUR-010, CUR-011, CUR-012, CUR-013 | — |
| 43 | Resum ingressos | `/estadistiques/resum-ingressos/` | 2 / 6 / 2 | Fulla | EST-002 | — |
| 46 | Enquestes externes | `/dades/enquestes-externes/` | 2 / 7 / 2 | Fulla | DAT-004 | — |
| 83 | Sliders | `/web/sliders/` | 2 / 71 / 2 | Agrupador | ACC-002, WEB-005, WEB-006 | — |
| 92 | Assignar tutors i Proposta tutorització | `/tutors/proposta-tutoritzacio/` | 2 / 4 / 2 | Fulla | CUR-014, TUT-003 | — |
| 99 | Baixes 2a setmana | `/facturacio/baixes/` | 2 / 8 / 2 | Fulla | FAC-024 | — |
| 12 | Consulta - Edita - Anul·la factura | `/alumnes/factura/` | 2 / 2 / 3 | Fulla | FAC-004, FAC-005, FAC-006, FAC-007, FAC-008, FAC-029, FAC-030, FAC-032 | — |
| 14 | Consulta cursos d’un mes | `/cursos/consultar-cursos-mes/` | 2 / 3 / 3 | Fulla | CUR-007 | — |
| 23 | Confirmació tutorització | `/tutors/confirmacio-tutoritzacio/` | 2 / 4 / 3 | Fulla | TUT-004 | — |
| 30 | Inici Cursos | `/cursos/inici-cursos/` | 2 / 9 / 3 | Agrupador | ACC-002, CUR-015, CUR-016, CUR-017, COM-001, COM-004, COM-005, COM-006 | — |
| 44 | Previsió | `/estadistiques/previsio/` | 2 / 6 / 3 | Fulla | EST-003 | — |
| 81 | Cursos en creació | `/web/cursos-creacio/` | 2 / 71 / 3 | Agrupador | ACC-002, WEB-001, WEB-002 | — |
| 95 | Nombre d'alumnes | `/dades/nombre-alumnes/` | 2 / 7 / 3 | Fulla | DAT-001 | — |
| 100 | Recordatori Pagament Final | `/facturacio/recordatori-pagament/` | 2 / 8 / 3 | Fulla | FAC-026 | Ruta alternativa a 57; no assumir equivalència. |
| 15 | Consulta edicions d’un curs | `/cursos/consultar-edicions-curs/` | 2 / 3 / 4 | Fulla | CUR-006 | — |
| 22 | Dona d'alta | `/tutors/alta/` | 2 / 4 / 4 | Fulla | TUT-002 | — |
| 31 | Seguiment cursos | `/cursos/seguiment-cursos/` | 2 / 9 / 4 | Fulla | CUR-031 | — |
| 47 | Pagaments pendents | `/facturacio/pagaments-pendents/` | 2 / 8 / 4 | Fulla | FAC-056 | — |
| 69 | Genera factura abans de pagar | `/alumnes/genera-factura-abans-pagar/` | 2 / 2 / 4 | Fulla | FAC-009, FAC-037 | — |
| 72 | Trobades en línia | `/web/trobades-linia/` | 2 / 71 / 4 | Agrupador | WEB-007, WEB-008, WEB-009 | — |
| 111 | Reclamació Final i Baixa | `/facturacio/reclamacio-final/` | 2 / 8 / 4 | Fulla | FAC-027 | — |
| 128 | Històric | `/dades/historic/` | 2 / 7 / 4 | Agrupador | ACC-002, DAT-002 | — |
| 19 | Consulta curs en el Campus | `/cursos/consulta-curs-campus/` | 2 / 3 / 5 | Fulla | CUR-008 | — |
| 32 | Fi cursos | `/cursos/fi-cursos/` | 2 / 9 / 5 | Agrupador | ACC-002, CUR-018, CUR-019, CUR-020, CUR-021, CUR-022, CUR-023 | — |
| 48 | Pagaments efectuats | `/facturacio/pagaments-efectuats/` | 2 / 8 / 5 | Fulla | FAC-057 | — |
| 70 | Genera/Edita entitats | `/alumnes/genera-entitat/` | 2 / 2 / 5 | Fulla | AL-018 | — |
| 112 | Control morosos | `/facturacio/morosos/` | 2 / 8 / 5 | Fulla | FAC-028 | — |
| 13 | Validar descomptes | `/alumnes/validar-descomptes/` | 2 / 2 / 6 | Fulla | AL-013, AL-014, AL-015, AL-016 | — |
| 16 | Cursos oberts | `/cursos/cursos-oberts/` | 2 / 3 / 6 | Fulla | CUR-009 | — |
| 33 | Últimes tasques | `/cursos/ultimes-tasques/` | 2 / 9 / 6 | Agrupador | ACC-002, CUR-024, CUR-025, CUR-026, CUR-027 | — |
| 49 | Descarregar factures | `/facturacio/descarregar-factures/` | 2 / 8 / 6 | Fulla | FAC-005, FAC-058 | — |
| 18 | Afegeix edicions | `/cursos/afegir-edicions/` | 2 / 9 / 7 | Fulla | CUR-004, CUR-005, CUR-029 | — |
| 37 | Donar d'alta / Modificar | `/cursos/donar-alta-modificar/` | 2 / 3 / 7 | Fulla | CUR-001, CUR-005 | Contrast d'equivalència amb 17. |
| 93 | Comprovar IDPAGS | `/facturacio/comprovar-idpags/` | 2 / 8 / 7 | Fulla | FAC-023 | — |
| 77 | Cursos nous | `/cursos/cursos-nous/` | 2 / 9 / 8 | Fulla | CUR-003 | — |
| 125 | Gestionar accessos | `/developer/gestionar-accessos/` | 2 / 108 / 20 | Fulla | ACC-006, ACC-007, ACC-008 | Accés restringit a SUPERADMIN/propietari; flag i ACL |
| 126 | Gestió de pagaments | `/facturacio/gestio-pagaments/` | 2 / 8 / 20 | Agrupador | ACC-002, FAC-021 | Agrupador Gestió de pagaments; no és prova d'una pantalla pròpia. |
| 130 | Registre d'accessos | `/developer/registre-accessos/` | 2 / 108 / 30 | Fulla | ACC-011 | PR #2166 regula aquesta pantalla; no implementar aquí; Consta al catàleg; #2166 segueix en branca, no acredita activació. |
| 34 | Generar fitxer pujada alumnes | `/cursos/inici-cursos/generar-fitxer-pujada-alumnes...` | 3 / 30 / 1 | Fulla | CUR-015 | URL truncada per phpMyAdmin: verificar SELECT literal |
| 39 | Canviar data i hora dels fòrums | `/campus/informatiques/canviar-dates-forums/` | 3 / 38 / 1 | Fulla | CAM-001 | — |
| 40 | Canviar dates calendari alumne | `/campus/informatiques/canviar-dates-calendari/` | 3 / 38 / 1 | Fulla | CAM-002 | — |
| 41 | Generar agenda tutor | `/campus/informatiques/generar-agenda/` | 3 / 38 / 1 | Fulla | CAM-003 | — |
| 57 | Recordatori pagament final | `/cursos/fi-cursos/recordatori-pagament-final/` | 3 / 32 / 1 | Fulla | FAC-026, CUR-037 | Ruta alternativa a 100; no assumir equivalència. |
| 74 | Resum dades | `/web/trobades-linia/resum-dades/` | 3 / 72 / 1 | Fulla | WEB-009 | — |
| 78 | Bloquejar cursos | `/cursos/ultimes-tasques/bloquejar-cursos/` | 3 / 33 / 1 | Fulla | CUR-024 | — |
| 84 | Crea un curs | `/web/cursos-creacio/crea-un-curs/` | 3 / 81 / 1 | Fulla | WEB-001 | — |
| 86 | Consulta informació | `/web/cursos-disponibles/informacio/` | 3 / 82 / 1 | Fulla | WEB-003 | — |
| 89 | Consulta informació | `/web/sliders/informacio/` | 3 / 83 / 1 | Fulla | WEB-005 | — |
| 127 | Anul·lar enllaç de pagament | `/facturacio-sif-bloquejar-enllac.php` | 3 / 126 / 1 | Fulla | FAC-021 | Alias amb gateway fix i ACL pròpia |
| 129 | Validació de descomptes | `/dades/historic/validacio-descomptes/` | 3 / 128 / 1 | Fulla | DAT-002 | — |
| 35 | Comprovar correus diferents | `/cursos/inici-cursos/comprovar-correus-diferents/` | 3 / 30 / 2 | Fulla | CUR-016 | — |
| 73 | Avís pre trobada | `/web/trobades-linia/avis-pre-trobada/` | 3 / 72 / 2 | Fulla | WEB-008 | — |
| 79 | Curs superat | `/cursos/ultimes-tasques/curs-superat/` | 3 / 33 / 2 | Fulla | CUR-025 | — |
| 80 | Pujar aules obertes | `/cursos/fi-cursos/pujar-aules-obertes/` | 3 / 32 / 2 | Fulla | CUR-022 | — |
| 85 | Consulta imatges | `/web/cursos-creacio/imatges/` | 3 / 81 / 2 | Fulla | WEB-002, WEB-010 | — |
| 87 | Consulta imatges | `/web/cursos-disponibles/imatges/` | 3 / 82 / 2 | Fulla | WEB-004, WEB-012 | — |
| 88 | Consulta imatges | `/web/sliders/imatges/` | 3 / 83 / 2 | Fulla | WEB-006, WEB-011 | — |
| 90 | Estat dels cursos | `/cursos/previ-inici-cursos/estat-cursos/` | 3 / 25 / 2 | Fulla | CUR-010 | — |
| 119 | Comunicat Aules Obertes | `/comunicats/aules-obertes/` | 3 / 32 / 2 | Fulla | COM-002 | Altra ruta 58 amb ACL diferent. |
| 26 | Revisió de cursos | `/cursos/previ-inici-cursos/revisio-cursos/` | 3 / 25 / 3 | Fulla | CUR-032 | — |
| 58 | Comunicat aules obertes | `/cursos/fi-cursos/comunicat-aules-obertes/` | 3 / 32 / 3 | Fulla | COM-002 | Altra ruta 119 amb ACL diferent. |
| 117 | Comunicat Presentació Secretaria | `/comunicats/obertura-aules/` | 3 / 30 / 3 | Fulla | COM-005 | — |
| 59 | Canviar fòrums de p/r a debat simple | `/cursos/fi-cursos/canviar-forums-debat-simple/` | 3 / 32 / 4 | Fulla | CUR-018 | — |
| 67 | Fer Informes FISS | `/cursos/ultimes-tasques/fer-informes-fiss/` | 3 / 33 / 4 | Fulla | CUR-027 | — |
| 116 | Comunicat A punt de començar | `/comunicats/a-punt-comencar/` | 3 / 30 / 4 | Fulla | COM-001 | — |
| 52 | Missatge Foto Perfil | `/cursos/inici-cursos/foto-perfil/` | 3 / 30 / 5 | Fulla | CUR-017 | — |
| 60 | Curs superat i no superat | `/cursos/fi-cursos/curs-superat-no-superat/` | 3 / 32 / 5 | Fulla | CUR-019 | — |
| 68 | Fer Informes Educacio | `/cursos/ultimes-tasques/fer-informes-educacio/` | 3 / 33 / 5 | Fulla | CUR-026 | — |
| 96 | Avisar inici cursos pendents (tots) | `/cursos/previ-inici-cursos/avisar-inici-cursos-pen...` | 3 / 25 / 5 | Fulla | CUR-013 | URL truncada per phpMyAdmin: verificar SELECT literal |
| 118 | Comunicat Certificat | `/comunicats/certificat/` | 3 / 32 / 5 | Fulla | COM-003 | — |
| 124 | Curs superat i no superat / curs - aula | `/cursos/fi-cursos/curs-superat-no-superat-curs-aul...` | 3 / 32 / 5 | Fulla | CUR-020 | URL truncada per phpMyAdmin: verificar SELECT literal |
| 28 | Avisar inici cursos pendents (no han pagat) | `/cursos/previ-inici-cursos/avisar-inici-cursos-pen...` | 3 / 25 / 6 | Fulla | CUR-012 | URL truncada per phpMyAdmin: verificar SELECT literal |
| 29 | Anul·lar curs i avisar | `/cursos/previ-inici-cursos/anular-curs/` | 3 / 25 / 6 | Fulla | CUR-033 | — |
| 61 | Pujar GTAF | `/cursos/fi-cursos/pujar-gtaf/` | 3 / 32 / 6 | Fulla | CUR-023 | — |
| 66 | Ocultar cursos | `/cursos/ultimes-tasques/ocultar-cursos/` | 3 / 33 / 6 | Fulla | CUR-034 | — |
| 94 | Duplicats | `/cursos/previ-inici-cursos/duplicats/` | 3 / 25 / 6 | Fulla | CUR-011 | — |
| 115 | Comunicat Servei d'Atenció | `/comunicats/servei-atencio/` | 3 / 30 / 6 | Fulla | COM-006 | — |
| 122 | Comunicat IA | `/comunicats/ia/` | 3 / 30 / 6 | Fulla | COM-004 | — |
| 54 | Comunicat botó m’agrada | `/cursos/inici-cursos/comunicat-boto-magrada/` | 3 / 30 / 7 | Fulla | COM-008 | — |
| 62 | Demanar Titulació | `/cursos/fi-cursos/demanar-titulacio/` | 3 / 32 / 7 | Fulla | CUR-035 | — |
| 63 | Fer i enviar certificats digitals massius | `/cursos/fi-cursos/certificats-digitals-massius/` | 3 / 32 / 8 | Fulla | CUR-036 | — |
| 64 | Correu i Comunicat certificat | `/cursos/fi-cursos/correu-comunicat-certificat/` | 3 / 32 / 9 | Fulla | CUR-021, COM-003 | — |
| 65 | Comunicat tancament de cursos | `/cursos/fi-cursos/comunicat-tancament-cursos/` | 3 / 32 / 10 | Fulla | COM-007 | Altra ruta 120 amb ACL diferent. |
| 120 | Comunicat Tancament de cursos | `/comunicats/tancament-curs/` | 3 / 32 / 10 | Fulla | COM-007 | Altra ruta 65 amb ACL diferent. |

## Conciliació funcionalitats

Els 44 registres, amb DESC_FUNCIO = NULL a la còpia, es conserven al CSV; s'agrupen aquí pels 25 ID_FUNCIO, però **no s'eliminen registres**. El camp `ROLS` de funcionalitats no es va aportar. Les targetes amb el mateix ID_FUNCIO poden tenir destinataris diferents. El shell canònic ([IntranetDevHome.php](../../intranet/app/IntranetDevHome.php)) consulta APARTAT i ROLS i renderitza targetes genèriques, vincula els apartats visibles i no atorga permisos per funcionalitats.ROLS. Això no acredita equivalència amb el dispatcher dinàmic original ([Intranet.php](../../original/intranet/Intranet.php), mostrarFuncionalitat; [JS original](../../original/intranet/js/inici.js), [AJAX original](../../original/intranet/ajax/inici/mostrarFuncionalitat.php)). Cal recuperar els continguts, comptadors/indicadors, accions i permisos que corresponguin, no només l'enllaç.

| ID_FUNCIO | Nom | IDs dels registres (APARTAT) | ID_APARTAT_FUNCIO | IDs d'inventari | Nota |
| --- | --- | --- | --- | --- | --- |
| 1 | Inici de cursos | 17 (home 97), 36 (home 102) | 0 | ACC-012 | El mètode original només retorna el text del marcador; destí 0. |
| 2 | Bolquejar cursos | 18 (home 97), 37 (home 102) | 78 | CUR-024 | Revisar el contingut dinàmic original, el destí i els rols. |
| 3 | Curs superat | 19 (home 97), 38 (home 102) | 79 | CUR-025 | Revisar el contingut dinàmic original, el destí i els rols. |
| 4 | XXXXX | 20 (home 97), 39 (home 102) | 0 | ACC-013 | XXXXX, destí 0; el dispatcher original no té cas 4. |
| 5 | Pujar GTAF | 21 (home 97), 40 (home 102) | 61 | CUR-023 | Revisar el contingut dinàmic original, el destí i els rols. |
| 6 | Pujar aules obertes | 22 (home 97), 41 (home 102) | 80 | CUR-022 | Revisar el contingut dinàmic original, el destí i els rols. |
| 7 | Informes Ensenyament | 23 (home 97), 42 (home 102) | 68 | CUR-026 | Revisar el contingut dinàmic original, el destí i els rols. |
| 8 | Informes FISS | 24 (home 97), 43 (home 102) | 67 | CUR-027 | Revisar el contingut dinàmic original, el destí i els rols. |
| 9 | Pujada alumnes | 25 (home 97), 44 (home 102) | 34 | CUR-015 | Revisar el contingut dinàmic original, el destí i els rols. |
| 10 | Imatges no creades de cursos nous | 26 (home 97), 45 (home 102) | 85 | WEB-002, WEB-010 | Revisar el contingut dinàmic original, el destí i els rols. |
| 11 | Imatges no creades de sliders | 27 (home 97), 46 (home 102) | 88 | WEB-006, WEB-011 | Revisar el contingut dinàmic original, el destí i els rols. |
| 12 | Imatges no creades de cursos disponibles | 28 (home 97), 47 (home 102) | 87 | WEB-004, WEB-012 | No hi ha cas 12 al dispatcher original; identificar ús real. |
| 13 | IDPAG duplicats | 29 (home 97), 48 (home 102) | 93 | FAC-023 | Revisar el contingut dinàmic original, el destí i els rols. |
| 14 | Duplicats | 30 (home 97), 49 (home 102) | 94 | CUR-011 | Revisar el contingut dinàmic original, el destí i els rols. |
| 15 | Validar descomptes! | 31 (home 97), 50 (home 102) | 13 | AL-013 | Revisar el contingut dinàmic original, el destí i els rols. |
| 16 | Canviar fòrums de p/r a debat simple | 32 (home 97), 51 (home 102) | 59 | CUR-018 | Revisar el contingut dinàmic original, el destí i els rols. |
| 17 | 1a Reclamació Pagament | 33 (home 97), 52 (home 97) | 98 | ACC-014, FAC-025 | Repetició dins home 97: contrastar ROLS, no deduplicar. |
| 18 | Baixes segona setmana | 34 (home 97), 53 (home 97) | 99 | ACC-014, FAC-024 | Repetició dins home 97: contrastar ROLS, no deduplicar. |
| 19 | Recordatori pagament final | 35 (home 97), 54 (home 97) | 100 | ACC-014, FAC-026 | Repetició dins home 97: contrastar ROLS, no deduplicar. |
| 20 | Reclamació i baixes morosos | 55 (home 97) | 111 | FAC-027 | Revisar el contingut dinàmic original, el destí i els rols. |
| 21 | Control morosos | 56 (home 97) | 112 | FAC-028 | Cas 21 explícitament buit al dispatcher original; no assumir que el widget mostra resultats. |
| 23 | Calendari Developer (Meriem) | 58 (home 97) | 107 | CAL-002 | Revisar el contingut dinàmic original, el destí i els rols. |
| 24 | Calendari MRKT (Meriem) | 59 (home 97) | 105 | CAL-003 | Revisar el contingut dinàmic original, el destí i els rols. |
| 25 | Calendari XXSS (Meriem) | 60 (home 97) | 106 | CAL-005 | Revisar el contingut dinàmic original, el destí i els rols. |
| 26 | Calendari Mailing (Meriem) | 61 (home 97) | 110 | CAL-004 | Revisar el contingut dinàmic original, el destí i els rols. |

## Incidències de catàleg (sense canvis de dades)

- **Pare APARTAT 102 no present a la còpia:** 16 registres de funcionalitats. No confondre amb els pares jeràrquics d'apartats, que sí consten. Verificar si és un tauler legacy, una altra vista o una còpia parcial; no recrear ni esborrar automàticament.
- **Destí ID_APARTAT_FUNCIO=0:** 4 registres (17, 20, 36, 39). ID_FUNCIO 1/4: revisar marcadors i contingut real; el 0 no és una ruta vàlida ni una autorització.
- **Possibles duplicats dins del mateix APARTAT 97:** 3 parelles (33, 52, 34, 53, 35, 54). ID_FUNCIO 17/18/19. No se sap si ROLS són diferents.
- **ACL amb delimitador doble:** apartats 109, 71, 110. Preservar el literal i el comportament fail-closed; no interpretar l'element buit com a rol ni ampliar permisos.
- **Camps ACL no visibles/buits:** apartats 128, 126, 130, 127, 129. No inferir NULL, buit o grant; confirmar SELECT literal. No inferir semàntica del rol 0/78 sense catàleg i guard real.
- **URL truncades a la còpia:** apartats 34, 96, 124, 28; també icona ID 93 truncada. No completar per conjectura.
- **Rutes alternatives:** 17/37 (alta curs), 57/100 (recordatori), 58/119 (comunicat aules obertes) i 65/120 (comunicat tancament). Conservar referència i ACL individual; confirmar si són àlies, versions obsoletes o accions diferenciades. No eliminar la funcionalitat sense decisió.
- **Registre d'accessos (130):** la fila del catàleg no prova disponibilitat. Reconciliar #2166; no desplegar ni canviar el guard.
- **Gestió de pagaments (126)** és agrupador amb fulla 127 (Anul·lar enllaç de pagament); no confondre amb el nou apartat de devolucions o amb el motor complet.
- **Dispatcher original:** cas 1 retorna marcador, 4 i 12 no tenen branca, 21 retorna buit; cas 22 (Calendari Meriem) existeix al codi, però no hi ha registre ID_FUNCIO=22 a la còpia. CAL-001 recull calendari general; no afegir fila de BD per deducció.

## Pendent abans de certificar completitud i paritat

1. Confirmar entorn de la còpia, obtenir SELECT read-only complet de tots els camps (URL no truncada, ROLS de funcionalitats, catàleg rols i relacions), i comparar PROD original, DEV i PRE. No exportar usuaris ni credencials.
2. Contrast semàntic de les 295 rutes AJAX i consumidors JS del [cens anterior](auditoria-cobertura-intranet-2026-12-13.md), plantilles, mètodes, dependències i ús real de rutes de BD sense codi corresponent.
3. Provar cada fulla i cada targeta d'Inici per rol (visualitzar, editar, enviar; també denegacions), HTTP real, Moodle, SMTP i BD; validar l'evidència per entorn. No considerar el catàleg una font d'autorització de noves accions.
4. Si hi ha marcadors obsolets, duplicats reals o rutes no implementades, acordar explícitament què cal recuperar, completar o retirar. Conservar IDs i historial.

**Resultat:** tot el catàleg compartit està referenciat (115/115 apartats, 44/44 registres); encara no és possible certificar que totes les funcionalitats estiguin implementades ni que aquest export sigui complet per a tots els entorns. PR documental, sense BD, ACL, codi, flags ni desplegament.
