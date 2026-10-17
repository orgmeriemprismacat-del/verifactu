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

- `original/intranet/js/alumnes-mostrar-alumne.js` i `codi-drive/intranet-actual/js/alumnes-mostrar-alumne.js`: `mostrarModalConsultaInformacio(id)`, modal `#modalConsultaInformacio` i `#id-insc`; modal històric obtingut via `ajax/alumnes/mostraModalConsultaInformacio.php`. No promoure el controlador legacy en bloc: depèn del monòlit `Intranet.php`, no disponible complet com a canal executable al `main` actual.
- `codi-drive/intranet-actual/LegacyDiscountValidationLookup.php`: lectura de `inscripcions.TIPUS_DESC/VALID_DESC/IDPAG`; sense inferir el dret a partir d'un identificador només.
- `original/intranet/alumnes-validar-descomptes.php` i `codi-drive/intranet-actual/alumnes-validar-descomptes.php`: pantalla existent de validació; la versió canònica actual delimita la part USOC i no ha de concedir decisions sobre documents UC-116.

## Implementació no destructiva

Una font de consulta amb permís d'accés independent a metadades de descompte, `UC116DiscountSummaryReader`, recupera dades de la taula WEB d'inscripcions sense dependència de `UC116_DOC`. A `alumnes-mostrar-alumne.php`, `uc116-descompte-consulta.js` amplia el modal existent, sense tocar l'editor de matrícula; a `alumnes-validar-descomptes.php` i `alumnes-descomptes-historics.php` hi ha un llistat read-only paginat per les categories documentals 5–8. La consulta individual també mostra l'estat enregistrat de les tarifes 0/1/4, quan existeix, sense inferir si abans hi havia un document.

`SIF_UC116_DISCOUNT_SUMMARY_ROLES` defineix els tokens reals de rol habilitats per a la **lectura de metadades**, diferent de `SIF_UC116_ROLES_BY_ACTION_JSON` de documents sensibles. Si no està configurat, accés denegat: no inventar ID numèrics de Gestió/Facturació ni heretar el rol d'una pàgina veïna. No s'ha configurat ni activat cap rol en servidors.

**No altera:** DEC116-03 (tres mesos), decisió manual de Secretaria, permisos per llegir documents, cobrament, migracions, registres històrics ni `original/`/`codi-drive/`. El criteri d'esborrat al final de mes, excepcions, prova documental exacta per TIPUS 5–8 i configuracions d'host continuen sense nova decisió.

## Proves i desplegament

Codi nou publicat en una branca separada. Proves PHP/JS, sessions, consulta amb dades reals, compatibilitat dels renderitzadors legacy i tests E2E **PENDENTS PER LA VALIDACIÓ CONJUNTA**, com ha indicat explícitament la responsable. Cap execució GitHub Actions, HTTP, MySQL, FTP, flags, migracions, grants o desplegament en aquest canvi.
