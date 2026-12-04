<?php

declare(strict_types=1);

// Point 65: "Send by e-mail" – picked documents to contacts of the mail intake (A145–A149).
return [
    'button' => 'Send by e-mail',
    'title' => 'Send by e-mail',
    'to' => 'To',
    'subject' => 'Subject',
    'subject_hint' => 'Empty: the document title.',
    'subject_many' => '{1} 1 document|[2,*] :count documents',
    'text' => 'Message',
    'text_placeholder' => 'Optional, e.g. "Here is the missing document."',
    'send' => 'Send',
    'how_many' => '{1} 1 document – it comes as an attachment.|[2,*] :count documents – they come together as one ZIP file.',
    'big_hint' => 'Too big for an e-mail, a download link comes instead of the attachment.',
    'no_contacts' => 'No contacts yet. Add them under Settings → E-mail.',
    'to_settings' => 'Add contacts',
    'pick_one' => 'Please choose at least one contact.',
    'sent' => '{1} Sent to :to.|[2,*] Sent to :to.',
    'sent_links' => '{1} Sent to :to – as a link, the files were too big for an e-mail.|[2,*] Sent to :to – as a link, the files were too big for an e-mail.',
    'failed' => 'Not sent: :message',
    'not_ready' => 'E-mails cannot be sent yet – the outgoing server is missing under Settings → E-mail.',
    'unknown_contact' => ':address is not in the contacts.',
    'links_intro' => 'The files are too big for an e-mail. They can be downloaded here for :days days:',
    // A151: the same bilingual text as in German – German first, then English.
    'footer_default' => "Dies ist eine automatisch versendete E-Mail.\n"
        ."Bitte schreiben Sie nicht an die Absenderadresse {Postfach}. E-Mails dorthin werden automatisch gelöscht, ohne gelesen zu werden.\n"
        ."Wenn Sie einfach auf „Antworten“ klicken, erreicht Ihre Nachricht {Antworten an}.\n"
        ."Vielen Dank für Ihr Verständnis.\n\n"
        ."This is an automatically sent e-mail.\n"
        ."Please do not write to the sender address {Postfach}. E-mails sent there are deleted automatically without being read.\n"
        .'If you simply click "Reply", your message will reach {Antworten an}.'."\n"
        .'Thank you for your understanding.',
    'log' => '{1} E-mail sent to :to: :titles|[2,*] E-mail sent to :to (:count documents): :titles',

    'card' => 'Sending',
    'card_intro' => 'Send picked documents with "Send by e-mail" in the selection bar – to the contacts listed here.',
    'contacts' => 'Contacts',
    'contacts_hint' => 'One contact per line, e.g. Max Mustermann <max@example.com>. Contacts may not send to the mailbox – that is what the allowed senders are for.',
    'reply_to' => 'Answers go to',
    'reply_to_hint' => 'Whoever answers an e-mail from docHamster writes to this address. Empty: your own address from "My account".',
    'footer' => 'Text under every e-mail',
    'footer_hint' => 'docHamster fills in {Antworten an} and {Postfach} itself.',
    'outgoing' => 'Outgoing server',
    'outgoing_hint' => 'Every e-mail from docHamster goes out through this server: answers, rejected senders and sent documents.',
];
