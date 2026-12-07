const {sourcePath} = require('./support/source-tree.cjs');
const fs = require('node:fs');
const path = require('node:path');
const assert = require('node:assert/strict');
const root = path.resolve(__dirname, '../..');
const dependencies = [
    'GiftCheckoutToken.php', 'GiftLegacyLinkToken.php', 'PagamentRegal.php',
    'Template.php', 'InscripcioCurs.php', 'InscripcioCursAfiliat.php',
    'inc/JasomNovicePaymentGate.php', 'inc/PackPaymentGate.php',
    'inc/LegacyPaymentToken.php', 'inc/PackConfirmationToken.php',
    'inc/SifPaymentIntentClient.php', 'inc/SifRedsysGroupIntentClient.php',
    'inc/SifGiftRedemptionClient.php', 'inc/SifGiftReservationNotificationClient.php',
];
for (const file of dependencies) {
    assert.ok(fs.readFileSync(sourcePath(path.join(root,'web',file)))
        .equals(fs.readFileSync(sourcePath(path.join(root,'codi-drive/web-actual',file)))), file);
}
console.log(`Protected dependency promotion: ${dependencies.length} unchanged source files PASS`);
