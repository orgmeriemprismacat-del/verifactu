# REGAL DEV — segona revalidació 30/12/2026

Reserva real de prova del curs Microhabilitats Comunicatives (60 EUR), sense pagament, després de l'FTP indicat per la responsable. Previsualització i formulari comprador disponibles; POST de reserva HTTP 503 amb ref. 51c05acbca822af4. El navegador mostra resultat incert. El log nou no s'ha obtingut: la línia aportada era PACK d'un intent anterior. No repetir ni esborrar la reserva d'aquesta prova fins a conciliar-la.

Defecte de compatibilitat acreditat al codi: l'endpoint de main ja emet 503 + PAYMENT_ROUTE_NOT_READY + incident només al preflight abans d'instanciar RegalCurs, però el JS l'enviava al circuit incert. Ara mostra explícitament l'absència d'efectes **només** si coincideixen estat, codi i referència vàlida; cap enviament automàtic ni relaxació del callback, de l'OTP o del gate. WEB i PAY actualitzats. No és prova que el nou incident hagi estat aquest codi ni que REGAL es pugui cobrar.

Darrera causa PHP acreditada: SIF_GIFT_LEGACY_DRAIN_INCOMPLETE (ref. b1b777447e318df8). La tanca comuna exigeix cutover+drain; sense evidència d'una via qualificada, no es modifica cap flag ni s'obre el callback llegat. Pendent conciliació amb log efectiu, FTP del JS, alta, cobrament verificable i confirmacions.

Proves locals: node --check dels dos JS, regressió pura uc017_gift_preflight_browser_no_db.cjs, paritat dels dos scripts i SHA-256 del manifest. No fiscalitat modificada ni impacte funcional a INTRANET.
