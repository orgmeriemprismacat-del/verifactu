# Consulta informació — revisió final de lectura i presentació (29/12/2026)

## Abast i referències
- Base de publicació `6e2eedd6a5eae70755aa59c211f8ca7caec14ce4`. AL-002 i AL-008, només Consulta informació; no Consulta alumne general, baixa, canvi de curs ni moviments econòmics.
- Contrast de la maqueta acordada `Info-alumne-dev-v3.html`, del lector i dels contractes originals: 4 pestanyes, 5 accessos al curs, context de matrícula seleccionada, edició auditada per àmbit, descompte de lectura dins Inscripció i Pagament amb fonts acreditades.
- Es conserva el shell compartit i la paleta específica aprovada pel modal (#145680 capçalera, #e3effa pestanya activa; DEC-INTRA-CONSULTA-ALUMNE-DEV-FINAL-2026-12-28-01), no es retoca la resta de la intranet.
- Sense canvis al codi original, flags, ACL, configuració, migracions, dades, IDPAG, titularitat ni devolucions. Cap desplegament.

## Candidat implementat
- Seguiment: aïlla fins i tot una fallada d'inicialització/tancament de GESTIÓ respecte de la resta del modal. Manté la consulta exacta de curs/grup/usuari i el control de conflicte d'identitat WEB. Files nul·les/buides no es confonen amb notes o avaria; format inesperat mostra no disponible.
- GENERAT: 0 «No generat», 1 «Generat (registre WEB)» (no constitueix prova de PDF emès), 2 «Pendent de revisar» (el codi original acredita bloqueig de canvi i baixa; el significat específic no és acreditat). Valors persistits i opcions d'edició intactes.
- DATES: projecció humana de curs, pagament i reclamació; zero/buit/null no es mostren com data real; dates impossibles no es normalitzen. El lector compartit només adopta la projecció de pagament quan informationModal=true i no hi ha callback de baixa.
- Pagament: distingeix «No disponible», «Pendent de conciliar» i «No acreditat»; una consulta parcial no és evidència d'absència de cobrament. Conserva els mètodes acreditats, imports originals, avisos i bloqueig d'escriptura quan manca evidència. Sense saldos inferits ni substitució del propietari.

## Prova i límits
- Node `node --test current/intranet/tests/consulta-informacio*.cjs`: 46/46 PASS contra el codi vigent i el candidat; `node --check` del JS compartit PASS. Inclou el contracte de paleta/abast, descompte, Moodle, editor, identitat, pagament parcial i curs/baixa.
- Afegides proves PHP sense BD de valors, seguiment i pagament parcial: **no executades** (PHP CLI no disponible en aquesta sessió).
- La darrera verificació DEV prèvia havia observat l'editor 503 (refs a139273aabe65d45, 1e200928e1daa268, dbdd190d97c52b0c), seguiment no disponible, mètodes/detall de pagament incomplets, històric PACK visible i accés CUR-002 pendent. En mostres Moodle hi havia accés al curs i inscrits, sense relació personal acreditada; també una edició futura sense curs localitzat. L'últim main incorpora correccions de GESTIÓ, journal i PAY ja existents, que no es dupliquen.
- Nova sessió DEV expirada; **no hi ha revalidació real després de les noves correccions**. No es declara paritat visual real ni finalització operativa. Cal verificar amb matrícula individual, PACK, GRUP i baixa, o canvi, executar els tests PHP físics, preflight del journal, accés CUR-002 i enllaços personals del campus quan el vincle existeixi, i contrastar els pagaments amb propietaris. La configuració/ACK de FAC044 i els bloquejos del writer no es resolen inventant dades, obrint permisos o saltant gates.
- Estat: codi candidat, QA de contracte PASS, PHP NV, DEV/PRE/PROD NV després del candidat. **NO GO operatiu** fins a verificar els bloquejos.
