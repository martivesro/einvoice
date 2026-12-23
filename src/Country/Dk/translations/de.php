<?php

declare(strict_types=1);

/*
 * Die deutschen Meldungen der dänischen Regeln (DanishRules). Gleiche
 * Schlüssel und Platzhalter wie en.php. Siehe docs/messages.md.
 *
 * Begriffe wie im Kernkatalog; dazu: Verwendungszweck (BT-83, remittance
 * information / payment ID), Kartenart (kortart), Kreditorennummer
 * (kreditornummer bei der FI-Zahlung), Registrierungsnummer der Bank (BT-86,
 * registreringsnummer), CVR-Nummer (dänische Unternehmensnummer),
 * Registerkennung (legal registration identifier).
 * Ein fehlender Wert wird als „fehlt“ ausgegeben („Konto: fehlt“).
 */

return [
    'DK-R-002' => 'Ein dänischer Verkäufer muss seine CVR-Nummer als Registerkennung (BT-30) angeben.',
    'DK-R-003' => 'Der Artikel ist in UNSPSC (Schema TST) als {code} klassifiziert, daher muss die UNSPSC-Version (BT-158-2) 19.05.01 oder 26.08.01 sein; in der Rechnungsposition: {version}.',
    'DK-R-004' => 'Ein Nachlass oder Zuschlag mit dem Code für den Grund ZZZ ist zwischen dänischen Parteien eine Steuer, die keine Umsatzsteuer ist: Sein Grund muss die vierstellige Steuerkategorie sein oder ein Text mit „#“, der weder mit „#“ beginnt noch endet. Grund im Dokument: {reason}.',
    'DK-R-005' => 'Zwischen dänischen Parteien muss der Zahlungsartcode (BT-81) 1, 10, 31, 42, 48, 49, 50, 58, 59, 93 oder 97 sein; im Dokument {code}.',
    'DK-R-006' => 'Der Zahlungsartcode {code} bezeichnet eine Zahlung auf ein dänisches Bankkonto: Kontonummer (BT-84) und Registrierungsnummer der Bank (BT-86) sind beide erforderlich. Konto: {account}, Registrierungsnummer: {branch}.',
    'DK-R-007' => 'Der Zahlungsartcode 49 bezeichnet eine Lastschrift: Mandatsreferenz (BT-89) und belastetes Konto (BT-91) sind beide erforderlich. Mandat: {mandate}, belastetes Konto: {account}.',
    'DK-R-008' => 'Der Zahlungsartcode 50 bezeichnet eine Girozahlung: Der Verwendungszweck (BT-83) muss mit 01#, 04# oder 15# (Kartenart) beginnen, und die Girokontonummer (BT-84) muss 7 oder 8 Ziffern haben. Verwendungszweck: {id}, Konto: {account}.',
    'DK-R-009' => 'Ein Verwendungszweck (BT-83) einer Girozahlung, der mit 04# oder 15# beginnt, muss die 16-stellige Zahlungskennung enthalten, etwa „04#1234567890123456“; im Dokument {id}.',
    'DK-R-010' => 'Der Zahlungsartcode 93 bezeichnet eine FI-Zahlung (FIK): Der Verwendungszweck (BT-83) muss mit 71#, 73# oder 75# (Kartenart) beginnen, und die Kreditorennummer (BT-84) muss 8 Zeichen haben. Verwendungszweck: {id}, Kreditorennummer: {account}.',
    'DK-R-011' => 'Ein Verwendungszweck (BT-83) einer FI-Zahlung, der mit 71# oder 75# beginnt, muss die 15- oder 16-stellige Zahlungskennung enthalten, etwa „71#123456789012345“; im Dokument {id}.',
    'DK-R-013.seller' => 'Zwischen dänischen Parteien braucht jede Kennung des Verkäufers (BT-29) ihr Schema (BT-29-1); „{id}“ hat keines.',
    'DK-R-013.buyer' => 'Zwischen dänischen Parteien braucht jede Kennung des Käufers (BT-46) ihr Schema (BT-46-1); „{id}“ hat keines.',
    'DK-R-014' => 'Die Registerkennung eines dänischen Verkäufers (BT-30) „{id}“ muss eine CVR-Nummer im Schema 0184 sein; Schema im Dokument: {scheme}.',
    'DK-R-016' => 'Eine Gutschrift eines dänischen Verkäufers an einen dänischen Käufer darf keinen negativen fälligen Zahlungsbetrag (BT-115) haben; im Dokument {amount}.',
    'DK-R-017' => 'Zwischen dänischen Parteien muss die Registerkennung des Käufers (BT-47) „{id}“ eine CVR-Nummer im Schema 0184 sein; Schema im Dokument: {scheme}.',
];
