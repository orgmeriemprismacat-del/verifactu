> **Criteri transversal vigent:** [DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03](../../00-control/01-governanca/DEC-INTRA-CONSULTES-PAGAMENTS-WEB-FIRST-2026-11-20-03.md). Prioritzar `A_PAGAR`/`PAGAMENT` del WEB sempre que la funcionalitat només necessiti una lectura ordinària fiable; consultar el SIF només quan les dades no siguin suficients o el cas requereixi l'autoritat fiscal. No implica habilitar altres pantalles ni enviar correus.

# INTRA DEV · Recuperació dels avisos de cursos pendents — WEB-first (20/11/2026)

**Decisió vigent:** [DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02](../../00-control/01-governanca/DEC-INTRA-AVISOS-WEB-FIRST-2026-11-20-02.md). La proposta inicial de lectura obligatòria SIF ha quedat parcialment superada.

## Abast actual de la PR #1957 (candidata)

La primera pantalla ofereix una **consulta comercial de l'estat de pagament d'una matrícula WEB**, a la mateixa ruta històrica de Secretaria `/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php` i dins del shell DEV.

- Llegeix **`inscripcions.A_PAGAR`, `PAGAMENT`**, `IDPAG`, `TIPUS_INSC` i `INSC CURS` a `web_dev` mitjançant `ConnexioWeb` (SELECT-only).
- Accepta només matrícula ordinària, amb ID exacte i no compartint IDPAG; calcula imports en cèntims, no amb floats.
- Resultats: `UNPAID`, `PARTIAL`, `PAID`, `NO_PAYMENT_REQUIRED` i `REVIEW` per dades incoherents o casos especials.
- Si hi ha pendent comercial, mostra l'import orientatiu. Només s'ofereix l'accés a la pàgina d'enllaç de Secretaria si consta IDPAG vàlid/no compartit.
- **Sense factura SIF obligatòria:** un pagament inicial pendent pot no tenir factura. El WEB pot estar desactualitzat si la projecció de cobrament falla; les reclamacions formals, canvis, baixes, devolucions, rectificatives i incoherències han d'anar al SIF.
- **Encara no envia correus**, no recupera la llista original de cursos ni afegeix el text de maneres de pagar a missatges reals. Els fitxers originals dels enviaments GET continuen inactius i no es restauren.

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
3. `php intranet/tests/intra-pending-notice-static-contract-no-db.php` per assegurar el lector WEB i absència de dependències SIF/SMTP/GET mutadors.
4. Validar el `web_dev` físic: `inscripcions` amb columnes indicades; credencial de lectura, tipus reals i una fila per ID.
5. HTTP DEV: sessió vàlida/expirada, rols, CSRF absent/correcte, origen aliè, GET/POST, ID absent/no vàlid, matrícula normal i especial; cap URL de PRODUCCIÓ hardcoded.
6. Verificar una matrícula de pagament complet, parcial, pendent, gratuïta, un IDPAG compartit, una baixa i un cas amb pagament SIF confirmat però WEB encara no projectat.
7. Verificar que no hi ha cap enviament SMTP, INSERT/UPDATE, emissió de factura, CHARGE, enllaç nou ni crides AEAT.
8. Comparar els recursos desplegats a Comvive i registrar resultats abans d'habilitar el flag.

## Fases pendents

| Grup | Estat | Proper pas |
|---|---|---|
| Avís de cursos pendents individual | Consulta WEB en branca, no enviament | Restaurar llista/cerca i enviar correus per POST amb outbox, destinatari i plantilla |
| Avís de cursos pendents (tots) / tutors | Sense migrar | Cua, destinatari i idempotència |
| Comunicats de Secretaria | Sense migrar | Reutilitzar plantilles i AJAX autenticats, sense SIF si no hi ha obligació econòmica |
| Inici de cursos (correus/campus/foto) | Sense migrar | Paritat WEB/Moodle |
| Final de cursos, certificats i tutorització | Sense migrar | Mantenir separats els requisits acadèmics i econòmics |
| Recordatoris, morositat i reclamacions formals | Sense migrar | Contrastar SIF i pagador abans de reclamar |
| Passar pagaments, Factures, Consulta info, Canvi de curs | Fora d'abast | Fluxos propis |

**Estat:** implementació parcial a PR #1957 DRAFT, sense activació, QA real a Comvive ni desplegament. Les dades WEB no substitueixen l'autoritat fiscal del SIF.
