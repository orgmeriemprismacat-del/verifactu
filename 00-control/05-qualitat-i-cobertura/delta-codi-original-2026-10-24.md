# Auditoria i promoció selectiva del delta original — 24/10/2026

**Commit original:** [bbe3a01055aeff07df8d5fa8b1a5268e2a178647](https://github.com/orgmeriemprismacat-del/verifactu/commit/bbe3a01055aeff07df8d5fa8b1a5268e2a178647). **Tall de base de la PR:** `main` `0393b9b277791c08b3c16e25749151492b6e775a`. **PR:** [#1303](https://github.com/orgmeriemprismacat-del/verifactu/pull/1303) (esborrany). Primer es compara amb `codi-drive/`, després amb `original/` i finalment amb el canal canònic; no es substitueix cap aplicació en bloc.

## Matriu de cada fitxer canviat pel commit

| Origen del delta | Destí canònic | Estat i límits |
|---|---|---|
| `original/web/RegalCurs.php` | `web/RegalCurs.php` | **CANDIDAT A PR**: `require_once __DIR__ . '/Template.php'` abans d'instanciar la plantilla; el fitxer final ja contenia importants proteccions PAY que es conserven. |
| `original/web/realitzaPagamentAutomatic.php` | `web/realitzaPagamentAutomatic.php` | **CANDIDAT A PR**: retirat el paràgraf que garantia immediatament «Els meus cursos»; sense canviar la transacció ni Redsys. |
| `original/intranet/Intranet.php` | `intranet/Intranet.php` i `intranet/IntranetProva.php` | **CANDIDAT A PR**: correcció `mailto`, hores del primer curs de PACK amb consulta específica `buscarParamHoresPack` (sense `ORDER BY ?`), i quatre missatges de pagament substituïts per `Template.php`. `IntranetProva.php` incorpora el mateix fix del PACK i tenia ja cinc referències a plantilla. |
| `original/intranet/IntranetProva.php` | `intranet/IntranetProva.php` | **JA PRESENT** al destí: `<?php` al primer byte, sense text HTML abans. |
| `original/intranet-tutor/IntranetTutor.php` | `intranet-tutor/IntranetTutor.php` | **RECUPERAT DE CODI-DRIVE I BLOQUEJAT**: dos usos de `facturacio@prisma.cat` contrastats. Es preserva la branca `dept-coord` de codi-drive (no es restaura la versió comentada d'original). Constructor legacy inutilitzat i nova porta que falla tancada. |
| `original/intranet-tutor/cobraments/gestio-cobraments.php` | `intranet-tutor/cobraments/gestio-cobraments.php` | **RECUPERAT DE CODI-DRIVE, HTTP 503** abans de Moodle, SMTP i escriptures; quatre destinataris de facturació actualitzats. |
| `original/intranet-tutor/cobraments/inc/cobraments.php` | `intranet-tutor/cobraments/inc/cobraments.php` | **RECUPERAT DE CODI-DRIVE, HTTP 503** abans del codi monetari; quatre destinataris actualitzats. |
| `original/web/ajax/mailingNou.php` | `web/ajax/mailingNou.php` | **NO APLICAT**: el canvi `$comprovaSpam = ''` neutralitzaria el honeypot; es manté el control de `main`. |
| `web/Nuevo Documento de texto.txt` | Cap | Fitxer buit/auxiliar: no afecta cap recorregut; no promocionat. |

**SIF/PAY** i **intranet-alumne**: el commit origen no modifica directament cap font d'aquests canals. No s'ha manipulat fiscalitat, bases de dades, cadenes hash, pagaments ni receptors en aquesta PR.

## Dependències de plantilla incorporades

- `intranet/Template.php` recuperada de `codi-drive/intranet-actual/Template.php`, amb els 21 includes convertits a rutes relatives a `__DIR__`. És la versió més completa; no es rebaixa a la classe històrica d'`original/`.
- 18 plantilles recuperades als seus camins canònics, **14 de codi-drive/intranet-actual**, **1 de codi-drive/web-actual** (requadre de dades personals, només presentació) i **3 de l'original**, després de confirmar que aquestes tres no hi eren a codi-drive: `templates/facturacio/control-morosos/alumnes-sense-certificat.php`, `templates/secretaria/comunicats/certificat.php`, `templates/secretaria/enviament-certificat.php`.
- L'origen `codi-drive/intranet-actual/templates/inscripcions/pagaments/missatgeTextManeresPagar.php` manté els marcadors `[URL_PAGAMENT]`, `[TITOL]`, `[CODI_CURS]`, `[MES]`. No s'han modificat beneficiaris/IBAN. **Cal validar imports i titulars bancaris reals abans d'enviar correus.**

**Encara sense font homòloga a `codi-drive/intranet-actual/` ni a `original/intranet/`:**
1. `templates/inscripcions/dades/dadesNecesariesInscripcio.php`.
2. `templates/inscripcions/dades/dadesNecesariesVerificacioDescompte.php`.
3. `templates/inscripcions/enviaments/inscripcio.php`.
4. `templates/inscripcions/enviaments/novell_usoc.php`.

`codi-drive/web-actual/` conté peces funcionalment semblants però amb altres noms, llocs i contracts d'arguments. **No** copiar-les fent-les passar per equivalents; resten pendents d'anàlisi de l'UC corresponent.

A més, `getTemplate_Dades_RequadreDadesPersonals($tipus)` s'ha recuperat de la font `codi-drive/web-actual/Template.php` i `templates/dades/requadreDadesPersonals.php`: és només HTML informatiu, sense cobrament. `getTemplate_Comunicat_PuntComencar` **sí que està definit en `Intranet.php` i `IntranetProva.php`** i no era un mètode de `Template` absent. **Crida de reclamació reconciliada:** `Intranet.php` emprava `getTemplate_RespEntity_LastClaimPay_EntityClaimPayDefaulter()`, nom absent també a codi-drive; per a `__sendMsgRespEntity_EntityClaimPayDefaulter`, `IntranetProva.php` utilitza `getTemplate_RespEntity_EntityClaimPayDefaulter()`, que és el mètode existent. S'ha corregit exclusivament el nom d'aquesta crida a `Intranet.php`, sense inventar una plantilla ni canviar el contingut de la reclamació. Els quatre includes d'inscripció absents continuen fallant tancats.

## Portal de col·laboradors: per què no és encara operatiu

La carpeta `codi-drive/intranet-collaboradors/` conté els tres fitxers del delta **i** moltes dependències històriques, inclosos PHP de Moodle, connexions WEB/INTRANET, correu, PDFs de factures i fitxers de pujada. La presència de fitxers no dona permisos, autenticació, idempotència ni la nova separació de cobraments SIF.

Per evitar reactivar `INSERT`, adjunts PDF o missatges de cobrament de l'antic portal, els dos endpoints copiats retornen **503** abans de qualsevol efecte. El constructor principal de la classe `IntranetTutor` llança una excepció; l'antic bloc de constructor queda com a mètode privat inert. La recuperació és només una font candidata, **NO** una posada en marxa. No es copien documents privats.

## Validació

- **Confirmat estàticament amb lectura del codi a GitHub:** placeholders, rutes de plantilla, recompte de quatre crides noves a `Intranet.php`, manteniment de cinc crides a `IntranetProva.php`, adreces noves al portal, bloquejos previs a cobraments i el control anti-spam sense bypass.
- **Prova executable de regressió preparada:** `intranet/tests/test-original-delta-dependencies.php` (lectura de fitxers, cap BD ni SMTP). **Encara no executada** amb PHP natiu.
- **Pendents:** `php -l` de tots els PHP nous i modificats, prova unitària nativa, consulta MySQL real de `params` per PACK, verificació de text i URL per entorn, perfils i permisos, tests HTTP/SMTP simulats, revisió del destinatari fiscal, revisió d'IBAN i proves a WEB-DEV/PAY-DEV/INTRANET-DEV. GitHub Actions no és una prova disponible.

**Estat:** documentat i material en **branca/PR en esborrany**, sense execució funcional, **no integrat a `main`**, no verificat en hosting i no desplegat. **NO-GO** operatiu fins a validació de dependències i fluxos monetaris.
