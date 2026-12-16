<?php

declare(strict_types=1);

/*
 * Danske meddelelser for de danske regler (DanishRules). Samme nøgler og
 * pladsholdere som en.php. Se docs/messages.md.
 *
 * Kun de danske regler har en dansk tekst. EN 16931- og Peppol-reglerne og
 * de fælles ord (fx "missing" for en værdi, dokumentet mangler) har endnu
 * intet dansk katalog og vises på engelsk.
 *
 * Begreber: sælger (seller), køber (buyer), betalingsmiddelkode (payment
 * means code), betalings-ID (BT-83), kortartskode (card type), kreditornummer
 * (FIK creditor number), registreringsnummer (bank registration number),
 * rabat eller gebyr (allowance or charge), afgift (non-VAT tax), beløb til
 * betaling (amount due).
 */

return [
    'DK-R-002' => 'En dansk sælger skal angive sit CVR-nummer som juridisk registreringsnummer (BT-30).',
    'DK-R-003' => 'Varen er klassificeret i UNSPSC (skema TST) som {code}, så UNSPSC-versionen (BT-158-2) skal være 19.05.01 eller 26.08.01; linjen har {version}.',
    'DK-R-004' => 'En rabat eller et gebyr med årsagskode ZZZ er en afgift (ikke moms) mellem danske parter: årsagen skal være den 4-cifrede afgiftskategori eller en tekst med »#«, der hverken begynder eller slutter med »#«. Årsagen er {reason}.',
    'DK-R-005' => 'Mellem danske parter skal betalingsmiddelkoden (BT-81) være 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 eller 97; den er {code}.',
    'DK-R-006' => 'Betalingsmiddelkode {code} er en betaling til en dansk bankkonto: både kontonummeret (BT-84) og bankens registreringsnummer (BT-86) skal angives. Konto: {account}, registreringsnummer: {branch}.',
    'DK-R-007' => 'Betalingsmiddelkode 49 er en direkte debitering: både mandatreferencen (BT-89) og den debiterede konto (BT-91) skal angives. Mandat: {mandate}, debiteret konto: {account}.',
    'DK-R-008' => 'Betalingsmiddelkode 50 er en girobetaling: betalings-ID (BT-83) skal begynde med 01#, 04# eller 15# (kortartskoden), og girokontonummeret (BT-84) skal have 7 eller 8 cifre. Betalings-ID: {id}, konto: {account}.',
    'DK-R-009' => 'Et betalings-ID til giro (BT-83), der begynder med 04# eller 15#, skal fortsætte med den 16-cifrede betalingsidentifikation, som i »04#1234567890123456«; det er {id}.',
    'DK-R-010' => 'Betalingsmiddelkode 93 er en FI-betaling (FIK): betalings-ID (BT-83) skal begynde med 71#, 73# eller 75# (kortartskoden), og kreditornummeret (BT-84) skal have 8 tegn. Betalings-ID: {id}, kreditornummer: {account}.',
    'DK-R-011' => 'Et betalings-ID til FI-betaling (BT-83), der begynder med 71# eller 75#, skal fortsætte med den 15- eller 16-cifrede betalingsidentifikation, som i »71#123456789012345«; det er {id}.',
    'DK-R-013.seller' => 'Mellem danske parter skal hver sælgeridentifikator (BT-29) have sit skema (BT-29-1); »{id}« har intet.',
    'DK-R-013.buyer' => 'Mellem danske parter skal hver køberidentifikator (BT-46) have sit skema (BT-46-1); »{id}« har intet.',
    'DK-R-014' => 'En dansk sælgers juridiske registreringsnummer (BT-30) »{id}« skal være et CVR-nummer i skema 0184; skemaet er {scheme}.',
    'DK-R-016' => 'En kreditnota fra en dansk sælger til en dansk køber kan ikke have et negativt beløb til betaling (BT-115); det er {amount}.',
    'DK-R-017' => 'Mellem danske parter skal køberens juridiske registreringsnummer (BT-47) »{id}« være et CVR-nummer i skema 0184; skemaet er {scheme}.',
];
