# Crear factura manual — INTRA DEV · primera integració

**Ruta prevista:** https://intranet-dev.prisma.cat/facturacio/factures/crear-factura-manual/  
**Estat:** codi en branca, no desplegat, no facturable encara. **Decisió**: DEC-INTRA-FACTURA-MANUAL-2026-11-15-01.

## Peça implementada

1. Gateway públic estricte i URL neta. Vista privada a app/pages.
2. Permisos exactes des d'intra_dev.apartats, READ + EDIT; inici de sessió validat de nou, CSRF de finalitat separada, comprovació same-origin i HTTPS/DocumentRoot.
3. Menú Facturació > Factures > Crear factura manual. Migració idempotent amb preflight i SUPERADMIN com a únic rol inicial; adaptar ACL després amb Gestionar accessos.
4. Consulta només lectura amb model de UC-023 per entitats (RAO/CIF) i consulta estricta de responsable actiu; contacte diferent del receptor fiscal.
5. Editor visual de 4 passos, fins a 30 línies, quantitats i preus en cèntims exactes, E1 inicial i IVA 4/10/21 com a opcions de proposta.
6. Previsualització del servidor sense número, sense PDF fiscal i sense comunicació amb SIF.
7. En el pas final, ISSUE, SAVE_ENTITY i SEND_MAIL rebutjats amb HTTP 503 sense cridar serveis fiscals ni d'escriptura. No desactivar fins a revisió conjunta.
8. No es modifiquen els workers ni les plantilles de correus de CURS, PACK, GRUP.

## Procediment de prova de pantalla

- Preparar còpia i comprovació SQL de intra_dev.apartats. Aplicar la migració només si preflight_ok=1.
- Desplegar la branca completa en un INTRA DEV aïllat si s'autoritza; revisar la URL exacta sota la sessió i l'ACL vigent.
- Cercar entitat amb CIF/RAO, comprovar contacte i província no inferida. Preparar una nova entitat, comprovar que s'informa que NO es desa.
- Introduir conceptes E1, IVA, imports fraccionats i origen CURS/PACK/GRUP; validar els avisos i que el total en previsualització sigui exacte.
- Captura de la proposta sense número/QR fiscal. Confirmar que NO es pot emetre ni enviar SMTP; des del servidor, verificar absència de nous registres de factura, fiscal_queue, document_job, payment_transaction i notification_outbox.
- Repetir petició POST sense sessió, ACL d'edició o CSRF; comprovar 401/403, sense efectes. Provar petició ISSUE: 503 sense mutacions.
- Executar proves offline: php intranet/tests/manual-invoice-draft-preview-no-db.php. Revisions PHP lint dels nous PHP/JS requerides. **No realitzades en aquest lliurament.**

## Pendent per poder emetre de debò

- Writer INTRA d'alta/edició d'entitats amb credencial exclusiva, migració de registre auditable, control de duplicats/històric actiu d'entitats_resp i comprovacions MySQL8.
- SIF ha d'inspeccionar el cobrament i la cobertura CURS/PACK/GRUP de forma autoritativa i bloquejar duplicats, versions de receptor, fraccionaments i assignacions; no usar l'emissor genèric amb una referència escrita manualment.
- Enllaçar el pas de confirmació amb l'API SIF específica i journal d'ACK ambigu. Reactivar les rutes UC023 només amb prova conjunta.
- Provar les cues AEAT/PDF i la política de correu resguard/UC049 sense tocar les plantilles originals. Habilitar l'enviament opcional només quan el PDF sigui real i el destinatari estigui autoritzat.
- Aclarir fiscalitat independent, operacions exemptes/no exemptes barrejades i cas no formatiu abans de permitir el registre real.

**No implica:** execució de SQL, desplegament via FTP, passades de MySQL8/SMTP/AEAT, activació de cap flag ni emissió real.
