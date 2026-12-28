# DEC-INTRA-CONSULTA-ALUMNE-PARITAT-ABAST-2026-12-28-01

**Data:** 28/12/2026. **Aprovació:** Meriem, petició explícita de revisar les diferències restants respecte de la maqueta i els pendents de codi i integrar-los a main en mode transitori, sense activar cap flag. Complement de [paritat completa](DEC-INTRA-CONSULTA-ALUMNE-PARITAT-COMPLETA-2026-12-28-01.md), #2610.

## Abast i motiu

Revisió de la maqueta pròpia Consulta-alumne-DEV-v3, Info-alumne-dev-v3, Baixa-de-curs-v4 i Consulta-alumne-Pagador-v2, i del codi posterior a #2610. Mantenim la paleta semàntica de les miniicones i els sis espais fixos, així com les variants corporatives aprovades posteriorment als circuits especialitzats.

- Una altra matrícula amb imports positius no és necessàriament un origen de diners independent. El llistat, Pagament i Gestió de diners comparteixen ara el mateix criteri de presentació: saldo acreditat positiu d'una matrícula diferent, amb IDPAG d'origen conegut i positiu, diferent del de destinació acreditat (inclòs zero explícit sense IDPAG). Desconegut no equival a zero. Si hi ha conflicte d'IDPAG entre lectures, no es presenta l'import com a disponible. L'abast explícit WEB es conserva quan el lector SIF aporta l'import acreditat sense IDPAG; no s'inventa titularitat ni es modifica l'elegibilitat del traspàs.
- Les quantitats i accessos accessibles del modal es deriven de l'instantani de lectura vigent, no d'una insígnia copiada del DOM. Es netegen en canviar alumne, invalidar/recarregar la lectura o perdre permisos; els resultats antics no poden reintroduir-los. Consultes no acreditades o del mateix IDPAG queden en un desplegable neutral; sense quantitat ni promesa de disponibilitat. Es manté l'acció i el focus quan canvia la ubicació.
- El CSS de les sis accions imposava display i podia contradir l'ocultació de Canvi/Baixa feta per JavaScript. Ara es desactiva de manera nativa l'acció durant l'edició/desament o sense ACL, mantenint la posició grisa i el bloqueig del handler. Es preserva qualsevol desactivació original del servidor; no es concedeixen permisos.
- Gestió de diners: eliminar dreceres duplicades de factures, agrupar l'explicació general de procedència WEB com a detall consultable i mantenir avisos materials; retirar només el peu genèric redundant de tancament quan el modal de diners/pagador ja té navegació pròpia. Capçalera permet el salt de línia i no deforma el tancament.
- Cache bust conjunt de CSS i JavaScript. Actualització del contracte de proves que exigia una versió d'actius obsoleta respecte de main.

## Alternatives descartades

Mostrar un saldo no acreditat com a zero o sumar sense IDPAG verificat, ocultar advertiments materials, restaurar una maqueta simulada, o forçar controls no autoritzats per alinear la fila. La maqueta guia la presentació, no substitueix verificacions ni propietaris econòmics.

## Evidència i límits

Codi: intranet/public/js/alumnes-mostrar-alumne.js, intranet/public/css/alumnes-mostrar-alumne.css, intranet/app/pages/alumnes-mostrar-alumne.php; tests Consulta alumne, Consulta informació i certificat. Node: 57 resultats PASS del runner (56 proves/suites efectivament executades; la prova de layout Chromium indica SKIP per manca de binari), inclosos 92 contractes interns de certificat; node --check i lint PHP WASM PASS. L'acceptació visual en navegador i HTTP/DB DEV real encara és NV. No s'han modificat flags, DDL, dades, ACL del servidor, serveis monetaris, activacions ni desplegaments. Promoure conjuntament els tres fitxers runtime des del main vigent; comprovar matrícules amb IDPAG compartit i independent, modal Pagament/Gestió de diners, Canvi/Baixa en edició i navegació de Pagador. Els circuits reals externs pendents de verificació DEV continuen pendents: no es declaren verificats pel merge.
