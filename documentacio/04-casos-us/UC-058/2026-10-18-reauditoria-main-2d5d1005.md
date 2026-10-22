# UC-058 — Reauditoria de desenvolupament sobre main@2d5d1005

**Tall main:** `2d5d100555bb26e1e9e84a96ce5d5136bb31c919`. **Font propietària:** PR [#969](https://github.com/orgmeriemprismacat-del/verifactu/pull/969), HEAD precedent `8c31615dffafefd457e3b95fd57df3bf474b8509`, arxivat a `archive/uc058-course-pre-rebase-20261018-8c31615d`.

## Contrastos i resultat

- **Main integrat:** `NotificationOutboxRepository`, `NotificationOutboxDeliveryService`, UC-111, worker CURS preclaim inicial #909 i lectura terminal #951, transport suplementari PACK/REGAL #902. L'existència de compositor GRUP no acredita el cutover complet.
- **Codi candidat preservat en #969:** processament CURS `v1` estricte, normalització d'entorn, bústia QA DEV, dry-run explícit, lot de 20, fallada preclaim recuperable sense mutació, parada postclaim conservadora i revalidació SIF/WEB abans d'SMTP. El servei productor conserva la fotografia monetària immutable del rebut en replay, sense relaxar la comparació d'identitat del repositori.
- **Postclaim:** el treball propi anterior #969 compara `IDEMPOTENCY_KEY`, `CORRELATION_ID`, `UUID_FACTURA`, `UUID_PAYMENT`, hash, tipus i payload de la fila, més contacte de la inscripció WEB. Una deriva coneguda abans de cridar SMTP s'intenta marcar `FAILED/PRE_SEND_CONFLICT`; error d'enregistrament o SMTP ambigu deixa `SENDING` sota revisió manual.
- **Rebase selectiva:** els sis blobs PHP propis, els dossiers originals i evidències es preserven exactes del HEAD `8c31615dffafefd457e3b95fd57df3bf474b8509` de #969. Les dues decisions `DEC-UC058-BATCH-PRECLAIM-2026-10-16-01` i `DEC-UC058-HISTORICAL-RECEIPT-2026-10-16-02` s'afegeixen al **registre de main actual**, sense sobreescriure decisions d'altres fronts. En `sif/scripts/README.md`, el main vigent afegia UC-052, esquema/release i 38 proves ajornades: **no es copia la versió desfasada de #969**; la secció de UC-058 s'adjunta preservant íntegra la versió de main.
- **Fora d'abast:** productor de rebut manual `MANUAL_COURSE_RECEIPT` de #903 sense `DS_ORDER`, productor/retorn GRUP de #976, inspector genèric de #1020 i manifest PAY compartit. No modificar, duplicar ni atribuir integració d'aquests fronts.
- **Codi-drive i original:** fonts d'inspecció i procedència; immutables. `MailSMTPComvive` amb `send()` al constructor no és patró a recuperar al SIF.

## Evidència i gates

**PASS estructural del lot anterior:** 25 comprovacions V8 de reconstrucció i 30 del guard postclaim, referides als blobs anteriors i documentades a `documentacio/05-proves-i-evidencies/UC-058/`. Es poden revalidar contra els SHAs d'aquest rebase, però no compten com a proves PHP natives.

**NO EXECUTAT per ajornament explícit:** `php -l`, runners PHP, MySQL8 i concurrència, SMTP o proves amb transport fake natiu, factura/PDF/QR, Redsys, AEAT, E2E i hosting. No inferir CI PASS de `statuses=[]`, jobs sense passos ni la fusibilitat de GitHub.

**Estat:** decisions aprovades documentades **en branca**, codi CURS candidat **en branca**, no integrat, ni verificat ni desplegat. **UC-058 global no tancada**; no fer merge, FTP, DDL o activacions sense autorització.
