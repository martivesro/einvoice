<?php

declare(strict_types=1);

/*
 * Danske meddelelser for de tyske regler: de nationale regler i Peppol BIS
 * Billing 3.0 (GermanRules, DE-R-*) og XRechnung (XRechnungRules, BR-DE-*,
 * BR-TMP-*, BR-DEX-*). Samme nøgler og pladsholdere som en.php.
 * Se docs/messages.md.
 *
 * Begreber som i kernekataloget (src/Validation/Messages/translations/da.php):
 * sælger (seller), køber (buyer), betalingsmodtager (payee),
 * betalingsinstruktioner (payment instructions), kontaktoplysninger (contact),
 * kontaktperson (contact point), betalingsmiddelkode (payment means code),
 * kontooverførsel (credit transfer), direkte debitering (direct debit),
 * kontonummer (payment account identifier), debiteret konto (debited
 * account), kreditor-ID (creditor identifier), momsspecifikation (VAT
 * breakdown), vareklassifikation (item classification), vareegenskab (item
 * attribute), skema (scheme), korrigeret faktura (corrected invoice).
 * En værdi, som dokumentet mangler, vises som »ikke angivet« (»den er ikke
 * angivet«).
 */

return [
    'DE-R-001' => 'Mellem tyske parter skal betalingsinstruktionerne (BG-16) angives.',
    'BR-DE-1' => 'Betalingsinstruktionerne (BG-16) skal angives.',
    'DE-R-002' => 'Mellem tyske parter skal sælgers kontaktoplysninger (BG-6) angives.',
    'BR-DE-2' => 'Sælgers kontaktoplysninger (BG-6) skal angives.',
    'DE-R-003' => 'Mellem tyske parter skal sælgers by (BT-37) angives.',
    'BR-DE-3' => 'Sælgers by (BT-37) skal angives.',
    'DE-R-004' => 'Mellem tyske parter skal sælgers postnummer (BT-38) angives.',
    'BR-DE-4' => 'Sælgers postnummer (BT-38) skal angives.',
    'DE-R-005' => 'Mellem tyske parter skal sælgers kontaktperson (BT-41) angives.',
    'BR-DE-5' => 'Sælgers kontaktperson (BT-41) skal angives.',
    'DE-R-006' => 'Mellem tyske parter skal telefonnummeret til sælgers kontaktperson (BT-42) angives.',
    'BR-DE-6' => 'Telefonnummeret til sælgers kontaktperson (BT-42) skal angives.',
    'DE-R-007' => 'Mellem tyske parter skal e-mailadressen til sælgers kontaktperson (BT-43) angives.',
    'BR-DE-7' => 'E-mailadressen til sælgers kontaktperson (BT-43) skal angives.',
    'DE-R-008' => 'Mellem tyske parter skal købers by (BT-52) angives.',
    'BR-DE-8' => 'Købers by (BT-52) skal angives.',
    'DE-R-009' => 'Mellem tyske parter skal købers postnummer (BT-53) angives.',
    'BR-DE-9' => 'Købers postnummer (BT-53) skal angives.',
    'DE-R-010' => 'Mellem tyske parter skal en leveringsadresse (BG-15) have en by (BT-77).',
    'BR-DE-10' => 'En leveringsadresse (BG-15) skal have en by (BT-77).',
    'DE-R-011' => 'Mellem tyske parter skal en leveringsadresse (BG-15) have et postnummer (BT-78).',
    'BR-DE-11' => 'En leveringsadresse (BG-15) skal have et postnummer (BT-78).',
    'DE-R-014' => 'Mellem tyske parter skal hver række i momsspecifikationen angive momssatsen for kategorien (BT-119).',
    'BR-DE-14' => 'Hver række i momsspecifikationen skal angive momssatsen for kategorien (BT-119).',
    'DE-R-015' => 'Mellem tyske parter skal købers reference (BT-10) angives; for en offentlig køber er det Leitweg-ID.',
    'BR-DE-15' => 'Købers reference (BT-10) skal angives; for en offentlig køber er det Leitweg-ID.',
    'DE-R-016' => 'Mellem tyske parter skal en faktura med momskategori S, Z, E, AE, K, G, L eller M angive sælgers momsregistreringsnummer (BT-31), sælgers skatteregistreringsnummer (BT-32) eller en skatterepræsentant (BG-11).',
    'BR-DE-16' => 'En faktura med momskategori S, Z, E, AE, K, G, L eller M skal angive sælgers momsregistreringsnummer (BT-31), sælgers skatteregistreringsnummer (BT-32) eller en skatterepræsentant (BG-11).',
    'DE-R-017' => 'Mellem tyske parter bør fakturatypekoden (BT-3) være 326, 380, 384, 389, 381, 875, 876 eller 877; den er {code}.',
    'BR-DE-17' => 'Fakturatypekoden (BT-3) bør være 326, 380, 384, 389, 381, 875, 876 eller 877; den er {code}.',
    'DE-R-018' => 'Mellem tyske parter skal linjen »{line}« i betalingsbetingelserne (BT-20) være en skontoangivelse #SKONTO#TAGE=n#PROZENT=n.nn# (eventuelt med #BASISBETRAG=n.nn før det sidste #), med store bogstaver, uden mellemrum og efterfulgt af et linjeskift.',
    'BR-DE-18' => 'Linjen »{line}« i betalingsbetingelserne (BT-20) skal være en skontoangivelse #SKONTO#TAGE=n#PROZENT=n.nn# (eventuelt med #BASISBETRAG=n.nn før det sidste #), med store bogstaver, uden mellemrum og efterfulgt af et linjeskift.',
    'DE-R-019' => 'Mellem tyske parter bør kontonummeret (BT-84) ved SEPA-kontooverførsel (kode 58) være et gyldigt IBAN; det er {iban}.',
    'BR-DE-19' => 'Ved SEPA-kontooverførsel (kode 58) bør kontonummeret (BT-84) være et gyldigt IBAN; det er {iban}.',
    'DE-R-020' => 'Mellem tyske parter bør den debiterede konto (BT-91) ved SEPA-direkte debitering (kode 59) være et gyldigt IBAN; den er {iban}.',
    'BR-DE-20' => 'Ved SEPA-direkte debitering (kode 59) bør den debiterede konto (BT-91) være et gyldigt IBAN; den er {iban}.',
    'DE-R-022' => 'Mellem tyske parter skal vedhæftede dokumenter (BT-125) have forskellige filnavne; »{filename}« bruges mere end én gang.',
    'BR-DE-22' => 'Vedhæftede dokumenter (BT-125) skal have forskellige filnavne; »{filename}« bruges mere end én gang.',
    'DE-R-023-1' => 'Mellem tyske parter kræver betalingsmiddelkode {code} (kontooverførsel) gruppen for kontooverførsel (BG-17) med kontoen.',
    'BR-DE-23-a' => 'Betalingsmiddelkode {code} (kontooverførsel) kræver gruppen for kontooverførsel (BG-17) med kontoen.',
    'DE-R-023-2' => 'Mellem tyske parter må betalingsmiddelkode {code} (kontooverførsel) ikke indeholde betalingskortoplysninger (BG-18) eller en direkte debitering (BG-19).',
    'BR-DE-23-b' => 'Betalingsmiddelkode {code} (kontooverførsel) må ikke indeholde betalingskortoplysninger (BG-18) eller en direkte debitering (BG-19).',
    'DE-R-024-1' => 'Mellem tyske parter kræver betalingsmiddelkode {code} (betalingskort) betalingskortoplysningerne (BG-18).',
    'BR-DE-24-a' => 'Betalingsmiddelkode {code} (betalingskort) kræver betalingskortoplysningerne (BG-18).',
    'DE-R-024-2' => 'Mellem tyske parter må betalingsmiddelkode {code} (betalingskort) ikke indeholde en konto til kontooverførsel (BG-17) eller en direkte debitering (BG-19).',
    'BR-DE-24-b' => 'Betalingsmiddelkode {code} (betalingskort) må ikke indeholde en konto til kontooverførsel (BG-17) eller en direkte debitering (BG-19).',
    'DE-R-025-1' => 'Mellem tyske parter kræver betalingsmiddelkode 59 (SEPA-direkte debitering) gruppen for direkte debitering (BG-19).',
    'BR-DE-25-a' => 'Betalingsmiddelkode 59 (SEPA-direkte debitering) kræver gruppen for direkte debitering (BG-19).',
    'DE-R-025-2' => 'Mellem tyske parter må betalingsmiddelkode 59 (SEPA-direkte debitering) ikke indeholde en konto til kontooverførsel (BG-17) eller betalingskortoplysninger (BG-18).',
    'BR-DE-25-b' => 'Betalingsmiddelkode 59 (SEPA-direkte debitering) må ikke indeholde en konto til kontooverførsel (BG-17) eller betalingskortoplysninger (BG-18).',
    'DE-R-026' => 'Mellem tyske parter bør en korrigeret faktura (typekode 384) henvise til den faktura, den korrigerer (BG-3).',
    'BR-DE-26' => 'En korrigeret faktura (typekode 384) bør henvise til den faktura, den korrigerer (BG-3).',
    'DE-R-027' => 'Mellem tyske parter bør telefonnummeret til sælgers kontaktperson (BT-42) indeholde mindst tre cifre; det er {phone}.',
    'BR-DE-27' => 'Telefonnummeret til sælgers kontaktperson (BT-42) bør indeholde mindst tre cifre; det er {phone}.',
    'DE-R-028' => 'Mellem tyske parter bør e-mailadressen til sælgers kontaktperson (BT-43) indeholde præcis ét @ med mindst ét tegn før og et domæne med punktum efter, uden mellemrum; den er {email}.',
    'BR-DE-28' => 'E-mailadressen til sælgers kontaktperson (BT-43) bør indeholde præcis ét @ med mindst ét tegn før og et domæne med punktum efter, uden mellemrum; den er {email}.',
    'DE-R-030' => 'Mellem tyske parter kræver en direkte debitering (BG-19) sælgers eller betalingsmodtagerens kreditor-ID tildelt af banken (BT-90).',
    'BR-DE-30' => 'En direkte debitering (BG-19) kræver sælgers eller betalingsmodtagerens kreditor-ID tildelt af banken (BT-90).',
    'DE-R-031' => 'Mellem tyske parter kræver en direkte debitering (BG-19) den debiterede konto (BT-91).',
    'BR-DE-31' => 'En direkte debitering (BG-19) kræver den debiterede konto (BT-91).',
    'DE-R-T02' => 'Mellem tyske parter skal placeringen af det eksterne dokument (BT-124) »{url}« være en absolut URL med skema, fx https://.',
    'BR-TMP-2' => 'Placeringen af det eksterne dokument (BT-124) »{url}« skal være en absolut URL med skema, fx https://.',
    'BR-DE-21' => 'Specifikations-ID (BT-24) bør være et af XRechnung 3.0 (CIUS, Extension eller CVD); det er {id}.',
    'BR-DE-CVD-01' => 'En XRechnung CVD-faktura skal angive kontraktreferencen (BT-12).',
    'BR-DE-CVD-02' => 'En XRechnung CVD-faktura skal angive udbuds- eller delkontraktreferencen (BT-17).',
    'BR-DE-CVD-03' => 'En XRechnung CVD-faktura skal have en linje med en vareklassifikation i skema CVD (BT-158) og en vareegenskab »cva« (BT-160).',
    'BR-DE-CVD-04' => 'Køretøjskategorien »{category}« i en vareklassifikation i skema CVD (BT-158) skal være M1, M2, M3, N1, N2 eller N3.',
    'BR-DE-CVD-05' => 'Vareegenskaben »cva« (BT-161) skal være clean, zero-emission eller other, ikke »{value}«.',
    'BR-DE-CVD-06-a' => 'En linje med en vareklassifikation i skema CVD (BT-158) skal have præcis én vareegenskab »cva« (BT-160).',
    'BR-DE-CVD-06-b' => 'En linje med en vareegenskab »cva« (BT-160) skal have præcis én vareklassifikation i skema CVD (BT-158).',
    'BR-TMP-CVD-01' => 'Varens klassifikationsskema (BT-158-1) {scheme} skal være CVD eller en kode fra UNTDID 7143.',
    'BR-DEX-01' => 'I en XRechnung Extension skal MIME-koden for det vedhæftede dokument (BT-125) {code} være en af MIME-koderne i EN 16931 eller application/xml.',
    'BR-DEX-04' => 'I en XRechnung Extension skal skemaet for partsidentifikatoren {scheme} være en ISO 6523 ICD-kode, XR01 til XR03 eller SEPA for sælger eller betalingsmodtager.',
    'BR-DEX-05' => 'I en XRechnung Extension skal skemaet for det juridiske registreringsnummer (BT-30-1) {scheme} være en ISO 6523 ICD-kode eller XR01 til XR03.',
    'BR-DEX-06' => 'I en XRechnung Extension skal skemaet for varens standard-ID (BT-157-1) {scheme} være en ISO 6523 ICD-kode eller XR01 til XR03.',
    'BR-DEX-07' => 'I en XRechnung Extension skal skemaet for den elektroniske adresse (BT-34-1) {scheme} være en EAS-kode eller XR01 til XR03.',
    'BR-DEX-08' => 'I en XRechnung Extension skal skemaet for leveringsstedets identifikator (BT-71-1) {scheme} være en ISO 6523 ICD-kode eller XR01 til XR03.',
];
