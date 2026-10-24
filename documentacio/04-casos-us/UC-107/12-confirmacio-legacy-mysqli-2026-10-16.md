# UC-107 · Lector de confirmació CURS/TALLER: mysqli i contracte de token

**Auditoria selectiva 16/10/2026 · no és tancament de la UC.**
Baseline canònic consultat: `main@ac7ca979e6e9019bf425f60054038c9f60a8b6d4`.
Branca d'aquest canvi: `audit/uc107-confirmacio-mysqli-20261016`.
Sense merge, desplegament, FTP, DDL, dades ni flags. Les proves finals d'UC-107
romanen expressament ajornades.

## Recorregut i límit verificat

La matrícula CURS/TALLER retorna un token de confirmació al navegador.
El lector privat rep el token per `PayBrowserAccess::token(endpoint)` (cookie
per vista, `view` a la URL), passa per `LegacyPaymentToken::decode`,
llegeix `inscripcions.IDPAG` amb `WHERE ID=?` i delega en
`PagamentCursAutomatic::mostrarPaginaConfirmacio()` o
`PagamentTallerAutomatic::mostrarPaginaConfirmacio()`.
Aquesta auditoria cobreix aquests **dos lectors**, no verifica el checkout
real, el cobrament ni els efectes fiscals posteriors.

A `main`, després de `store_result()`, ambdós feien
`$stmt->num_rows() > 0`, crida de mètode inexistent a `mysqli_stmt`.
La connexió canònica `web/ConnexioBBDD_PreparedStatment.php` retorna directament
`mysqli_stmt` des de `mysqli::prepare()`. El `catch(Throwable)` del lector
convertia la fallada en missatge d'error genèric. Els dos també passaven
l'ID enter recuperat del token a `bind_param("d", ...)`, com a decimal
de coma flotant, no com a integer.

**Adaptació acotada publicada en aquesta branca:** en els dos endpoints,
`num_rows()` passa a **propietat** `num_rows` i el bind de l'ID passa
de **`d` a `i`**. No canvia la consulta, l'accés privat per cookie,
la comprovació MAC heretada, les plantilles, el token ni el comportament
de `Pagament*Curs/Taller`. No es toca ni es promou l'origen.

## Procedència per fitxer

| Fitxer | Font contrastada i classificació |
| --- | --- |
| `web/ajax/mostrar_confirmacio_inscripcio_automatic.php` | `main` blob `8fce8ed2380a83fd7183d9394d97010fb4989670`; **adaptat** al branch UC107, sense substituir la privadesa `PayBrowserAccess`. `codi-drive/web-actual/ajax/...` blob `86f6b39c855ea275095418c1ef9b597831f0b6c5` i `original/web/ajax/...` blob `9aa1b11ac8fadbb0afe4a72e0559f5bb0fea4f27`: **referències superades** per la versió canònica en el transport privat, no restaurar. |
| `web/ajax/mostrar_confirmacio_taller_automatic.php` | `main` blob `7c10d724dba402ba888bcfe745506c18adcfe05a`; **adaptat** en aquesta branca. `codi-drive` i `original` blob `14088cb5d3cba96bf9882ce0962de26e51319a51`: **referència substituïda**, no desplegable per còpia. |
| `web/inc/LegacyPaymentToken.php` | Blob `f1732d7394f522e6dfbc6a3deae3ec14471d15da` a `main` i `codi-drive`: **ja consolidat en transport llegat, però amb una incidència d'integritat pendent**; no modificat aquí. |
| `web/inc/PayBrowserAccess.php` | Blob `658321beaf2467258a894a9932ba078da5a99afc`: **consolidat**; es preserva `view`/cookie i l'absència de token a la URL. |
| `web/ajax/enviarInscripcio.php`, `enviarInscripcioAfiliat.php`, `enviarInscripcioTaller.php` | Escriptors `main` encara sense el journal/replay d'UC107; **pendent de promoció coordinada #990**, no tocats per aquesta branca. |
| PACK/GRUP i client CURS | Dependències **en branques #954 / #957**, amb manifest de runtime **#967** i documental **#983**; no es pressuposa integració. |
| `web/tests/uc107_confirmation_reader_mysqli_contract_test.cjs` | **Prova estàtica nova**, només per als dos lectors; no substitueix PHP/MySQL/E2E. |

## Incidència independent: integritat del token llegat

El format llegat autentica amb HMAC-SHA256 només el ciphertext
(`LegacyPaymentToken::decode`, blob citat), no els bytes de l'IV AES-CBC.
La generació actual de `Uc107EnrollmentReceipt::confirmationToken()` a
**#990**, blob `56d6bba8f4f389dc74235b5002c983e544f083ae`,
repeteix aquest format per compatibilitat. **Prova sintètica aïllada amb
PHP/OpenSSL, sense dades ni connexió:** mantenint ciphertext i MAC, una
alteració de l'IV pot donar un altre identificador numèric desxifrat.
Això **no és una prova d'explotació HTTP** ni d'accés efectiu a matrícula
real, però impedeix afirmar integritat completa del token.

**Dependència de seguretat / decisió pendent:** cal definir amb el front
propietari del lector PAY i dels enllaços de confirmació un format versionat
que autentiqui també l'IV i una estratègia segura per als tokens V1
històrics. Prova necessària: token amb IV alterat rebutjat pel consumidor
final, sense trencar enllaços antics de forma improvisada. No es canvia
unilateralment `LegacyPaymentToken.php`, #990 ni el format dels correus.

**Gate explícit de seguretat abans de promocionar els lectors:** mantenir
aquesta PR en **DRAFT / NO-MERGE** fins que el propietari del contracte de
token acrediti mitigació efectiva del problema de l'IV i compatibilitat dels
enllaços existents (o un control de consum equivalent verificat per als dos
endpoints). Corregir la crida mysqli sense resoldre la integritat podria
habilitar un recorregut abans inoperant amb un token manipulable.
No declarar GO ni recomanar una fusió aïllada d'aquest patch.

## Verificació i recuperació

- **Revisió estàtica:** exactitud dels dos punts `mysqli_stmt`, del bind de
  l'ID, procedència dels blobs i les rutes de consumidor comprovades.
- **Test nou:** `node web/tests/uc107_confirmation_reader_mysqli_contract_test.cjs`;
  comprova ambdues variants, `PayBrowserAccess`, MAC decoder, SELECT, bind
  integer, `store_result`, propietat `num_rows` i el consumidor.
  La seva execució nativa ha de quedar registrada separadament de la
  revisió de fonts.
- **No executat:** PHP mysqli/MySQL 8 real, Apache/cookies/HTTP, els dos
  `Pagament*Automatic`, sessions, correus, Redsys, SIF/AEAT i E2E.
  Respectar les 17 proves UC107-FIN-01..17 marcades **FINAL DEL DESENVOLUPAMENT**
  a `documentacio/05-proves-i-evidencies/UC-107/PROVES-DIFERIDES-FINAL-DESENVOLUPAMENT.md`.
- **Errors:** token invàlid o BD inaccessible continua fallant tancat als
  consumidors; no es genera una segona alta ni s'edita una factura. Cal
  comprovar en entorn el comportament HTTP final sense secrets ni PII.

**SUPERADA PARCIALMENT PER aquest canvi** la dependència històrica de copiar
els lectors sense corregir la crida `num_rows()`. **No supera** els bloquejos
de mutex/replay de #990, PACK/GRUP de #954, integritat V1 ni les proves finals.
Vegeu `UC-107/README.md` per als antecedents 00–05 i les PR coordinades.

## Actualització posterior — SUPERADA PARCIALMENT PER [14](14-comprovant-v2-confirmacio-segura-2026-10-16.md)

El bloqueig original de #1007 («NO-MERGE mentre el V1 no autentiqui l'IV»)
continua vàlid **si es vol promocionar el lector llegat V1**. El nou candidat
no ho fa: combina la reparació mysqli dels dos lectors amb un decoder exclusiu
AEAD V2 (IV/tag i scope verificats) i la negativa neutra de V1. La pèrdua de
compatibilitat automàtica dels enllaços V1 històrics resta **PENDENT VALIDACIÓ
OPERATIVA** abans de qualsevol desplegament. Cap E2E executat, no GO.
