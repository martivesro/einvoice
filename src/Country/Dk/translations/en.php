<?php

declare(strict_types=1);

/*
 * The English messages of the Danish rules (DanishRules). The reference
 * catalogue for this profile: every other locale here has the same keys with
 * the same placeholders. See docs/messages.md.
 */

return [
    'DK-R-002' => 'A Danish seller must give its CVR number as the legal registration identifier (BT-30).',
    'DK-R-003' => 'The item is classified in UNSPSC (scheme TST) as {code}, so the UNSPSC version (BT-158-2) must be 19.05.01 or 26.08.01; the line has {version}.',
    'DK-R-004' => 'An allowance or charge with reason code ZZZ is a non-VAT tax between Danish parties: its reason must be the 4-digit tax category, or a text with "#" that neither starts nor ends with "#". The reason is {reason}.',
    'DK-R-005' => 'Between Danish parties the payment means code (BT-81) must be 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 or 97; it is {code}.',
    'DK-R-006' => 'Payment means code {code} is a payment to a Danish bank account: both the account number (BT-84) and the bank registration number (BT-86) are required. Account: {account}, registration number: {branch}.',
    'DK-R-007' => 'Payment means code 49 is a direct debit: both the mandate reference (BT-89) and the debited account (BT-91) are required. Mandate: {mandate}, debited account: {account}.',
    'DK-R-008' => 'Payment means code 50 is a giro payment: the payment ID (BT-83) must start with 01#, 04# or 15# (the card type), and the giro account number (BT-84) must be 7 or 8 digits. Payment ID: {id}, account: {account}.',
    'DK-R-009' => 'A giro payment ID (BT-83) starting with 04# or 15# must carry the 16-digit payment identification, as in "04#1234567890123456"; it is {id}.',
    'DK-R-010' => 'Payment means code 93 is an FI payment (FIK): the payment ID (BT-83) must start with 71#, 73# or 75# (the card type), and the creditor number (BT-84) must be 8 characters. Payment ID: {id}, creditor number: {account}.',
    'DK-R-011' => 'An FI payment ID (BT-83) starting with 71# or 75# must carry the 15- or 16-digit payment identification, as in "71#123456789012345"; it is {id}.',
    'DK-R-013.seller' => 'Between Danish parties every seller identifier (BT-29) needs its scheme (BT-29-1); "{id}" has none.',
    'DK-R-013.buyer' => 'Between Danish parties every buyer identifier (BT-46) needs its scheme (BT-46-1); "{id}" has none.',
    'DK-R-014' => 'The legal registration identifier of a Danish seller (BT-30) "{id}" must be a CVR number in scheme 0184; its scheme is {scheme}.',
    'DK-R-016' => 'A credit note from a Danish seller to a Danish buyer cannot have a negative amount due (BT-115); it is {amount}.',
    'DK-R-017' => 'Between Danish parties the buyer legal registration identifier (BT-47) "{id}" must be a CVR number in scheme 0184; its scheme is {scheme}.',
];
