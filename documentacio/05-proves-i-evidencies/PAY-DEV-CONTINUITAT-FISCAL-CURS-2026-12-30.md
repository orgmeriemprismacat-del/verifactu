# PAY DEV — verificació fiscal CURS (30/12/2026)

Prova real abans del canvi: nova inscripció normal 70 €, confirmació PAY, accés
verificat i formulari fiscal. El pas següent retorna HTTP 503; el missatge indica
que no es poden contrastar les factures prèvies i que no s'ha iniciat cobrament.
No s'ha verificat Redsys, cobrament o factura. La causa exacta de l'HTTP 503
requereix el log del servidor; s'ha identificat una inconsistència de codi:
l'endpoint signat utilitza el lector WEB genèric, en comptes del lector DEV
ja verificat per a l'accés al pagament (PR #2930).

S'utilitza el lector existent per a l'endpoint de continuïtat fiscal, només
dins les qualificacions de l'ajudant: entorn, host, fence, esquema WEB DEV,
perfil reader i sessió read-only. No s'amplien flags ni excepcions, ni es
modifiquen les condicions fora de DEV. HMAC, rol PAYMENT_CHANNEL, abast
ID/IDPAG, normalització i verificació fiscal continuen obligatoris.
Els diagnòstics del client i endpoint correlacionen una empremta de l'UUID
de petició, etapa, codi i estat HTTP; no inclouen dades fiscals, tokens o secrets.
No es tracta una comprovació desconeguda com absència de factures.

Regressió local sense BD: ordre d'autenticació/lectura/abast/guard i respostes
del client; sintaxi PHP 8.3 WASM, paritat i SHA-256 del mirall. No és una prova
de cobrament ni substitueix verificació HTTP/MySQL DEV després del desplegament.
Sense canvi de criteri fiscal, cap impacte funcional INTRANET o canvi de flags.
