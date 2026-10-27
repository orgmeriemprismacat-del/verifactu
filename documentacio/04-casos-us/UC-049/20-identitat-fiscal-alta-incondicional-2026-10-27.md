# UC-049 · 20 — Comparació fiscal obligatòria fins i tot sense lector UC-069 (27/10/2026)

**Abast:** PR #1188, sense canviar la política de destinatari ni l'outbox UC-058. La verificació del nom fiscal i NIF persistits contra el `payload.billing` de l'ALTA immutable és un requisit d'integritat preexistent; **mai és prova de titularitat de correu o dret a enviar un PDF**.

## Correcció aplicada

`Uc049InvoiceMailInspectionService::inspect()` abans només cridava `assertCurrentInvoiceMatchesFrozen()` quan s'havia injectat `Uc049FiscalContactEvidenceReader`. L'endpoint HMAC sí que injecta el lector, però el CLI privat de QA i altres instanciacions sense lector podien saltar-se la comparació del nom i NIF.

Ara es compara **sempre** després de llegir l'ALTA i **abans** de `PrivateDocumentStore::readVerified()`. L'objecte lector continua sent opcional només per consultar `billing_profile_history` i l'auditoria d'UC-069. Les regles `recipient_authorization=NOT_PROVEN`, `send_allowed=false` i `outbox_queued=false` no canvien.

## Proves i límits

Ampliat `run-uc049-invoice-mail-preflight-pure.php` amb set casos negatius quan el PDF s'ha retirat intencionadament: nom/NIF mutable alterat, absent o de tipus incorrecte, i nom/NIF d'ALTA alterat o malformat, **sense** lector UC-069. La fixture nominal ara inclou nom i NIF per mantenir-ne la coherència fiscal. El contracte CJS exigeix la comparació incondicional abans de llegir custòdia.

**Proves natives:** pendents d'executar sobre un checkout complet d'aquest HEAD. Els controls estàtics de font s'han verificat abans del commit, però no equivalen a PHP/Node/MySQL/HMAC/SMTP E2E. L'ALTA no es modifica; no hi ha DDL, enviament SMTP, outbox nou, merge, flags ni desplegament.

**Dependències pendents:** autorització de receptor, ordre idempotent UC-049, compositor i transport UC-058, guards PACK/GRUP i manifest PAY.
