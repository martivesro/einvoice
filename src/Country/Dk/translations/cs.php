<?php

declare(strict_types=1);

/*
 * České zprávy dánských pravidel (DanishRules). Stejné klíče
 * a zástupné symboly jako en.php. Viz docs/messages.md.
 *
 * Názvosloví jako v základním katalogu; navíc: platební reference (BT-83),
 * druh karty (kortart), číslo věřitele (kreditornummer u platby FI),
 * registrační číslo banky (BT-86), inkasovaný účet (BT-91), číslo CVR
 * (dánské registrační číslo).
 */

return [
    'DK-R-002' => 'Dánský dodavatel musí uvést své číslo CVR jako registrační číslo (BT-30).',
    'DK-R-003' => 'Zboží je klasifikováno v UNSPSC (schéma TST) kódem {code}, proto musí být verze UNSPSC (BT-158-2) 19.05.01 nebo 26.08.01; v položce {version}.',
    'DK-R-004' => 'Sleva nebo příplatek s kódem důvodu ZZZ je mezi dánskými stranami jiná daň než DPH: důvodem musí být čtyřmístný kód kategorie daně nebo text se znakem „#“, který není na jeho začátku ani na konci. Důvod v dokladu: {reason}.',
    'DK-R-005' => 'Mezi dánskými stranami jsou povoleny jen kódy způsobu platby (BT-81) 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 a 97; v dokladu {code}.',
    'DK-R-006' => 'Kód způsobu platby {code} je platba na dánský bankovní účet: povinné jsou číslo účtu (BT-84) i registrační číslo banky (BT-86). Účet: {account}, registrační číslo banky: {branch}.',
    'DK-R-007' => 'Kód způsobu platby 49 je inkaso: povinné jsou identifikátor mandátu (BT-89) i inkasovaný účet (BT-91). Mandát: {mandate}, inkasovaný účet: {account}.',
    'DK-R-008' => 'Kód způsobu platby 50 je platba girem: platební reference (BT-83) musí začínat 01#, 04# nebo 15# (druh karty) a číslo girového účtu (BT-84) musí mít 7 nebo 8 číslic. Platební reference: {id}, účet: {account}.',
    'DK-R-009' => 'Platební reference (BT-83) u platby girem, která začíná 04# nebo 15#, musí pokračovat šestnáctimístným platebním identifikátorem, například „04#1234567890123456“; v dokladu {id}.',
    'DK-R-010' => 'Kód způsobu platby 93 je platba FI (FIK): platební reference (BT-83) musí začínat 71#, 73# nebo 75# (druh karty) a číslo věřitele (BT-84) musí mít 8 znaků. Platební reference: {id}, číslo věřitele: {account}.',
    'DK-R-011' => 'Platební reference (BT-83) u platby FI, která začíná 71# nebo 75#, musí pokračovat patnácti- nebo šestnáctimístným platebním identifikátorem, například „71#123456789012345“; v dokladu {id}.',
    'DK-R-013.seller' => 'Mezi dánskými stranami musí mít každý identifikátor dodavatele (BT-29) uvedeno schéma (BT-29-1); „{id}“ ho nemá.',
    'DK-R-013.buyer' => 'Mezi dánskými stranami musí mít každý identifikátor odběratele (BT-46) uvedeno schéma (BT-46-1); „{id}“ ho nemá.',
    'DK-R-014' => 'Registrační číslo dánského dodavatele (BT-30) „{id}“ musí být číslo CVR ve schématu 0184; schéma v dokladu: {scheme}.',
    'DK-R-016' => 'Dobropis od dánského dodavatele dánskému odběrateli nemůže mít zápornou částku k úhradě (BT-115); v dokladu {amount}.',
    'DK-R-017' => 'Mezi dánskými stranami musí být registrační číslo odběratele (BT-47) „{id}“ číslo CVR ve schématu 0184; schéma v dokladu: {scheme}.',
];
