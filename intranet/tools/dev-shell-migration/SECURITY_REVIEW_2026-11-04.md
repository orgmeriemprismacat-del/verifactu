# Auditoria estàtica de seguretat INTRANET-DEV — 04/11/2026

> **Arxiu de procedència de #1546 (04/11/2026), no auditoria vigent.** Les
> observacions i URL descriuen una branca anterior a la unificació #1554. Vegeu
> `RECONCILIACIO_PRS_SINGULARS_2026-11-05.md` per a l'estat revisat amb el
> host dedicat `intranet-dev.prisma.cat` i el DocumentRoot `public/`.
> No utilitzar aquesta versió històrica per autoritzar desplegament.

**Estat: NO-GO** per activar el nou DocumentRoot amb les rutes legacy. Aquesta nota és una auditoria de codi, **no** una certificació d'Apache, PHP/MySQL, HTTP, rols reals ni de l'FTP. No s'ha consultat ni modificat el manifest privat. No modificar `main`, no activar flags ni retirar tombstones.

## Abast revisat

- Branca `refactor/intranet-public-gateways-and-private-tree-20261104`.
- `intranet/public/.htaccess`, `public/index.php`, `app/IntranetDevAccess.php`, `app/inc/comprovarSessio.php`, `app/Usuari.php`, `app/IntranetDevHome.php`, `app/LegacyInvoiceReadAuthorization.php`, `app/IntranetRbacAuthorization.php`, `LegacyInvoiceReadContext.php`, `LegacyInvoiceMutationAuthorization.php`, `IntranetMutationCsrf.php`.
- Inspecció estàtica de les 53 pàgines PHP legacy amb gateway públic i dels 83 controladors PHP sota `intranet/ajax/`; comprovació puntual de l'autorització delegada a `CreditCreationAccess`, `RefundRegistrationAccess`, `InvoiceFiscalCaseAccess`, `Uc030RejectedHeadAccess`, `Uc130HttpBootstrap` i `EnrollmentCancellationEndpoint`. La presència d'una crida a un helper no equival a una prova funcional del seu comportament.

## Bloquejos i observacions

| ID | Prioritat | Resultat verificat en codi | Acció |
|---|---|---|---|
| SEC-01 | **P0** | `IntranetDevAccess::session()` fixa `session_name('PRISMA_INTRA_DEV_SESSION')`. `app/inc/comprovarSessio.php` pot executar `session_start()` sense `session_name()` si entra per un gateway legacy. Així no comparteix necessàriament la cookie DEV. | Unificar el bootstrap d'identitat de manera explícita per al host DEV, amb validació abans de qualsevol servei. No substituir el nom global de sessió d'altres entorns a cegues. |
| SEC-02 | **P0** | El login DEV desa `$_SESSION['usuari']`, `dev_seen_at` i `dev_csrf`; `LegacyInvoiceReadContext::open()` exigeix també `$_SESSION['intranet']` i un objecte `Intranet` vàlid. | Migrar les dependències dels readers a un context d'identitat canònic, o reconstituir l'objecte amb proves. No generar un objecte fictici només per evitar un 401. |
| SEC-03 | **P0** | Els gateways `public/ajax/**` fan `require` del controlador privat amb una ruta fixa, però **no** invoquen el pinning `IntranetDevAccess::scope()` ni una política central de sessió DEV. Alguns controladors tenen autorització pròpia; d'altres estan desactivats. | Inventariar i aprovar un gate comú d'entrada abans de publicar rutes. Preservar els 410/503 actuals i la política per controlador. |
| SEC-04 | **P1** | `public/.htaccess` protegeix extensions i directoris sensibles, però no conté reescriptura positiva per a rutes antigues com `/perfil/mostra-perfil/` o `/alumnes/pagaments/`. `IntranetDevHome::link()` només dona navegació per home, perfil i calendaris seleccionats. | Establir matriu explícita URL antiga → nova/404/410, amb test d'Apache. No redirigir mutacions fiscals retirades a una altra mutació. |
| SEC-05 | **P1** | `LegacyInvoiceMutationAuthorization::assertSameOrigin()` fa servir per defecte `https://intranet.prisma.cat`; en DEV només acceptarà peticions d'aquest host si la variable privada `INTRANET_ALLOWED_ORIGINS` no inclou l'origen DEV. També exigeix `X-Requested-With` i Origin/Referer. | Configurar allowlist exacta per entorn i provar Origin/Referer/Fetch Metadata. No ampliar a `*` ni desactivar el control. |
| SEC-06 | **P1** | `ajax/sif/sifIncidents.php` i `ajax/sif/sifPanelLaunch.php` fan `unserialize($_SESSION['usuari'])` sense `allowed_classes`/límit de profunditat, a diferència d'altres readers. | Restringir deserialització a `Usuari`/`Text` i validar el tipus, o eliminar la serialització legacy. |
| SEC-07 | **P2** | `IntranetDevAccess::login()` limita 5 intents/15 minuts per sessió, però el comptador és dins `$_SESSION` i es pot reiniciar sense aquella cookie. | Afegir limitador server-side per identitat/origen, sense registrar passwords ni claus. |
| SEC-08 | **P0 operatiu** | `IntranetDevAccess::scope()` exigeix manifest privat V2 i pins SHA-256 de 48 fitxers; la redistribució física ha canviat paths i bytes. | Fer reconciliació amb els fitxers FTP reals i aprovació manual del manifest privat. No regenerar-lo ni acceptar hashes automàticament. |

## Controls positius observats

- `public/index.php` només delega al shell privat DEV i exigeix PHP 8.4.
- L'entrada DEV comprova host, HTTPS, `DocumentRoot=public/`, identificador del servidor MySQL DEV, compte concret i hashes de paquet.
- La cookie pròpia DEV és `Secure`, `HttpOnly`, `SameSite=Strict`, amb `session.use_strict_mode=1`; es fa `session_regenerate_id(true)` després de login. La caducitat d'inactivitat és de 1800 segons al shell.
- Els formularis POST del shell tenen token CSRF de sessió i verificació `hash_equals`.
- `IntranetMutationCsrf` disposa de tokens de 64 caràcters, TTL de 7200 s, àmbit per acció i POST obligatori quan és invocat.
- La consulta d'apartats fa comprovació de permís al servidor per rutes migrades; la visibilitat del menú no substitueix l'autorització. El RBAC normalitzat està restringit al laboratori TEST, no habilitat al login DEV.
- Exemples de tancament explícit: `ajax/alumnes/guardarDadesPagament_ConsultaInformacio.php` (410), `ajax/alumnes/efectuarPagament.php` (503), `ajax/sif/sifAeat.php` (503), `alumnes-pagaments.php` (503).
- `public/.htaccess` denega rutes cap a `app`, `private`, `config`, `tools`, etc. Cal verificar Apache i DocumentRoot real: una regla dins `public/` no protegeix la carpeta pare mal configurada.

## Matriu mínima d'acceptació HTTP pendent

1. GET `/` sense sessió: formulari o error controlat sense filtració; mai contingut privat.
2. POST login correcte/incorrecte: 401/303 segons contracte; regeneració ID, cookie segura, anti-bruteforce, revalidació credencial i revocació de rol.
3. Sessió caducada, revocada i logout POST: cap accés posterior a perfil, avatars ni AJAX.
4. GET `/foto-perfil.php?file=77922662.jpg`: 401 sense sessió, contingut limitat i validat amb sessió i manifest autoritzats.
5. POST sense CSRF, CSRF fals/caducat i Origin aliè: 403 a cadascuna de les mutacions actives; idempotència/replay separadament.
6. Usuari sense el rol d'apartat: 403 encara que conegui URL/ID; menú i permisos de backend coherents.
7. GET `/app/Usuari.php`, `/private/config/intra-dev-access.json`, `/.env`: 404 independentment de la sessió.
8. POST/GET a `/ajax/alumnes/efectuarPagament.php` i `/ajax/sif/sifAeat.php`: continuen incondicionalment 503 fins a acceptació; les mutacions retirades continuen 410.
9. `/perfil/mostra-perfil/`, `/alumnes/pagaments/`, AJAX/plantilles/CSS/JS antics: 200 només per rutes migrades autoritzades; 404/410/503 explícits per les no disponibles.
10. Verificar `DocumentRoot` en Apache, `.htaccess`, logs, PHP 8.4, MySQL DEV, manifest V2 i navegació amb sessió real, sense canviar dades fiscals.

## Estat de verificació

S'ha fet inspecció **estàtica** del repositori amb GitHub. **No** s'han executat proves HTTP amb sessió real, ni tests PHP de tot l'arbre, ni MySQL, ni accés FTP. L'host `intranet-dev.prisma.cat` no ha estat accessible des de l'eina de consulta externa. Aquesta nota no autoritza cap desplegament ni cap merge a `main`.
