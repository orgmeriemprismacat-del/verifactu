# UC-108 — P-TAS-03/04 · Transport frontend candidat sense activació (09/10/2026)

**Base:** `main@49c688706daf7c02f6019d5d02fdbc304b3f41c0`.
**Branca:** `audit/uc-108-frontend-transport-2026-10-09`.
**Estat:** candidat desenvolupat a `web/`; NO desplegat, NO connectat a la plantilla, NO-GO d'integració funcional amb el PHP de `codi-drive/`.

## 1. Diferències ORIGINAL / còpia desenvolupada / nou candidat

| Superfície | ORIGINAL immutable | Còpia desenvolupada al main | Promoció selectiva a web |
|---|---|---|---|
| Form P-TAS-03 | `original/web/js1619773569/mostrarInscripcionsTastets.min.js` blob `4ef0b703e9e40436952900537ee347c15143349b` | `codi-drive/web-actual/js1619773569/mostrarInscripcionsTastets.min.js` blob `71ef7c6b34c0fb9ea02b234d7a947470f12eeb46` | `web/js1619773569/mostrarInscripcionsTastets.min.js` blob `5f8206670714c9fab633bf9debcfcbd092e13177` |
| Confirmació P-TAS-04 | `original/web/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` blob `1663be5fe8b71478417559bc95d8d0d18ac0e62e` | `codi-drive/web-actual/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` blob `b9240f6bdf1664bd556a372a0b89061cc5571ea7` | `web/js1619773569/mostrarConfirmacioInscripcioTastetAutomatic.min.js` blob `ca84b30f57232037c4b277567b7cf2bd61da7755` |

Tots els fitxers d'ORIGINAL i `codi-drive/` es conserven sense canvis. Les dues còpies promogudes són justificades per diferències funcionals B02 i B06, més eliminació d'AJAX/navegació forçada cap a producció. No s'ha promogut cap plantilla HTML/PHP sense canvis justificats.

## 2. Accions i punts del codi

- **TAS-03B/E:** `mostrarInscripcionsTastets.min.js`, funció `enviarInscripcio()`: al cos del POST `ajax/enviarInscripcioTastet.php` s'envien `email_conf: emailConf` i `tipus_doc: tipusDoc`, al costat de `email`, `dni`, `codiCurs` i `url`. El servidor ha de tractar tots els camps com a no confiables.
- **TAS-04A:** `mostrarConfirmacioInscripcioTastetAutomatic.min.js`, funció `mostrarConfirmacioInscripcio()`: la URL AJAX és `ajax/mostrar_confirmacio_inscripcio_tastet_automatic.php`, sense `?keyEncr=`. El token i `urlTastet` romanen al cos del POST.
- **Frontera d'entorn:** ambdós clients canvien `path` a `window.location.origin + '/'`. El formulari canvia també header/footer, `ajax/mailingNou.php` i l'URL de confirmació al mateix origen. No es fan peticions AJAX hardcoded a producció.
- **Plantilles:** `codi-drive/web-actual/pagina_inscripcions_tastets.php` i `pagina_confirmacio_tastets_automatic.php` continuen referenciant assets absoluts de `www.prisma.cat`. Sense paquet coordinat de cutover, els nous fitxers `web/` **no es carreguen**. També queden per revisar altres recursos CSS i polítiques d'entorn; NO inventar desplegament.

## 3. Seqüències de transport i límits

### DESENVOLUPAT a web (no runtime)

```mermaid
sequenceDiagram
  participant U as Participant
  participant JS as web/mostrarInscripcionsTastets.min.js
  participant H as AJAX legacy (NO COMPATIBLE)
  participant C as web/mostrarConfirmacio...min.js
  participant HC as AJAX confirmació legacy (NO COMPATIBLE)
  U->>JS: Camps de formulari i confirmació email
  JS->>H: POST same-origin + email_conf + tipus_doc + url + codiCurs
  Note over H: B01/B03 i concurrència B04 continuen bloquejant
  U->>C: #token (enllaç generat pel servidor, si existís)
  C->>HC: POST same-origin amb token al body, mai a query
  Note over HC: B05: PHP encara només llegeix GET i no verifica v2
```

### FINAL (objectiu, no implementat)

```mermaid
sequenceDiagram
  participant U as Participant
  participant JS as Form web
  participant API as Handler POST validat
  participant DB as BD transaccional
  participant O as Outbox
  participant V as Verificador de token
  U->>JS: Sol·licitar tastet
  JS->>API: POST same-origin + tots els camps + idempotència
  API->>API: validarContractePost + ruta i permisos/tastet
  API->>DB: TX amb restricció única/lock
  API->>O: gravar notificació durable de forma idempotent
  API-->>JS: Resultat únic tipificat, sense dades sensibles
  JS-->>U: Confirmació de recepció (no accés a campus)
  U->>V: POST token al body
  V->>V: v2 per ruta + TTL aprovat DEC-108-01
  V-->>U: Confirmació autoritzada, no activar Moodle
```

## 4. Proves executades i pendents

**Executades en aquesta branca:**
- Lectura de la còpia real per GitHub SHA, substitucions acotades i relectura de blobs amb coincidència exacta.
- V8 compila sense errors els dos JS i el test.
- `web/tests/uc108_frontend_contract_test.js`: **10/10 comprovacions estàtiques de la font remota** superades en V8 amb adaptadors de lectura/integritat. No s'ha simulat el navegador ni executat AJAX real.
- Revalidació local separada de `Uc108Validation.php` i test al mateix SHA de `main`: `php -l` correcte, **20/20 assercions**.

**Runner reproduïble per Codex/local:** `bash web/tests/run_uc108_transport_checks.sh`; executa `node --check` dels tres JS, test Node i PHP lint/test. Cal executar-lo al checkout quan estigui disponible (encara no hi ha CI verd).

**No verificats:** navegador, CSRF o proteccions anti-abús, endpoints PHP, compatibilitat JSON/HTML, MySQL real, doble POST concurrent, token v2/legacy, SMTP, Moodle, activació, desplegament/producció.

## 5. Invariants i bloquejos

1. **No activar aquest frontend** fins corregir B01 (`$input/$esPost`), B03 (doble `echo`, mails i blocs mal tancats), B04 (idempotència MySQL). B02 està corregit només al client candidat.
2. No servir la confirmació POST nova mentre el PHP de `codi-drive` només consumeix `$_GET['keyEncr']` (B05); B06 està corregit només al client candidat.
3. El tractament de token legacy al path encara necessita política DEC-108-01 i un endpoint compatible, sense filtrar token a URL AJAX.
4. Mailing UC-125, decisió A→baixa→B, outbox/reintents i DEC-108-06 romanen pendents.
5. Les classes compartides i `sif/` no es copien ni toquen. Els equips que treballin en altres UC poden recuperar aquesta branca i distingir **DESENVOLUPAT**, **PROVAT ESTÀTIC**, **NO VERIFICAT FUNCIONALMENT** i **NO DESPLEGAT**.

**Veredicte:** canvi de transport frontend acotat i segur per integrar com a **candidat inert**; NO-GO per enllaçar-lo a pàgines ni desplegar-lo.
