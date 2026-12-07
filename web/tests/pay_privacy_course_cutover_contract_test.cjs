const {sourcePath} = require('./support/source-tree.cjs');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const p = fs.readFileSync(sourcePath(path.join(__dirname, '../pagina_efectuar_pagament_automatic.php')), 'utf8');
for (const fragment of ['SifRedsysCourseIntentClient','CourseCheckoutPostGuard','SIF_REDSYS_COURSE_CUTOVER_ENABLED','$sifMerchantUrl','$sifCourseIntent']) assert.ok(p.includes(fragment), 'SIF checkout lost '+fragment);
for (const fragment of ['googletagmanager.com','gtag(','dataLayer','kit.fontawesome.com','fonts.googleapis.com','cdnjs.cloudflare.com','stackpath.bootstrapcdn.com']) assert.ok(!p.includes(fragment), 'PAY third party remains: '+fragment);
for (const fragment of ['pay-browser-privacy.js','fontawesome-free-7.3.1.min.js','jquery-3.5.1.min.js','bootstrap-4.5.0.min.js']) assert.ok(p.includes(fragment), 'PAY local resource missing: '+fragment);
console.log('PASS: course SIF cutover contract retained; third-party loaders removed (source-level)');
