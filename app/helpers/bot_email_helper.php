<?php
declare(strict_types=1);

/**
 * Does this email address look like it belongs to a script?
 *
 * Used only to decide whether to show the security code, never to refuse
 * anyone: a person who is wrongly suspected types five letters and goes
 * on. Three signs are checked, all from the address itself, so there is
 * no lookup to wait for:
 *
 *  1. a throw-away mailbox service,
 *  2. a name that says it is a machine (noreply@, bot123@),
 *  3. a name that only a generator would produce.
 */
const THROWAWAY_EMAIL_DOMAINS = [
    '0-mail.com', '10mail.org', '10minutemail.com', '10minutemail.net', '1secmail.com', '1secmail.net', '1secmail.org',
    '20minutemail.com', '33mail.com', 'anonbox.net', 'anonaddy.me', 'burnermail.io', 'byom.de', 'cock.li', 'crazymailing.com',
    'deadaddress.com', 'despam.it', 'discard.email', 'discardmail.com', 'dispostable.com', 'dropmail.me', 'emailfake.com',
    'emailondeck.com', 'emailtemporario.com.br', 'esiix.com', 'fakeinbox.com', 'fakemail.net', 'fakemailgenerator.com',
    'getairmail.com', 'getnada.com', 'grr.la', 'guerrillamail.biz', 'guerrillamail.com', 'guerrillamail.de',
    'guerrillamail.info', 'guerrillamail.net', 'guerrillamail.org', 'guerrillamailblock.com', 'harakirimail.com',
    'inboxbear.com', 'inboxkitten.com', 'incognitomail.org', 'jetable.org', 'linshiyouxiang.net', 'mail-temp.com',
    'mail.tm', 'mailcatch.com', 'maildrop.cc', 'mailexpire.com', 'mailforspam.com', 'mailinator.com', 'mailinator.net',
    'mailinator2.com', 'mailnesia.com', 'mailnull.com', 'mailpoof.com', 'mailsac.com', 'mailtothis.com', 'meltmail.com',
    'minuteinbox.com', 'mintemail.com', 'moakt.com', 'mohmal.com', 'mt2015.com', 'mvrht.net', 'mytemp.email', 'nada.email',
    'nowmymail.com', 'pokemail.net', 'sharklasers.com', 'smailpro.com', 'spam4.me', 'spambog.com', 'spambox.us',
    'spamgourmet.com', 'spamex.com', 'tafmail.com', 'temp-mail.io', 'temp-mail.org', 'temp-mail.ru', 'tempail.com',
    'tempinbox.com', 'tempmail.com', 'tempmail.dev', 'tempmail.net', 'tempmail.plus', 'tempmailaddress.com', 'tempmailo.com',
    'tempr.email', 'throwam.com', 'throwawaymail.com', 'tmail.ws', 'tmailor.com', 'tmpmail.net', 'tmpmail.org',
    'trash-mail.com', 'trashmail.com', 'trashmail.de', 'trashmail.net', 'trbvm.com', 'vomoto.com', 'wegwerfmail.de',
    'wegwerfmail.net', 'yopmail.com', 'yopmail.fr', 'yopmail.net', 'zetmail.com',
];

function emailLooksAutomated(string $email): bool
{
    $email = strtolower(trim($email));
    $at = strrpos($email, '@');
    if ($at === false || $at === 0) {
        return false; // Not an address at all; the form says so itself.
    }
    $name = substr($email, 0, $at);
    $domain = substr($email, $at + 1);

    // mailinator.com and any.sub.mailinator.com alike.
    foreach (THROWAWAY_EMAIL_DOMAINS as $throwaway) {
        if ($domain === $throwaway || str_ends_with($domain, '.' . $throwaway)) {
            return true;
        }
    }

    if (preg_match('/^(no[._-]?reply|do[._-]?not[._-]?reply|mailer[._-]?daemon|bounces?|spam|temp[._-]?mail)[._-]?\d*$/', $name)) {
        return true;
    }
    // As a word of its own only: "robot.shop" yes, "abbott" no.
    if (preg_match('/(^|[._+-])(ro)?bots?([._+-]|\d|$)|(^|[._+-])(crawler|spider|scraper)([._+-]|\d|$)/', $name)) {
        return true;
    }

    // What follows a plus sign is a label the owner chose.
    $plain = preg_replace('/[^a-z0-9]/', '', explode('+', $name)[0]) ?? '';
    $length = strlen($plain);

    // Letters and digits mixed again and again: x7k2p9qd4m. People put
    // digits in one or two places (rajesh1985, 24x7store), not in five.
    $switches = preg_match_all('/[a-z](?=\d)|\d(?=[a-z])/', $plain);
    if ($length >= 9 && $switches >= 5) {
        return true;
    }
    // A long run of letters with no vowel in it. Shortened business names
    // such as "krshnmbldwk" are shorter than this.
    return $length >= 14 && !preg_match('/[aeiouy\d]/', $plain);
}
