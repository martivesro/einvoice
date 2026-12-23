<?php

declare(strict_types=1);

/*
 * Danske meddelelser for de slovakiske regler (SlovakRules). Samme nøgler og
 * pladsholdere som en.php. Se docs/messages.md.
 *
 * Begreber som i kernekataloget (src/Validation/Messages/translations/da.php):
 * sælger (seller), køber (buyer), korrigeret faktura (corrected invoice),
 * gadenavn (street name), by (city), postnummer (postal code).
 */

return [
    'SK-R-001' => 'En korrigeret faktura (typekode 384) mellem slovakiske parter bør henvise til den faktura, den korrigerer (BG-3).',
    'SK-R-002' => 'I en indenlandsk slovakisk faktura bør sælgers gadenavn (BT-35) angives.',
    'SK-R-003' => 'I en indenlandsk slovakisk faktura bør sælgers by (BT-37) angives.',
    'SK-R-004' => 'I en indenlandsk slovakisk faktura bør sælgers postnummer (BT-38) angives.',
    'SK-R-005' => 'I en indenlandsk slovakisk faktura bør købers gadenavn (BT-50) angives.',
    'SK-R-006' => 'I en indenlandsk slovakisk faktura bør købers by (BT-52) angives.',
    'SK-R-007' => 'I en indenlandsk slovakisk faktura bør købers postnummer (BT-53) angives.',
];
