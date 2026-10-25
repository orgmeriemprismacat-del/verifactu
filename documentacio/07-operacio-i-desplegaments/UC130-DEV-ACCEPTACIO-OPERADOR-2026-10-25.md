# UC130 — Preparació d’acceptació DEV per l’operador

**Estat: preparat per revisió; no executat al hosting ni autoritzat per activar.** La llista d’espera UC115 continua ajornada. Aquest procediment no és un instal·lador, no modifica els criteris fiscals pendents i no autoritza merge, FTP, DDL, grants, flags, correus, banc o AEAT.

Les referències de codi a l’inici d’aquesta revisió són #1315 `8f7c49766acf0c1ea45522c6a5a39a377bcc7893` i el companion #1318 `db2767a536730a82b06190e569e83c56f39a90d8`. El companion depèn de les branques propietàries #976/#1099: els dos paquets de revisió no s’han de combinar amb una sobreescriptura de carpetes. Cal conservar els hashes i l’ordre de revisió de la integració final.

## Situació comprovada i límit d’accés

L’observació actual de l’entorn de treball informa de xarxa restringida aplicada, sense hosts específics de PrisMa autoritzats, ni capacitats, credencials, variables privades o identitats de hosting configurades. No s’ha fet cap petició al hosting per deduir-ne l’estat. La manca d’accés configurat no prova que el servei remot estigui caigut.

El preflight offline real, executat amb PHP8.4 i el manifest de 52 entrades, retorna **BLOCKED: 59 comprovacions PASS, 10 BLOCKED, cap FAIL**, `writes_performed=false`, `activation_authorized=false`. Els PASS són de fonts locals i extensions, no de fitxers instal·lats, permisos o dades reals.

## Informació que ha d’aportar l’operador pel canal privat

No enganxar secrets al xat, als arguments d’una comanda, als documents, a Git ni a un informe. Els valors es configuren al gestor privat de l’entorn o al servei de hosting. La revisió compartida només conserva estat, identificadors dels checks i hashes de fonts públiques; no exposa DSN, comptes SQL, UUID de servidor, paths privats o sortida en brut de `SHOW GRANTS`.

| Entrada necessària | Configuració o comprovació privada |
|---|---|
| Accés DEV | Canal d’operador autoritzat, hosts reals i permisos de xarxa al servei d’Intranet/WEB/PAY i les seves BD. Cap destí PROD. |
| Origen d’Intranet | L’origen HTTPS real confirmat de la Intranet DEV a `INTRANET_ALLOWED_ORIGINS`; no es dedueix un domini a partir dels de WEB/PAY. |
| Estructura efectiva | DocumentRoot de la Intranet, aliases del vhost, usuari PHP i directoris privats. Confirmar que aliases/symlinks no exposen configuració o SIF privat. |
| Runtime Intranet | `PRISMA_UC130_RUNTIME_FILE`, `PRISMA_UC130_RECEIPT_FENCE_CODE`, `PRISMA_UC130_OWNER_AUTOLOAD` i `PRISMA_UC130_DOCUMENT_ROOT`. Les dues plantilles `.example.php` són orientació, no configuració efectiva. |
| Connexions comercials | Selectors privats `SIF_LEGACY_INTRANET_DB_*`, `SIF_LEGACY_DB_*` i `SIF_DB_*`, amb `intra_dev`, `web_dev` i `sif_dev`. Conservar les identitats i els permisos delimitats de cada funció. |
| Connexió econòmica | `SIF_UC130_OWNER_DB_*`, PDO i compte efectiu separats del lector. Ha de seleccionar `sif_dev` al **mateix servidor UUID real** que el lector/fence; dues BD amb el mateix nom en servidors diferents no són la mateixa autoritat fiscal. |
| Consentiment/launch | `SIF_UC130_GRANT_SECRET`, `SIF_UC130_TERMINAL` i `SIF_UC130_PAY_BASE_URL`. Revisar longitud/format i coherència només en privat; no retornar el secret ni una capacitat de pagament a l’informe. |
| Runtime PAY | `SIF_UC130_RUNTIME_FILE`, `SIF_UC130_PAY_DOCUMENT_ROOT`, `SIF_UC130_COMMERCIAL_DB_*` i `SIF_PAY_WEB_ROOT`, fora del DocumentRoot i amb el runtime natiu de PAY revisat. El secret compartit es provisiona privadament als dos canals. |
| Sessió/autoritat | Login existent; rols actuals Secretaria/Gestió i ACL econòmica de `/alumnes/pagaments/`, empreses i matrícules sintètiques autoritzades. No confiar en IDs de rol fixos ni en una sessió anterior a una revocació. |

`SIF_ENV=development` és el recorregut de navegador preparat: WEB-DEV → PAY-DEV. Els tests locals TEST no acrediten un retorn de navegador TEST acceptat. La configuració nativa de Redsys conserva els seus selectors i credencials; no es duplica en aquest dossier.

## Preparació i inspecció amb les funcionalitats desactivades

1. Fixar els SHA revisats de les PR i els hashes dels dos paquets regenerats a partir d’aquelles fonts. Verificar la separació de públic, privat, eines CLI i SQL de revisió; cap arxiu de revisió s’extreu ni es transfereix en bloc al DocumentRoot.
2. Comparar l’esquema físic amb els candidats i el ledger SIF **sense aplicar DDL**. La seqüència és: quatre candidats INTRA (grups, adscripció UC107, handoff, coordinació owner), consentiment SIF del companion i protocol de mutex/triggers -05. Els prerequisits canònics de PAY/SIF han d’estar reconciliats abans. Vegeu el [dossier18](../04-casos-us/UC-130/18-hosting-package-preflight-2026-10-25.md) per fitxers i ordre exactes.
3. Si hi ha una instal·lació parcial o una definició divergent, aturar l’aplicació prevista i preparar una reconciliació explícita. No fer DROP, no repetir un candidat sencer i no afegir `IF NOT EXISTS` per ocultar diferències. MySQL pot fer commits implícits de DDL.
4. Revisar privadament comptes/grants i configuració del servidor. El lector fiscal no hereta els permisos de l’owner; consentiment i auditoria conserven els seus límits append-only. El privilegi TRIGGER és també capacitat DDL i la contenció global del protocol exigeix revisió d’operador.
5. Deixar `PRISMA_UC130_ENABLED` i la funcionalitat PAY UC130 desactivats durant la preparació. Seleccionar una plantilla privada o `PRISMA_UC130_OWNER_CONFIGURED` no autoritza activar ni fer peticions econòmiques.

Cap d’aquests passos autoritza executar una migració o canviar grants: abans de fer-ho cal revisar un pla concret sobre l’estat físic observat i tenir l’autorització operativa corresponent.

## Comandes de preflight sense secrets als arguments

Executar des de l’arrel revisada amb PHP8.4 i els selectors privats ja configurats pel servei d’operador. Els paths següents són marcadors; s’han de substituir pels paths privats verificats sense publicar-los.

```sh
php intranet/scripts/uc130-preflight.php \
  --document-root=/ruta/publica/intranet \
  --runtime-file=/ruta/privada/uc130-runtime.php \
  --receipt-fence-code=/ruta/privada/sif/src/Service/Uc130ReceiptFence.php \
  --owner-autoload-code=/ruta/privada/sif/src/autoload.php
```

Aquest primer mode no connecta a BD ni avalua el PHP de configuració privat. Per inspeccionar també BD i l’owner, després d’autoritzar l’accés de lectura/metadata, afegir `--database --owner-database` a la mateixa comanda amb `SIF_ENV=development` configurat. No s’admet producció ni contrasenyes/DSN per arguments.

La inspecció compara els PDO reals, `@@server_uuid` i `CURRENT_USER()` del lector i de l’owner, però l’informe només retorna codis: connexions o comptes compartits fallen, servidor diferent falla, metadata no disponible queda BLOCKED. El nom de l’esquema no substitueix aquesta comprovació. El diagnòstic no carrega cap PHP privat per descobrir credencials, objecte owner, terminal o secret.

No afegir `--lock-probe` per defecte. Aquest opt-in pren locks transitoris del protocol, encara que el callback no escriu; requereix una finestra de prova coordinada perquè pot retenir writers. El seu PASS és una prova puntual de locking, no una validació de càrrega del hosting.

Sortida JSON i exit code: 0=PASS, 1=FAIL, 2=BLOCKED. Un estat BLOCKED no s’ha de reetiquetar com a PASS: aliases/vhost, configuració owner, contracte de grants i acceptació del flux tenen revisió privada separada. `activation_authorized=false` i `hosting_flow_verified=false` es mantenen sempre.

## Acceptació autenticada pendent d’autorització i entorn

Després de disposar de configuració i dades sintètiques autoritzades, preparar una finestra DEV i registrar el resultat real de cada cas. Aquesta taula és un guió de validació, no una execució acreditada ni una instrucció per cobrar.

| Cas | Resultat a comprovar |
|---|---|
| Flag desactivat o dependència absent | Ruta indisponible amb fallada tancada; cap canvi comercial o econòmic. |
| Sessió, rol i empresa | Accés segons rols/ACL actuals, revocació efectiva, CSRF/origen falsos rebutjats i dades d’una altra empresa inaccessibles. |
| P0–P4 | Cerca, alta comercial, membres, pactes, preview i confirmació conjunta en dades sintètiques; descart i conflicte de versió sense publicació parcial. |
| Consentiment i primer pagament | Destinatari únic confirmat explícitament pel propietari, preu comercial 75,01 € amb WEB80 intacte, mateix IDPAG original; consultar/preparar no afirma cobrament. |
| Fraccions i recuperació | Pendent legítim disponible, requestId estable recupera la mateixa ordre; repetir no crea una ordre alternativa ni reescriu la font històrica. |
| Primer cobrament, incertesa i historial | Primer rebut SIF confirmat bloqueja tot l’editor; PENDING/incertesa dona REVIEW; els circuits de lectura/pendent i el journal conserven la traça. Qualsevol injecció de callback o dada SIF necessita una fixture DEV aïllada i autoritzada, mai un cobrament bancari real improvisat. |
| Llista d’espera | Avís temporal, sense dades personals ni enviaments; contacte independent preservat. No s’afirma reserva o garantia de plaça. |

Les proves de banc, correu, AEAT, migracions i activació són actuacions separades. Les 17 proves UC107 ajornades i la validació fiscal postcobrament continuen amb els seus estats; aquest guió no les dona per superades.

Conservar el JSON sanejat del preflight, SHA de codi/paquets, rols d’operador i resultats dels casos. No incloure cookies, tokens, dades personals, URL amb capacitats, headers d’autenticació o valors privats. Un GO requereix integrar les revisions tècnica/fiscal pertinents i una decisió operativa expressa sobre el resultat concret.
