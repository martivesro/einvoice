<?php

declare(strict_types=1);

/*
 * Slovenské správy dánskych pravidiel (DanishRules). Rovnaké kľúče
 * a zástupné symboly ako en.php. Pozri docs/messages.md.
 *
 * Názvoslovie ako v základnom katalógu; navyše: údaje o úhrade (BT-83),
 * druh karty (kortart), číslo veriteľa (kreditornummer pri platbe FI),
 * registračné číslo banky (BT-86), číslo CVR (dánske registračné číslo).
 */

return [
    'DK-R-002' => 'Dánsky dodávateľ musí uviesť svoje číslo CVR ako registračné číslo právnickej osoby (BT-30).',
    'DK-R-003' => 'Tovar je klasifikovaný v UNSPSC (schéma TST) kódom {code}, preto verzia UNSPSC (BT-158-2) musí byť 19.05.01 alebo 26.08.01; v položke {version}.',
    'DK-R-004' => 'Zľava alebo príplatok s kódom dôvodu ZZZ je medzi dánskymi stranami daň iná ako DPH: dôvod musí byť 4-miestny kód kategórie dane alebo text so znakom „#“, ktorý nie je na jeho začiatku ani na konci. Dôvod v doklade: {reason}.',
    'DK-R-005' => 'Medzi dánskymi stranami sú povolené len kódy spôsobu platby (BT-81) 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 a 97; v doklade {code}.',
    'DK-R-006' => 'Kód spôsobu platby {code} je platba na dánsky bankový účet: povinné sú číslo účtu (BT-84) aj registračné číslo banky (BT-86). Účet: {account}, registračné číslo: {branch}.',
    'DK-R-007' => 'Kód spôsobu platby 49 je inkaso: povinné sú identifikátor mandátu (BT-89) aj inkasovaný účet (BT-91). Mandát: {mandate}, inkasovaný účet: {account}.',
    'DK-R-008' => 'Kód spôsobu platby 50 je platba girom: údaje o úhrade (BT-83) musia začínať 01#, 04# alebo 15# (druh karty) a číslo girového účtu (BT-84) musí mať 7 alebo 8 číslic. Údaje o úhrade: {id}, účet: {account}.',
    'DK-R-009' => 'Údaje o úhrade (BT-83) pri platbe girom, ktoré začínajú 04# alebo 15#, musia pokračovať 16-miestnym platobným identifikátorom, ako „04#1234567890123456“; v doklade {id}.',
    'DK-R-010' => 'Kód spôsobu platby 93 je platba FI (FIK): údaje o úhrade (BT-83) musia začínať 71#, 73# alebo 75# (druh karty) a číslo veriteľa (BT-84) musí mať 8 znakov. Údaje o úhrade: {id}, číslo veriteľa: {account}.',
    'DK-R-011' => 'Údaje o úhrade (BT-83) pri platbe FI, ktoré začínajú 71# alebo 75#, musia pokračovať 15- alebo 16-miestnym platobným identifikátorom, ako „71#123456789012345“; v doklade {id}.',
    'DK-R-013.seller' => 'Medzi dánskymi stranami musí mať každý identifikátor dodávateľa (BT-29) uvedenú schému (BT-29-1); „{id}“ ju nemá.',
    'DK-R-013.buyer' => 'Medzi dánskymi stranami musí mať každý identifikátor odberateľa (BT-46) uvedenú schému (BT-46-1); „{id}“ ju nemá.',
    'DK-R-014' => 'Registračné číslo dánskeho dodávateľa (BT-30) „{id}“ musí byť číslo CVR v schéme 0184; schéma v doklade: {scheme}.',
    'DK-R-016' => 'Dobropis od dánskeho dodávateľa dánskemu odberateľovi nemôže mať zápornú sumu na úhradu (BT-115); v doklade {amount}.',
    'DK-R-017' => 'Medzi dánskymi stranami musí byť registračné číslo odberateľa (BT-47) „{id}“ číslo CVR v schéme 0184; schéma v doklade: {scheme}.',
];
