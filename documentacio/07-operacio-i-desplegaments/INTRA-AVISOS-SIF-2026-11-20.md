> **Criteri transversal vigent:** [DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03](../../00-control/01-governanca/DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03.md). Prioritzar `A_PAGAR`/`PAGAMENT` del WEB sempre que la funcionalitat només necessiti una lectura ordinària fiable; consultar el SIF només quan les dades no siguin suficients o el cas requereixi l'autoritat fiscal. No implica habilitar altres pantalles ni enviar correus.

# INTRA DEV · Recuperació dels avisos de cursos pendents — WEB-first (20/11/2026)

**Decisió vigent:** [DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02](../../00-control/01-governanca/DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02.md). La proposta inicial de lectura obligatòria SIF ha quedat parcialment superada.

## Abast actual de la PR #1957 (candidata)

La pantalla recupera la **consulta individual i el llistat paginat d'alumnes per curs/any/mes**, amb selecció i previsualització dels annexos de pagament (mai enviament), a la mateixa ruta històrica de Secretaria `/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php` i dins del shell DEV.

- Llegeix **`inscripcions.A_PAGAR`, `PAGAMENT`**, `IDPAG`, `TIPUS_INSC` i `INSC CURS` a `web_dev` mitjançant `ConnexioWeb` (SELECT-only).
- Accepta només matrícula ordinària, amb ID exacte i no compartint IDPAG; calcula imports en cèntims, no amb floats.
- Resultats: `UNPAID`, `PARTIAL`, `PAID`, `NO_PAYMENT_REQUIRED` i `REVIEW` per dades incoherents o casos especials.
- Si hi ha pendent comercial, mostra l'import orientatiu. Només s'ofereix l'accés a la pàgina d'enllaç de Secretaria si consta IDPAG vàlid/no compartit.
- **Sense factura SIF obligatòria:** un pagament inicial pendent pot no tenir factura. El WEB pot estar desactualitzat si la projecció de cobrament falla; les reclamacions formals, canvis, baixes, devolucions, rectificatives i incoherències han d'anar al SIF.
- **Llistat incorporat:** `IntranetPendingNoticeCourseReader` consulta `CURS`, `ANY` i opcionalment `MES`, amb paginació per ID en blocs de 30 i detecció de pagadors compartits. Només presenta les dades necessàries a l'usuari autenticat i reutilitza la mateixa política WEB-first del detall.
- **Selecció i esborrany:** el client pot seleccionar fins a 30 inscripcions de la mateixa consulta amb correu vàlid i estat determinable. Previsualitza per alumne si cal el **bloc addicional de com pagar**. L'esborrany encara no és el missatge original complet ni substitueix la seva plantilla: l'enllaç individual encara no està incorporat. **No es fa cap enviament, ni s'afegeix text a correus reals.**
- **Composició condicionada del bloc original:** `IntranetRoutinePaymentInstructions::append()` reutilitza `templates/inscripcions/pagaments/missatgeTextManeresPagar.php`, conserva intacte el missatge principal si no hi ha pendent, i incorpora el bloc original només amb un enllaç individual **obtingut prèviament del circuit UC-106 i validat per a l'entorn**. Rebutja casos `REVIEW`, URL absents, hosts incorrectes i annexos duplicats. Aquest helper **no està connectat encara a cap enviament real**; la pantalla de previsualització no genera tokens ni URLs.
- Els controls originals d'observacions, enviaments individuals o massius i tutors continuen pendents. Els GET antics que enviaven correus no es restauren.

## Condicions tècniques

- `SIF_ENV=development`, vhost `intranet-dev.prisma.cat`, DocumentRoot `intranet/public/`, PHP 8.4.
- `INTRA_PENDING_NOTICE_PREVIEW_ENABLED=1` en configuració privada (OFF per defecte); **no exigeix** `SIF_STUDENT_ECONOMIC_READ_ENABLED`, `SIF_STUDENT_ECONOMIC_API_URL`, ni grant SIF FULL.
- `SIF_LEGACY_DB_DSN/USER/PASSWORD` correctes per `web_dev`, lector SELECT-only; `SIF_LEGACY_INTRANET_DB_*` per l'ACL del menú.
- Fila original exacta a `intra_dev.apartats` amb `ROLS_VISUALITZAR` concedit. No es crea ni canvia cap rol des d'aquesta PR.
- POST JSON amb CSRF, verificació de sessió/origen, control de mètode i gateway públic fix.
- La ruta de Secretaria UC-106 revalida de manera independent el seu permís i la generació del token.

## QA abans d'activació

1. `php -l` als PHP nous i editats.
2. `php intranet/tests/intra-pending-notice-economic-policy-no-db.php` per a imports zero, parcials, complets, nul, import negatiu, matrícula especial, IDPAG compartit i lectura aliena.
3. `php intranet/tests/intra-pending-notice-course-list-no-db.php` per filtrar curs/any/mes, cursor, valors injectats i límits.
4. `php intranet/tests/intra-routine-payment-instructions-no-db.php` per a plantilla original, imports, URL per entorn i escapament HTML.\n5. `php intranet/tests/intra-pending-notice-static-contract-no-db.php` per comprovar els dos lectors WEB, CSRF, paginació i absència d'enviaments GET/SMTP.
6. Validar el `web_dev` físic: `inscripcions` amb columnes indicades; credencial de lectura, tipus reals i una fila per ID.
7. HTTP DEV: sessió vàlida/expirada, rols, CSRF absent/correcte, origen aliè, GET/POST, ID absent/no vàlid, matrícula normal i especial; cap URL de PRODUCCIÓ hardcoded.
8. Verificar una matrícula de pagament complet, parcial, pendent, gratuïta, un IDPAG compartit, una baixa i un cas amb pagament SIF confirmat però WEB encara no projectat.
9. Verificar que no hi ha cap enviament SMTP, INSERT/UPDATE, emissió de factura, CHARGE, enllaç nou ni crides AEAT.
10. Comparar els recursos desplegats a Comvive i registrar resultats abans d'habilitar el flag.

## Fases pendents

| Grup | Estat | Proper pas |
|---|---|---|
| Avís de cursos pendents individual | Consulta WEB + llistat per edició + selecció/previsualització en branca, no enviament | Completar el text original, dades d'edició i enviar per POST amb outbox, destinatari i plantilla |
| Avís de cursos pendents (tots) / tutors | Sense migrar | Cua, destinatari i idempotència |
| Comunicats de Secretaria | Sense migrar | Reutilitzar plantilles i AJAX autenticats, sense SIF si no hi ha obligació econòmica |
| Inici de cursos (correus/campus/foto) | Sense migrar | Paritat WEB/Moodle |
| Final de cursos, certificats i tutorització | Sense migrar | Mantenir separats els requisits acadèmics i econòmics |
| Recordatoris, morositat i reclamacions formals | Sense migrar | Contrastar SIF i pagador abans de reclamar |
| Passar pagaments, Factures, Consulta info, Canvi de curs | Fora d'abast | Fluxos propis |

**Proves efectivament executades:** PHP 8.4.24 sobre els blobs exactes de `IntranetPendingNoticeCourseReader.php` (`70e43605aa9162c814f169083dbea13d522fe675`), `app/ajax/avisos-cursos-pendents-llistat.php` (`180f8c3fb9f48b87cfaf3db54e079a86bd295c3d`) i `tests/intra-pending-notice-course-list-no-db.php` (`0cb45a91dd8d82541befbc4ec68534340b28ffdc`): **17 comprovacions PASS**, lint PHP PASS, sense obrir cap BD. Els dos scripts JS de la pantalla s'han validat sintàcticament en V8, però **no** s'han executat en un navegador real. S'hi afegeixen **20/20 comprovacions PASS** de la plantilla original i el compositor condicionat `IntranetRoutinePaymentInstructions.php` (blob `ffbc62465fab43f1144686e5fd7d3afba42fd050`) i el test `intra-routine-payment-instructions-no-db.php` (blob `83f393ac1c3da4a2634ebe87a7996b00fbbd9505`); fitxer original de la plantilla verificat per SHA `34b14be5b11a7ebb4fcd62b61083dbf45b1d23aa`. S'ha eliminat una dependència accidental de `mbstring`. Les proves de la BD, sessió, ACL, DOM i correus reals són pendents.

**Estat:** implementació parcial a PR #1957 DRAFT, sense activació, QA real a Comvive ni desplegament. Les dades WEB no substitueixen l'autoritat fiscal del SIF.
