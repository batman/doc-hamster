<?php

declare(strict_types=1);

// Point 65: "Per E-Mail senden" – picked documents to contacts of the Mail-Eingang (A145–A149).
return [
    'button' => 'Per E-Mail senden',
    'title' => 'Per E-Mail senden',
    'to' => 'An',
    'subject' => 'Betreff',
    'subject_hint' => 'Leer: der Titel des Dokuments.',
    'subject_many' => '{1} 1 Dokument|[2,*] :count Dokumente',
    'text' => 'Nachricht',
    'text_placeholder' => 'Freiwillig, z. B. „Hier das fehlende Dokument.“',
    'send' => 'Senden',
    'how_many' => '{1} 1 Dokument – es kommt als Anhang.|[2,*] :count Dokumente – sie kommen zusammen als ZIP-Datei.',
    'big_hint' => 'Ist es zu groß für eine E-Mail, kommt statt des Anhangs ein Link zum Herunterladen.',
    'no_contacts' => 'Noch keine Kontakte. Tragen Sie sie unter Einstellungen → E-Mail ein.',
    'to_settings' => 'Kontakte eintragen',
    'pick_one' => 'Bitte mindestens einen Kontakt wählen.',
    'sent' => '{1} Gesendet an :to.|[2,*] Gesendet an :to.',
    'sent_links' => '{1} Gesendet an :to – als Link, die Dateien waren zu groß für eine E-Mail.|[2,*] Gesendet an :to – als Link, die Dateien waren zu groß für eine E-Mail.',
    'failed' => 'Nicht gesendet: :message',
    'not_ready' => 'E-Mails können noch nicht gesendet werden – unter Einstellungen → E-Mail fehlt der Postausgang.',
    'unknown_contact' => ':address steht nicht in den Kontakten.',
    'links_intro' => 'Die Dateien sind zu groß für eine E-Mail. Sie lassen sich :days Tage lang hier herunterladen:',
    // A151: one sentence per line, German first, then the same in English (the default is the same in every language).
    'footer_default' => "Dies ist eine automatisch versendete E-Mail.\n"
        ."Bitte schreiben Sie nicht an die Absenderadresse {Postfach}. E-Mails dorthin werden automatisch gelöscht, ohne gelesen zu werden.\n"
        ."Wenn Sie einfach auf „Antworten“ klicken, erreicht Ihre Nachricht {Antworten an}.\n"
        ."Vielen Dank für Ihr Verständnis.\n\n"
        ."This is an automatically sent e-mail.\n"
        ."Please do not write to the sender address {Postfach}. E-mails sent there are deleted automatically without being read.\n"
        .'If you simply click "Reply", your message will reach {Antworten an}.'."\n"
        .'Thank you for your understanding.',
    'log' => '{1} E-Mail an :to gesendet: :titles|[2,*] E-Mail an :to gesendet (:count Dokumente): :titles',

    // Einstellungen → E-Mail
    'card' => 'Senden',
    'card_intro' => 'Markierte Dokumente schicken Sie mit „Per E-Mail senden“ in der Auswahl-Leiste – an die Kontakte von hier.',
    'contacts' => 'Kontakte',
    'contacts_hint' => 'Ein Kontakt pro Zeile, z. B. Max Mustermann <max@example.com>. Kontakte dürfen nichts an das Postfach schicken – dafür gibt es die erlaubten Absender.',
    'reply_to' => 'Antworten gehen an',
    'reply_to_hint' => 'Wer auf eine E-Mail aus docHamster antwortet, schreibt an diese Adresse. Leer: Ihre eigene Adresse aus „Mein Konto“.',
    'footer' => 'Text unter jeder E-Mail',
    'footer_hint' => '{Antworten an} und {Postfach} setzt docHamster selbst ein.',
    'outgoing' => 'Postausgang',
    'outgoing_hint' => 'Über diesen Server gehen alle E-Mails aus docHamster hinaus: Antworten, abgelehnte Absender und gesendete Dokumente.',
];
