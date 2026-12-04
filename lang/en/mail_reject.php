<?php

declare(strict_types=1);

// Point 66: the answer to a sender who may not send to the Mail-Eingang. The texts stay in their own languages in
// every UI language – the sender may speak any of them. ":box" is the address of the mailbox.
return [
    'subject' => 'Nicht zugestellt / Not delivered / Δεν παραδόθηκε',
    'texts' => [
        'Deutsch' => 'Dies ist eine automatische Nachricht. Das Postfach :box nimmt keine E-Mails von Ihnen an. Ihre E-Mail wurde gelöscht, ohne gelesen zu werden.',
        'English' => 'This is an automatic message. The mailbox :box does not accept e-mails from you. Your e-mail was deleted without being read.',
        'Ελληνικά' => 'Αυτό είναι ένα αυτόματο μήνυμα. Η θυρίδα :box δεν δέχεται μηνύματα από εσάς. Το μήνυμά σας διαγράφηκε χωρίς να διαβαστεί.',
        'Français' => 'Ceci est un message automatique. La boîte :box n’accepte pas vos e-mails. Votre e-mail a été supprimé sans être lu.',
        'Español' => 'Este es un mensaje automático. El buzón :box no acepta sus correos. Su correo se ha eliminado sin ser leído.',
        'Italiano' => 'Questo è un messaggio automatico. La casella :box non accetta le sue e-mail. La sua e-mail è stata eliminata senza essere letta.',
    ],
];
