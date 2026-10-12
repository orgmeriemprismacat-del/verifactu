<?php

// Minimum dependencies of the reviewed checkout release. Existence is necessary,
// but does not certify their code, DB configuration, templates or dynamic includes.
// This prevents treating the partial web/ overlay as a complete installation.
return [
    'ConnexioBBDD_PreparedStatment.php', 'Text.php', 'Numero.php', 'Date.php',
    'Template.php', 'Curs.php', 'Edicio.php', 'EdicioPack.php',
    'Mail.php', 'MailSMTP.php', 'MailSMTPComvive.php',
    'PaginaConfirmacioTastet.php', 'PagamentRegal.php',
    'PagamentCursAutomatic.php', 'PagamentGrupAutomatic.php',
    'PagamentRegalAutomatic.php', 'PagamentTallerAutomatic.php',
    'GiftLegacyLinkToken.php', 'GiftCheckoutToken.php', 'Uc108ConfirmationToken.php',
    'inc/apiRedsys.php', 'inc/buscarPaginaStmt.php', 'inc/buscarMetaTags.php',
    'inc/missatgesError.php', 'inc/LegacyPaymentToken.php',
    'inc/PackConfirmationToken.php', 'inc/JasomNovicePaymentGate.php',
    'CourseCheckoutToken.php', 'CourseCheckoutPostGuard.php',
    'SifRedsysCourseIntentClient.php',
    'inc/PackPaymentGate.php', 'inc/SifPaymentIntentClient.php',
    'inc/SifRedsysGroupIntentClient.php', 'inc/PublicWebMutationAuthorization.php',
    'inc/PrismaPayUrls.php',
];
