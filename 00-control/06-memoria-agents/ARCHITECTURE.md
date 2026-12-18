# Arquitectura SIF
pay.prisma.cat/sif autoritat fiscal central: numeració, hash chain, registre, cua AEAT, documents, relacions. issueInvoice() únic creador de factura; registerPayment() només moviments econòmics. Seqüència fiscal única amb SELECT FOR UPDATE; idempotència obligatòria, DS_ORDER deduplicador, mínim 3 retries, cua Redsys durable i worker/dispatcher CURS/PACK/GRUP/REGAL/USOC; persistir UUID_FACTURA/UUID_PAYMENT. Duplicats i callbacks tardans a REVIEW sense reemetre.
Taules: factura, factura_linia, factura_rectificacio, factura_documents, fiscal_sequence, fiscal_chain_state, fiscal_queue, factura_registres, payment_transaction, payment_allocation, credit_balance, fact_rels, errors_verifactu, redsys_notifications.
Objectius: immobilitat, integritat, traçabilitat, hash, rectificatives, registre AEAT. Rectificatives S/I; F3 no ofertada. EXEMPT amb reason; rectificatives hereten classificació. PDF/QR AEAT TEST/PROD, UTF-8, 30–40 mm, custòdia privada immutable.


## Entorns (snapshot octubre, revalidar)
PAY dev/test/pre/prod; web-pre; intranet-pre. PAY-DEV DocumentRoot /htdocs/public; privats fora public, .htaccess bloqueja extensions sensibles. BD SIF sif_dev/test/pre, prod factures; INTRANET intra_dev/pre, prod intranet_prisma; WEB web_dev/pre, prod gestio; auxiliar gestio_dev. sif_dev esquema complet; web_dev/intra_dev inicialment buides. Certificat AEAT DEV preproducció validat navegador fins 17/11/2027, aeat-check.php OK. Dompdf i qrencode disponibles DEV; PHPMailer sol·licitat. Limitacions històriques: FTP sense SSH/CLI, GitHub Actions sense crèdit, Redsys proves no activat. No donar per vigent sense verificar. Previsió normativa anotada octubre sobre ajornament fins 2028 no confirmada aquí: verificar BOE/AEAT.

