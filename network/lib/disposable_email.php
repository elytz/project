<?php

declare(strict_types=1);

/**
 * Blocks known disposable / throwaway email providers at signup.
 *
 * List is a curated subset of the ~3,000-domain open-source list at
 * https://github.com/disposable/disposable-email-domains — the ~90 highest-
 * traffic providers that account for the large majority of real abuse. Edit
 * directly to extend.
 */
final class DisposableEmail
{
    private const BLOCKED = [
        // Mailinator + common aliases
        'mailinator.com', 'mailinator.net', 'mailinator.org', 'mailinator2.com',
        'suremail.info', 'binkmail.com', 'bobmail.info', 'chammy.info',
        'devnullmail.com', 'letthemeatspam.com', 'mailinater.com', 'mailinator.us',
        'notmailinator.com', 'reallymymail.com', 'sendspamhere.com', 'spamherelots.com',
        'spamhereplease.com', 'streetwisemail.com', 'thisisnotmyrealemail.com',
        'tradermail.info', 'veryrealemail.com', 'zippymail.info',
        // Yopmail family
        'yopmail.com', 'yopmail.fr', 'yopmail.net', 'cool.fr.nf', 'jetable.fr.nf',
        'nospam.ze.tc', 'nomail.xl.cx', 'mega.zik.dj', 'speed.1s.fr', 'courriel.fr.nf',
        'moncourrier.fr.nf', 'monemail.fr.nf', 'monmail.fr.nf',
        // Guerrilla Mail
        'guerrillamail.com', 'guerrillamail.biz', 'guerrillamail.de', 'guerrillamail.net',
        'guerrillamail.org', 'guerrillamailblock.com', 'spam4.me', 'grr.la',
        'sharklasers.com', 'pokemail.net',
        // 10-minute / temp
        '10minutemail.com', '10minutemail.net', '10minutemail.co.uk', '10minutemail.us',
        '10minutemail.de', '10minutemail.org', '10minutemail.info', '20minutemail.com',
        'tempmail.com', 'temp-mail.org', 'temp-mail.io', 'tempmailaddress.com',
        'tempmailer.com', 'tempmail.us.com', 'tempmail.email', 'tempmailo.com',
        'tempinbox.com', 'tempail.com', 'temporarily.de', 'temporaryemail.net',
        // Nada / Dispostable / Maildrop / Throwaway / Emailondeck / Moakt
        'getnada.com', 'nada.ltd', 'dispostable.com', 'maildrop.cc', 'throwawaymail.com',
        'throwaway.email', 'emailondeck.com', 'moakt.cc', 'moakt.com', 'moakt.ws',
        // Fake / mock
        'fakeinbox.com', 'fakemail.net', 'fakemailgenerator.com',
        'mailnesia.com', 'mytemp.email', 'tmpmail.org', 'tmpmail.net',
        'trashmail.com', 'trashmail.de', 'trashmail.net', 'trash-mail.com',
        'yomail.info', 'inboxbear.com', 'smashmail.de', 'wegwerfemail.de',
        'emailfake.com', 'burnermail.io', 'anonbox.net', 'discard.email',
        'mohmal.com', 'spambox.us', 'spambox.me', 'spam.la', 'spambog.com',
    ];

    public static function isBanned(string $email): bool
    {
        $at = strrpos($email, '@');
        if ($at === false) return false;
        $domain = strtolower(trim(substr($email, $at + 1)));
        if ($domain === '') return false;
        return in_array($domain, self::BLOCKED, true);
    }
}
