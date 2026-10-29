# DEC-UC116-CONSULTA-HISTORIC-DESCOMPTES-2026-10-17

**Estat:** ACORDADA FUNCIONALMENT per instrucció expressa de la responsable el 17/10/2026.  
**Abast:** UC-116; Intranet Consulta alumne i validació de descomptes; visibilitat d'històrics.  
**Separació d'estat:** política documentada en aquesta branca; la seva integració a `main` i les proves d'entorn són posteriors.

## Decisió explícita

1. **Consulta alumne:** Gestió i Facturació han de poder consultar quin descompte s'ha aplicat a una matrícula mitjançant la Intranet. Secretaria conserva la capacitat funcional de revisió manual segons DEC116-01/02, però la consulta del descompte **no implica** accés als bytes documentals ni dret de decidir, rectificar o cobrar.
2. **Matrícules històriques:** els registres antics de descomptes documentals apareixen tant a **Consulta alumne** com a **Validació de descomptes**, encara que no hi hagi `UC116_DOC` al SIF. No s'eliminen, oculten, donen per invalidats ni es transformen automàticament en casos nous. S'ha de mostrar el valor històric `inscripcions.TIPUS_DESC`/`VALID_DESC` i, si existeix, el preu registrat; distingir font WEB històrica de decisió/custòdia SIF acreditada.
3. **No alterar el cobrament:** la visualització d'un descompte històric **no equival** a autoritzar una intenció Redsys o un pagament. Les barreres de #996 segueixen denegant casos documentals sense procedència SIF validada quan cal; qualsevol conciliació històrica amb efectes econòmics té circuit separat.
4. **Minimització d'accés:** els rols de consulta de la instal·lació actual es mapejaran explícitament a Gestió/Facturació/Secretaria, segons els tokens reals de `usuaris.ROLS`. El control del servidor revalida credencial i rol; no lliura DNI, nom, fitxers, URL d'evidència ni identificadors SIF.

## Fonts de comportament històric contrastades

- `codi-drive/intranet-actual/Intranet.php` (blob `1c264f683a9030c3e9954e0dd69dd6b42aeeef17`): els casos `TIPUS_DESC=5` discapacitat superior al 33%, `6` família nombrosa, `7` família monoparental i `8` víctima de violència de gènere estan identificats al productor de comunicacions comercials. La branca històrica mostra erròniament la icona de família monoparental en el cas 8; no reproduir aquest error de presentació. Es documenten les quatre categories del codi; el document jurídic exacte admès i la seva vigència continuen condicionats a la política de prova aplicable.
- `codi-drive/intranet-actual/Intranet.php` + `codi-drive/intranet-actual/Usuari.php`: `usuaris.ROLS` és una llista d'IDs separats amb `|`; la taula de l'Intranet `rols(ID,ROL)` és la font autoritativa dels noms de rol. Per visualitzar metadades UC116, comprovar a la BD que algun ID vigent correspon **exactament** a Gestió, Facturació o Secretaria (normalitzant accents i majúscules). No requerir cap nou mapa extern de nombres ni permetre un rol desconegut. Això és consulta de metadades, no autorització per accedir a bytes.
- `original/intranet/js/alumnes-mostrar-alumne.js` i `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js`: `mostrarModalConsultaInformacio(id)`, modal `#modalConsultaInformacio` i `#id-insc`; modal històric obtingut via `ajax/alumnes/mostraModalConsultaInformacio.php`. No promoure el controlador legacy en bloc: depèn del monòlit `Intranet.php`, no disponible complet com a canal executable al `main` actual.
- `codi-drive/intranet-actual/LegacyDiscountValidationLookup.php`: lectura de `inscripcions.TIPUS_DESC/VALID_DESC/IDPAG`; sense inferir el dret a partir d'un identificador només.
- `original/intranet/alumnes-validar-descomptes.php` i `codi-drive/intranet-actual/alumnes-validar-descomptes.php`: pantalla existent de validació; la versió canònica actual delimita la part USOC i no ha de concedir decisions sobre documents UC-116.

## Implementació no destructiva

Una font de consulta amb permís d'accés independent a metadades de descompte, `UC116DiscountSummaryReader`, recupera dades de la taula WEB d'inscripcions sense dependència de `UC116_DOC`. A `alumnes-mostrar-alumne.php`, `uc116-descompte-consulta.js` amplia el modal existent, sense tocar l'editor de matrícula; a `alumnes-validar-descomptes.php` i `alumnes-descomptes-historics.php` hi ha un llistat read-only paginat per les categories documentals 5–8. La consulta individual també mostra l'estat enregistrat de les tarifes 0/1/4, quan existeix, sense inferir si abans hi havia un document.

L'autorització de **lectura de metadades** resol els IDs de `usuaris.ROLS` contra `intranet.rols(ID,ROL)` amb el compte lector d'Intranet i la sessió de credencials revalidada. Només s'admeten els noms exactes `Secretaria`, `Gestió` i `Facturació` (normalitzant accents/majúscules); altres rols, consultes ambigües o connexió no disponible deneguen l'accés. **SUPERADA PER aquest contracte** la proposta inicial de crear `SIF_UC116_DISCOUNT_SUMMARY_ROLES`: no cal cap mapa de números manual ni un flag de rols de consulta. Això no substitueix `SIF_UC116_ROLES_BY_ACTION_JSON` per llegir bytes, decidir o purgar, que continua separat i restringit. Cap dada ni permís real ha estat modificat.

**No altera:** DEC116-03 (tres mesos), decisió manual de Secretaria, permisos per llegir documents, cobrament, migracions, registres històrics ni `original/`/`codi-drive/`. El criteri d'esborrat al final de mes, excepcions, prova documental exacta per TIPUS 5–8 i configuracions d'host continuen sense nova decisió.

## Proves i desplegament

Codi nou publicat en una branca separada. Proves PHP/JS, sessions, consulta amb dades reals, compatibilitat dels renderitzadors legacy i tests E2E **PENDENTS PER LA VALIDACIÓ CONJUNTA**, com ha indicat explícitament la responsable. Cap execució GitHub Actions, HTTP, MySQL, FTP, flags, migracions, grants o desplegament en aquest canvi.
